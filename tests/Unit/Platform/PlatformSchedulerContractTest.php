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

use Library\Exception\ErrorResponseException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Platform\Support\Scheduler\ScheduleCalculator;

/**
 * @internal
 */
#[CoversClass(ScheduleCalculator::class)]
final class PlatformSchedulerContractTest extends TestCase
{
    public function testScheduleCalculatorSupportsFormCyclesAndSixFieldCron(): void
    {
        self::assertSame('2026-06-11 10:12:31', ScheduleCalculator::nextRunAt('every_seconds', ['interval' => 1], '2026-06-11 10:12:30'));
        self::assertSame('2026-06-11 10:12:40', ScheduleCalculator::nextRunAt('every_seconds', ['interval' => 10], '2026-06-11 10:12:30'));
        self::assertSame(['interval' => 1], ScheduleCalculator::normalize('every_seconds', ['interval' => 0]));
        self::assertSame(['interval' => 86400], ScheduleCalculator::normalize('every_seconds', ['interval' => 99999]));
        self::assertSame('每 10 秒执行一次', ScheduleCalculator::describe('every_seconds', ['interval' => 10]));
        self::assertContains(['label' => '每 N 秒', 'value' => 'every_seconds'], ScheduleCalculator::types());
        self::assertSame('2026-06-11 10:15:00', ScheduleCalculator::nextRunAt('every_minutes', ['interval' => 5], '2026-06-11 10:12:00'));
        self::assertSame('2026-06-11 12:00:00', ScheduleCalculator::nextRunAt('every_hours', ['interval' => 2], '2026-06-11 10:12:00'));
        self::assertSame(['interval' => 1], ScheduleCalculator::normalize('every_hours', ['interval' => 0]));
        self::assertSame(['interval' => 8760], ScheduleCalculator::normalize('every_hours', ['interval' => 99999]));
        self::assertSame('每 2 小时执行一次', ScheduleCalculator::describe('every_hours', ['interval' => 2]));
        self::assertContains(['label' => '每 N 小时', 'value' => 'every_hours'], ScheduleCalculator::types());
        self::assertSame('2026-06-11 11:20:00', ScheduleCalculator::nextRunAt('hourly', ['minute' => 20], '2026-06-11 10:20:00'));
        self::assertSame('2026-06-12 02:30:00', ScheduleCalculator::nextRunAt('daily', ['hour' => 2, 'minute' => 30], '2026-06-11 03:00:00'));
        self::assertSame('2026-06-15 02:30:00', ScheduleCalculator::nextRunAt('weekly', ['weekday' => 1, 'hour' => 2, 'minute' => 30], '2026-06-11 03:00:00'));
        self::assertSame('2026-07-31 02:30:00', ScheduleCalculator::nextRunAt('monthly', ['day' => 31, 'hour' => 2, 'minute' => 30], '2026-06-30 03:00:00'));
        self::assertContains(['label' => 'Crontab（秒级）', 'value' => 'cron'], ScheduleCalculator::types());
        self::assertSame(
            ['expression' => '0 45 3 * * *'],
            ScheduleCalculator::normalize('cron', ['expression' => '  0   45 3 * * *  ']),
        );
        self::assertSame(
            '2026-11-26 03:45:00',
            ScheduleCalculator::nextRunAt('cron', ['expression' => '0 45 3 * * *'], '2026-11-26 03:44:59'),
        );
        self::assertSame(
            '2026-11-26 03:45:10',
            ScheduleCalculator::nextRunAt('cron', ['expression' => '*/10 * * * * *'], '2026-11-26 03:45:07'),
        );
        self::assertSame(
            '2026-11-26 03:50:00',
            ScheduleCalculator::nextRunAt('cron', ['expression' => '0 */5 * * * *'], '2026-11-26 03:45:00'),
        );
        self::assertSame(
            '2026-11-26 03:45:15',
            ScheduleCalculator::nextRunAt('cron', ['expression' => '15,30 45 3 * * *'], '2026-11-26 03:45:10'),
        );
        self::assertSame(
            '2026-11-26 03:45:02',
            ScheduleCalculator::nextRunAt('cron', ['expression' => '0-10/2 45 3 * * *'], '2026-11-26 03:45:01'),
        );
        self::assertSame(
            '2026-11-29 09:00:00',
            ScheduleCalculator::nextRunAt('cron', ['expression' => '0 0 9 * * SUN'], '2026-11-26 09:00:00'),
        );
        self::assertSame(
            '2026-11-26 09:00:00',
            ScheduleCalculator::nextRunAt('cron', ['expression' => '0 0 9 1-31 * MON'], '2026-11-26 08:59:59'),
        );
        self::assertSame(
            '2026-11-30 09:00:00',
            ScheduleCalculator::nextRunAt('cron', ['expression' => '0 0 9 1 * MON'], '2026-11-26 09:00:00'),
        );
        self::assertSame(
            '2027-01-01 09:00:00',
            ScheduleCalculator::nextRunAt('cron', ['expression' => '0 0 9 1 JAN *'], '2026-11-26 09:00:00'),
        );
    }

