<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace Platform\Mapper;

use Hyperf\Database\Model\Builder;
use Hyperf\Database\Model\Model;
use Hyperf\DbConnection\Db;
use Library\Constants\DataField;
use Library\Constants\Status;
use Library\CoreMapper;
use Library\Support\WorkspaceConnectionResolver as Route;
use Platform\Model\PlatformScheduledTask;
use Platform\Support\Scheduler\ScheduleCalculator;
use Platform\Support\Scheduler\SchedulerTable;

/**
 * 平台调度任务数据访问。
 *
 * 负责查询、分页和数据范围，只由对应 Service 调用。不承载业务流程。
 */
final class ScheduledTaskMapper extends CoreMapper
{
    public function __construct(
        private SchedulerTable $table,
        protected string $model = PlatformScheduledTask::class
    ) {}

    /** 持久计划保存后按主键通知本机；其他实例按周期重新装载。 */
    public function create(array $data): Model
    {
        $task = parent::create($data);
        $this->table->changed((int)$task->getAttribute('tenant_id'), (int)$task->getKey());
        return $task;
    }

    /** 工作区同步覆盖未来计划。独立库客户由控制库登记，进入客户路由后再读其计划。 */
    public function syncTenants(): array
    {
        $db = Db::connection('platform_control');
        // 在途计划可能已被停用，仍需进入其工作区回收中断的执行。
        $public = $db->table('platform_scheduled_task')
            ->where(static fn ($query) => $query->whereNull('deleted_at')->where('status', Status::ENABLED))
            ->orWhere('running', 1)
            ->distinct()->pluck('tenant_id')->all();
        $orphaned = $db->table('platform_scheduled_task_log')->where('task_id', 0)->where('status', 'running')
            ->where('updated_at', '<', date('Y-m-d H:i:s', time() - 90))->distinct()->pluck('tenant_id')->all();
        $bound = $db->table('platform_workspace_source')->where('active', 1)->pluck('tenant_id')->all();
        $eligible = [0];
        $now = time();
        // 控制库确认客户有效性，独立库维护或暂时离线仍保留其计划。分批限制 IN 参数数目。
        foreach (array_chunk(array_unique([...$public, ...$orphaned, ...$bound]), 500) as $ids) {
            $expirations = $db->table('platform_tenant')->whereIn('id', $ids)->where('id', '>', 0)
                ->whereNull('deleted_at')->where('status', Status::ENABLED)
                ->pluck('expired_at', 'id');
            foreach ($expirations as $id => $value) {
                // 与工作区入口使用同一过期语义，兼容历史 SQLite 库以空字符串表示长期有效。
                $expires = strtotime((string)$value);
                if ($expires === false || $expires >= $now) {
                    $eligible[] = (int)$id;
                }
            }
        }
        return $eligible;
    }

    /** 按主键分页读取轻量索引；已失效、软删除或停用的行由调用方移出共享表。 */
    public function scheduleRows(int $tenant, ?int $id): iterable
    {
        $query = Db::table('platform_scheduled_task')->where('tenant_id', $tenant)->where('identity_type', $tenant === 0 ? 'platform' : 'system')
            ->whereNull('deleted_at')->where('status', Status::ENABLED)->whereNotNull('next_run_at');
        $query->select(['id', 'next_run_at', 'running', 'locked_until']);
        if ($id !== null) {
            // 写提示可能早于外层事务提交，锁定读取等待提交或回滚后再刷新本机。
            return Db::transaction(static fn () => $query->where('id', $id)->sharedLock()->get());
        }
        return $query->lazyById(128);
    }

    /** 定期回收已过期的在途执行，包括停用计划和提前手动执行的计划。 */
    public function recoverExpiredRuns(int $tenant): void
    {
        $expired = PlatformScheduledTask::withTrashed()->withoutGlobalScope(DataField::TENANT)
            ->where('tenant_id', $tenant)->where('identity_type', $tenant === 0 ? 'platform' : 'system')
            ->where('running', 1)->where(static fn (Builder $q) => $q->whereNull('locked_until')->orWhere('locked_until', '<', date('Y-m-d H:i:s')));
        // 普通读筛出少量候选，再逐行加锁复核。续租、完成或被其他节点处理的行会自动跳过。
        foreach ((clone $expired)->orderBy('id')->limit(128)->pluck('id') as $id) {
            Db::transaction(function () use ($expired, $id): void {
                $task = (clone $expired)->whereKey($id)->lockForUpdate()->first();
                if ($task instanceof PlatformScheduledTask) {
                    $this->expireRun($task);
                }
            });
        }
    }

