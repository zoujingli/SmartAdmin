<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace Tests\Unit\Platform;

use Hyperf\Context\ApplicationContext;
use Library\Support\TenantContext;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Platform\Service\LocalScheduledTasks;
use Platform\Service\WorkspaceService;
use Platform\Support\Scheduler\LocalTaskKey;
use Platform\Support\Scheduler\ScheduledTaskRegistry;
use Platform\Support\Scheduler\SchedulerTable;

/** @internal */
#[CoversNothing]
final class SchedulerTableTest extends TestCase
{
    public function testPlatformScopeCannotCancelTenantTask(): void
    {
        $table = new SchedulerTable();
        $table->initialize(64);
        $table->startWriter();
        // 取消只访问共享表，隔离这一入口不需要启动客户数据库。
        $tasks = new LocalScheduledTasks(
            new ScheduledTaskRegistry(ApplicationContext::getContainer()),
            $table,
            (new \ReflectionClass(WorkspaceService::class))->newInstanceWithoutConstructor()
        );
        $key = new LocalTaskKey('demo', 7, 'daily-probe');
        $table->command($key->id(), ['tenant' => 7, 'schedule_type' => 'daily', 'schedule_config' => []]);
        TenantContext::set(0);
        try {
            $tasks->cancel($key);
            self::fail('平台上下文不得撤销客户动态任务');
        } catch (\InvalidArgumentException) {
            self::assertCount(1, $table->localView(7));
        } finally {
            TenantContext::clear();
        }
        // 插件启动监听器无请求上下文，可按显式业务归属重建或撤销。
        $tasks->cancel($key);
        self::assertSame([], $table->localView(7));
    }

    public function testDuplicateUpdateCancelAndLateCompletion(): void
    {
        $table = new SchedulerTable();
        $table->initialize(64);
        $table->startWriter();
        $key = new LocalTaskKey('project', 7, 'check');
        $definition = ['plugin' => 'project', 'tenant' => 7, 'key' => 'check', 'schedule_type' => 'every_seconds', 'schedule_config' => ['interval' => 1], 'params' => ['private' => 1]];
        $table->persistent(8, 10, 'generation', '2030-01-01 00:00:00');
        self::assertSame(1, $table->persistentCount(8));
        self::assertSame(0, $table->persistentCount(7));
        $table->command($key->id(), $definition);
        $original = $table->rows()->get($key->id());
        self::assertFalse($table->updateRun($key->id(), $original['version'], 123, 'running', $original['due'] - 1));
        self::assertTrue($table->updateRun($key->id(), $original['version'], 123, 'running', $original['due']));
        self::assertFalse($table->updateRun($key->id(), $original['version'], 456, 'running', $original['due']));
        $table->command($key->id(), $definition);
        self::assertSame(123, $table->rows()->get($key->id(), 'due'));
        self::assertSame([], $table->localView(8));
        self::assertArrayNotHasKey('params', $table->localView(7)[0]);
        $definition['schedule_config']['interval'] = 2;
        $table->command($key->id(), $definition);
        self::assertFalse($table->updateRun($key->id(), $original['version'], 456, 'success'));
        $table->command($key->id(), null);
        $table->command($key->id(), null);
        self::assertSame([], $table->localView(7));
        self::assertFalse($table->updateRun($key->id(), $original['version'], 456, 'success'));
    }

    public function testRegistrationIgnoresObjectKeyOrderButRespectsListOrderAndTypes(): void
    {
        $table = new SchedulerTable();
        $table->initialize(64);
        $table->startWriter();
        $definition = ['tenant' => 0, 'key' => 'probe', 'schedule_type' => 'daily', 'schedule_config' => [],
            'params' => ['options' => ['a' => 1, 'b' => [1, 2]]]];
        $table->command('l-probe', $definition);
        $version = $table->rows()->get('l-probe', 'version');
        $table->updateRun('l-probe', $version, 123, 'success');
        $definition['params']['options'] = ['b' => [1, 2], 'a' => 1];
        $table->command('l-probe', $definition);
        self::assertSame($version, $table->rows()->get('l-probe', 'version'));
        self::assertSame(123, $table->rows()->get('l-probe', 'due'));
        self::assertSame('success', $table->rows()->get('l-probe', 'status'));
        $definition['params']['options']['b'] = [2, 1];
        $table->command('l-probe', $definition);
        $updated = $table->rows()->get('l-probe', 'version');
        self::assertNotSame($version, $updated);
        $definition['params']['options']['a'] = '1';
        $table->command('l-probe', $definition);
        self::assertNotSame($updated, $table->rows()->get('l-probe', 'version'));
    }

    public function testOversizeAndFullTablePreserveExistingPlan(): void
    {
        $table = new SchedulerTable();
        $table->initialize(64);
        $table->startWriter();
        $definition = ['tenant' => 0, 'key' => 'first', 'schedule_type' => 'daily', 'schedule_config' => []];
        $table->command('l-first', $definition);
        try {
            $table->command('l-first', $definition + ['params' => [str_repeat('x', 9000)]]);
            self::fail('超过配置上限应拒绝更新');
        } catch (\LengthException) {
            self::assertSame('first', $table->localView(0)[0]['key']);
        }
        try {
            for ($id = 1; $id <= 4096; ++$id) {
                $table->persistent(0, $id, '', '2030-01-01 00:00:00');
            }
            self::fail('超过共享表容量应返回错误');
        } catch (\OverflowException) {
            self::assertSame('first', $table->localView(0)[0]['key']);
        }
    }

    public function testRemovingIneligibleTenantsKeepsPluginAndOtherTenantRows(): void
    {
        $table = new SchedulerTable();
        $table->initialize(64);
        $table->startWriter();
        for ($id = 1; $id <= 12; ++$id) {
            $table->persistent(7, $id, '', '2030-01-01 00:00:00');
        }
        $table->persistent(8, 1, '', '2030-01-01 00:00:00');
        $table->command('l-test', ['tenant' => 7, 'key' => 'test', 'schedule_type' => 'daily', 'schedule_config' => []]);
        $table->retainPersistentTenants([0, 8]);
        self::assertSame(0, $table->persistentCount(7));
        self::assertSame(1, $table->persistentCount(8));
        self::assertCount(1, $table->localView(7));
    }
}
