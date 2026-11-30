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

use Hyperf\Database\Model\Model;
use Library\Constants\Status;
use Library\CoreService;
use Library\Exception\ErrorResponseException;
use Library\Exception\NotAllowResponseException;
use Library\Support\ModelChangeLog;
use Library\Support\PluginManifestCatalog;
use Platform\Mapper\RoleMapper;
use Platform\Mapper\UserMapper;
use Platform\Model\PlatformRole;

/**
 * 平台角色业务。
 *
 * 负责编排和数据处理。不直接输出 HTTP 响应。
 */
final class RoleService extends CoreService
{
    /**
     * @param RoleMapper $mapper 角色数据访问
     * @param AuthCacheService $authCache 鉴权缓存版本控制
     * @param UserMapper $users 角色关联用户查询
     */
    public function __construct(
        protected RoleMapper $mapper,
        protected AuthCacheService $authCache,
        protected UserMapper $users,
    ) {}

    /**
     * 创建角色基础信息（不接受内联权限字段）。
     */
    public function create(array $data): ?Model
    {
        $this->rejectInlinePermissionPayload($data);

        return parent::create($data);
    }

    /**
     * 更新角色基础信息（权限授权需走独立接口）。
     */
    public function update(mixed $id, array $data): bool
    {
        $this->rejectInlinePermissionPayload($data);

        return parent::update($id, $data);
    }

    /**
     * 删除角色。
     *
     * 删除前校验角色下是否仍有用户绑定，避免出现悬空授权关系。
     */
    public function delete(array|int $ids): bool
    {
        $ids = (array)$ids;
        $roles = $this->mapper->getOperationModels($ids);
        if (count($roles) !== count(array_values(array_unique(array_map('intval', $ids))))) {
            return false;
        }

        foreach ($roles as $role) {
            if ($role->users()->count() > 0) {
                throw new ErrorResponseException("角色 {$role->name} 下仍存在绑定用户，无法删除");
            }
        }

        $result = $this->mapper->delete($ids);
        $this->authCache->bumpGlobalVersion();

        return $result;
    }

    /**
     * 恢复角色并刷新全局权限缓存版本。
     */
    public function recovery(array|int $ids): bool
    {
        $result = $this->mapper->recovery((array)$ids);
        $this->authCache->bumpGlobalVersion();

        return $result;
    }

    /**
     * 彻底删除角色并刷新全局权限缓存版本。
     */
    public function delreal(array|int $ids): bool
    {
        $result = $this->mapper->delreal((array)$ids);
        $this->authCache->bumpGlobalVersion();

        return $result;
    }

    /**
     * 分配角色权限节点。
     *
     * 会校验当前操作者可授予范围，并记录节点变更日志。
     */
    public function assignNodes(int $id, array $nodes): array
    {
        $nodes = _vali([
            'nodes.value' => $nodes,
            'nodes.array' => '权限节点列表格式错误',
        ])['nodes'];

        /** @var PlatformRole $role */
        $role = $this->mapper->read($id);
        if (!$role instanceof PlatformRole) {
            throw new ErrorResponseException('角色不存在或无权限操作');
        }
        $oldNodes = $this->filterManifestPermissionNodes($role->getPermissionNodes());
        $this->assertGrantableNodes($oldNodes);
        $this->assertManifestPermissionNodes($nodes);
        // 先校验请求原始节点，再按当前授权树补齐祖先，避免被树裁剪的越权节点悄然消失。
        $this->assertGrantableNodes($nodes);
        $nodes = $this->normalizePermissionNodesWithAncestors($nodes);
        $this->assertGrantableNodes($nodes);
        $role->assignPermissionNodes($nodes);
        ModelChangeLog::recordFields($role, 'updated', [[
            'field' => 'nodes',
            'label' => '权限节点',
            'old' => $oldNodes,
            'new' => $nodes,
        ]]);
        $this->authCache->bumpGlobalVersion();

        return $role->fresh(['nodes'])->toArray();
    }

    /**
     * 获取角色已授权节点编码列表。
     */
    public function getRoleNodes(int $id): array
    {
        /** @var PlatformRole $role */
        $role = $this->mapper->read($id);
        if (!$role instanceof PlatformRole) {
            throw new ErrorResponseException('角色不存在或无权限访问');
        }

        $nodes = $this->filterManifestPermissionNodes($role->getPermissionNodes());
        $this->assertGrantableNodes($nodes);

        return $nodes;
    }

    /**
     * 获取角色绑定的用户列表.
     */
    public function getRoleUsers(int $id): array
    {
        /** @var PlatformRole $role */
        $role = $this->mapper->read($id);
        if (!$role instanceof PlatformRole) {
            throw new ErrorResponseException('角色不存在或无权限访问');
        }

        return $this->users->getUsersByRole($id);
    }

