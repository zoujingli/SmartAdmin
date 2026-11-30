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

use GuzzleHttp\Psr7\ServerRequest;
use Hyperf\Context\ApplicationContext;
use Hyperf\Context\Context;
use Hyperf\DbConnection\Db;
use Library\Exception\ErrorResponseException;
use Library\Service\LoginService;
use Library\Support\TenantContext;
use PHPUnit\Framework\TestCase;
use Platform\Annotation\ScheduledTask;
use Platform\Contract\ScheduledTaskHandlerInterface;
use Platform\Mapper\ScheduledTaskMapper;
use Platform\Model\PlatformScheduledTask;
use Platform\Model\PlatformUser;
use Platform\Service\PluginScheduledTaskService;
use Platform\Service\ScheduledTaskExecutor;
use Platform\Service\ScheduledTaskService;
use Platform\Support\Scheduler\ScheduledTaskContext;
use Platform\Support\Scheduler\ScheduledTaskDefinition;
use Platform\Support\Scheduler\ScheduledTaskRegistry;
use Psr\Http\Message\ServerRequestInterface;
use System\Model\SystemUser;

/**
 * 真实 MySQL 调度验收；处理器为无外部副作用的受控模拟，夹具按 ID 清理。
 * @internal
 * @coversNothing
 */
final class SchedulerIdentityIntegrationTest extends TestCase
{
    private array $taskIds = [];

    private int $tenantId = 0;

    private array $definitions = [];

    protected function setUp(): void
    {
        $this->tenantId = (int)Db::table('platform_tenant')->insertGetId(['code' => 'scheduler-' . bin2hex(random_bytes(6)), 'name' => '调度验收', 'status' => 1]);
        $registry = ApplicationContext::getContainer()->get(ScheduledTaskRegistry::class);
        $this->definitions = $registry->all();
        $property = new \ReflectionProperty($registry, 'definitions');
        $property->setValue($registry, [
            'platform.fixture' => ScheduledTaskDefinition::fromAnnotation(SchedulerIdentityFixture::class, new ScheduledTask(code: 'platform.fixture', name: '平台模拟任务')),
            'system.fixture' => ScheduledTaskDefinition::fromAnnotation(SchedulerIdentityFixture::class, new ScheduledTask(code: 'system.fixture', name: '业务模拟任务', ownerPlugin: 'system', userModel: SystemUser::class, permission: 'system.user.index')),
        ] + $this->definitions);
    }

    protected function tearDown(): void
    {
        Db::table('platform_scheduled_task_log')->whereIn('task_id', $this->taskIds)->delete();
        Db::table('platform_scheduled_task')->whereIn('id', $this->taskIds)->delete();
        Db::table('system_user')->where('tenant_id', $this->tenantId)->delete();
        Db::table('platform_tenant')->where('id', $this->tenantId)->delete();
        (new \ReflectionProperty(ScheduledTaskRegistry::class, 'definitions'))->setValue(ApplicationContext::getContainer()->get(ScheduledTaskRegistry::class), $this->definitions);
        foreach (Context::getContainer() as $key => $_) {
            Context::destroy((string)$key);
        }
        TenantContext::clear();
    }

