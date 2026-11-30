<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace Tests\Unit\Platform\Service;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Platform\Service\PlatformRuntimeHealthService;
use Psr\SimpleCache\CacheInterface;

/**
 * @internal
 */
#[CoversClass(PlatformRuntimeHealthService::class)]
final class PlatformRuntimeHealthServiceTest extends TestCase
{
    public function testHeartbeatIsProjectedAsOnlineProcess(): void
    {
        $cache = new RuntimeHealthArrayCache();
        $service = new PlatformRuntimeHealthService($cache);

        self::assertTrue($service->heartbeat('platform.scheduler', 'node-a', 123));
        $snapshot = $service->snapshot('node-a');

        self::assertTrue($snapshot['available']);
        self::assertSame('online', $snapshot['items'][0]['status']);
        self::assertSame(1, $snapshot['items'][0]['online_instances']);
        self::assertSame(123, $snapshot['items'][0]['pid']);
    }

    public function testCacheFailureFailsClosedWithoutHidingMetricConsumer(): void
    {
        $cache = new RuntimeHealthArrayCache();
        $cache->failed = true;
        $service = new PlatformRuntimeHealthService($cache);

        self::assertFalse($service->heartbeat('agent.runtime'));
        $snapshot = $service->snapshot();

        self::assertFalse($snapshot['available']);
        self::assertContains('unknown', array_column($snapshot['items'], 'status'));
    }

    public function testFailedHeartbeatKeepsTheLatestSuccessfulTimestamp(): void
    {
        $cache = new RuntimeHealthArrayCache();
        $service = new PlatformRuntimeHealthService($cache);

        self::assertTrue($service->heartbeat('platform.scheduler', 'node-a', 123));
        self::assertTrue($service->heartbeat('platform.scheduler', 'node-a', 123, 'database unavailable'));

        $snapshot = $service->snapshot('node-a');
        self::assertSame('degraded', $snapshot['items'][0]['status']);
        self::assertNotNull($snapshot['items'][0]['last_success_at']);
        self::assertSame('运行心跳异常', $snapshot['items'][0]['last_error']);
    }
}

final class RuntimeHealthArrayCache implements CacheInterface
{
    public bool $failed = false;

    /** @var array<string,mixed> */
    private array $values = [];

    public function get(string $key, mixed $default = null): mixed
    {
        if ($this->failed) {
            throw new \RuntimeException('cache unavailable');
        }
        return $this->values[$key] ?? $default;
    }

    public function set(string $key, mixed $value, \DateInterval|int|null $ttl = null): bool
    {
        if ($this->failed) {
            throw new \RuntimeException('cache unavailable');
        }
        $this->values[$key] = $value;
        return true;
    }

    public function delete(string $key): bool
    {
        unset($this->values[$key]);
        return true;
    }

    public function clear(): bool
    {
        $this->values = [];
        return true;
    }

    public function getMultiple(iterable $keys, mixed $default = null): iterable
    {
        $result = [];
        foreach ($keys as $key) {
            $result[$key] = $this->get((string)$key, $default);
        }
        return $result;
    }

    public function setMultiple(iterable $values, \DateInterval|int|null $ttl = null): bool
    {
        foreach ($values as $key => $value) {
            $this->set((string)$key, $value, $ttl);
        }
        return true;
    }

    public function deleteMultiple(iterable $keys): bool
    {
        foreach ($keys as $key) {
            $this->delete((string)$key);
        }
        return true;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->values);
    }
}
