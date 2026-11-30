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

use Library\CoreService;
use Platform\Mapper\ScheduledTaskLogMapper;

/**
 * 平台调度日志业务。
 *
 * 负责编排和数据处理。不直接输出 HTTP 响应。
 */
final class ScheduledTaskLogService extends CoreService
{
    public function __construct(
        protected ScheduledTaskLogMapper $mapper,
    ) {}
}
