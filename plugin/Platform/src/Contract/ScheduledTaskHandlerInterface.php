<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace Platform\Contract;

use Platform\Support\Scheduler\ScheduledTaskContext;

/**
 * 调度处理契约。
 *
 * 规定单个任务的执行入口。不负责任务抢锁。
 */
interface ScheduledTaskHandlerInterface
{
    /**
     * 执行白名单任务。
     *
     * @return array<string, mixed> 供执行日志保存的摘要数据
     */
    public function handle(ScheduledTaskContext $context): array;
}
