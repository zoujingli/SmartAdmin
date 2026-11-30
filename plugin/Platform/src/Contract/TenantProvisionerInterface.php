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

use Platform\Model\PlatformTenant;

/**
 * 客户工作区基础资源开通合同。
 *
 * Platform 只负责客户主体和工作区编排，业务账号、角色和业务默认数据由实现插件负责。
 */
interface TenantProvisionerInterface
{
    /**
     * @param array{username:string,password:string,nickname:string,phone:string,email:string} $admin
     */
    public function provision(PlatformTenant $tenant, array $admin, ?string $verifier = null): void;
}
