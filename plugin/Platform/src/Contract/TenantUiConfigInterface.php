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

/**
 * 客户公共展示配置合同。
 */
interface TenantUiConfigInterface
{
    /** @return array<string,mixed> */
    public function getInfo(int $tenantId): array;

    public function initialize(int $tenantId): void;
}
