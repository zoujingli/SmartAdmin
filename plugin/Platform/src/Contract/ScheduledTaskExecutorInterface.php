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

use Platform\Model\PlatformScheduledTask;

/**
 * 调度执行契约。
 *
 * 规定任务如何被运行。不计算下一次执行时间。
 */
interface ScheduledTaskExecutorInterface
{
    /**
     * 执行已抢占的任务实例并写入日志。
     */
    public function execute(PlatformScheduledTask $task, bool $manual = false): array;
}