    public function testScheduleCalculatorRejectsInvalidSixFieldCronExpressions(): void
    {
        foreach ([
            '45 3 * * *',
            '0 45 3 * * * 2026',
            '60 45 3 * * *',
            '0 60 3 * * *',
            '*/0 * * * * *',
            '0 0 0 31 2 *',
            '0 0 0 * * 8',
            '0 0 0 L * *',
            '0 0 ? * * *',
        ] as $expression) {
            try {
                $config = ScheduleCalculator::normalize('cron', ['expression' => $expression]);
                ScheduleCalculator::nextRunAt('cron', $config, '2026-11-26 03:44:59');
            } catch (ErrorResponseException $exception) {
                self::assertNotSame('', $exception->getMessage());
                continue;
            }

            self::fail(sprintf('Expected invalid Crontab expression [%s] to be rejected.', $expression));
        }
    }

    public function testPlatformSchedulerBackendContractsStayClosed(): void
    {
        $root = dirname(__DIR__, 3);
        $provider = (string)file_get_contents($root . '/plugin/Platform/src/Provider.php');
        $process = (string)file_get_contents($root . '/plugin/Platform/src/Process/PlatformSchedulerProcess.php');
        $listener = (string)file_get_contents($root . '/plugin/Platform/src/Listener/PlatformProcessRegisterListener.php');
        $taskController = (string)file_get_contents($root . '/plugin/Platform/src/Controller/ScheduledTaskController.php');
        $logController = (string)file_get_contents($root . '/plugin/Platform/src/Controller/ScheduledTaskLogController.php');
        $registry = (string)file_get_contents($root . '/plugin/Platform/src/Support/Scheduler/ScheduledTaskRegistry.php');
        $executor = (string)file_get_contents($root . '/plugin/Platform/src/Service/ScheduledTaskExecutor.php');
        $composer = (string)file_get_contents($root . '/composer.json');
        $lock = (string)file_get_contents($root . '/composer.lock');

        self::assertStringContainsString('PlatformProcessRegisterListener::class', $provider);
        self::assertStringContainsString('ScheduledTaskExecutorInterface::class => ScheduledTaskExecutor::class', $provider);
        self::assertStringContainsString("#[PlatformProcess(name: 'platform.scheduler', default: true)]", $process);
        self::assertStringContainsString('return $server instanceof Server || $server instanceof CoServer || $server instanceof CoHttpServer;', $process);
        self::assertStringNotContainsString('SYSTEM_SCHEDULER_ENABLED', $process . $listener . $provider);
        self::assertStringContainsString('BeforeMainServerStart::class', $listener);
        self::assertStringContainsString('$process->bind($event->server)', $listener);
        self::assertStringContainsString("Controller(prefix: 'platform/scheduler/task')", $taskController);
        self::assertStringContainsString("Controller(prefix: 'platform/scheduler/log')", $logController);
        foreach ([
            'platform.scheduler.task.index',
            'platform.scheduler.task.create',
            'platform.scheduler.task.update',
            'platform.scheduler.task.delete',
            'platform.scheduler.task.status',
            'platform.scheduler.task.run',
            'platform.scheduler.log.index',
        ] as $code) {
            self::assertStringContainsString($code, $taskController . $logController);
        }
        self::assertStringContainsString('AnnotationCollector::getClassesByAnnotation(ScheduledTask::class)', $registry);
        self::assertStringContainsString('ScheduledTaskHandlerInterface::class', $registry);
        self::assertStringContainsString("GetMapping(path: 'owner-types')", $taskController);
        self::assertStringContainsString("GetMapping(path: 'owner-options')", $taskController);
        self::assertStringContainsString('BackgroundIdentity::run($identity, $definition->userModel, $definition->permission', $executor);
        self::assertStringContainsString('ScheduledTaskExecutorInterface', $executor);
        self::assertStringContainsString('private const TICK_INTERVAL_SECONDS = 1;', $process);
        self::assertStringContainsString('self::TICK_INTERVAL_SECONDS - (hrtime(true) - $started)', $process);
        self::assertStringContainsString('inQueue($tenant, $plan[\'generation\']', $process);
        self::assertStringNotContainsString('hyperf/async-queue', $composer . $lock);
        self::assertStringNotContainsString('hyperf/crontab', $composer . $lock);
    }