    public function testPlatformPlanCanBeSavedClaimedAndRunWithoutBusinessTenant(): void
    {
        $operator = PlatformUser::query()->findOrFail(1);
        $this->login($operator);
        $task = make(ScheduledTaskService::class)->create([
            'code' => 'platform.fixture', 'owner_type' => 'platform', 'owner_id' => 0,
            'name' => '平台身份验收', 'schedule_type' => 'daily', 'schedule_config' => ['hour' => 8, 'minute' => 0],
        ]);
        self::assertInstanceOf(PlatformScheduledTask::class, $task);
        $this->taskIds[] = (int)$task->id;
        self::assertSame(0, (int)$task->tenant_id);
        self::assertSame('platform', $task->identity_type);
        self::assertTrue(make(ScheduledTaskService::class)->update($task->id, ['name' => '修改后的验收计划']));
        self::assertSame('修改后的验收计划', Db::table('platform_scheduled_task')->where('id', $task->id)->value('name'));
        Db::table('platform_scheduled_task')->where('id', $task->id)->update(['next_run_at' => '2020-01-01 00:00:00']);
        self::assertContains((int)$task->id, array_map(static fn ($item) => (int)$item->id, make(ScheduledTaskMapper::class)->dueTasks()));
        $result = null;
        \Swoole\Coroutine\run(function () use ($task, &$result): void {
            $this->login(PlatformUser::query()->findOrFail(1));
            $result = make(ScheduledTaskService::class)->run((int)$task->id);
        });
        self::assertSame('success', $result['status']);
        self::assertSame('platform', $result['result']['domain']);
        self::assertSame(0, $result['result']['tenant']);
        self::assertTrue($result['result']['separate_execution_id']);
        $log = Db::table('platform_scheduled_task_log')->where('task_id', $task->id)->first();
        self::assertSame('platform', $log->identity_type);
        self::assertSame(1, (int)$log->user_id);
        self::assertNull($log->scheduled_at);
    }

    public function testLateAutomaticClaimAndExpiredLeaseDoNotReplayWindow(): void
    {
        $due = '2020-01-01 00:00:00';
        $id = (int)Db::table('platform_scheduled_task')->insertGetId([
            'identity_type' => 'system', 'tenant_id' => $this->tenantId, 'code' => 'system.fixture', 'status' => 1,
            'schedule_type' => 'every_seconds', 'schedule_config' => '{"interval":10}', 'next_run_at' => $due,
        ]);
        $this->taskIds[] = $id;
        $mapper = make(ScheduledTaskMapper::class);
        $until = date('Y-m-d H:i:s', time() + 60);
        $claimed = $mapper->claim($id, $until, $due);
        self::assertNotNull($claimed?->claimedLog);
        self::assertNull($mapper->claim($id, $until, $due));
        // 模拟领取进程在外部操作后退出；另一个节点必须保留第一次执行的标识。
        Db::table('platform_scheduled_task')->where('id', $id)->update(['locked_until' => $due]);
        self::assertNull($mapper->claim($id, $until, $due));
        self::assertNull($mapper->claim($id, $until, $due));
        $logs = Db::table('platform_scheduled_task_log')->where('task_id', $id)->get();
        self::assertCount(1, $logs);
        self::assertSame('unknown', $logs[0]->status);
        self::assertSame($claimed->claimedLog->execution_key, $logs[0]->execution_key);
    }

    public function testCompletionPreservesWindowResetWhileRunning(): void
    {
        $due = '2020-01-01 00:00:00';
        $next = '2030-01-01 03:45:00';
        $id = (int)Db::table('platform_scheduled_task')->insertGetId([
            'identity_type' => 'system', 'tenant_id' => $this->tenantId, 'code' => 'system.fixture',
            'status' => 1, 'schedule_type' => 'daily', 'next_run_at' => $due,
        ]);
        $this->taskIds[] = $id;
        $mapper = make(ScheduledTaskMapper::class);
        $plan = $mapper->claim($id, date('Y-m-d H:i:s', time() + 60));
        self::assertNotNull($plan);
        $row = Db::table('platform_scheduled_task')->where('id', $id);
        // 管理端在执行期间重新启用，新的窗口优先于执行器领取时的快照。
        (clone $row)->update(['next_run_at' => $next]);
        self::assertTrue($mapper->release($plan, ['next_run_at' => '2029-01-01 03:45:00']));
        self::assertSame($next, $row->value('next_run_at'));
    }

