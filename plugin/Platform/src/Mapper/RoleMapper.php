<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace Platform\Mapper;

use Hyperf\Database\Model\Builder;
use Hyperf\DbConnection\Db;
use Library\Constants\Status;
use Library\CoreMapper;
use Library\Support\PluginManifestCatalog;
use Platform\Model\PlatformRole;

/**
 * 平台角色数据访问。
 *
 * 负责查询、分页和数据范围，只由对应 Service 调用。不承载业务流程。
 */
final class RoleMapper extends CoreMapper
{
    /**
     * @param string $model 角色模型类
     */
    public function __construct(
        protected string $model = PlatformRole::class
    ) {}

    /**
     * 获取角色详情及用户、权限节点关联。
     */
    public function getRoleWithRelations(int $id): ?PlatformRole
    {
        $query = $this->model::with(['users', 'nodes']);

        return $this->applyDataScope($query, 'created_by')->find($id);
    }

    /**
     * 补充角色授权展示名称。
     *
     * 角色关系保存的是权限编码，列表只把当前平台 plugin.json 中声明的名称映射给前端；
     * 历史孤立编码继续显示编码本身，避免详情页静默丢失已有授权事实。
     *
     * @param array<int, mixed> $items
     * @return array<int, mixed>
     */
    public function handleListItems(array $items, array $params = []): array
    {
        $roles = array_values(array_filter(
            $items,
            static fn (mixed $item): bool => $item instanceof PlatformRole,
        ));
        if ($roles === []) {
            return $items;
        }

        $roleIds = array_values(array_unique(array_map(
            static fn (PlatformRole $role): int => (int)$role->getKey(),
            $roles,
        )));
        $nodeRows = Db::table('platform_role_node')
            ->join('platform_node', 'platform_node.id', '=', 'platform_role_node.node_id')
            ->whereIn('platform_role_node.role_id', $roleIds)
            ->get(['platform_role_node.role_id', 'platform_node.node'])
            ->groupBy('role_id');
        $names = [];
        foreach (PluginManifestCatalog::rows('platform') as $row) {
            $code = trim((string)($row['code'] ?? ''));
            if ($code !== '') {
                $names[$code] = trim((string)($row['name'] ?? '')) ?: $code;
            }
        }

        foreach ($roles as $role) {
            $nodes = $nodeRows->get((int)$role->getKey()) ?? [];
            $display = [];
            foreach ($nodes as $node) {
                $code = trim((string)($node->node ?? ''));
                if ($code === '') {
                    continue;
                }
                $display[] = $code === '*' ? '全部权限' : ($names[$code] ?? $code);
            }
            $role->setAttribute('menuNames', array_values(array_unique($display)));
        }

        return $items;
    }

    /**
     * 根据用户 ID 获取角色列表。
     */
    public function getRolesByUser(int $userId): array
    {
        $query = $this->model::whereHas('users', function ($query) use ($userId) {
            $query->where('user_id', $userId);
        });

        $query = $this->applyDataScope($query, 'created_by');

        return $query->get()->toArray();
    }

    /**
     * 根据菜单 ID 获取拥有该节点权限的角色列表。
     *
     * 菜单 ID 来自平台 plugin.json，保存关系仍按权限编码查询。
     */
    public function getRolesByMenu(int $menuId): array
    {
        $menuCode = '';
        foreach (PluginManifestCatalog::rows('platform') as $row) {
            if ((int)($row['id'] ?? 0) === $menuId) {
                $menuCode = trim((string)($row['code'] ?? ''));
                break;
            }
        }
        if ($menuCode === '') {
            return [];
        }

        $query = $this->model::whereHas('nodes', function ($query) use ($menuCode) {
            $query->where('platform_node.node', $menuCode);
        });

        $query = $this->applyDataScope($query, 'created_by');

        return $query->get()->toArray();
    }

    /**
     * 获取启用状态的角色选项。
     */
    public function getNormalOptions(array $params = []): array
    {
        $query = $this->model::where('status', Status::ENABLED);
        $query = $this->applyDataScope($query, 'created_by');

        return $query->orderBy('sort', 'desc')
            ->orderBy('id', 'desc')
            ->get(['id', 'name'])
            ->toArray();
    }

    /**
     * 获取角色统计信息。
     */
    public function getStatistics(array $params = []): array
    {
        return $this->buildStatusStatisticsSummary($params);
    }

    /**
     * 角色列表查询条件。
     */
    protected function handleSearch(Builder $query, array $params): Builder
    {
        return _query($query, $params)
            ->like('name')
            ->equal('status')
            ->dateBetween('created_at')
            ->getQuery();
    }

    /**
     * 角色列表扩展统计信息。
     */
    protected function handleListExtra(array $params = [], bool $isScope = true): array
    {
        return $this->buildStatusListExtra($params, $isScope);
    }
}
