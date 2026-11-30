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
use Hyperf\DbConnection\Db;
use Library\Constants\Status;
use Library\CoreService;
use Library\Exception\ErrorResponseException;
use Library\Service\ReleaseDatabaseService;
use Library\Support\TenantContext;
use Library\Support\WorkspaceConnectionResolver as Route;
use Platform\Contract\TenantProvisionerInterface;
use Platform\Mapper\TenantMapper;
use Platform\Model\PlatformTenant;

/**
 * 平台客户业务。
 *
 * 负责编排和数据处理。不直接输出 HTTP 响应。
 */
final class TenantService extends CoreService
{
    public function __construct(
        protected TenantMapper $mapper,
        private readonly ?TenantProvisionerInterface $provisioner = null,
    ) {}

    /**
     * 创建租户并同步开通默认组织、管理员角色和管理员账号。
     *
     * 租户档案是全局管控数据；租户工作区数据写入新租户 ID，避免依赖数据库默认值落到未归属租户 0。
     */
    public function create(array $data): ?Model
    {
        $workspaceMode = $this->workspaceMode($data['database_mode'] ?? 'public');
        $workspaceConnection = $data['workspace_connection'] ?? null;
        unset($data['workspace_connection'], $data['workspace_revision']);
        // 独立库首次登记不会立即切换业务路由，数据库模式始终表示当前实际使用的数据源。
        $data['database_mode'] = $workspaceMode === 'independent' ? 'public' : $workspaceMode;
        $admin = $this->normalizeAdminPayload($data);

        Db::beginTransaction();
        try {
            /** @var PlatformTenant $tenant */
            $tenant = $this->mapper->create($this->filterData($data));
            TenantContext::withTenant((int)$tenant->id, fn () => TenantContext::withExplicitTenantWrite(fn () => $this->provisionTenantWorkspace($tenant, $admin)));
            if ($workspaceMode === 'independent') {
                if (!is_array($workspaceConnection)) {
                    throw new ErrorResponseException('请填写独立数据库连接信息');
                }
                // 保存配置前先验证目标连接。首次开通只登记目标，初始化和启用仍由数据管理任务完成。
                make(WorkspaceService::class)->configure((int)$tenant->id, $workspaceConnection);
            }
            Db::commit();

            return $tenant;
        } catch (\Throwable $exception) {
            Db::rollBack();
            throw $exception;
        }
    }

    /**
     * 更新租户基础资料及数据库模式。
     *
     * 数据库配置由 WorkspaceService 统一执行连接测试、版本校验和密文保存，租户表只保存当前模式。
     */
    public function update(mixed $id, array $data): bool
    {
        $hasMode = array_key_exists('database_mode', $data);
        $workspaceMode = $hasMode ? $this->workspaceMode($data['database_mode']) : null;
        $workspaceConnection = $data['workspace_connection'] ?? null;
        $workspaceRevision = (int)($data['workspace_revision'] ?? 0);
        unset($data['workspace_connection'], $data['workspace_revision']);
        if ($hasMode) {
            $data['database_mode'] = $workspaceMode;
        }

        // 切库需要等待在途请求，不能把客户编辑事务一直保持到排空结束。
        if ($hasMode && $workspaceConnection === null) {
            unset($data['database_mode']);
            $result = parent::update($id, $data);
            make(WorkspaceService::class)->setMode((int)$id, $workspaceMode, $workspaceRevision);
            return $result;
        }

        Db::beginTransaction();
        try {
            $result = parent::update($id, $data);
            if ($hasMode) {
                $workspace = make(WorkspaceService::class);
                if ($workspaceMode === 'independent') {
                    if ($workspaceConnection !== null && !is_array($workspaceConnection)) {
                        throw new ErrorResponseException('独立数据库连接格式无效');
                    }
                    if (is_array($workspaceConnection)) {
                        $workspace->configure((int)$id, $workspaceConnection, $workspaceRevision);
                        // 配置变更只登记备用独立库，保持当前公共路由，待初始化完成后由数据管理页启用。
                        if (!$workspace->settings((int)$id)['workspace_active']) {
                            PlatformTenant::query()->whereKey($id)->update(['database_mode' => 'public']);
                        }
                    } else {
                        $workspace->setMode((int)$id, 'independent', $workspaceRevision);
                    }
                } else {
                    $workspace->setMode((int)$id, 'public', $workspaceRevision);
                }
            }
            Db::commit();
            return $result;
        } catch (\Throwable $exception) {
            Db::rollBack();
            throw $exception;
        }
    }

    public function getStatistics(array $params = []): array
    {
        return $this->mapper->getStatistics($params);
    }

