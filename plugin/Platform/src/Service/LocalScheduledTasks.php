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

use Library\Support\TenantContext;
use Library\Support\WorkspaceConnectionResolver as Route;
use Platform\Support\Scheduler\LocalTaskKey;
use Platform\Support\Scheduler\ScheduleCalculator;
use Platform\Support\Scheduler\ScheduledTaskRegistry;
use Platform\Support\Scheduler\SchedulerTable;

/** 插件内部注册入口；执行身份来自白名单声明，接口不接收任意类名或回调。 */
final class LocalScheduledTasks
{
    public function __construct(private ScheduledTaskRegistry $registry, private SchedulerTable $table, private WorkspaceService $workspaces) {}

    /** @param array{code:string,schedule_type:string,schedule_config:array,params?:array} $definition */
    public function register(LocalTaskKey $key, array $definition): void
    {
        if (!is_string($definition['code'] ?? null) || !is_string($definition['schedule_type'] ?? null)
            || !is_array($definition['schedule_config'] ?? null) || !is_array($definition['params'] ?? [])) {
            throw new \InvalidArgumentException('本实例任务需要处理器编码、周期类型、周期配置和数组参数');
        }
        $handler = $this->registry->get($definition['code']);
        if (!$handler?->local || $handler->ownerPlugin !== $key->plugin) {
            throw new \InvalidArgumentException('处理器未声明允许该插件注册本实例任务');
        }
        $this->checkScope($key);
        $type = $definition['schedule_type'];
        $generation = Route::tenant() === $key->tenant ? Route::generation()
            : $this->workspaces->inQueue($key->tenant, null, static fn () => Route::generation());
        $this->table->command($key->id(), [
            'key' => $key->key, 'plugin' => $key->plugin, 'tenant' => $key->tenant, 'generation' => $generation,
            'code' => $handler->code, 'name' => $handler->name, 'schedule_type' => $type,
            'schedule_config' => ScheduleCalculator::normalize($type, $definition['schedule_config']), 'params' => $definition['params'] ?? [],
        ]);
    }

    public function cancel(LocalTaskKey $key): void
    {
        $this->checkScope($key);
        $this->table->command($key->id(), null);
    }

    private function checkScope(LocalTaskKey $key): void
    {
        // 启动监听器可显式指定客户。已建立的路由和身份上下文须匹配，平台租户 0 也属于有效边界。
        if ((Route::tenant() ?? $key->tenant) !== $key->tenant || TenantContext::get($key->tenant) !== $key->tenant) {
            throw new \InvalidArgumentException('当前工作区与本实例任务租户不一致');
        }
    }
}
