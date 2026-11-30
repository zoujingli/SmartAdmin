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

use Hyperf\Context\Context;
use Hyperf\DbConnection\Db;
use Library\Constants\DataScope;
use Library\Constants\Status;
use Library\Events\Processor\ScopeProcessor;
use Library\Exception\ErrorResponseException;
use Library\Exception\NotAllowResponseException;
use Library\Service\LoginService;
use Library\Support\ModelChangeLog;
use Platform\Model\PlatformNode;
use System\Mapper\SystemRoleMapper;
use System\Model\SystemRole;
use System\Model\SystemUser;
use System\Support\SystemPermissionCatalog;

/** 动态业务角色只授予稳定节点，角色修改与相关会话失效在同一事务完成。 */
final class SystemRoleService
{
    public function __construct(private SystemRoleMapper $mapper, private SystemAuthorizationService $authorization, private LoginService $login) {}

    public function list(array $params = []): array
    {
        $result = $this->mapper->getPageList($params);
        $catalog = SystemPermissionCatalog::all();
        $roles = array_values(array_filter(
            $result['items'],
            static fn (mixed $role): bool => $role instanceof SystemRole,
        ));
        $roleIds = array_values(array_unique(array_map(
            static fn (SystemRole $role): int => (int)$role->getKey(),
            $roles,
        )));
        $nodesByRole = [];
        if ($roleIds !== []) {
            // 列表批量读取当前客户的角色节点，避免每个角色单独查询关系导致 N+1。
            $nodeRows = Db::table('system_role_node as srn')
                ->join('platform_node as pn', 'pn.id', '=', 'srn.node_id')
                ->whereIn('srn.role_id', $roleIds)
                ->where('srn.tenant_id', $this->authorization->operator()->tenantId())
                ->where('pn.status', Status::ENABLED)
                ->get(['srn.role_id', 'pn.node'])
                ->groupBy('role_id');
            foreach ($nodeRows as $roleId => $rows) {
                $nodesByRole[(int)$roleId] = array_values(array_filter(
                    $rows->pluck('node')->map(static fn (mixed $node): string => trim((string)$node))->all(),
                    static fn (string $node): bool => isset($catalog[$node]),
                ));
            }
        }
        $result['items'] = array_map(static function (SystemRole $role) use ($catalog, $nodesByRole): array {
            $data = $role->toArray();
            // 编辑表单只回显当前菜单基线中的有效节点，历史孤立关系由服务端统一隐藏。
            $data['nodes'] = SystemPermissionCatalog::withAncestors($nodesByRole[(int)$role->getKey()] ?? []);
            $data['nodeNames'] = array_values(array_map(
                static fn (string $node): string => (string)($catalog[$node]['name'] ?? $node),
                $data['nodes'],
            ));
            return $data;
        }, $result['items']);
        return $result;
    }

    public function nodes(): array
    {
        $operator = $this->authorization->operator();
        $catalog = SystemPermissionCatalog::all();
        $permissions = array_values(array_intersect($operator->getPermissions(), array_keys($catalog)));
        if ($permissions === []) {
            // 没有可授予节点时直接返回，避免把空权限集合交给查询构造器。
            return [];
        }
        $rows = PlatformNode::query()->where('status', Status::ENABLED)->whereIn('node', $permissions)
            ->get(['id', 'node', 'name', 'type'])->toArray();
        foreach ($rows as &$row) {
            // 权限节点必须按 plugin.json 中的完整编码精确匹配，历史 meta 只保留给鉴权注册，不参与授权树归属。
            $meta = $catalog[(string)$row['node']] ?? null;
            if (!is_array($meta)) {
                continue;
            }
            // 插件清单是菜单名称的权威来源，数据库注解名称只在清单名称缺失时兜底。
            $row['name'] = $meta['name'] !== '' ? $meta['name'] : (string)$row['name'];
            $row['menu_id'] = $meta['menu_id'];
            $row['menu_name'] = $meta['menu_name'];
            $row['menu_path'] = $meta['menu_path'];
            unset($row['meta']);
        }
        unset($row);
        $rows = array_values(array_filter($rows, static fn (array $row): bool => isset($row['menu_path'])));
        usort($rows, static function (array $left, array $right): int {
            $leftPath = $left['menu_path'] ?? [];
            $rightPath = $right['menu_path'] ?? [];
            foreach (array_map(null, $leftPath, $rightPath) as $pair) {
                [$leftItem, $rightItem] = $pair;
                if ($leftItem === null || $rightItem === null) {
                    break;
                }
                $sort = ((int)($rightItem['sort'] ?? 0)) <=> ((int)($leftItem['sort'] ?? 0));
                if ($sort !== 0) {
                    return $sort;
                }
                $id = ((int)($leftItem['id'] ?? 0)) <=> ((int)($rightItem['id'] ?? 0));
                if ($id !== 0) {
                    return $id;
                }
            }
            return strcmp((string)$left['node'], (string)$right['node']);
        });
        return $rows;
    }