    public function testPlatformSchedulerSchemaMenuAndFrontendAreDiscoverable(): void
    {
        $root = dirname(__DIR__, 3);
        $migration = (string)file_get_contents($root . '/plugin/Platform/stc/migrations/2026_10_29_000001_platform_baseline.php');
        $lockTokenMigration = (string)file_get_contents($root . '/plugin/Platform/stc/migrations/2026_10_29_000001_platform_baseline.php');
        self::assertFileExists($root . '/plugin/Platform/plugin.json');
        $manifest = json_decode((string)file_get_contents($root . '/plugin/Platform/plugin.json'), true, flags: JSON_THROW_ON_ERROR);
        $api = (string)file_get_contents($root . '/plugin/Platform/stc/view/api/scheduler.ts');
        $view = (string)file_get_contents($root . '/plugin/Platform/stc/view/scheduler/task/index.vue');
        $platformComposer = json_decode((string)file_get_contents($root . '/plugin/Platform/composer.json'), true, flags: JSON_THROW_ON_ERROR);
        $platformSetup = (string)file_get_contents($root . '/plugin/Platform/stc/view/setup.ts');
        $vite = (string)file_get_contents($root . '/web/apps/web-antd/vite.config.mts');
        $bootstrap = (string)file_get_contents($root . '/web/apps/web-antd/src/bootstrap.ts');

        self::assertStringContainsString('platform_scheduled_task', $migration);
        self::assertStringContainsString('platform_scheduled_task_log', $migration);
        self::assertStringContainsString('owner_plugin', $migration);
        self::assertStringContainsString('owner_type', $migration);
        self::assertStringContainsString('owner_id', $migration);
        self::assertStringContainsString('lock_token', $migration);
        self::assertStringContainsString('idx_sched_task_lock_token', $migration);
        self::assertStringContainsString('lock_token', $lockTokenMigration);
        self::assertStringContainsString('idx_sched_task_lock_token', $lockTokenMigration);
        self::assertStringContainsString('uni_sched_task_owner_code', $migration);
        self::assertStringContainsString('idx_sched_task_lock', $migration);
        $taskMenu = null;
        foreach ($manifest['apps'] ?? [] as $app) {
            foreach ($app['menus'] ?? [] as $menu) {
                if (($menu['code'] ?? '') === 'platform.scheduler.task.index') {
                    $taskMenu = $menu;
                    break 2;
                }
            }
        }
        self::assertIsArray($taskMenu);
        self::assertSame('scheduler/task/index.vue', $taskMenu['view'] ?? null);
        self::assertContains('platform.scheduler.task.run', array_column($taskMenu['permissions'] ?? [], 'code'));
        self::assertContains('platform.scheduler.log.index', array_column($taskMenu['permissions'] ?? [], 'code'));
        self::assertStringContainsString('platform/scheduler/task/index', $api);
        self::assertStringContainsString('platform/scheduler/log/index', $api);
        self::assertStringContainsString('platform/scheduler/task/owner-types', $api);
        self::assertStringContainsString('platform/scheduler/task/owner-options', $api);
        self::assertStringContainsString('owner_plugin: string', $api);
        self::assertStringContainsString('owner_name: string', $api);
        self::assertStringContainsString('export interface OwnerTypeOption', $api);
        self::assertStringContainsString('export interface OwnerOption', $api);
        self::assertStringContainsString('lock_token?: string', $api);
        self::assertArrayNotHasKey('dragonmantank/cron-expression', $platformComposer['require'] ?? []);
        self::assertStringContainsString("const pluginSetupsModuleId = 'virtual:smart-plugin-setups'", $vite);
        self::assertStringContainsString('function getPluginSetupFiles(): string[]', $vite);
        self::assertStringContainsString("for (const setupFile of ['setup.ts', 'setup.mts'])", $vite);
        self::assertStringContainsString('export async function setupPlugins(appContext = {})', $vite);
        self::assertStringContainsString("import { setupPlugins } from 'virtual:smart-plugin-setups'", $bootstrap);
        self::assertStringContainsString('await setupPlugins({ app, namespace, router });', $bootstrap);
        self::assertStringContainsString('configureTaskProgressProvider', $platformSetup);
        self::assertStringContainsString('/platform/task/status', $platformSetup);
        self::assertStringContainsString('CrudTableActions', $view);
        self::assertStringContainsString('confirmTitle', $view);
        self::assertStringContainsString('<Page title="平台任务管理">', $view);
        self::assertStringContainsString('CrudTableHeader title="平台任务管理"', $view);
        self::assertStringContainsString('SearchField label="搜索内容"', $view);
        self::assertStringContainsString('SearchField label="启用状态"', $view);
        self::assertStringContainsString('SearchField label="最近结果"', $view);
        self::assertStringContainsString('秒 分 时 日 月 周', $view);
        self::assertStringContainsString("import { describeCronExpression } from '#/utils/cron-expression'", $view);
        self::assertStringContainsString('function cronText(expression: string)', $view);
        self::assertStringContainsString("record.schedule_type === 'cron'", $view);
        self::assertStringContainsString('formState.schedule_type === \'every_seconds\'', $view);
        self::assertStringContainsString('FormItem label="间隔秒"', $view);
        self::assertStringContainsString(':max="86400"', $view);
        self::assertStringContainsString("if (type === 'every_seconds') return { interval: 10 }", $view);
        self::assertStringContainsString("record.schedule_type === 'every_seconds'", $view);
        self::assertStringContainsString('formState.schedule_type === \'every_minutes\'', $view);
        self::assertStringContainsString('formState.schedule_type === \'every_hours\'', $view);
        self::assertStringContainsString('FormItem label="间隔小时"', $view);
        self::assertStringContainsString(':max="8760"', $view);
        self::assertStringContainsString("if (type === 'every_hours') return { interval: 1 }", $view);
        self::assertStringContainsString("record.schedule_type === 'every_hours'", $view);
        self::assertStringContainsString('isPlatformOwned(record)', $view);
        self::assertStringContainsString('ownerText(record', $view);
        self::assertStringContainsString('selectedOwnerPlugin', $view);
        self::assertStringContainsString('loadOwnerOptions', $view);
        self::assertStringContainsString('getOwnerTypes', $view);
        self::assertStringContainsString('getOwnerOptions', $view);
        self::assertStringContainsString('option-label-prop="label"', $view);
        self::assertStringContainsString(':label="taskOptionLabel(item)"', $view);
        self::assertStringContainsString(':label="ownerOptionLabel(item)"', $view);
        self::assertStringContainsString('function taskOptionLabel(item: SchedulerApi.TaskDefinition)', $view);
        self::assertStringContainsString('function ownerOptionLabel(item: SchedulerApi.OwnerOption)', $view);
        self::assertStringContainsString('canManageTask(record)', $view);
        self::assertStringContainsString('manageableOwnerKeys', $view);
        self::assertStringContainsString('durationText(record.duration_ms)', $view);
        self::assertStringContainsString('CollapsePanel key="advanced" header="高级设置"', $view);
        self::assertStringContainsString('维护平台级定时任务；客户业务计划由对应业务端独立维护。', $view);
        self::assertStringNotContainsString('业务插件任务只能查看，规则请到对应业务页面编辑', $view);
        self::assertStringNotContainsString("filter((item) => item.owner_plugin === 'platform')", $view);
        self::assertStringContainsString('disabled: !enabled || running', $view);
        self::assertStringContainsString('disabled: running', $view);
        self::assertStringContainsString("{ title: '任务名称', dataIndex: 'name', key: 'name'", $view);
        self::assertStringContainsString("{ title: '所属模块', key: 'owner'", $view);
        self::assertStringContainsString("{ title: '下次执行', dataIndex: 'next_run_at'", $view);
        self::assertStringContainsString("{ title: '最近执行', dataIndex: 'last_run_at'", $view);

        $monitorMenu = null;
        foreach ($manifest['apps'] ?? [] as $app) {
            foreach ($app['menus'] ?? [] as $menu) {
                if (($menu['code'] ?? '') === 'platform.monitor.index') {
                    $monitorMenu = $menu;
                    break 2;
                }
            }
        }
        self::assertIsArray($monitorMenu);
        self::assertSame('platform.monitor.index', $monitorMenu['code'] ?? null);
        self::assertSame('monitor/index.vue', $monitorMenu['view'] ?? null);
        self::assertSame([], $monitorMenu['permissions'] ?? []);
        $monitorController = (string)file_get_contents($root . '/plugin/Platform/src/Controller/RuntimeMonitorController.php');
        self::assertStringContainsString("Controller(prefix: 'platform/monitor')", $monitorController);
        self::assertStringContainsString("GetMapping(path: 'index')", $monitorController);
        self::assertStringContainsString("GetMapping(path: 'about')", $monitorController);
        self::assertStringContainsString("{ title: '任务名称', dataIndex: 'task_name'", $view);
        self::assertStringContainsString("{ title: '触发方式', dataIndex: 'trigger_type'", $view);
        self::assertStringContainsString("{ title: '执行结果', dataIndex: 'status'", $view);
        self::assertStringContainsString("{ title: '耗时', dataIndex: 'duration_ms'", $view);
        self::assertStringNotContainsString('CrudStatCards', $view);
        self::assertStringNotContainsString('刷新运行态', $view);
        self::assertStringNotContainsString('默认启动', $view);
        self::assertStringNotContainsString('默认进程', $view);
        self::assertStringNotContainsString('服务器时间', $view);
    }