    /** 仅枚举候选客户编号，实际领取和过期处理在持有路由锁后执行。 */
    public function publicQueueTenants(): array
    {
        return Db::connection('platform_control')->table('platform_scheduled_task')->where('status', Status::ENABLED)
            ->where('next_run_at', '<=', date('Y-m-d H:i:s'))->distinct()->pluck('tenant_id')->all();
    }

    /**
     * 调度进程没有登录态，扫描时必须显式移除租户全局范围；执行前会按任务 tenant_id 恢复上下文。
     *
     * @return array<int, PlatformScheduledTask>
     */
    public function dueTasks(int $limit = 20): array
    {
        return PlatformScheduledTask::query()
            ->withoutGlobalScope(DataField::TENANT)
            ->when(Route::tenant() !== null, static fn (Builder $q) => $q->where('tenant_id', Route::tenant()))
            ->where(static function (Builder $query): void {
                $query->where(static fn (Builder $scope) => $scope->where('identity_type', 'platform')->where('tenant_id', 0))
                    ->orWhere(static fn (Builder $scope) => $scope->where('identity_type', 'system')->where('tenant_id', '>', 0));
            })
            ->where('status', Status::ENABLED)
            ->where('next_run_at', '<=', date('Y-m-d H:i:s'))
            ->where(function (Builder $query): void {
                $query->where('running', 0)
                    ->orWhereNull('locked_until')
                    ->orWhere('locked_until', '<', date('Y-m-d H:i:s'));
            })
            ->orderBy('next_run_at')
            ->limit(max(1, $limit))
            ->get()
            ->all();
    }