    /**
     * 获取角色下拉选项。
     */
    public function getOptions(array $params = []): array
    {
        return $this->mapper->getNormalOptions($params);
    }

    /**
     * 获取当前用户可授予的权限树。
     */
    public function getPermissionTree(): array
    {
        // 平台授权树以平台插件清单为唯一来源，运行期数据库只保存角色与节点关系。
        return $this->filterGrantableMenuTree($this->buildManifestPermissionTree());
    }

    /**
     * 获取角色统计信息。
     */
    public function getStatistics(array $params = []): array
    {
        return $this->mapper->getStatistics($params);
    }

    /**
     * 变更角色状态并触发权限缓存版本提升。
     */
    public function changeStatus(int $id, mixed $status): bool|Model|null
    {
        $status = (int)_vali([
            'status.value' => $status,
            'status.integer' => '状态值必须为数字',
            'status.in:1,0' => '状态值错误',
        ])['status'];

        $result = $this->mapper->changeStatus($id, $status);
        if ($result) {
            $this->authCache->bumpGlobalVersion();
        }

        return $result;
    }

    /**
     * 数据过滤与约束校验。
     *
     * - 平台权限只由 RBAC 节点决定，不接收数据范围字段
     * - 角色身份统一使用主键 ID，权限授权使用菜单/节点 code，不再维护单独角色 code
     * - 校验 name 唯一性
     */
    protected function filterData(array &$data, array $exists = []): array
    {
        // 平台角色属于控制面，忽略外部提交的客户归属。
        unset($data['tenant_id']);

        foreach (['name', 'remark'] as $field) {
            if (array_key_exists($field, $data) && is_string($data[$field])) {
                $data[$field] = trim($data[$field]);
            }
        }

        $rules = [
            'name.filled' => '角色名称不能为空',
            'name.max:100' => '角色名称最多 100 位',
            'sort.integer' => '排序值必须为数字',
            'status.integer' => '状态值必须为数字',
            'status.in:1,0' => '状态值错误',
            'remark.max:255' => '备注最多 255 位',
        ];
        if ($exists === []) {
            $rules['name.required'] = '角色名称不能为空';
            $rules['sort.default'] = 0;
            $rules['status.default'] = Status::ENABLED;
        }

        $data = _vali($rules, $data);
        foreach (['sort', 'status'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = (int)$data[$field];
            }
        }

        $this->ensureUniqueField('name', $data, $exists, '角色名称已存在');

        return $data;
    }

    /**
     * 阻止通过基础新增/编辑接口直接提交权限字段。
     */
    private function rejectInlinePermissionPayload(array $data): void
    {
        // 角色基础信息和权限授权分离，避免拥有新增/编辑权限的用户绕过 platform.role.assign 授权边界。
        foreach (['nodes', 'menu_ids', 'menuIds'] as $field) {
            if (array_key_exists($field, $data)) {
                throw new ErrorResponseException('角色权限请通过授权接口维护');
            }
        }
    }

    /**
     * 标准化权限节点数组：去空白、去空值、去重。
     *
     * @return array<int, string>
     */
    private function normalizePermissionNodes(array $nodes): array
    {
        return array_values(array_unique(array_filter(array_map(
            static fn (mixed $node): string => trim((string)$node),
            $nodes
        ))));
    }

    /**
     * 标准化授权节点并补齐菜单祖先权限。
     *
     * 角色保存的权限码既承担接口鉴权，也承担运行菜单树的可见路径；直接调用授权接口时如果只提交三级子节点，
     * 需要在服务层补齐当前可授权树里的有效父级 code，避免父菜单缺失导致页面入口异常。
     *
     * @return array<int, string>
     */
    private function normalizePermissionNodesWithAncestors(array $nodes): array
    {
        $nodes = $this->normalizePermissionNodes($nodes);
        if ($nodes === [] || in_array('*', $nodes, true)) {
            return $nodes;
        }

        $normalized = $this->appendAncestorPermissionNodes($nodes, $this->getPermissionTree());

        return array_keys($normalized);
    }

    /**
     * 根据角色授权树补齐已选节点的祖先 code。
     *
     * @param array<int, string> $nodes
     * @param array<int, array<string, mixed>> $tree
     * @return array<string, bool>
     */
    private function appendAncestorPermissionNodes(array $nodes, array $tree): array
    {
        $selected = array_fill_keys($nodes, true);
        $normalized = [];

        $visit = function (array $items, array $ancestorCodes = []) use (&$visit, $selected, &$normalized): void {
            foreach ($items as $item) {
                $code = trim((string)($item['code'] ?? ''));
                $nextAncestorCodes = $ancestorCodes;
                if ($code !== '') {
                    $nextAncestorCodes[] = $code;
                }

                if ($code !== '' && isset($selected[$code])) {
                    foreach ($nextAncestorCodes as $ancestorCode) {
                        $normalized[$ancestorCode] = true;
                    }
                }

                $children = is_array($item['children'] ?? null) ? $item['children'] : [];
                if ($children !== []) {
                    $visit($children, $nextAncestorCodes);
                }
            }
        };

        $visit($tree);

        return $normalized;
    }

