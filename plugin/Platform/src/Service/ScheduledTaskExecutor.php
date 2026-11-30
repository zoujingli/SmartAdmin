<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace Platform\Service;

use Hyperf\DbConnection\Db;
use Library\Exception\ErrorResponseException;
use Library\Helper\RequestHelper;
use Library\Support\BackgroundIdentity;
use Library\Support\WorkspaceConnectionResolver;
use Platform\Contract\ScheduledTaskExecutorInterface;
use Platform\Mapper\ScheduledTaskLogMapper;
use Platform\Mapper\ScheduledTaskMapper;
use Platform\Model\PlatformScheduledTask;
use Platform\Model\PlatformScheduledTaskLog;
use Platform\Support\Scheduler\ScheduleCalculator;
use Platform\Support\Scheduler\ScheduledTaskContext;
use Platform\Support\Scheduler\ScheduledTaskRegistry;
use Swoole\Coroutine;
use Swoole\Coroutine\Channel;

/**
 * v1 进程内执行器。
 *
 * 调度和执行通过接口隔离，后续如引入 queue 只需替换执行器，不影响后台计划管理和白名单任务定义。
 */
final class ScheduledTaskExecutor implements ScheduledTaskExecutorInterface
{
    private const RESULT_MAX_BYTES = 20000;

    private const RESULT_MAX_DEPTH = 5;

    private const RESULT_MAX_ITEMS = 50;

    public function __construct(
        private readonly ScheduledTaskRegistry $registry,
        private readonly ScheduledTaskMapper $tasks,
        private readonly WorkspaceService $workspaces,
    ) {}

    public function execute(PlatformScheduledTask $task, bool $manual = false): array
    {
        $definition = $this->registry->get((string)$task->code);
        if ($definition === null) {
            $message = '任务定义不存在或插件未启用';
            $error = $this->finishClaim($task, $task->claimedLog, PlatformScheduledTask::STATUS_FAILED, $message, [], date('Y-m-d H:i:s'), 0);
            return ['status' => $error === null ? PlatformScheduledTask::STATUS_FAILED : 'unknown', 'message' => $error ?? $message];
        }

        if (RequestHelper::getRequest() !== null) {
            try {
                $identity = $definition->captureIdentity();
                if ($identity['identity_type'] !== (string)$task->identity_type || $identity['tenant_id'] !== (int)$task->tenant_id) {
                    throw new ErrorResponseException('任务与当前执行身份不一致');
                }
                $task->execution_identity = $identity;
                $channel = new Channel(1);
                // 使用原生协程，不复制 HTTP Context；后台恢复身份不能覆盖父请求。
                $workspace = WorkspaceConnectionResolver::tenant() ?? 0;
                $pool = WorkspaceConnectionResolver::pool();
                $generation = WorkspaceConnectionResolver::generation();
                Coroutine::create(function () use ($task, $manual, $channel, $workspace, $pool, $generation): void {
                    try {
                        $channel->push(WorkspaceConnectionResolver::run($workspace, $pool, $generation, fn () => $this->execute($task, $manual)));
                    } catch (\Throwable $exception) {
                        $channel->push($exception);
                    }
                });
                $result = $channel->pop();
                if ($result instanceof \Throwable) {
                    throw $result;
                }
                return $result;
            } catch (\Throwable $exception) {
                $this->tasks->release($task, ['last_status' => PlatformScheduledTask::STATUS_FAILED, 'last_message' => $exception->getMessage()]);
                throw $exception;
            }
        }

        $started = microtime(true);
        $startedAt = date('Y-m-d H:i:s');
        try {
            // 日志与业务处理器可见的执行标识独立生成，数据库续租和释放令牌只留在执行器内部。
            $log = $task->claimedLog ?? ScheduledTaskLogMapper::start($task, $manual, $startedAt, bin2hex(random_bytes(32)));
        } catch (\Throwable $exception) {
            $message = mb_substr('执行日志创建失败：' . $exception->getMessage(), 0, 2000);
            $this->tasks->release($task, [
                'last_run_at' => date('Y-m-d H:i:s'),
                'last_status' => PlatformScheduledTask::STATUS_FAILED,
                'last_message' => $message,
                'next_run_at' => $this->nextRunAt($task),
            ]);
            _trace($exception);

            return ['status' => PlatformScheduledTask::STATUS_FAILED, 'message' => $message];
        }

        $status = PlatformScheduledTask::STATUS_SUCCESS;
        $message = '执行成功';
        $result = [];
        $heartbeat = $this->startHeartbeat($task);

        try {
            $identity = $task->execution_identity;
            if (($identity['identity_type'] ?? '') !== (string)$task->identity_type || (int)($identity['tenant_id'] ?? -1) !== (int)$task->tenant_id) {
                throw new ErrorResponseException('计划执行者身份与任务归属不一致');
            }
            $actor = json_decode((string)($identity['identity_payload'] ?? '{}'), true, 512, JSON_THROW_ON_ERROR);
            $context = new ScheduledTaskContext(
                taskId: (int)$task->id,
                logId: (int)$log->id,
                taskCode: (string)$task->code,
                tenantId: (int)$task->tenant_id,
                ownerPlugin: (string)($task->owner_plugin ?: 'platform'),
                ownerType: (string)($task->owner_type ?: 'platform'),
                ownerId: (int)$task->owner_id,
                ownerName: (string)($task->owner_name ?: '系统任务'),
                params: is_array($task->params) ? $task->params : [],
                manual: $manual,
                identityType: (string)$task->identity_type,
                userId: (int)($identity['user_id'] ?? 0),
                platformUserId: (int)($actor['platform_user_id'] ?? 0),
                handoffId: (int)($actor['handoff_id'] ?? 0),
                executionKey: (string)$log->execution_key,
                scheduledAt: $log->scheduled_at,
            );

            $handler = $this->registry->handler($definition);
            $result = BackgroundIdentity::run($identity, $definition->userModel, $definition->permission, fn (): array => $handler->handle($context));
        } catch (\Throwable $exception) {
            $status = PlatformScheduledTask::STATUS_FAILED;
            $message = mb_substr($exception->getMessage(), 0, 2000);
            $result = ['exception' => get_class($exception)];
            _trace($exception);
        } finally {
            if ($heartbeat > 0 && Coroutine::exists($heartbeat)) {
                Coroutine::cancel($heartbeat);
            }
        }

        $durationMs = (int)round((microtime(true) - $started) * 1000);
        $finishedAt = date('Y-m-d H:i:s');
        $result = $this->sanitizeResult($result);
        $error = $this->finishClaim($task, $log, $status, $message, $result, $finishedAt, $durationMs);
        return [
            'status' => $error === null ? $status : 'unknown',
            'message' => $error ?? $message,
            'duration_ms' => $durationMs,
            'result' => $result,
        ];
    }