    public function markInvalidDueTasks(int $limit = 20): int
    {
        // 只处理已经到期的脏租户任务，避免每轮调度全表扫描；修复后仍可按新租户重新配置计划。
        $tenant = Route::tenant();
        $ids = Db::table('platform_scheduled_task')
            ->when($tenant !== null, static function ($q) use ($tenant) {
                // 空租户及负数属于公共库异常记录；正数仍须等待该库成为客户当前工作区。
                return $tenant > 0 ? $q->where('tenant_id', $tenant)
                    : $q->where(static fn ($scope) => $scope->whereNull('tenant_id')->orWhere('tenant_id', '<=', 0));
            })
            ->where('status', Status::ENABLED)
            ->where('next_run_at', '<=', date('Y-m-d H:i:s'))
            ->where(function ($query): void {
                $query->whereNull('tenant_id')->orWhereNull('identity_type')
                    ->orWhereNotIn('identity_type', ['platform', 'system'])
                    ->orWhere(static fn ($scope) => $scope->where('identity_type', 'platform')->where('tenant_id', '!=', 0))
                    ->orWhere(static fn ($scope) => $scope->where('identity_type', 'system')->where('tenant_id', '<=', 0));
            })
            ->limit(max(1, $limit))
            ->pluck('id')
            ->toArray();
        if ($ids === []) {
            return 0;
        }

        return Db::table('platform_scheduled_task')
            ->whereIn('id', array_map('intval', $ids))
            ->update([
                'running' => 0,
                'locked_until' => null,
                'lock_token' => '',
                'last_run_at' => date('Y-m-d H:i:s'),
                'last_status' => PlatformScheduledTask::STATUS_FAILED,
                'last_message' => '任务租户上下文无效，已跳过执行',
                'next_run_at' => date('Y-m-d H:i:s', time() + 3600),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
    }

    public function claim(int $taskId, string $lockedUntil, ?string $expected = null): ?PlatformScheduledTask
    {
        return Db::transaction(function () use ($taskId, $lockedUntil, $expected): ?PlatformScheduledTask {
            $task = PlatformScheduledTask::query()
                ->withoutGlobalScope(DataField::TENANT)
                ->where('id', $taskId)
                ->when(Route::tenant() !== null, static fn (Builder $q) => $q->where('tenant_id', Route::tenant()))
                ->lockForUpdate()
                ->first();
            if (!$task instanceof PlatformScheduledTask || (int)$task->status !== Status::ENABLED) {
                return null;
            }
            if (!(((string)$task->identity_type === 'platform' && (int)$task->tenant_id === 0)
                || ((string)$task->identity_type === 'system' && (int)$task->tenant_id > 0))) {
                $this->markInvalidTenant($task);
                return null;
            }
            if ((int)$task->running === 1 && (string)($task->locked_until ?? '') >= date('Y-m-d H:i:s')) {
                return null;
            }

            // 过期租约可能已产生外部副作用。关闭原记录，推进计划，不自动重放这一轮。
            if ((int)$task->running === 1) {
                $this->expireRun($task);
                return null;
            }
            if ($expected !== null && ((string)$task->next_run_at !== $expected || $expected > date('Y-m-d H:i:s'))) {
                return null;
            }
            $token = $this->makeLockToken($taskId);
            if ($expected !== null) {
                $executionKey = hash('sha256', implode('|', [$task->identity_type, $task->tenant_id, $taskId, $expected]));
                if (Db::table('platform_scheduled_task_log')->where('execution_key', $executionKey)->exists()) {
                    Db::table('platform_scheduled_task')->where('id', $taskId)->update(['next_run_at' => ScheduleCalculator::nextRunAt($task->schedule_type, $task->schedule_config)]);
                    return null;
                }
                $task->claimedLog = ScheduledTaskLogMapper::start($task, false, date('Y-m-d H:i:s'), $executionKey, $expected);
            }
            // 抢占只修改租约状态，无权借调度进程修改任务配置或执行者；不触发请求身份监听器。
            $data = [
                'running' => 1,
                'locked_until' => max($lockedUntil, date('Y-m-d H:i:s', time() + max(60, (int)$task->timeout))),
                'lock_token' => $token,
                'last_status' => PlatformScheduledTask::STATUS_RUNNING,
            ];
            Db::table('platform_scheduled_task')->where('id', $taskId)->update($data);
            $task->forceFill($data)->syncOriginal();
            return $task;
        });
    }

    public function release(PlatformScheduledTask $task, array $data): bool
    {
        $query = Db::table('platform_scheduled_task')
            ->where('id', (int)$task->id)
            ->where('lock_token', (string)$task->lock_token);

        $released = Db::transaction(static function () use ($query, $task, $data): bool {
            // 执行期间仍允许启停。只推进领取时的窗口，保留管理端已重设的下次执行时间。
            if (array_key_exists('next_run_at', $data)) {
                $current = (clone $query)->lockForUpdate()->first(['status', 'next_run_at']);
                if ($current === null) {
                    return false;
                }
                if ((int)$current->status !== Status::ENABLED || $current->next_run_at !== $task->next_run_at) {
                    unset($data['next_run_at']);
                }
            }
            return $query->update([
                ...$data,
                'running' => 0,
                'locked_until' => null,
                'lock_token' => '',
                'updated_at' => date('Y-m-d H:i:s'),
            ]) > 0;
        });
        if ($released) {
            $this->table->changed((int)$task->tenant_id, (int)$task->id);
        }
        return $released;
    }

    public function heartbeat(PlatformScheduledTask $task, string $lockedUntil): bool
    {
        // 续期必须持有同一个 lock_token，避免旧执行实例延长新实例的锁。
        return Db::table('platform_scheduled_task')
            ->where('id', (int)$task->id)
            ->where('lock_token', (string)$task->lock_token)
            ->where('running', 1)
            ->update([
                'locked_until' => $lockedUntil,
                'updated_at' => date('Y-m-d H:i:s'),
            ]) > 0;
    }

    public function markInvalidTenant(PlatformScheduledTask $task): void
    {
        // 历史脏数据不能中断整轮调度；标记失败并推迟下次扫描，等待租户修复命令处理。
        Db::table('platform_scheduled_task')
            ->where('id', (int)$task->id)
            ->update([
                'running' => 0,
                'locked_until' => null,
                'lock_token' => '',
                'last_run_at' => date('Y-m-d H:i:s'),
                'last_status' => PlatformScheduledTask::STATUS_FAILED,
                'last_message' => '任务租户上下文无效，已跳过执行',
                'next_run_at' => date('Y-m-d H:i:s', time() + 3600),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
    }

    public function updateOwned(PlatformScheduledTask $task, array $data): bool
    {
        // 插件计划的操作边界是 tenant_id + owner_*，不能再叠加 Platform 后台 created_by 数据范围。
        $updated = (bool)$task->update($this->filterModelData($data, true));
        $this->table->changed((int)$task->tenant_id, (int)$task->id);
        return $updated;
    }

    public function deleteOwned(PlatformScheduledTask $task): bool
    {
        // 插件入口已通过 owner 定位业务资源；这里仅保留模型软删除语义，不使用 CoreMapper 操作范围。
        $deleted = (bool)$task->delete();
        $this->table->changed((int)$task->tenant_id, (int)$task->id);
        return $deleted;
    }

    /** 管理事务内按主键顺序锁定全部可见行，与调度领取共用同一把数据库行锁。 */
    public function lockForManagement(array $ids): array
    {
        $ids = $this->normalizeIds($ids);
        return $ids === [] ? [] : $this->makeOperationQuery($ids)->orderBy('id')->lockForUpdate()->get()->all();
    }

    public function findByOwner(string $ownerPlugin, string $ownerType, int $ownerId, string $code, bool $withTrashed = false, ?int $tenantId = null, bool $forUpdate = false): ?PlatformScheduledTask
    {
        $query = $withTrashed ? PlatformScheduledTask::withTrashed() : PlatformScheduledTask::query();
        if ($tenantId !== null) {
            // 插件规则查询必须把租户作为显式边界，避免 owner 字段相同的跨租户计划被误读。
            $tenantId >= 0
                ? $query->withoutGlobalScope(DataField::TENANT)->where('tenant_id', $tenantId)->where('identity_type', $tenantId === 0 ? 'platform' : 'system')
                : $query->whereRaw('1 = 0');
        }

        return $query
            ->where('owner_plugin', $ownerPlugin)
            ->where('owner_type', $ownerType)
            ->where('owner_id', $ownerId)
            ->where('code', $code)
            ->when($forUpdate, static fn (Builder $q) => $q->lockForUpdate())
            ->first();
    }

    protected function handleSearch(Builder $query, array $params): Builder
    {
        $builder = _query($query, $params)
            ->like('name,code,group_name,owner_plugin,owner_type,owner_name,remark')
            ->equal('status,schedule_type,last_status,code,owner_plugin,owner_type,owner_id')
            ->dateBetween('created_at')
            ->getQuery();

        $keyword = trim((string)($params['keyword'] ?? ''));
        if ($keyword !== '') {
            $builder->where(function (Builder $subQuery) use ($keyword): void {
                $like = "%{$keyword}%";
                $subQuery->where('name', 'like', $like)
                    ->orWhere('code', 'like', $like)
                    ->orWhere('group_name', 'like', $like)
                    ->orWhere('owner_name', 'like', $like)
                    ->orWhere('remark', 'like', $like);
            });
        }

        return $builder;
    }

    protected function makeFilteredQuery(?array $params, bool $isScope): Builder
    {
        $params ??= [];
        $modelClass = $this->model;
        $query = ($params['recycle'] ?? false) === true ? $modelClass::onlyTrashed() : $modelClass::query();

        return $this->handleSearch($query, $params);
    }

    protected function applyOperationScope(Builder $query): Builder
    {
        // 平台与业务由模型身份域和客户全局范围隔离，插件入口额外检查 owner 边界。
        return $query;
    }

    /** 调用方已锁定计划行；停用计划保留原周期，回收只改变执行结果和租约。 */
    private function expireRun(PlatformScheduledTask $task): void
    {
        $message = '执行租约已过期，结果待核对';
        Db::table('platform_scheduled_task_log')->where('task_id', $task->id)->where('status', 'running')
            ->update(['status' => 'unknown', 'message' => $message, 'finished_at' => date('Y-m-d H:i:s')]);
        $data = ['last_status' => 'unknown', 'last_message' => $message];
        if (!$task->trashed() && (int)$task->status === Status::ENABLED) {
            $data['next_run_at'] = ScheduleCalculator::nextRunAt($task->schedule_type, $task->schedule_config);
        }
        $this->release($task, $data);
    }

    private function makeLockToken(int $taskId): string
    {
        return sprintf('%d:%s:%s', $taskId, str_replace('.', '', uniqid('', true)), bin2hex(random_bytes(8)));
    }
}