    public function testInvalidBusinessTenantNeverBecomesPlatformPlan(): void
    {
        $id = (int)Db::table('platform_scheduled_task')->insertGetId([
            'identity_type' => 'system', 'tenant_id' => 0, 'code' => 'platform.fixture', 'status' => 1,
            'next_run_at' => '2020-01-01 00:00:00',
        ]);
        $this->taskIds[] = $id;
        self::assertNull(make(ScheduledTaskMapper::class)->claim($id, date('Y-m-d H:i:s', time() + 60)));
        self::assertSame('failed', Db::table('platform_scheduled_task')->where('id', $id)->value('last_status'));
    }

    public function testSyncRecoversExpiredRunAfterPlanWasDisabled(): void
    {
        $due = '2020-01-01 00:00:00';
        $id = (int)Db::table('platform_scheduled_task')->insertGetId([
            'identity_type' => 'system', 'tenant_id' => $this->tenantId, 'code' => 'system.fixture', 'status' => 1,
            'schedule_type' => 'every_seconds', 'schedule_config' => '{"interval":10}', 'next_run_at' => $due,
        ]);
        $this->taskIds[] = $id;
        $service = make(ScheduledTaskService::class);
        $plan = $service->claim($id, date('Y-m-d H:i:s', time() + 60), $due);
        self::assertNotNull($plan?->claimedLog);
        $task = Db::table('platform_scheduled_task')->where('id', $id);
        (clone $task)->update(['status' => 0]);
        self::assertSame([], iterator_to_array($service->scheduleRows($this->tenantId, null)));
        self::assertSame(1, (int)(clone $task)->value('running'));
        // 模拟在途任务被停用后节点退出；没有其他启用计划的公共库客户也必须参与回收。
        (clone $task)->update(['locked_until' => $due]);
        self::assertContains($this->tenantId, $service->syncTenants());
        self::assertSame([], iterator_to_array($service->scheduleRows($this->tenantId, null)));
        self::assertSame(0, (int)(clone $task)->value('running'));
        self::assertSame(0, (int)$task->value('status'));
        self::assertSame('unknown', Db::table('platform_scheduled_task_log')->where('id', $plan->claimedLog->id)->value('status'));
    }

    public function testBusinessPlanRechecksAccountAndNeverFallsBackToPlatform(): void
    {
        TenantContext::set($this->tenantId);
        $user = SystemUser::query()->create(['tenant_id' => $this->tenantId, 'username' => 'scheduler', 'password' => bin2hex(random_bytes(16)), 'status' => 1, 'super' => 1, 'extra' => SystemUser::ensureSessionExtra([])]);
        $this->login($user);
        $task = make(PluginScheduledTaskService::class)->save([
            'owner_plugin' => 'system', 'owner_type' => 'app', 'owner_id' => 0, 'owner_name' => '业务验收',
            'code' => 'system.fixture', 'schedule_type' => 'daily', 'schedule_config' => ['hour' => 8, 'minute' => 0],
        ]);
        $this->taskIds[] = (int)$task->id;
        self::assertSame('system', $task->execution_identity['identity_type']);
        $first = $this->executeBackground($task);
        self::assertSame('success', $first['status']);
        self::assertSame(['domain' => 'system', 'tenant' => $this->tenantId], $first['result']);
        // 改密/撤销会话后，先前创建的计划不得凭保存的用户 ID 继续执行。
        $user->update(['extra' => SystemUser::invalidateSessionExtra($user->extra)]);
        $second = $this->executeBackground($task);
        self::assertSame('failed', $second['status']);
        self::assertStringContainsString('会话已失效', $second['message']);
        self::assertSame(2, Db::table('platform_scheduled_task_log')->where('task_id', $task->id)->where('identity_type', 'system')->where('tenant_id', $this->tenantId)->where('user_id', $user->id)->count());
    }