    public function getOptions(array $params = []): array
    {
        return $this->mapper->getNormalOptions($params);
    }

    /**
     * 修改租户状态。
     */
    public function changeStatus(int $id, mixed $status): bool
    {
        $status = (int)_vali([
            'status.value' => $status,
            'status.integer' => '状态值必须为数字',
            'status.in:1,0' => '状态值错误',
        ])['status'];

        return $this->mapper->changeStatus($id, $status);
    }

    /**
     * 校验租户运行状态；tenant_id=0 仅表示未建立上下文，不能作为有效业务租户。
     */
    public function assertTenantAvailable(int $tenantId): void
    {
        if ($tenantId <= 0) {
            throw new ErrorResponseException('租户上下文无效');
        }

        /** @var null|PlatformTenant $tenant */
        $tenant = PlatformTenant::query()->find($tenantId);
        if (!$tenant) {
            throw new ErrorResponseException('租户不存在');
        }

        if (!Status::isEnabled((int)$tenant->status)) {
            throw new ErrorResponseException('租户已被禁用');
        }

        $expiredAt = trim((string)($tenant->expired_at ?? ''));
        if ($expiredAt !== '' && strtotime($expiredAt) !== false && strtotime($expiredAt) < time()) {
            throw new ErrorResponseException('租户已过期');
        }
    }

    public function delete(array|int $ids): bool
    {
        return $this->mapper->delete(str2arr($ids));
    }

    public function delreal(array|int $ids): bool
    {
        $idArray = str2arr($ids);
        $this->assertTenantsHaveNoBusinessData($idArray);
        // 物理备份必须在公共库短事务外完成，避免长时间持有客户主体锁；删除前再锁定数据源复核绑定和任务状态。
        $drained = $this->backupWorkspacesForDeletion($idArray);
        try {
            return Db::connection('platform_control')->transaction(function () use ($idArray): bool {
                $tenantIds = array_values(array_unique(array_filter(array_map('intval', $idArray), static fn (int $id): bool => $id > TenantContext::UNSET_TENANT_ID)));
                if ($tenantIds !== []) {
                    // 与切库和改绑保持客户行到路由/数据源行的统一加锁顺序，避免删除与切换并发死锁。
                    Db::connection('platform_control')->table('platform_tenant')->whereIn('id', $tenantIds)->lockForUpdate()->get();
                }
                $this->detachWorkspaceRecords($idArray);
                $this->assertTenantsHaveNoBusinessData($idArray);
                return $this->mapper->delreal($idArray);
            });
        } finally {
            foreach ($drained as $tenantId) {
                try {
                    make(WorkspaceService::class)->endMaintenance($tenantId);
                } catch (\Throwable) {
                    error_log('客户删除后工作区排空标记恢复失败 #' . $tenantId);
                }
            }
        }
    }

    /**
     * 初始化租户默认工作区资源。
     *
     * 默认角色只负责客户管理员的权限节点，客户数据范围由 System 角色维护。
     *
     * @param array{username:string,password:string,nickname:string,phone:string,email:string} $admin
     */
    public function provisionTenantWorkspace(PlatformTenant $tenant, array $admin, ?string $verifier = null): void
    {
        if (!$this->provisioner) {
            throw new \RuntimeException('客户业务开通服务未注册');
        }

        $this->provisioner->provision($tenant, $admin, $verifier);
    }

    protected function filterData(array &$data, array $exists = []): array
    {
        foreach (['code', 'name', 'contact_name', 'contact_phone', 'contact_email', 'package_code', 'remark'] as $field) {
            if (array_key_exists($field, $data) && is_string($data[$field])) {
                $data[$field] = trim($data[$field]);
            }
        }

        if (array_key_exists('expired_at', $data) && $data['expired_at'] === '') {
            $data['expired_at'] = null;
        }

        $rules = [
            'code.filled' => '租户编码不能为空',
            'code.max:50' => '租户编码最多 50 位',
            'name.filled' => '租户名称不能为空',
            'name.max:100' => '租户名称最多 100 位',
            'contact_name.max:50' => '联系人最多 50 位',
            'contact_phone.max:30' => '联系电话最多 30 位',
            'contact_email.max:100' => '联系邮箱最多 100 位',
            'package_code.filled' => '套餐编码不能为空',
            'package_code.max:50' => '套餐编码最多 50 位',
            'expired_at.nullable' => '到期时间格式错误',
            'expired_at.date' => '到期时间格式错误',
            'status.integer' => '状态值必须为数字',
            'status.in:1,0' => '状态值错误',
            'database_mode.in:public,independent' => '数据库模式无效',
            'remark.max:255' => '备注最多 255 位',
        ];
        if ($exists === []) {
            $rules['code.required'] = '租户编码不能为空';
            $rules['name.required'] = '租户名称不能为空';
            $rules['package_code.default'] = 'basic';
            $rules['status.default'] = Status::ENABLED;
        }

        $data = _vali($rules, $data);
        if (isset($data['code'])) {
            $data['code'] = strtolower($data['code']);
            if (!preg_match('/^[a-z0-9][a-z0-9_-]{1,49}$/', $data['code'])) {
                throw new ErrorResponseException('客户编码须为 2 至 50 位小写字母、数字、下划线或连字符');
            }
        }
        if (array_key_exists('status', $data)) {
            $data['status'] = (int)$data['status'];
        }

        $this->ensureUniqueField('code', $data, $exists, '租户编码已存在');
        $this->ensureUniqueField('name', $data, $exists, '租户名称已存在');

        return $data;
    }