    /**
     * 过滤历史角色中不再由平台 plugin.json 声明的孤立节点。
     *
     * 平台运行期注解节点仍保留在 platform_node 供接口鉴权使用，但不再进入角色授权表单或授权保存协议。
     *
     * @param array<int, string> $nodes
     * @return array<int, string>
     */
    private function filterManifestPermissionNodes(array $nodes): array
    {
        $known = array_fill_keys($this->getManifestPermissionCodes(), true);

        return array_values(array_unique(array_filter(
            $this->normalizePermissionNodes($nodes),
            static fn (string $node): bool => $node === '*' || isset($known[$node]),
        )));
    }

    /**
     * 拒绝未在平台 plugin.json 中声明的节点，避免角色授权形成第二套权限来源。
     *
     * @param array<int, string> $nodes
     */
    private function assertManifestPermissionNodes(array $nodes): void
    {
        $known = array_fill_keys($this->getManifestPermissionCodes(), true);
        $invalid = array_values(array_filter(
            $this->normalizePermissionNodes($nodes),
            static fn (string $node): bool => $node !== '*' && !isset($known[$node]),
        ));

        if ($invalid !== []) {
            throw new ErrorResponseException('存在未在平台插件清单声明的权限节点', ['invalid_nodes' => $invalid]);
        }
    }

    /**
     * @return array<int, string>
     */
    private function getManifestPermissionCodes(): array
    {
        return array_keys(PluginManifestCatalog::permissions('platform'));
    }

    /**
     * 校验当前用户是否能授予目标权限节点。
     * 非超级管理员不能授予 `*`，且目标节点必须全部属于当前用户已拥有的权限集合。
     *
     * @param array<int, string> $nodes
     */
    private function assertGrantableNodes(array $nodes): void
    {
        $nodes = $this->normalizePermissionNodes($nodes);
        if ($nodes === []) {
            return;
        }

        $currentUser = user();
        if (!$currentUser) {
            throw new NotAllowResponseException('无权限授予角色权限');
        }

        if ($currentUser->isSuper()) {
            return;
        }

        if (in_array('*', $nodes, true)) {
            throw new NotAllowResponseException('只有超级管理员可以授予全部权限');
        }

        $allowed = array_fill_keys(array_map('strval', $currentUser->getPermissions()), true);
        $denied = array_values(array_filter(
            $nodes,
            static fn (string $node): bool => !isset($allowed[$node])
        ));

        if ($denied !== []) {
            throw new NotAllowResponseException('存在不可授予的权限节点', ['denied_nodes' => $denied]);
        }
    }

    /**
     * 从平台域插件清单构建角色授权树。
     *
     * 页面和按钮节点保留权限编码，目录节点只承载层级和批量选择；
     * 只要某个节点声明了 platform.* 权限，就递归补齐它的清单祖先。
     *
     * @return array<int, array<string, mixed>>
     */
    private function buildManifestPermissionTree(): array
    {
        return PluginManifestCatalog::tree('platform');
    }

    /**
     * 授权树只展示当前用户可授予的节点；父级仅在有可授予子节点时保留，用于界面保持树结构。
     *
     * @param array<int, array<string, mixed>> $tree
     * @return array<int, array<string, mixed>>
     */
    private function filterGrantableMenuTree(array $tree): array
    {
        $currentUser = user();
        if (!$currentUser) {
            return [];
        }

        if ($currentUser->isSuper()) {
            return $tree;
        }

        $allowed = array_fill_keys(array_map('strval', $currentUser->getPermissions()), true);
        if (isset($allowed['*'])) {
            return $tree;
        }

        return $this->filterMenuTreeByPermissions($tree, $allowed);
    }

    /**
     * 按当前用户权限裁剪菜单树，仅保留可授予节点及其必要父级结构。
     *
     * @param array<int, array<string, mixed>> $tree
     * @param array<string, bool> $allowed
     * @return array<int, array<string, mixed>>
     */
    private function filterMenuTreeByPermissions(array $tree, array $allowed): array
    {
        $result = [];
        foreach ($tree as $item) {
            $children = is_array($item['children'] ?? null) ? $item['children'] : [];
            $item['children'] = $this->filterMenuTreeByPermissions($children, $allowed);
            $code = trim((string)($item['code'] ?? ''));
            $canGrant = $code !== '' && isset($allowed[$code]);
            if (!$canGrant) {
                $item['code'] = '';
            }

            if ($item['children'] !== [] || $canGrant) {
                $result[] = $item;
            }
        }

        return $result;
    }
}