    public function testSchedulerSharedKernelSupportsPluginOwnedTasks(): void
    {
        $root = dirname(__DIR__, 3);
        $annotation = (string)file_get_contents($root . '/plugin/Platform/src/Annotation/ScheduledTask.php');
        $definition = (string)file_get_contents($root . '/plugin/Platform/src/Support/Scheduler/ScheduledTaskDefinition.php');
        $context = (string)file_get_contents($root . '/plugin/Platform/src/Support/Scheduler/ScheduledTaskContext.php');
        $mapper = (string)file_get_contents($root . '/plugin/Platform/src/Mapper/ScheduledTaskMapper.php');
        $pluginService = (string)file_get_contents($root . '/plugin/Platform/src/Service/PluginScheduledTaskService.php');
        $platformService = (string)file_get_contents($root . '/plugin/Platform/src/Service/ScheduledTaskService.php');
        $executor = (string)file_get_contents($root . '/plugin/Platform/src/Service/ScheduledTaskExecutor.php');
        $ownerAnnotation = (string)file_get_contents($root . '/plugin/Platform/src/Annotation/ScheduledTaskOwner.php');
        $ownerRegistry = (string)file_get_contents($root . '/plugin/Platform/src/Support/Scheduler/ScheduledTaskOwnerRegistry.php');
        $platformOwnerResolver = (string)file_get_contents($root . '/plugin/Platform/src/Support/Scheduler/PlatformScheduledTaskOwnerResolver.php');

        self::assertStringContainsString('public string $ownerPlugin = \'platform\'', $annotation);
        self::assertStringContainsString('ownerPlugin: $annotation->ownerPlugin', $definition);
        self::assertStringContainsString('public string $ownerPlugin', $context);
        self::assertStringContainsString('public string $ownerType', $context);
        self::assertStringContainsString('public int $ownerId', $context);
        self::assertStringContainsString('final class ScheduledTaskOwner', $ownerAnnotation);
        self::assertStringContainsString('ScheduledTaskOwnerResolverInterface', $ownerRegistry);
        self::assertStringContainsString('AnnotationCollector::getClassesByAnnotation(ScheduledTaskOwner::class)', $ownerRegistry);
        self::assertStringContainsString('#[ScheduledTaskOwner(', $platformOwnerResolver);
        self::assertStringContainsString("ownerPlugin: 'platform'", $platformOwnerResolver);
        self::assertStringContainsString('final class PluginScheduledTaskService', $pluginService);
        self::assertStringContainsString('$definition->ownerPlugin !== $ownerPlugin', $pluginService);
        self::assertStringContainsString('?int $tenantId = null', $mapper);
        self::assertStringContainsString("withoutGlobalScope(DataField::TENANT)->where('tenant_id', \$tenantId)", $mapper);
        self::assertStringContainsString('updateOwned(PlatformScheduledTask $task', $mapper);
        self::assertStringContainsString('deleteOwned(PlatformScheduledTask $task', $mapper);
        self::assertStringContainsString('TenantContext::requireTenantId()', $pluginService);
        self::assertStringContainsString('$this->tasks->updateOwned($exists, $payload)', $pluginService);
        self::assertStringContainsString('return $this->ownedTask(', $pluginService);
        self::assertStringContainsString('$this->tasks->deleteOwned($task)', $pluginService);
        self::assertStringContainsString('findByOwner', $pluginService);
        self::assertStringContainsString('$exists->restore()', $pluginService);
        self::assertStringContainsString('ScheduledTaskOwnerRegistry $owners', $platformService);
        self::assertStringContainsString('$this->owners->resolve($ownerPlugin, $ownerType, $ownerId, $data)', $platformService);
        self::assertStringContainsString('schedule_type.in:every_seconds,every_minutes,every_hours,hourly,daily,weekly,monthly,cron', $platformService);
        self::assertStringContainsString('ensureOwnerManageable', $platformService);
        self::assertStringContainsString('任务归属解析器不存在，只能查看该业务任务', $platformService);
        self::assertStringContainsString('任务类型和归属不能直接修改，请删除后重新创建', $platformService);
        self::assertStringContainsString('$this->mapper->deleteOwned($task)', $platformService);
        self::assertStringNotContainsString('业务插件任务请在对应子系统中管理', $platformService);
        self::assertStringContainsString('$trashed->restore()', $platformService);
        self::assertStringContainsString('ownerPlugin: (string)($task->owner_plugin ?: \'platform\')', $executor);
        self::assertStringContainsString("'owner_plugin' => (string)(\$task->owner_plugin ?: 'platform')", (string)file_get_contents($root . '/plugin/Platform/src/Mapper/ScheduledTaskLogMapper.php'));
    }

