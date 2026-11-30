<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace Platform\Support\Scheduler;

/** 在本实例调度进程就绪后分发，插件监听此事件按当前业务状态重建具名计划。 */
final readonly class LocalSchedulerStarted
{
    public function __construct(public string $instance) {}
}
