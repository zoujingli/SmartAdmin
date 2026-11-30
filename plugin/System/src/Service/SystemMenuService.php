<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace System\Service;

use Library\Constants\MenuType;
use Library\Support\PluginManifestCatalog;
use System\Model\SystemUser;

/**
 * 客户端导航服务。
 *
 * plugin.json 是客户菜单的唯一来源，运行期不再读取或写入数据库菜单副本。
 * 角色只保存权限编码，当前用户可访问的页面和祖先目录在读取时即时裁剪。
 */
final class SystemMenuService
{
    /**
     * 返回当前客户用户可见的菜单树平面行。
     *
     * 客户菜单不依赖 tenant_id 的数据库副本。租户参数用于校验登录主体，
     * 防止代登录或错误上下文将其他客户的权限用于导航读取。
     */
    public function current(int $tenantId, ?SystemUser $user = null): array
    {
        $user ??= user(SystemUser::class);
        if (!$user instanceof SystemUser || $user->tenantId() !== $tenantId) {
            return ['menus' => []];
        }

        $rows = PluginManifestCatalog::visible(
            'system',
            array_map('strval', $user->getPermissions()),
            $user->isSuper(),
            [MenuType::MENU],
        );

        return ['menus' => $rows];
    }
}
