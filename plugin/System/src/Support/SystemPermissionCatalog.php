<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace System\Support;

use Library\Support\PluginManifestCatalog;

/**
 * 业务权限菜单目录。
 *
 * plugin.json 是业务菜单层级的规范来源。这里把页面和按钮权限映射到完整菜单路径，
 * 供角色授权展示和服务端授权校验共同使用，避免通过权限编码前缀猜测业务分组。
 */
final class SystemPermissionCatalog
{
    /**
     * 获取全部有效业务权限节点及其菜单路径。
     *
     * @return array<string, array{
     *   id:int,
     *   node:string,
     *   name:string,
     *   type:string,
     *   menu_id:int,
     *   menu_name:string,
     *   menu_path:array<int, array{id:int,pid:int,name:string,type:string,sort:int,code:string}>
     * }>
     */
    public static function all(): array
    {
        return PluginManifestCatalog::permissions('system');
    }

    /**
     * @return array<int, string>
     */
    public static function nodeCodes(): array
    {
        return array_keys(self::all());
    }

    public static function has(string $node): bool
    {
        return isset(self::all()[trim($node)]);
    }

    /**
     * @param array<int, string> $nodes
     * @return array<int, string>
     */
    public static function filter(array $nodes): array
    {
        $catalog = self::all();

        return array_values(array_filter(
            array_map(static fn (mixed $node): string => trim((string)$node), $nodes),
            static fn (string $node): bool => isset($catalog[$node]),
        ));
    }

    /**
     * 归一化授权表单中的节点 key。
     *
     * 早期授权树曾把菜单与分组内部 key（menu:<id>、group:<key>）直接提交到角色接口。
     * 已有前端缓存或旧页面仍可能携带这些值。可解析的菜单 key 转回 plugin.json 权限编码，
     * 目录分组 key 和清单中无权限编码的目录 ID 直接丢弃，普通未知编码保留给上层校验并拒绝，
     * 避免形成第二套权限来源或误清空已有授权。
     *
     * @param array<int, string> $nodes
     * @return array<int, string>
     */
    public static function normalizeNodes(array $nodes): array
    {
        $catalog = self::all();
        $menuCodes = [];
        $declaredMenuIds = [];
        foreach (PluginManifestCatalog::rows('system') as $row) {
            $menuId = (int)($row['id'] ?? 0);
            if ($menuId > 0) {
                $declaredMenuIds[(string)$menuId] = '';
            }
        }
        foreach ($catalog as $code => $item) {
            $menuId = (int)($item['menu_id'] ?? 0);
            if ($menuId > 0) {
                $menuCodes[(string)$menuId] = $code;
                $declaredMenuIds[(string)$menuId] = $code;
            }
        }

        $normalized = [];
        foreach ($nodes as $node) {
            $node = trim((string)$node);
            if ($node === '' || str_starts_with($node, 'group:')) {
                continue;
            }
            if (preg_match('/^menu:(\d+)$/', $node, $matches) === 1) {
                $code = $menuCodes[$matches[1]] ?? null;
                if ($code !== null) {
                    $normalized[$code] = true;
                } elseif (array_key_exists($matches[1], $declaredMenuIds)) {
                    // 已声明但没有权限编码的目录只负责树形分组，不能写入角色关系。
                    continue;
                } else {
                    // 失效的旧菜单 key 不能静默变成空授权，否则可能误清除角色现有节点；
                    // 保留给上层统一校验并拒绝，便于调用方修复过期缓存或提交内容。
                    $normalized[$node] = true;
                }
                continue;
            }
            $normalized[$node] = true;
        }

        return array_keys($normalized);
    }

    /**
     * 补齐页面权限的菜单祖先。
     *
     * 目录节点不写入角色关系，但页面入口必须随按钮权限一并授权；
     * 这样直接调用角色接口时也能得到与前端树选择一致的可见路径。
     *
     * @param array<int, string> $nodes
     * @return array<int, string>
     */
    public static function withAncestors(array $nodes): array
    {
        $nodes = self::normalizeNodes($nodes);
        $catalog = self::all();

        $result = [];
        foreach ($nodes as $node) {
            $node = trim($node);
            if ($node === '' || $node === '*') {
                if ($node !== '') {
                    $result[$node] = true;
                }
                continue;
            }
            if (!isset($catalog[$node])) {
                $result[$node] = true;
                continue;
            }
            foreach ($catalog[$node]['menu_path'] as $path) {
                $pathCode = trim((string)($path['code'] ?? ''));
                if ($pathCode !== '' && isset($catalog[$pathCode])) {
                    $result[$pathCode] = true;
                }
            }
        }

        return array_keys($result);
    }
}
