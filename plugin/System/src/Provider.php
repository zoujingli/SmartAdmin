<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace System;

use Platform\Contract\BusinessUserManagementInterface;
use Platform\Contract\TenantProvisionerInterface;
use Platform\Contract\TenantUiConfigInterface;
use System\Model\SystemUser;
use System\Service\SystemPlatformService;
use System\Service\SystemTenantProvisionerService;
use System\Service\SystemUiConfigService;

/**
 * 业务端统一身份与授权插件。
 */
final class Provider
{
    /** @return array<string, mixed> */
    public function __invoke(): array
    {
        return [
            'annotations' => [
                'scan' => [
                    'paths' => [__DIR__],
                ],
            ],
            'dependencies' => [
                BusinessUserManagementInterface::class => SystemPlatformService::class,
                TenantProvisionerInterface::class => SystemTenantProvisionerService::class,
                TenantUiConfigInterface::class => SystemUiConfigService::class,
            ],
            'jwt' => [
                'scene' => [
                    SystemUser::class => ['type' => 'mpop'],
                ],
            ],
        ];
    }
}
