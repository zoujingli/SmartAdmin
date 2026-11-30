<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace Tests\Unit\System;

use Hyperf\Context\Context;
use Library\Constants\MenuType;
use Library\Constants\Status;
use Library\Support\PluginManifestRegistry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use System\Model\SystemUser;
use System\Service\SystemMenuService;

/** @internal */
#[CoversClass(SystemMenuService::class)]
final class SystemMenuServiceTest extends TestCase
{
    public function testSuperUserKeepsAllManifestMenusWhenPermissionCacheIsEmpty(): void
    {
        $cacheKey = 'system_user_permissions_7_1';
        Context::set($cacheKey, []);

        try {
            $user = new SystemUser([
                'id' => 1,
                'tenant_id' => 7,
                'status' => 1,
                'super' => 1,
            ]);
            $actual = (new SystemMenuService())->current(7, $user)['menus'];
            $actualIds = array_column($actual, 'id');

            self::assertNotEmpty($actual);
            self::assertContains(3001, $actualIds, '系统工作台菜单应对超级管理员可见。');
            // 公开版和完整开发版安装的插件不同，超管应能看到本部署客户清单中的全部启用页面。
            $expectedPages = array_filter(PluginManifestRegistry::menuRowsForIdentity('system'), static fn (array $row): bool => $row['type'] === MenuType::MENU && (int)$row['status'] === Status::ENABLED);
            $actualPages = array_filter($actual, static fn (array $row): bool => $row['type'] === MenuType::MENU);
            self::assertEqualsCanonicalizing(array_column($expectedPages, 'id'), array_column($actualPages, 'id'));
            self::assertSame([], array_filter(
                $actual,
                static fn (array $row): bool => str_starts_with(trim((string)($row['code'] ?? '')), 'platform.'),
            ));
        } finally {
            Context::destroy($cacheKey);
        }
    }
}