    public function create(array $data): SystemRole
    {
        return $this->saveRole(0, $data);
    }

    public function update(int $id, array $data): SystemRole
    {
        return $this->saveRole($id, $data);
    }

    public function delete(int $id): bool
    {
        return Db::transaction(function () use ($id): bool {
            $this->authorization->lockTenant();
            $roles = $this->authorization->grantableRoles([$id], $this->authorization->operator());
            $role = $roles[0];
            if ($role->users()->exists()) {
                throw new ErrorResponseException('角色仍被业务用户使用，不能删除');
            }
            $role->nodes()->sync([]);
            return (bool)$role->delete();
        });
    }

    private function saveRole(int $id, array $data): SystemRole
    {
        $operator = $this->authorization->operator();
        return Db::transaction(function () use ($id, $data, $operator): SystemRole {
            $this->authorization->lockTenant();
            if (isset($data['tenant_id']) && (int)$data['tenant_id'] !== $operator->tenantId()) {
                throw new ErrorResponseException('请求客户与业务身份不一致');
            }
            $role = $id > 0 ? ($this->authorization->grantableRoles([$id], $operator)[0]) : null;
            $payload = _vali([
                'code.regex:/^[a-z][a-z0-9._-]{1,79}$/' => '角色编码格式无效',
                'name.filled' => '角色名称不能为空', 'name.max:100' => '角色名称最多 100 位',
                'scope.in:1,2,3,4' => '数据范围值无效', 'sort.integer' => '排序必须为整数',
                'status.in:0,1' => '状态值无效', 'remark.max:255' => '备注最多 255 位',
            ] + ($role ? [] : ['code.required' => '角色编码不能为空', 'name.required' => '角色名称不能为空']), $data);
            if ($role) {
                unset($payload['code']);
            }
            $scope = (int)($payload['scope'] ?? $role?->scope ?? DataScope::SELF);
            // 未携带 nodes 表示调用方没有授权维护能力，保留现有关系，避免读取失败时清空授权。
            $hasNodePayload = array_key_exists('nodes', $data);
            $nodes = [];
            if ($hasNodePayload) {
                // 编辑角色权限必须同时具备节点目录权限，避免仅凭角色编辑权限提交空数组清空既有授权。
                if (!$operator->hasPermission('system.role.permission')) {
                    throw new NotAllowResponseException('无权限维护角色授权');
                }
                if (!is_array($data['nodes'])) {
                    throw new ErrorResponseException('权限节点必须为数组');
                }
                if (array_filter($data['nodes'], static fn (mixed $node): bool => !is_string($node)) !== []) {
                    throw new ErrorResponseException('权限节点必须为字符串数组');
                }
                $nodes = array_values(array_unique(array_map('trim', $data['nodes'])));
                $nodes = SystemPermissionCatalog::withAncestors($nodes);
                $this->authorization->assertGrantable($nodes, $scope, $operator);
            }
            $payload['scope'] = $scope;
            $payload['updated_by'] = $operator->getId();
            if ($role) {
                $role->update($payload);
            } else {
                // 角色编码只要求在当前客户内唯一，不能把其他客户的同名编码误判为冲突。
                if (SystemRole::query()
                    ->where('tenant_id', $operator->tenantId())
                    ->where('code', $payload['code'])
                    ->exists()) {
                    throw new ErrorResponseException('角色编码已存在');
                }
                $payload += ['tenant_id' => $operator->tenantId(), 'created_by' => $operator->getId(), 'status' => Status::ENABLED];
                $role = SystemRole::query()->create($payload);
            }
            if ($hasNodePayload) {
                $old = $role->getPermissionNodes();
                $role->assignPermissionNodes($nodes);
                ModelChangeLog::recordFields($role, 'updated', [['field' => 'nodes', 'label' => '权限节点', 'old' => $old, 'new' => $nodes]]);
            }
            foreach ($role->users()->get() as $user) {
                $user->update(['extra' => SystemUser::invalidateSessionExtra($user->extra)]);
                Context::destroy(sprintf('system_user_permissions_%d_%d', $user->tenantId(), $user->getId()));
                ScopeProcessor::clearUserContext($user->getId());
                $this->login->forgetUserContext(SystemUser::class, $user->getId());
            }
            // 角色节点关系带 tenant_id 条件，fresh 预加载会丢失当前角色的租户上下文；
            // 重新读取模型后显式回填权限编码，保证更新接口响应与实际保存结果一致。
            $fresh = $role->fresh();
            $fresh->setAttribute('nodes', $fresh->getPermissionNodes());
            return $fresh;
        });
    }
}
