<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace Tests\Unit\System\Support;

use Library\Support\PluginManifestCatalog;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use System\Support\SystemPermissionCatalog;

/**
 * @internal
 */
#[CoversClass(SystemPermissionCatalog::class)]
final class SystemPermissionCatalogTest extends TestCase
{
    public function testBuildsBusinessPermissionPathsFromPluginMenus(): void
    {
        $catalog = SystemPermissionCatalog::all();
        $permission = $catalog['system.user.create'] ?? null;

        self::assertIsArray($permission);
        self::assertSame('B', $permission['type']);
        self::assertSame('新增用户', $permission['name']);
        self::assertSame(
            ['系统管理', '账号权限', '系统用户', '新增用户'],
            array_column($permission['menu_path'], 'name'),
        );
        self::assertSame(
            ['', '', 'system.user.index', 'system.user.create'],
            array_column($permission['menu_path'], 'code'),
        );
    }

    public function testOnlyPagesAndButtonsBecomeGrantableNodes(): void
    {
        $catalog = SystemPermissionCatalog::all();

        self::assertNotEmpty($catalog);
        self::assertSame(
            [],
            array_values(array_filter(
                $catalog,
                static fn (array $item): bool => !in_array($item['type'], ['M', 'B'], true),
            )),
        );
        self::assertSame(
            [],
            array_values(array_filter(
                array_keys($catalog),
                static fn (string $node): bool => str_starts_with($node, 'platform.'),
            )),
        );
    }

    public function testCatalogIncludesAllSystemIdentityPlugins(): void
    {
        $catalog = SystemPermissionCatalog::all();

        self::assertArrayHasKey('system.user.index', $catalog);
        self::assertArrayHasKey('system.user.create', $catalog);
        self::assertArrayNotHasKey('platform.user.index', $catalog);
    }

    public function testChangeLogPageUsesItsOwnReadPermission(): void
    {
        $catalog = SystemPermissionCatalog::all();
        $permission = $catalog['system.audit.change.index'] ?? null;

        self::assertIsArray($permission);
        self::assertSame('变更日志', $permission['name']);
        self::assertSame(
            ['系统管理', '审计日志', '变更日志'],
            array_column($permission['menu_path'], 'name'),
        );

        $row = array_values(array_filter(
            PluginManifestCatalog::rows('system'),
            static fn (array $row): bool => (string)($row['code'] ?? '') === 'system.audit.change.index',
        ))[0] ?? null;
        self::assertIsArray($row);
        self::assertSame(3061, (int)$row['id']);
        self::assertSame('/system/audit/change', $row['route']);
        self::assertSame('@plugin/System/views/audit/change/index.vue', $row['component']);
    }

    public function testWithAncestorsAddsPageCodeForButtonPermission(): void
    {
        $nodes = SystemPermissionCatalog::withAncestors(['system.user.create']);

        self::assertContains('system.user.create', $nodes);
        self::assertContains('system.user.index', $nodes);
        self::assertNotContains('menu:360', $nodes);
    }

    public function testNormalizesLegacyPermissionPickerKeys(): void
    {
        $nodes = SystemPermissionCatalog::normalizeNodes([
            'menu:3010',
            'menu:30101',
            'menu:3000',
            'group:menu:3000',
            'menu:999999',
            'system.user.update',
        ]);

        self::assertSame(
            ['system.user.index', 'system.user.create', 'menu:999999', 'system.user.update'],
            $nodes,
        );
    }

    public function testNormalizesEveryDeclaredMenuIdToItsPermissionCode(): void
    {
        $catalog = SystemPermissionCatalog::all();
        $legacyKeys = array_map(
            static fn (array $item): string => 'menu:' . $item['menu_id'],
            array_values($catalog),
        );

        $normalized = SystemPermissionCatalog::normalizeNodes($legacyKeys);

        self::assertSame(array_keys($catalog), $normalized);
        self::assertSame(
            [],
            array_values(array_filter(
                $normalized,
                static fn (string $node): bool => str_starts_with($node, 'menu:') || str_starts_with($node, 'group:'),
            )),
        );
    }
}