    /** 本机计划只允许源码显式同意的处理器使用程序身份，租户工作区由调用方持有。 */
    public function executeLocal(array $plan, string $instance, string $version, string $scheduledAt): string
    {
        $definition = $this->registry->get($plan['code']);
        if (!$definition?->local || $definition->ownerPlugin !== $plan['plugin']) {
            throw new \RuntimeException('本实例任务定义已失效');
        }
        $scope = $plan['tenant'] === 0 ? 'platform' : 'system';
        $key = hash('sha256', implode('|', [$instance, $version, $scheduledAt]));
        $task = new PlatformScheduledTask();
        $task->forceFill(['identity_type' => $scope, 'tenant_id' => $plan['tenant'], 'owner_plugin' => $plan['plugin'],
            'owner_type' => 'local', 'owner_name' => $plan['key'], 'code' => $plan['code'], 'name' => $definition->name]);
        $started = microtime(true);
        $log = ScheduledTaskLogMapper::start($task, false, date('Y-m-d H:i:s'), $key, $scheduledAt);
        $status = PlatformScheduledTask::STATUS_SUCCESS;
        $message = '执行成功';
        $heartbeat = $this->startHeartbeat($task, (int)$log->id);
        try {
            $context = new ScheduledTaskContext(
                0,
                (int)$log->id,
                $plan['code'],
                $plan['tenant'],
                $plan['plugin'],
                'local',
                0,
                $plan['key'],
                $plan['params'],
                identityType: $scope,
                executionKey: $key,
                scheduledAt: $scheduledAt
            );
            $result = $this->registry->handler($definition)->handle($context);
        } catch (\Throwable $exception) {
            $status = PlatformScheduledTask::STATUS_FAILED;
            $message = '本实例任务执行失败';
            $result = ['exception' => $exception::class];
            _trace($exception);
        } finally {
            if ($heartbeat > 0 && Coroutine::exists($heartbeat)) {
                Coroutine::cancel($heartbeat);
            }
        }
        // 回收进程可能已将过期日志置为待核对，本机视图必须反映实际落库的结果。
        $finished = $this->finishLog($log, $status, $message, $this->sanitizeResult($result), date('Y-m-d H:i:s'), (int)round((microtime(true) - $started) * 1000));
        return $finished ? $status : 'unknown';
    }