    public function testSchedulerLockingFailureAndSanitizingContracts(): void
    {
        $root = dirname(__DIR__, 3);
        $process = (string)file_get_contents($root . '/plugin/Platform/src/Process/PlatformSchedulerProcess.php');
        $mapper = (string)file_get_contents($root . '/plugin/Platform/src/Mapper/ScheduledTaskMapper.php');
        $executor = (string)file_get_contents($root . '/plugin/Platform/src/Service/ScheduledTaskExecutor.php');
        $platformService = (string)file_get_contents($root . '/plugin/Platform/src/Service/ScheduledTaskService.php');
        $pluginService = (string)file_get_contents($root . '/plugin/Platform/src/Service/PluginScheduledTaskService.php');

        self::assertStringContainsString("->where('tenant_id', '>', 0)", $mapper);
        self::assertStringContainsString('markInvalidDueTasks', $mapper . $process);
        self::assertStringContainsString('任务租户上下文无效，已跳过执行', $mapper);
        self::assertStringContainsString('makeLockToken', $mapper);
        self::assertStringContainsString("'lock_token' => \$token", $mapper);
        self::assertStringContainsString("->where('lock_token', (string)\$task->lock_token)", $mapper);
        self::assertStringContainsString('public function heartbeat(PlatformScheduledTask $task', $mapper);
        self::assertStringContainsString('try {', $process);
        self::assertStringContainsString('Platform scheduler task [%s] failed', $process);

        self::assertStringContainsString('startHeartbeat', $executor);
        self::assertStringContainsString('finally {', $executor);
        self::assertStringContainsString('Coroutine::exists($heartbeat)', $executor);
        self::assertStringContainsString('Coroutine::cancel($heartbeat)', $executor);
        self::assertStringContainsString('日志创建失败', $executor);
        self::assertStringContainsString('日志更新失败', $executor);
        self::assertStringContainsString('sanitizeResult', $executor);
        self::assertStringContainsString('isSensitiveKey', $executor);
        self::assertStringContainsString('password|passwd|pwd|token|secret|key|cookie|authorization', $executor);
        self::assertStringContainsString('RESULT_MAX_BYTES', $executor);

        foreach ([$platformService, $pluginService] as $source) {
            self::assertStringContainsString('任务已禁用，不能立即执行', $source);
            self::assertStringContainsString('ensureNotRunning', $source);
        }
    }

