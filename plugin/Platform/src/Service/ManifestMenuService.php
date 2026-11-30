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

use Library\Constants\MenuType;
use Library\Constants\Status;
use Library\Helper\ArrayTreeHelper;
use Library\Interfaces\NodeNameResolverInterface;
use Library\Support\PluginManifestCatalog;
use Platform\Model\PlatformUser;

/**
 * 平台运行菜单服务。
 *
 * 平台导航和按钮权限只读取 platform 身份域插件清单，角色授权仍保存权限编码。
 */
final class ManifestMenuService implements NodeNameResolverInterface
{
    public function findNameByNode(string $node): string
    {
        foreach ($this->rows() as $row) {
            if ((string)($row['code'] ?? '') === $node) {
                return (string)$row['name'];
            }
        }

        // 与 AuthGuardService 的兜底约定保持一致，未在清单声明的注解节点仍使用注解名称提示。
        return '未命名菜单';
    }

    public function getUserMenus(): array
    {
        $user = $this->currentUser();
        if (!$user) {
            return [];
        }

        $rows = PluginManifestCatalog::visible(
            'platform',
            array_map('strval', $user->getPermissions()),
            $user->isSuper(),
            [MenuType::MENU],
        );
        $tree = ArrayTreeHelper::build($rows);

        return $this->toFrontendTree($this->normalizeTree($tree));
    }

    public function getUserHomePath(): string
    {
        return $this->resolveHomePath($this->getUserMenus());
    }

    /**
     * @return array<int, array{id:int,name:string,code:string,route:string}>
     */
    public function getPermissions(): array
    {
        $user = $this->currentUser();
        if (!$user) {
            return [];
        }

        $permissions = array_fill_keys(array_map('strval', $user->getPermissions()), true);

        return array_values(array_map(
            static fn (array $row): array => [
                'id' => (int)$row['id'],
                'name' => (string)$row['name'],
                'code' => (string)$row['code'],
                'route' => (string)($row['route'] ?? ''),
            ],
            array_filter(
                $this->rows(),
                static fn (array $row): bool => (string)($row['type'] ?? '') === MenuType::BUTTON
                    && (string)($row['code'] ?? '') !== ''
                    && ($user->isSuper() || isset($permissions['*']) || isset($permissions[(string)$row['code']])),
            ),
        ));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function rows(): array
    {
        $rows = [];
        foreach (PluginManifestCatalog::rows('platform') as $row) {
            if ((int)($row['status'] ?? Status::ENABLED) !== Status::ENABLED
                || !in_array((string)($row['type'] ?? ''), [MenuType::PATH, MenuType::MENU, MenuType::BUTTON], true)) {
                continue;
            }
            $rows[(int)$row['id']] = $row;
        }

        return $rows;
    }

    private function currentUser(): ?PlatformUser
    {
        $user = user(PlatformUser::class);

        return $user instanceof PlatformUser ? $user : null;
    }

    /**
     * @param array<int, array<string, mixed>> $menus
     * @return array<int, array<string, mixed>>
     */
    private function normalizeTree(array $menus): array
    {
        return array_map(function (array $menu): array {
            $children = is_array($menu['children'] ?? null) ? $this->normalizeTree($menu['children']) : [];
            $menu['children'] = $children;
            if ((string)($menu['type'] ?? '') === MenuType::PATH && trim((string)($menu['redirect'] ?? '')) === '') {
                $menu['redirect'] = $this->resolvePreferredRedirect($children);
            }
            return $menu;
        }, $menus);
    }

    /**
     * @param array<int, array<string, mixed>> $menus
     */
    private function resolvePreferredRedirect(array $menus): string
    {
        foreach ($menus as $menu) {
            $type = (string)($menu['type'] ?? '');
            $route = trim((string)($menu['route'] ?? ''));
            if ($type !== MenuType::PATH && $route !== '') {
                return $route;
            }
            $redirect = trim((string)($menu['redirect'] ?? ''));
            if ($redirect !== '') {
                return $redirect;
            }
            if (($menu['children'] ?? []) !== []) {
                $nested = $this->resolvePreferredRedirect($menu['children']);
                if ($nested !== '') {
                    return $nested;
                }
            }
        }

        return '';
    }

    /**
     * 将清单菜单树转换为前端动态路由结构，保持路由名稳定且不暴露内部实现字段。
     *
     * @param array<int, array<string, mixed>> $menus
     * @return array<int, array<string, mixed>>
     */
    private function toFrontendTree(array $menus): array
    {
        return array_map(function (array $menu): array {
            $type = (string)($menu['type'] ?? MenuType::MENU);
            $route = trim((string)($menu['route'] ?? ''));
            $item = [
                'id' => (int)($menu['id'] ?? 0),
                'parentId' => (int)($menu['pid'] ?? 0),
                'name' => $this->routeName($route, (int)($menu['id'] ?? 0)),
                'path' => $route,
                'route' => $route,
                'component' => (string)($menu['component'] ?? ''),
                'icon' => (string)($menu['icon'] ?? ''),
                'type' => $type,
                'typeCode' => $type,
                'typeValue' => $type === MenuType::PATH ? '目录' : ($type === MenuType::BUTTON ? '按钮' : '菜单'),
                'status' => (int)($menu['status'] ?? Status::ENABLED),
                'sort' => (int)($menu['sort'] ?? 0),
                'permission' => (string)($menu['code'] ?? ''),
                'code' => (string)($menu['code'] ?? ''),
                'redirect' => (string)($menu['redirect'] ?? ''),
                'link' => (string)($menu['link'] ?? ''),
                'iframeSrc' => (string)($menu['iframe_src'] ?? ''),
                'meta' => [
                    'title' => (string)($menu['name'] ?? ''),
                    'icon' => (string)($menu['icon'] ?? ''),
                    'order' => 0 - (int)($menu['sort'] ?? 0),
                    'hideInMenu' => (bool)($menu['hide_in_menu'] ?? false),
                    'hideInBreadcrumb' => (bool)($menu['hide_in_breadcrumb'] ?? false),
                    'hideInTab' => (bool)($menu['hide_in_tab'] ?? false),
                    'keepAlive' => (bool)($menu['keep_alive'] ?? false),
                    'affixTab' => (bool)($menu['affix_tab'] ?? false),
                    'typeCode' => $type,
                    'typeValue' => $type === MenuType::PATH ? '目录' : ($type === MenuType::BUTTON ? '按钮' : '菜单'),
                ],
            ];
            if (($menu['children'] ?? []) !== []) {
                $item['children'] = $this->toFrontendTree((array)$menu['children']);
            }
            return $item;
        }, $menus);
    }

    private function routeName(string $route, int $id): string
    {
        $slug = trim((string)preg_replace('/_+/', '_', strtolower(str_replace(['/', '-', '.'], '_', trim($route, '/')))), '_');

        return $slug !== '' ? $slug : 'menu_' . $id;
    }

    private function resolveHomePath(array $menus): string
    {
        foreach ($menus as $menu) {
            $redirect = trim((string)($menu['redirect'] ?? ''));
            if ($redirect !== '') {
                return $redirect;
            }
            if ((string)($menu['typeCode'] ?? '') !== MenuType::PATH && trim((string)($menu['path'] ?? '')) !== '') {
                return (string)$menu['path'];
            }
            if (($menu['children'] ?? []) !== []) {
                $nested = $this->resolveHomePath($menu['children']);
                if ($nested !== '') {
                    return $nested;
                }
            }
        }

        return '/';
    }
}
