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
use Library\Constants\Status;
use Library\CoreService;
use Library\Events\Processor\ScopeProcessor;
use Library\Exception\ErrorResponseException;
use Library\Service\LoginService;
use Library\Support\ModelChangeLog;
use Library\Support\TenantContext;
use Platform\Service\UserPreferenceService;
use System\Mapper\SystemDeptMapper;
use System\Mapper\SystemPostMapper;
use System\Mapper\SystemRoleMapper;
use System\Mapper\SystemUserMapper;
use System\Model\SystemDept;
use System\Model\SystemPost;
use System\Model\SystemUser;

/**
 * 统一业务用户编排服务。
 */
final class SystemAccountService extends CoreService
{
    public function __construct(
        protected SystemUserMapper $mapper,
        private SystemRoleMapper $roles,
        private SystemDeptMapper $depts,
        private SystemPostMapper $posts,
        private SystemAuthorizationService $authorization,
        private UserPreferenceService $preferences,
        private LoginService $login,
    ) {}

    public function getByLoginName(int $tenantId, string $loginName): ?SystemUser
    {
        return $this->mapper->getByLoginName($tenantId, $loginName);
    }

    /** 按客户和用户主键读取账号。不附加请求数据范围，查询条件与 Mapper 一致。 */
    public function getByTenantAndId(int $tenantId, int $id): ?SystemUser
    {
        return $this->mapper->getByTenantAndId($tenantId, $id);
    }

    public function ensureSessionVersion(SystemUser $user): SystemUser
    {
        $extra = SystemUser::ensureSessionExtra($user->extra);
        if ($extra !== $user->extra) {
            $user->fill(['extra' => $extra])->save();
        }
        return $user;
    }

    public function updateLastLogin(SystemUser $user, string $ip): void
    {
        $this->mapper->updateLoginTrace($user, $ip);
    }

    /** @return array<string, mixed> */
    public function profile(SystemUser $user): array
    {
        $user->loadMissing(['roles', 'departments', 'posts']);
        $claims = auth_claims();
        return [
            'userId' => (string)$user->id,
            'username' => (string)$user->username,
            'realName' => (string)($user->nickname ?: $user->username),
            'avatar' => (string)$user->avatar,
            'roles' => $user->roleCodes(),
            'role_codes' => $user->roleCodes(),
            'is_super' => $user->isSuper(),
            'tenant_id' => (int)$user->tenant_id,
            'homePath' => '/system/recovery',
            'auth_user_model' => SystemUser::class,
            'profile' => $user->toArray(),
            'departments' => $user->departments->map(static fn (SystemDept $dept): array => ['id' => (int)$dept->id, 'name' => (string)$dept->name])->values()->all(),
            'posts' => $user->posts->map(static fn (SystemPost $post): array => ['id' => (int)$post->id, 'name' => (string)$post->name])->values()->all(),
            'session_expires_at' => ($claims['exp'] ?? null) instanceof \DateTimeInterface ? $claims['exp']->getTimestamp() : (int)($claims['exp'] ?? 0),
            'impersonated' => (int)($claims['system_impersonated'] ?? 0) === 1,
            'platform_user_id' => (int)($claims['platform_user_id'] ?? 0),
            'handoff_id' => (int)($claims['handoff_id'] ?? 0),
        ];
    }

    public function list(array $params = []): array
    {
        $result = $this->mapper->getPageList($params);
        $result['items'] = array_map(fn (SystemUser $user): array => $this->profile($user), $result['items']);
        return $result;
    }

    public function create(array $data, ?SystemUser $operator = null): SystemUser
    {
        $operator = $this->authorization->operator();
        return Db::transaction(function () use ($data, $operator): SystemUser {
            $this->authorization->lockTenant();
            $payload = $data;
            $this->filterData($payload);
            $payload['tenant_id'] = $operator->tenantId();
            $payload['super'] = 0;
            $payload['extra'] = SystemUser::ensureSessionExtra([]);
            $payload['created_by'] = $payload['updated_by'] = $operator->getId();
            $user = SystemUser::query()->create($payload);
            $this->syncRelations($user, $data, $operator);
            return $user->fresh(['roles']);
        });
    }

    public function updateUser(int $id, array $data, ?SystemUser $operator = null): SystemUser
    {
        $operator = $this->authorization->operator();
        return Db::transaction(function () use ($id, $data, $operator): SystemUser {
            $this->authorization->lockTenant();
            $user = $this->mapper->lock($id);
            if (!$user) {
                throw new ErrorResponseException('业务用户不存在或无权限操作');
            }
            $this->authorization->assertManageUser($user, $operator);
            $payload = $data;
            $this->filterData($payload, $user->getAttributes());
            if (isset($payload['status'])) {
                $this->assertStatusMutation($user, (int)$payload['status'], $operator);
            }
            // 角色、部门、岗位变化也撤销旧会话，避免旧授权或数据范围继续被使用。
            if (isset($payload['password']) || isset($payload['status']) || array_intersect(['role_ids', 'dept_ids', 'post_ids'], array_keys($data))) {
                $payload['extra'] = SystemUser::invalidateSessionExtra($user->extra);
            }
            $payload['updated_by'] = $operator->getId();
            $this->syncRelations($user, $data, $operator);
            $user->update($payload);
            $this->forgetPermissionContext($user);
            return $user->fresh(['roles']);
        });
    }

    public function changeStatus(int $id, int $status): bool
    {
        $this->updateUser($id, ['status' => $status]);
        return true;
    }

    public function resetPassword(int $id, string $password, ?SystemUser $operator = null): void
    {
        $this->updateUser($id, ['password' => $password]);
    }