    private function workspaceMode(mixed $mode): string
    {
        $mode = (string)$mode;
        if (!in_array($mode, ['public', 'independent'], true)) {
            throw new ErrorResponseException('数据库模式无效');
        }
        return $mode;
    }

    /**
     * 租户彻底删除采用保守策略：只要任何 tenant_id 表仍存在该租户数据，就拒绝硬删并返回摘要。
     *
     * @param array<int|string, mixed> $ids
     */
    private function assertTenantsHaveNoBusinessData(array $ids): void
    {
        $tenantIds = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > TenantContext::UNSET_TENANT_ID)));
        if ($tenantIds === []) {
            return;
        }

        // 从当前 Schema 发现客户表，不再借用历史脏数据修复器或默认客户映射。
        $control = Db::connection('platform_control');
        $schema = $control->getDoctrineConnection()->createSchemaManager();
        $workspaceTables = ['platform_workspace_source', 'platform_workspace_owner', 'platform_workspace_task',
            'platform_workspace_authorization', 'platform_workspace_credential', 'platform_workspace_route'];
        $prefix = strtolower((string)$control->getTablePrefix());
        $tables = [];
        foreach ($schema->listTableNames() as $physicalTable) {
            $table = strtolower((string)$physicalTable);
            if ($prefix !== '' && str_starts_with($table, $prefix)) {
                $table = substr($table, strlen($prefix));
            }
            if (in_array($table, ['platform_logs_action', 'platform_logs_change', ...$workspaceTables], true)) {
                continue;
            }
            if ($control->getSchemaBuilder()->hasColumn($table, 'tenant_id')) {
                $tables[] = $table;
            }
        }
        $hits = [];
        foreach ($tenantIds as $tenantId) {
            foreach ($tables as $table) {
                if ($table === 'platform_tenant') {
                    continue;
                }
                $count = (int)$control->table($table)->where('tenant_id', $tenantId)->count();
                if ($count > 0) {
                    $hits[] = sprintf('tenant=%d %s:%d', $tenantId, $table, $count);
                }
                if (count($hits) >= 10) {
                    break 2;
                }
            }
        }

        if ($hits !== []) {
            throw new ErrorResponseException('租户存在业务数据，禁止彻底删除：' . implode('，', $hits));
        }
    }

    /** 删除主体前为每个独立库生成全量运行备份，备份失败时不触碰平台记录。 */
    /** @return array<int,int> 已进入排空状态的客户编号 */
    private function backupWorkspacesForDeletion(array $ids): array
    {
        $control = Db::connection('platform_control');
        if (!$control->getSchemaBuilder()->hasTable('platform_workspace_source')) {
            return [];
        }
        $tenantIds = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > TenantContext::UNSET_TENANT_ID)));
        $workspace = make(WorkspaceService::class);
        $release = make(ReleaseDatabaseService::class);
        $drained = [];
        try {
            // 公共库客户也必须先排空，避免彻底删除与正在执行的业务请求并发。
            foreach ($control->table('platform_tenant')->whereIn('id', $tenantIds)->pluck('id') as $tenantId) {
                $workspace->drainTenant((int)$tenantId);
                $drained[] = (int)$tenantId;
            }
            foreach ($control->table('platform_workspace_source')->whereIn('tenant_id', $tenantIds)->orderBy('id')->get() as $source) {
                if ((bool)$source->active || (bool)$source->maintenance) {
                    throw new ErrorResponseException(sprintf('客户 %d 的独立库仍在使用或维护中，请先切回公共库并完成任务', (int)$source->tenant_id));
                }
                if ($control->getSchemaBuilder()->hasTable('platform_workspace_task') && $control->table('platform_workspace_task')
                    ->where('source_id', $source->id)->whereIn('status', ['queued', 'running', 'recovery'])->exists()) {
                    throw new ErrorResponseException(sprintf('客户 %d 的独立库仍有未完成维护任务', (int)$source->tenant_id));
                }
                Route::maintain((int)$source->tenant_id, 'workspace_' . $source->alias, '', function () use ($workspace, $release, $source): void {
                    $workspace->physical($source);
                    if (!in_array((string)$source->state, ['unchecked', 'empty'], true)) {
                        $workspace->owner($source);
                    }
                    $report = $release->backup(withData: true, install: false, dryRun: false);
                    if ($report['skipped_tables'] !== []) {
                        throw new ErrorResponseException('独立库全量备份存在缺失数据表，不能删除客户主体');
                    }
                }, $workspace->connectionConfig($source));
            }
            return $drained;
        } catch (\Throwable $exception) {
            foreach ($drained as $tenantId) {
                $workspace->endMaintenance($tenantId);
            }
            throw $exception;
        }
    }

    /** 在最终主体删除事务内清理独立库登记、任务、一次性凭据和路由锁。 */
    private function detachWorkspaceRecords(array $ids): void
    {
        $db = Db::connection('platform_control');
        if (!$db->getSchemaBuilder()->hasTable('platform_workspace_source')) {
            return;
        }
        $tenantIds = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > TenantContext::UNSET_TENANT_ID)));
        $sources = $db->table('platform_workspace_source')->whereIn('tenant_id', $tenantIds)->lockForUpdate()->get();
        foreach ($sources as $source) {
            if ((bool)$source->active || (bool)$source->maintenance
                || ($db->getSchemaBuilder()->hasTable('platform_workspace_task') && $db->table('platform_workspace_task')->where('source_id', $source->id)->whereIn('status', ['queued', 'running', 'recovery'])->exists())) {
                throw new ErrorResponseException('独立库状态在备份后发生变化，请重新执行删除前检查');
            }
            $taskIds = $db->table('platform_workspace_task')->where('source_id', $source->id)->pluck('id')->all();
            if ($taskIds !== []) {
                $db->table('platform_workspace_authorization')->whereIn('task_id', $taskIds)->delete();
                $db->table('platform_workspace_credential')->whereIn('task_id', $taskIds)->delete();
            }
            $db->table('platform_workspace_task')->where('source_id', $source->id)->delete();
            $db->table('platform_workspace_source')->where('id', $source->id)->delete();
        }
        if ($db->getSchemaBuilder()->hasTable('platform_workspace_route')) {
            $db->table('platform_workspace_route')->whereIn('tenant_id', $tenantIds)->delete();
        }
    }

    /**
     * 标准化开通管理员字段；新增租户必须同时提供管理员账号和初始密码。
     *
     * @return array{username:string,password:string,nickname:string,phone:string,email:string}
     */
    private function normalizeAdminPayload(array $data): array
    {
        $payload = [
            'system_username' => $data['system_username'] ?? '',
            'system_password' => $data['system_password'] ?? '',
            'system_nickname' => $data['system_nickname'] ?? '租户管理员',
            'system_phone' => $data['system_phone'] ?? ($data['contact_phone'] ?? ''),
            'system_email' => $data['system_email'] ?? ($data['contact_email'] ?? ''),
        ];
        foreach (['system_username', 'system_nickname', 'system_phone', 'system_email'] as $field) {
            if (is_string($payload[$field])) {
                $payload[$field] = trim($payload[$field]);
            }
        }

        $payload = _vali([
            'system_username.required' => '租户管理员用户名不能为空',
            'system_username.max:20' => '租户管理员用户名最多 20 位',
            'system_password.required' => '租户管理员初始密码不能为空',
            'system_password.min:6' => '租户管理员初始密码至少 6 位',
            'system_password.max:255' => '租户管理员初始密码格式错误',
            'system_nickname.max:30' => '租户管理员昵称最多 30 位',
            'system_phone.max:11' => '租户管理员手机号最多 11 位',
            'system_email.max:50' => '租户管理员邮箱最多 50 位',
        ], $payload);

        $username = (string)$payload['system_username'];
        return [
            'username' => $username,
            'password' => (string)$payload['system_password'],
            'nickname' => (string)($payload['system_nickname'] ?: '租户管理员'),
            'phone' => (string)($payload['system_phone'] ?? ''),
            'email' => (string)($payload['system_email'] ?? ''),
        ];
    }
}
