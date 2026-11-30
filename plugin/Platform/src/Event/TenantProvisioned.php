<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace Platform\Event;

/**
 * 在客户开通事务内派发，业务插件只初始化自己的必要数据。
 */
readonly class TenantProvisioned
{
    public function __construct(public int $tenantId) {}
}