    public function testBuiltinScheduledTasksAreWhitelistHandlers(): void
    {
        $root = dirname(__DIR__, 3);
        $logs = (string)file_get_contents($root . '/plugin/Platform/src/Support/Scheduler/Task/PlatformLogsClearTask.php');
        $cache = (string)file_get_contents($root . '/plugin/Platform/src/Support/Scheduler/Task/PlatformCacheClearTask.php');
        $database = (string)file_get_contents($root . '/plugin/Platform/src/Support/Scheduler/Task/PlatformDatabaseOptimizeTask.php');

        foreach ([
            'platform.logs.clear' => $logs,
            'platform.cache.clear' => $cache,
            'platform.database.optimize' => $database,
        ] as $code => $source) {
            self::assertStringContainsString('#[ScheduledTask(', $source);
            self::assertStringContainsString($code, $source);
            self::assertStringContainsString('ScheduledTaskHandlerInterface', $source);
        }
        self::assertStringContainsString("where('tenant_id', \$context->tenantId)", $logs);
        self::assertStringContainsString('AuthProcessor::clearCache()', $cache);
        self::assertStringContainsString('OPTIMIZE TABLE', $database);
        self::assertStringContainsString('VACUUM', $database);
        self::assertStringNotContainsString('shell_exec', $database . $logs . $cache);
        self::assertStringNotContainsString('exec(', $database . $logs . $cache);
    }
}
