<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace Platform\Process;

use Hyperf\Contract\ProcessInterface;
use Library\Support\WorkspaceConnectionResolver as Route;
use Platform\Annotation\PlatformProcess;
use Platform\Contract\ScheduledTaskExecutorInterface;
use Platform\Service\PlatformRuntimeHealthService;
use Platform\Service\ScheduledTaskExecutor;
use Platform\Service\ScheduledTaskService;
use Platform\Service\WorkspaceService;
use Platform\Service\WorkspaceTaskService;
use Platform\Support\Scheduler\LocalSchedulerStarted;
use Platform\Support\Scheduler\ScheduleCalculator;
use Platform\Support\Scheduler\SchedulerExecutionLock;
use Platform\Support\Scheduler\SchedulerTable;
use Psr\EventDispatcher\ListenerProviderInterface;
use Psr\Log\LoggerInterface;
use Swoole\Coroutine;
use Swoole\Coroutine\Http\Server as CoHttpServer;
use Swoole\Coroutine\Server as CoServer;
use Swoole\Process;
use Swoole\Server;
use Swoole\Timer;

use function Hyperf\Config\config;
use function Hyperf\Coroutine\wait;

/**
 * 平台调度进程。
 *
 * 按计划拉起到期任务。不在请求里同步执行业务。
 */
#[PlatformProcess(name: 'platform.scheduler', default: true)]
final class PlatformSchedulerProcess implements ProcessInterface
{
    private const TICK_INTERVAL_SECONDS = 1;

    private bool $running = true;

    /** 本进程正在执行的计划；配置更新、取消后重建也须等旧处理器返回。 */
    private array $active = [];

    private int $nextSync = 0;

    private bool $syncing = false;

    public function __construct(
        private readonly SchedulerTable $table,
        private readonly SchedulerExecutionLock $redisLock,
        private readonly ScheduledTaskExecutor $localExecutor,
        private readonly ListenerProviderInterface $listeners,
        private readonly ScheduledTaskService $tasks,
        private readonly ScheduledTaskExecutorInterface $executor,
        private readonly LoggerInterface $logger,
        private readonly PlatformRuntimeHealthService $health,
        private readonly WorkspaceTaskService $workspaces,
        private readonly WorkspaceService $sources,
    ) {}

    public function bind($server): void
    {
        if (!$server instanceof Server) {
            return;
        }

        $this->table->initialize((int)config('workspace.scheduler.table_capacity', 2048));
        $server->addProcess(new Process(function (): void {
            $this->handle();
        }, false, 2, true));
    }

    public function isEnable($server): bool
    {
        // Platform 调度进程默认启动；具体任务是否执行由后台任务状态和计划配置控制。
        return $server instanceof Server || $server instanceof CoServer || $server instanceof CoHttpServer;
    }

    public function handle(): void
    {
        if (function_exists('swoole_set_process_name')) {
            @swoole_set_process_name('smartadmin platform.scheduler');
        }

        $this->table->startWriter();
        // 回执处理独立于业务重建和数据库 I/O。
        Timer::tick(50, fn () => $this->table->drain());
        $event = new LocalSchedulerStarted($this->table->instance);
        // 沿用 Hyperf 的监听器优先级。每个插件独立退出协程并归还连接，失败后继续下一个。
        foreach ($this->listeners->getListenersForEvent($event) as $listener) {
            try {
                wait(static fn () => $listener($event), -1);
            } catch (\Throwable $exception) {
                $this->logger->error('插件重建本实例任务失败', [
                    'listener' => is_array($listener) ? get_debug_type($listener[0]) : get_debug_type($listener),
                    'exception_class' => $exception::class,
                ]);
            }
        }
        $lastHeartbeat = 0;
        while ($this->running) {
            $started = hrtime(true);
            try {
                // 每轮客户库维护队列查询也在有限生命周期的协程中完成。
                wait(fn () => $this->tick(), -1);
                if (time() - $lastHeartbeat >= 10) {
                    $this->health->heartbeat('platform.scheduler');
                    $lastHeartbeat = time();
                }
            } catch (\Throwable $exception) {
                $this->health->heartbeat('platform.scheduler', error: '调度循环异常');
                $lastHeartbeat = 0;
                $this->logger->error('Platform scheduler tick failed', ['exception_class' => $exception::class]);
            }
            // 扣除本轮 I/O 时间，避免秒级计划每轮累积漂移。
            Coroutine::sleep(max(0.001, self::TICK_INTERVAL_SECONDS - (hrtime(true) - $started) / 1e9));
        }
    }

