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
use Library\Constants\Status;
use Platform\Contract\TenantProvisionerInterface;
use Platform\Event\TenantProvisioned;
use Platform\Model\PlatformNode;
use Platform\Model\PlatformTenant;
use Psr\EventDispatcher\EventDispatcherInterface;
use System\Model\SystemRole;
use System\Model\SystemUser;
use System\Support\SystemPermissionCatalog;

/**
 * 客户业务工作区初始化。
 *
 * System 持有业务账号、组织和角色表，因此由 System 实现 Platform 定义的开通合同。
 */
final class SystemTenantProvisionerService implements TenantProvisionerInterface
{
    public function __construct(
        private readonly SystemUiConfigService $ui,
        private readonly EventDispatcherInterface $events,
    ) {}

    /**
     * @param array{username:string,password:string,nickname:string,phone:string,email:string} $admin
     */
    public function provision(PlatformTenant $tenant, array $admin, ?string $verifier = null): void
    {
        $tenantId = (int)$tenant->id;
        $now = date('Y-m-d H:i:s');
        $this->ui->initialize($tenantId);

        $deptId = (int)Db::table('system_dept')->insertGetId([
            'tenant_id' => $tenantId,
            'pid' => 0,
            // 新租户默认部门使用稳定编码，编码唯一性按租户隔离。
            'code' => 'default',
            'name' => '默认部门',
            'sort' => 1000,
            'status' => Status::ENABLED,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        /** @var SystemRole $role */
        $role = SystemRole::query()->create([
            'tenant_id' => $tenantId,
            'code' => 'system',
            'name' => '租户管理员',
            'scope' => 1,
            'sort' => 1000,
            'status' => Status::ENABLED,
            'remark' => '租户开通时自动创建的管理员角色',
            'created_by' => 0,
            'updated_by' => 0,
        ]);

        /** @var SystemUser $user */
        $user = new SystemUser([
            'tenant_id' => $tenantId,
            'username' => $admin['username'],
            'nickname' => $admin['nickname'],
            'phone' => $admin['phone'],
            'email' => $admin['email'],
            'avatar' => '',
            'signed' => '',
            'super' => 1,
            'status' => Status::ENABLED,
            'remark' => '租户开通时自动创建的管理员账号',
            'login_ip' => '',
            'login_time' => null,
            'extra' => SystemUser::ensureSessionExtra([]),
            'created_by' => 0,
            'updated_by' => 0,
        ]);

        // 异步开通传入已计算散列，普通开通继续使用密码访问器。
        if ($verifier === null) {
            $user->password = $admin['password'];
        } else {
            $user->setRawAttributes([...$user->getAttributes(), 'password' => $verifier]);
        }
        $user->save();

        Db::table('system_user_dept')->insert([
            'tenant_id' => $tenantId,
            'user_id' => (int)$user->id,
            'dept_id' => $deptId,
        ]);

        Db::table('system_user_role')->insert([
            'tenant_id' => $tenantId,
            'user_id' => (int)$user->id,
            'role_id' => (int)$role->id,
            'created_at' => $now,
        ]);

        $permissionCodes = SystemPermissionCatalog::nodeCodes();
        $nodeIds = $permissionCodes === []
            ? []
            : PlatformNode::query()
                ->withoutGlobalScope('tenant_id')
                ->where('status', Status::ENABLED)
                ->whereIn('node', $permissionCodes)
                ->pluck('id')->map(static fn (mixed $id): int => (int)$id)->all();
        foreach ($nodeIds as $nodeId) {
            Db::table('system_role_node')->insert([
                'tenant_id' => $tenantId,
                'role_id' => (int)$role->id,
                'node_id' => $nodeId,
                'created_at' => $now,
            ]);
        }

        $this->events->dispatch(new TenantProvisioned($tenantId));
    }
}
