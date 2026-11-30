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

use Hyperf\DbConnection\Db;
use Library\Constants\DataScope;
use Library\Constants\Status;
use Library\Exception\ErrorResponseException;
use Library\Exception\NotAllowResponseException;
use Library\Service\ScopeService;
use Library\Support\TenantContext;
use Library\Support\WorkspaceConnectionResolver;
use Platform\Model\PlatformNode;
use Platform\Model\PlatformTenant;
use System\Mapper\SystemRoleMapper;
use System\Model\SystemRole;
use System\Model\SystemUser;
use System\Support\SystemPermissionCatalog;

/** 业务授权边界：角色、数据范围与账号治理共用一份校验及客户首锁。 */
final class SystemAuthorizationService
{
    public function __construct(private SystemRoleMapper $roles, private ScopeService $scopes) {}

    public function operator(): SystemUser
    {
        $user = user(SystemUser::class);
        if (!$user instanceof SystemUser || $user->tenantId() !== TenantContext::requireTenantId()) {
            throw new NotAllowResponseException('业务登录身份无效');
        }
        return $user;
    }

    /** 必须在事务内调用；先锁客户再锁账号，统一串行化最后超管与组织层级变更。 */
    public function lockTenant(): PlatformTenant
    {
        $tenant = self::tenantForUpdate(TenantContext::requireTenantId());
        if (!$tenant || !Status::isEnabled((int)$tenant->status)
            || ($tenant->expired_at !== null && (string)$tenant->expired_at !== '' && strtotime((string)$tenant->expired_at) < time())) {
            throw new ErrorResponseException('客户不存在、已禁用或已过期');
        }
        return $tenant;
    }

    /** 客户侧和平台侧账号治理共用同一首锁，调用者必须已在业务工作区开启事务。 */
    public static function tenantForUpdate(int $tenantId): ?PlatformTenant
    {
        $tenant = PlatformTenant::query()->whereKey($tenantId);
        if (WorkspaceConnectionResolver::pool() === 'default') {
            return $tenant->lockForUpdate()->first();
        }
        // 公共客户资料使用治理连接，无法串行化独立业务库事务。归属行缺失时拒绝变更。
        $owner = Db::table('platform_workspace_owner')->where('id', 1)->where('tenant_id', $tenantId)->lockForUpdate()->first();
        if (!$owner) {
            throw new ErrorResponseException('独立库归属与当前客户不一致');
        }
        return $tenant->first();
    }

    /** @return list<SystemRole> */
    public function grantableRoles(array $ids, SystemUser $operator): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $roles = [];
        foreach ($ids as $id) {
            $role = $this->roles->read($id);
            if (!$role instanceof SystemRole || (int)$role->tenant_id !== $operator->tenantId()) {
                throw new ErrorResponseException('存在不可分配的业务角色');
            }
            $this->assertGrantable($role->getPermissionNodes(), (int)$role->scope, $operator);
            $roles[] = $role;
        }
        return $roles;
    }

    public function assertGrantable(array $nodes, int $scope, SystemUser $operator): void
    {
        if (!DataScope::isValid($scope)) {
            throw new ErrorResponseException('数据范围值无效');
        }
        $catalog = SystemPermissionCatalog::all();
        $invalid = array_values(array_filter(
            $nodes,
            static fn (mixed $node): bool => !is_string($node) || !isset($catalog[$node]),
        ));
        if ($invalid !== []) {
            throw new ErrorResponseException('存在未注册或不属于业务端的权限节点', ['invalid_nodes' => $invalid]);
        }
        $registered = PlatformNode::query()->whereIn('node', $nodes)->get(['node', 'status'])->keyBy('node');
        foreach ($nodes as $node) {
            $registeredNode = $registered->get($node);
            if (!$registeredNode) {
                // plugin.json 与 platform_node 不一致时拒绝写入，提示开发环境先完成节点同步。
                throw new ErrorResponseException('权限节点尚未同步，请先执行 smart:node:sync');
            }
            if (!Status::isEnabled((int)$registeredNode->status)) {
                throw new ErrorResponseException('权限节点已停用，请先同步当前权限清单');
            }
            if (!$operator->hasPermission($node)) {
                throw new NotAllowResponseException('不能授予超出自身权限的角色');
            }
        }
        if (DataScope::strictest([$scope, $this->scopes->getUserScope($operator)]) !== $scope) {
            throw new NotAllowResponseException('不能授予超出自身的数据范围');
        }
    }

    public function assertManageUser(SystemUser $target, SystemUser $operator): void
    {
        if ($target->tenantId() !== $operator->tenantId()) {
            throw new ErrorResponseException('业务用户不属于当前客户');
        }
        if ((int)$target->super === 1 && !$operator->isSuper()) {
            throw new NotAllowResponseException('普通管理员不能维护业务超级管理员');
        }
        // 不能通过改密或清空原角色接管超出自身授权的账号。
        $this->grantableRoles($target->roles()->pluck('system_role.id')->all(), $operator);
    }
}
