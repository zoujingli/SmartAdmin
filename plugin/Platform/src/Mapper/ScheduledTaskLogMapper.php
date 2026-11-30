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
use Hyperf\DbConnection\Db;
use Library\Constants\DataField;
use Library\CoreMapper;
use Platform\Model\PlatformScheduledTask;
use Platform\Model\PlatformScheduledTaskLog;

/**
 * 平台调度日志数据访问。
 *
 * 负责查询、分页和数据范围，只由对应 Service 调用。不承载业务流程。
 */
final class ScheduledTaskLogMapper extends CoreMapper
{
    public function __construct(
        protected string $model = PlatformScheduledTaskLog::class
    ) {}

    public static function start(PlatformScheduledTask $task, bool $manual, string $startedAt, string $key, ?string $scheduledAt = null): PlatformScheduledTaskLog
    {
        // 调度进程没有后台登录态，执行日志必须直写已抢占任务的租户，不能触发模型监听器重新解析请求用户。
        $identity = $task->execution_identity;
        $actor = json_decode((string)($identity['identity_payload'] ?? '{}'), true, 512, JSON_THROW_ON_ERROR);
        $id = Db::table('platform_scheduled_task_log')->insertGetId([
            'execution_key' => $key,
            'scheduled_at' => $scheduledAt,
            'identity_type' => (string)$task->identity_type,
            'user_id' => (int)($identity['user_id'] ?? 0),
            'platform_user_id' => (int)($actor['platform_user_id'] ?? 0),
            'handoff_id' => (int)($actor['handoff_id'] ?? 0),
            'tenant_id' => (int)$task->tenant_id,
            'task_id' => (int)$task->id,
            'owner_plugin' => (string)($task->owner_plugin ?: 'platform'),
            'owner_type' => (string)($task->owner_type ?: 'platform'),
            'owner_id' => (int)$task->owner_id,
            // 动态计划的业务键允许字符串 "0"，日志必须原样保留以便对账。
            'owner_name' => $task->owner_type === 'local' ? (string)$task->owner_name : (string)($task->owner_name ?: '系统任务'),
            'task_code' => (string)$task->code,
            'task_name' => (string)$task->name,
            'trigger_type' => $manual ? PlatformScheduledTaskLog::TRIGGER_MANUAL : PlatformScheduledTaskLog::TRIGGER_AUTO,
            'status' => PlatformScheduledTask::STATUS_RUNNING,
            'message' => '',
            'result' => '[]',
            'started_at' => $startedAt,
            'created_at' => $startedAt,
            'updated_at' => $startedAt,
        ]);

        /** @var PlatformScheduledTaskLog $log */
        $log = PlatformScheduledTaskLog::query()
            ->withoutGlobalScope(DataField::TENANT)
            ->where('id', (int)$id)
            ->first();
        if (!$log instanceof PlatformScheduledTaskLog) {
            throw new \RuntimeException('定时任务执行日志创建失败');
        }

        return $log;
    }

    /** 主服务整体退出后仍可通过日志心跳发现未收尾的本机任务。历史持久任务由计划租约裁决。 */
    public static function expireLocalRuns(int $tenant): void
    {
        Db::table('platform_scheduled_task_log')->where('tenant_id', $tenant)->where('task_id', 0)->where('owner_type', 'local')
            ->where('status', 'running')->where('updated_at', '<', date('Y-m-d H:i:s', time() - 90))
            ->update(['status' => 'unknown', 'message' => '本实例执行心跳已过期，结果待核对', 'finished_at' => date('Y-m-d H:i:s')]);
    }

    /**
     * 执行日志没有 created_by 字段，列表只使用 tenant_id 全局范围，避免把 task_id 误当作用户字段。
     */
    protected function makeFilteredQuery(?array $params, bool $isScope): Builder
    {
        $params ??= [];
        $modelClass = $this->model;
        $query = $modelClass::query();

        return $this->handleSearch($query, $params);
    }

    protected function handleSearch(Builder $query, array $params): Builder
    {
        $builder = _query($query, $params)
            ->like('task_name,task_code,owner_plugin,owner_type,owner_name,message')
            ->equal('task_id,task_code,status,trigger_type,owner_plugin,owner_type,owner_id')
            ->dateBetween('created_at,started_at')
            ->getQuery();

        $keyword = trim((string)($params['keyword'] ?? ''));
        if ($keyword !== '') {
            $builder->where(function (Builder $subQuery) use ($keyword): void {
                $like = "%{$keyword}%";
                $subQuery->where('task_name', 'like', $like)
                    ->orWhere('task_code', 'like', $like)
                    ->orWhere('owner_name', 'like', $like)
                    ->orWhere('message', 'like', $like);
            });
        }

        return $builder;
    }

    protected function applyOperationScope(Builder $query): Builder
    {
        // 执行日志没有创建人语义，后台查询只依赖 tenant_id 全局范围；无租户上下文时 CoreModel 会 fail closed。
        return $query;
    }
}