    public function delete(int $id): bool
    {
        $operator = $this->authorization->operator();
        return Db::transaction(function () use ($id, $operator): bool {
            $this->authorization->lockTenant();
            $user = $this->mapper->lock($id);
            if (!$user) {
                throw new ErrorResponseException('业务用户不存在或无权限操作');
            }
            $this->authorization->assertManageUser($user, $operator);
            $this->assertStatusMutation($user, Status::DISABLED, $operator);
            $user->update(['extra' => SystemUser::invalidateSessionExtra($user->extra), 'updated_by' => $operator->getId()]);
            $this->forgetPermissionContext($user);
            return (bool)$user->delete();
        });
    }

    public function updateProfile(SystemUser $user, array $input): array
    {
        $data = array_intersect_key($input, array_flip(['nickname', 'identity', 'phone', 'email', 'avatar', 'signed']));
        $this->filterData($data, $user->getAttributes());
        $user->update($data);
        return $this->profile($user);
    }

    public function updatePreferences(SystemUser $user, mixed $input): array
    {
        $preferences = $this->preferences->normalizeUiPreferencesInput($input);
        $user->update(['extra' => $this->preferences->mergeUserExtraUiPreferences($user->extra, $preferences)]);
        return $this->profile($user);
    }

    public function changeOwnPassword(SystemUser $user, string $old, string $new): void
    {
        if (!$user->passVerify($old) || mb_strlen($new) < 6 || strlen($new) > 128) {
            throw new ErrorResponseException('原密码错误或新密码长度应为 6 至 128 位');
        }
        $user->update(['password' => $new, 'extra' => SystemUser::invalidateSessionExtra($user->extra)]);
        $this->forgetPermissionContext($user);
    }

    protected function filterData(array &$data, array $exists = []): array
    {
        $tenantId = TenantContext::requireTenantId();
        if (isset($data['tenant_id']) && (int)$data['tenant_id'] !== $tenantId) {
            throw new ErrorResponseException('请求客户与业务身份不一致');
        }
        foreach (['username', 'nickname', 'identity', 'phone', 'email', 'avatar', 'signed', 'remark'] as $field) {
            if (isset($data[$field]) && is_string($data[$field])) {
                $data[$field] = trim($data[$field]);
            }
        }
        if ($exists !== []) {
            unset($data['username']);
        }
        if (($data['password'] ?? null) === '' && $exists !== []) {
            unset($data['password']);
        }
        $rules = [
            'nickname.max:120' => '姓名最多 120 位', 'identity.max:80' => '人员标签最多 80 位',
            'phone.max:30' => '电话最多 30 位', 'email.max:120' => '邮箱最多 120 位',
            'avatar.max:500' => '头像地址过长', 'signed.max:255' => '签名最多 255 位', 'remark.max:255' => '备注最多 255 位',
            'password.min:6' => '密码至少 6 位', 'password.max:128' => '密码最多 128 位',
            'status.integer' => '状态必须为整数', 'status.in:0,1' => '状态值无效',
        ];
        if ($exists === []) {
            $rules += ['username.required' => '用户名不能为空', 'username.max:80' => '用户名最多 80 位', 'password.required' => '密码不能为空', 'status.default' => Status::ENABLED];
        }
        $data = _vali($rules, $data);
        $this->ensureUniqueField('username', $data, $exists, '用户名已存在');
        return $data;
    }

    private function syncRelations(SystemUser $user, array $data, SystemUser $operator): void
    {
        foreach (['role_ids' => ['roles', $this->roles, '角色'], 'dept_ids' => ['departments', $this->depts, '部门'], 'post_ids' => ['posts', $this->posts, '岗位']] as $field => [$relation, $mapper, $label]) {
            if (!array_key_exists($field, $data)) {
                continue;
            }
            if (!is_array($data[$field])) {
                throw new ErrorResponseException($label . '必须为 ID 数组');
            }
            $ids = array_values(array_unique(array_map('intval', $data[$field])));
            $models = $field === 'role_ids' ? $this->authorization->grantableRoles($ids, $operator) : $mapper->getOperationModels($ids);
            if (count($models) !== count($ids)) {
                throw new ErrorResponseException('存在不属于当前客户或无权限分配的' . $label);
            }
            $old = $user->{$relation}()->pluck($mapper->getModel()->qualifyColumn('name'))->all();
            $user->{$relation}()->sync(array_fill_keys($ids, ['tenant_id' => $operator->tenantId()]));
            ModelChangeLog::recordFields($user, 'updated', [[
                'field' => $relation, 'label' => $label, 'old' => $old,
                'new' => array_map(static fn ($model): string => (string)$model->name, $models),
            ]]);
            $user->unsetRelation($relation);
        }
    }

    private function assertStatusMutation(SystemUser $user, int $status, SystemUser $operator): void
    {
        if ($status !== Status::DISABLED) {
            return;
        }
        if ($user->getId() === $operator->getId()) {
            throw new ErrorResponseException('不能禁用或删除当前登录账号');
        }
        if ((int)$user->super === 1 && Status::isEnabled((int)$user->status)
            && SystemUser::query()->where('super', 1)->where('status', Status::ENABLED)->count() <= 1) {
            throw new ErrorResponseException('客户至少需要保留一个有效业务超级管理员');
        }
    }

    private function forgetPermissionContext(SystemUser $user): void
    {
        Context::destroy(sprintf('system_user_permissions_%d_%d', $user->tenantId(), $user->getId()));
        ScopeProcessor::clearUserContext($user->getId());
        $this->login->forgetUserContext(SystemUser::class, $user->getId());
    }
}