    public function testSyncRecoversSoftDeletedRunAndDropsInactiveTenantFromIndex(): void
    {
        $due = '2020-01-01 00:00:00';
        $id = (int)Db::table('platform_scheduled_task')->insertGetId([
            'identity_type' => 'system', 'tenant_id' => $this->tenantId, 'code' => 'system.fixture', 'status' => 1,
            'schedule_type' => 'daily', 'next_run_at' => $due,
        ]);
        $this->taskIds[] = $id;
        $service = make(ScheduledTaskService::class);
        $plan = $service->claim($id, date('Y-m-d H:i:s', time() + 60), $due);
        self::assertNotNull($plan?->claimedLog);
        // 模拟老版本已软删除、执行进程退出的历史行，回收后仍需保留原计划和日志。
        Db::table('platform_scheduled_task')->where('id', $id)->update(['deleted_at' => $due, 'locked_until' => $due]);
        self::assertContains($this->tenantId, $service->syncTenants());
        self::assertSame([], iterator_to_array($service->scheduleRows($this->tenantId, null)));
        self::assertSame('unknown', Db::table('platform_scheduled_task_log')->where('id', $plan->claimedLog->id)->value('status'));
        self::assertSame($due, Db::table('platform_scheduled_task')->where('id', $id)->value('deleted_at'));

        Db::table('platform_scheduled_task')->where('id', $id)->update(['deleted_at' => null]);
        $tenant = Db::table('platform_tenant')->where('id', $this->tenantId);
        foreach ([['status' => 0], ['status' => 1, 'expired_at' => $due], ['expired_at' => null, 'deleted_at' => $due]] as $change) {
            (clone $tenant)->update($change);
            self::assertNotContains($this->tenantId, $service->syncTenants());
        }
        $tenant->update(['deleted_at' => null]);
        self::assertContains($this->tenantId, $service->syncTenants());
    }

    public function testPlatformAccountCannotConfigureBusinessPlan(): void
    {
        $this->login(PlatformUser::query()->findOrFail(1));
        TenantContext::set($this->tenantId);
        $this->expectException(ErrorResponseException::class);
        make(PluginScheduledTaskService::class)->save([
            'owner_plugin' => 'system', 'owner_type' => 'app', 'owner_id' => 0, 'owner_name' => '禁止平台旁路',
            'code' => 'system.fixture', 'schedule_type' => 'daily', 'schedule_config' => [],
        ]);
    }

    private function executeBackground(PlatformScheduledTask $task): array
    {
        $result = [];
        \Swoole\Coroutine\run(function () use ($task, &$result): void {
            $claimed = make(ScheduledTaskMapper::class)->claim((int)$task->id, date('Y-m-d H:i:s', time() + 60));
            self::assertInstanceOf(PlatformScheduledTask::class, $claimed);
            $result = make(ScheduledTaskExecutor::class)->execute($claimed);
        });
        return $result;
    }

    private function login(PlatformUser|SystemUser $user): void
    {
        foreach (Context::getContainer() as $key => $_) {
            if (is_string($key) && str_starts_with($key, 'login_service_')) {
                Context::destroy($key);
            }
        }
        $token = make(LoginService::class)->login($user)->toString();
        Context::set(ServerRequestInterface::class, new ServerRequest('GET', '/platform/scheduler/task', ['Authorization' => 'Bearer ' . $token]));
        TenantContext::set($user->tenantId());
    }
}

final class SchedulerIdentityFixture implements ScheduledTaskHandlerInterface
{
    public function handle(ScheduledTaskContext $context): array
    {
        $result = ['domain' => auth_claims()['identity_domain'] ?? '', 'tenant' => TenantContext::get()];
        if ($context->manual) {
            // 在持有租约期间核对日志与业务可见标识，避免测试在释放令牌后产生假阳性。
            $lease = Db::table('platform_scheduled_task')->where('id', $context->taskId)->value('lock_token');
            $result['separate_execution_id'] = $context->executionKey !== '' && is_string($lease) && $lease !== '' && $lease !== $context->executionKey;
        }
        return $result;
    }
}
