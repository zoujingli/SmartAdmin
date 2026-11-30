<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace Tests\Integration\System;

use Hyperf\Context\Context;
use Hyperf\DbConnection\Db;
use Hyperf\HttpMessage\Server\Request;
use Library\Service\LoginService;
use Library\Support\TenantContext;
use PHPUnit\Framework\TestCase;
use Platform\Model\PlatformUser;
use Psr\Http\Message\ServerRequestInterface;
use Swoole\Coroutine;
use Swoole\Coroutine\Channel;
use System\Model\SystemUser;
use System\Service\SystemPlatformService;

/**
 * 两个独立 MySQL 连接竞争同一客户首锁，验证锁后重读及乐观版本校验。
 * @internal
 * @coversNothing
 */
final class SystemConcurrencyIntegrationTest extends TestCase
{
    private const TENANT_ID = 930001;

    private array $users = [];

    private string $platformToken;

    private int $operatorId;

    protected function setUp(): void
    {
        $this->cleanup();
        Db::table('platform_tenant')->insert(['id' => self::TENANT_ID, 'code' => 'concurrency-930001', 'name' => '并发验收客户', 'status' => 1]);
        TenantContext::set(self::TENANT_ID);
        foreach (['first', 'second'] as $name) {
            $this->users[] = SystemUser::query()->create(['tenant_id' => self::TENANT_ID, 'username' => $name,
                'password' => bin2hex(random_bytes(16)), 'status' => 1, 'super' => 1, 'extra' => SystemUser::ensureSessionExtra([])])->getId();
        }
        $operator = PlatformUser::query()->findOrFail(1);
        $this->operatorId = $operator->getId();
        $this->platformToken = make(LoginService::class)->login($operator)->toString();
    }

    protected function tearDown(): void
    {
        $this->cleanup();
        TenantContext::clear();
        Context::destroy(ServerRequestInterface::class);
    }

    public function testConcurrentRevocationsKeepTheLastEnabledSuperSystem(): void
    {
        $results = $this->race(
            fn () => make(SystemPlatformService::class)->revokeSuperSystem(self::TENANT_ID, $this->users[0], $this->operatorId),
            fn () => make(SystemPlatformService::class)->revokeSuperSystem(self::TENANT_ID, $this->users[1], $this->operatorId)
        );
        self::assertNull($results[0]['error']);
        self::assertStringContainsString('至少需要保留一个有效业务超级管理员', $results[1]['error']);
        self::assertSame(1, Db::table('system_user')->where('tenant_id', self::TENANT_ID)->where('super', 1)->where('status', 1)->whereNull('deleted_at')->count());
    }

    private function race(callable $winner, callable $contender): array
    {
        $results = [];
        Coroutine\run(function () use ($winner, $contender, &$results): void {
            $locked = new Channel(1);
            $ready = new Channel(1);
            $done = new Channel(2);
            foreach ([$winner, $contender] as $index => $operation) {
                Coroutine::create(function () use ($operation, $index, $locked, $ready, $done): void {
                    TenantContext::set(0);
                    Context::set(ServerRequestInterface::class, new Request('POST', 'http://localhost/platform/tenant', [
                        'Authorization' => 'Bearer ' . $this->platformToken,
                    ]));
                    $connection = (int)Db::selectOne('SELECT CONNECTION_ID() AS id')->id;
                    try {
                        if ($index === 0) {
                            Db::transaction(function () use ($operation, $locked, $ready): void {
                                Db::table('platform_tenant')->where('id', self::TENANT_ID)->lockForUpdate()->first();
                                if (!$locked->push(true, 5) || !$ready->pop(5)) {
                                    throw new \RuntimeException('并发屏障超时');
                                }
                                Coroutine::sleep(0.1);
                                $operation();
                            });
                        } else {
                            if (!$locked->pop(5)) {
                                throw new \RuntimeException('客户首锁超时');
                            }
                            $ready->push(true);
                            $operation();
                        }
                        $done->push(['index' => $index, 'connection' => $connection, 'error' => null]);
                    } catch (\Throwable $error) {
                        $done->push(['index' => $index, 'connection' => $connection, 'error' => $error->getMessage()]);
                    } finally {
                        TenantContext::clear();
                        Context::destroy(ServerRequestInterface::class);
                    }
                });
            }
            for ($i = 0; $i < 2; ++$i) {
                $row = $done->pop(15);
                if (!is_array($row)) {
                    throw new \RuntimeException('并发操作超时');
                }
                $results[$row['index']] = $row;
            }
        });
        TenantContext::set(self::TENANT_ID);
        self::assertCount(2, array_unique(array_column($results, 'connection')), '必须使用独立数据库连接');
        return $results;
    }

    private function cleanup(): void
    {
        Db::table('system_user')->where('tenant_id', self::TENANT_ID)->delete();
        Db::table('platform_tenant')->where('id', self::TENANT_ID)->delete();
    }
}