    public function tick(): int
    {
        $count = 0;
        $this->synchronize();
        // 遍历共享内存期间不切换协程，避免另一个读者移动同一 Table 迭代器。
        $due = [];
        foreach ($this->table->rows() as $key => $row) {
            if ($row['due'] <= time() && !isset($this->active[$key])) {
                $due[$key] = $row;
            }
        }
        uasort($due, static fn ($a, $b) => $a['due'] <=> $b['due']);
        $perTenant = [];
        foreach ($due as $key => $row) {
            $plan = json_decode($row['payload'], true, flags: JSON_THROW_ON_ERROR);
            $tenant = $plan['tenant'];
            if (($perTenant[$tenant] ?? 0) >= (int)config('workspace.scheduler.per_tenant_limit', 4)) {
                continue;
            }
            $perTenant[$tenant] = ($perTenant[$tenant] ?? 0) + 1;
            $this->active[$key] = true;
            ++$count;
            Coroutine::create(function () use ($key, $row, $plan, $tenant): void {
                try {
                    $this->sources->inQueue($tenant, $plan['generation'], function () use ($key, $row, $plan, $tenant): void {
                        if ($key[0] === 'l') {
                            $this->runLocal($key, $row, $plan);
                            return;
                        }
                        $this->redisLock->run($key . ':' . $plan['generation'], function () use ($plan): void {
                            $claimed = $this->tasks->claim($plan['id'], date('Y-m-d H:i:s', time() + 60), $plan['next']);
                            if ($claimed !== null) {
                                $this->executor->execute($claimed);
                            }
                        });
                        $this->loadRows($tenant, $plan['id']);
                    });
                } catch (\Throwable $exception) {
                    $this->table->updateRun($key, $row['version'], time() + 5, 'failed');
                    $this->logger->warning(sprintf('Platform scheduler task [%s] failed', $key), ['exception_class' => $exception::class]);
                } finally {
                    unset($this->active[$key]);
                }
            });
        }
        foreach ($this->workspaces->pending() as $id) {
            Coroutine::create(function () use ($id) {
                try {
                    $this->workspaces->execute((int)$id);
                } catch (\Throwable $exception) {
                    $this->logger->error('客户库任务领取失败', ['task_id' => $id, 'exception_class' => $exception::class]);
                }
            });
            ++$count;
        }
        return $count;
    }

    /** 周期重建与本机变更提示共享同步协程，避免快照相互覆盖。 */
    private function synchronize(): void
    {
        if (!$this->syncing) {
            $this->syncing = true;
            Coroutine::create(function (): void {
                try {
                    foreach ($this->table->changes() as $change) {
                        $this->refresh((int)$change['tenant'], (int)$change['id']);
                    }
                    if ($this->nextSync <= time()) {
                        $this->nextSync = time() + (int)config('workspace.scheduler.sync_interval', 30);
                        $tenants = $this->tasks->syncTenants();
                        $this->table->retainPersistentTenants($tenants);
                        foreach ($tenants as $tenant) {
                            $this->refresh($tenant, null);
                        }
                    }
                } catch (\Throwable $exception) {
                    $this->logger->error('定时任务索引同步失败', ['error' => $exception->getMessage()]);
                } finally {
                    $this->syncing = false;
                }
            });
        }
    }

    private function runLocal(string $key, array $row, array $plan): void
    {
        $next = (int)strtotime(ScheduleCalculator::nextRunAt($plan['schedule_type'], $plan['schedule_config']));
        if (!$this->table->updateRun($key, $row['version'], $next, 'running', $row['due'])) {
            return;
        }
        $status = 'unknown';
        try {
            $status = $this->localExecutor->executeLocal($plan, $this->table->instance, $row['version'], date('Y-m-d H:i:s', $row['due']));
        } catch (\Throwable $exception) {
            $this->logger->error('本实例执行日志未完成，请核对结果', ['task' => $key, 'exception_class' => $exception::class]);
        } finally {
            $this->table->updateRun($key, $row['version'], (int)strtotime(ScheduleCalculator::nextRunAt($plan['schedule_type'], $plan['schedule_config'])), $status);
        }
    }

    private function refresh(int $tenant, ?int $id): void
    {
        try {
            $this->sources->inQueue($tenant, null, function () use ($tenant, $id): void {
                if ($id === null) {
                    $this->tasks->markInvalidDueTasks();
                }
                $this->loadRows($tenant, $id);
            });
        } catch (\Throwable $exception) {
            $this->logger->warning('客户调度索引暂不可用', ['tenant_id' => $tenant, 'error' => $exception->getMessage()]);
        }
    }

    /** 完整且成功的快照才清理已经停用、删除或切库的计划。 */
    private function loadRows(int $tenant, ?int $id): void
    {
        $remaining = [];
        if ($id === null) {
            foreach ($this->table->rows() as $key => $_) {
                if (str_starts_with($key, "p{$tenant}:")) {
                    $remaining[(int)substr($key, strpos($key, ':') + 1)] = true;
                }
            }
        } else {
            $remaining[$id] = true;
        }
        $capacityError = null;
        foreach ($this->tasks->scheduleRows($tenant, $id) as $record) {
            try {
                $this->table->persistent($tenant, (int)$record->id, Route::generation(), (string)$record->next_run_at, $record->running ? $record->locked_until : null);
            } catch (\OverflowException $exception) {
                // 即使容量用尽也完成本批清理，下一轮可用已删除计划释放的行。
                $capacityError = $exception;
            }
            unset($remaining[$record->id]);
        }
        foreach (array_keys($remaining) as $missing) {
            $this->table->persistent($tenant, $missing, Route::generation(), null);
        }
        if ($capacityError !== null) {
            throw $capacityError;
        }
    }
}