    /** 已领取的计划与日志一起收尾。租约失效或事务未提交时返回供操作者核对的原因。 */
    private function finishClaim(PlatformScheduledTask $task, ?PlatformScheduledTaskLog $log, string $status, string $message, array $result, string $finishedAt, int $durationMs): ?string
    {
        try {
            $released = Db::transaction(function () use ($task, $log, $status, $message, $result, $finishedAt, $durationMs): bool {
                $released = $this->tasks->release($task, [
                    'last_run_at' => $finishedAt, 'last_status' => $status, 'last_message' => $message,
                    'next_run_at' => $this->nextRunAt($task, $finishedAt),
                ]);
                if ($released && $log !== null && !$this->finishLog($log, $status, $message, $result, $finishedAt, $durationMs)) {
                    throw new \RuntimeException('执行日志已结束或不存在');
                }
                return $released;
            });
            return $released ? null : '执行租约已失效，结果待核对';
        } catch (\Throwable $exception) {
            _trace($exception);
            return '执行日志更新失败，结果待核对';
        }
    }

    /**
     * @param array<string, mixed> $result
     */
    private function finishLog(PlatformScheduledTaskLog $log, string $status, string $message, array $result, string $finishedAt, int $durationMs): bool
    {
        $encoded = json_encode($result, JSON_UNESCAPED_UNICODE);
        if ($encoded === false) {
            $encoded = json_encode(['message' => '结果摘要编码失败'], JSON_UNESCAPED_UNICODE) ?: '{}';
        }

        return Db::table('platform_scheduled_task_log')
            ->where('id', (int)$log->id)->where('status', PlatformScheduledTask::STATUS_RUNNING)
            ->update([
                'status' => $status,
                'message' => $message,
                'result' => $encoded,
                'finished_at' => $finishedAt,
                'duration_ms' => $durationMs,
                'updated_at' => $finishedAt,
            ]) > 0;
    }

    /** 执行锁心跳只续当前令牌；执行结束主动取消，避免遗留协程持续续租。 */
    private function startHeartbeat(PlatformScheduledTask $task, ?int $localLog = null): int
    {
        $timeout = max(60, (int)$task->timeout);
        $interval = max(10, min(60, intdiv($timeout, 3)));
        $tenant = (int)$task->tenant_id;
        $generation = WorkspaceConnectionResolver::generation();
        return Coroutine::create(function () use ($task, $timeout, $interval, $tenant, $generation, $localLog): void {
            while (Coroutine::sleep($interval)) {
                try {
                    // 子协程重新进入已核验的工作区，不能复用处理器正在使用的 PDO。
                    $renewed = $this->workspaces->inQueue($tenant, $generation, function () use ($task, $timeout, $localLog): bool {
                        if ($localLog !== null) {
                            return (bool)Db::table('platform_scheduled_task_log')->where('id', $localLog)->where('status', 'running')
                                ->update(['updated_at' => date('Y-m-d H:i:s')]);
                        }
                        return $this->tasks->heartbeat($task, date('Y-m-d H:i:s', time() + $timeout));
                    });
                    if (!$renewed) {
                        break;
                    }
                } catch (\Throwable $exception) {
                    _trace($exception);
                }
            }
        });
    }

    /**
     * 任务结果只保存可审计摘要，避免插件任务把敏感字段或超大内容写入日志表。
     *
     * @param array<string, mixed> $result
     * @return array<string, mixed>
     */
    private function sanitizeResult(array $result): array
    {
        $sanitized = $this->sanitizeValue($result);
        $json = json_encode($sanitized, JSON_UNESCAPED_UNICODE);
        if ($json !== false && strlen($json) <= self::RESULT_MAX_BYTES) {
            return is_array($sanitized) ? $sanitized : ['value' => $sanitized];
        }

        return [
            'truncated' => true,
            'message' => '结果摘要超过长度限制，已截断',
        ];
    }

    private function sanitizeValue(mixed $value, int $depth = 0): mixed
    {
        if ($depth >= self::RESULT_MAX_DEPTH) {
            return '[DEPTH_LIMIT]';
        }
        if (is_array($value)) {
            $items = [];
            $index = 0;
            foreach ($value as $key => $item) {
                if ($index >= self::RESULT_MAX_ITEMS) {
                    $items['__truncated_items'] = count($value) - self::RESULT_MAX_ITEMS;
                    break;
                }
                $stringKey = is_string($key) ? $key : (string)$key;
                $items[$key] = $this->isSensitiveKey($stringKey)
                    ? '[FILTERED]'
                    : $this->sanitizeValue($item, $depth + 1);
                ++$index;
            }

            return $items;
        }
        if (is_string($value)) {
            return mb_strlen($value) > 2000 ? mb_substr($value, 0, 2000) . '...' : $value;
        }
        if (is_scalar($value) || $value === null) {
            return $value;
        }

        return '[UNSUPPORTED]';
    }

    private function isSensitiveKey(string $key): bool
    {
        return preg_match('/password|passwd|pwd|token|secret|key|cookie|authorization/i', $key) === 1;
    }

    private function nextRunAt(PlatformScheduledTask $task, ?string $baseTime = null): string
    {
        return ScheduleCalculator::nextRunAt(
            (string)$task->schedule_type,
            is_array($task->schedule_config) ? $task->schedule_config : [],
            $baseTime
        );
    }
}
