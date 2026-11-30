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

use Carbon\Carbon;
use Hyperf\Context\Context;
use Hyperf\DbConnection\Db;
use Library\Auth\Constant\JwtTimeUtil;
use Library\Auth\Token;
use Library\Constants\Status;
use Library\Exception\ErrorResponseException;
use Library\Service\LoginService;
use Library\Service\ScopeService;
use Library\Support\TenantContext;
use Platform\Contract\BusinessUserManagementInterface;
use Platform\Model\PlatformTenant;
use Platform\Model\PlatformTenantImpersonation;
use Platform\Model\PlatformUser;
use System\Model\SystemUser;

/**
 * 平台端对业务用户的越租户治理能力。
 *
 * 该服务只接受平台用户 ID 作为操作者，业务端普通用户不能通过租户上下文伪造授权或代登录。
 */
final class SystemPlatformService implements BusinessUserManagementInterface
{
    public const HANDOFF_TTL = 60;

    public const IMPERSONATION_TTL = 1800;

    public function __construct(private readonly Token $token) {}

    /** @return array{items:list<array<string,mixed>>,pageInfo:array<string,int>} */
    public function users(int $tenantId, array $params = []): array
    {
        $this->assertTenant($tenantId);
        // System 请求没有业务租户上下文；临时恢复目标客户，只用于关系加载，
        // 返回前由 TenantContext 自动恢复平台请求原状态。
        return TenantContext::withTenant($tenantId, function () use ($tenantId, $params): array {
            $page = max(1, (int)($params['page'] ?? $params['currentPage'] ?? 1));
            $pageSize = max(1, min(100, (int)($params['pageSize'] ?? 15)));
            $query = SystemUser::query()
                ->withoutGlobalScope('tenant_id')
                ->where('tenant_id', $tenantId)
                ->withTrashed();
            $keyword = trim((string)($params['keyword'] ?? $params['username'] ?? ''));
            if ($keyword !== '') {
                $query->where(static function ($builder) use ($keyword): void {
                    $builder->where('username', 'like', '%' . $keyword . '%')
                        ->orWhere('nickname', 'like', '%' . $keyword . '%')
                        ->orWhere('phone', 'like', '%' . $keyword . '%');
                });
            }
            $total = (int)$query->count();
            $items = $query->with('roles')->orderByDesc('id')->forPage($page, $pageSize)->get()
                ->map(static function (SystemUser $user): array {
                    $data = $user->toArray();
                    $data['deleted'] = $user->trashed();
                    return $data;
                })->all();

            return [
                'items' => array_values($items),
                'pageInfo' => ['total' => $total, 'totalPage' => (int)ceil($total / $pageSize), 'currentPage' => $page],
            ];
        });
    }

    /**
     * 从平台控制端创建客户业务账号。
     *
     * 创建始终先锁客户再检查同客户用户名，保证并发创建不会绕过唯一约束；
     * `super` 只决定业务超级管理员标记，不限制客户已有超级管理员数量。
     *
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public function createUser(int $tenantId, array $data, int $operatorId): array
    {
        $this->assertPlatformOperator($operatorId);

        return TenantContext::withTenant($tenantId, fn (): array => Db::transaction(function () use ($tenantId, $data): array {
            $this->assertTenant($tenantId, true);
            $payload = _vali([
                'username.required' => '用户名不能为空',
                'username.max:80' => '用户名最多 80 位',
                'password.required' => '密码不能为空',
                'password.min:6' => '密码至少 6 位',
                'password.max:128' => '密码最多 128 位',
                'nickname.max:120' => '昵称最多 120 位',
                'identity.max:80' => '身份标签最多 80 位',
                'phone.max:30' => '手机号最多 30 位',
                'email.max:120' => '邮箱最多 120 位',
                'remark.max:255' => '备注最多 255 位',
                'status.default' => Status::ENABLED,
                'status.integer' => '状态必须为整数',
                'status.in:0,1' => '状态值无效',
                'super.default' => 0,
                'super.integer' => '超级管理员标记无效',
                'super.in:0,1' => '超级管理员标记无效',
            ], $data);
            foreach (['username', 'nickname', 'identity', 'phone', 'email', 'remark'] as $field) {
                if (isset($payload[$field]) && is_string($payload[$field])) {
                    $payload[$field] = trim($payload[$field]);
                }
            }
            if ((int)($payload['status'] ?? Status::ENABLED) !== Status::ENABLED && (int)($payload['super'] ?? 0) === 1) {
                throw new ErrorResponseException('禁用账号不能设置为超级管理员');
            }

            $username = (string)$payload['username'];
            $duplicate = SystemUser::query()->withoutGlobalScope('tenant_id')->withTrashed()
                ->where('tenant_id', $tenantId)->where('username', $username)->exists();
            if ($duplicate) {
                throw new ErrorResponseException('用户名已存在');
            }

            $user = SystemUser::query()->create([
                'tenant_id' => $tenantId,
                'username' => $username,
                'password' => (string)$payload['password'],
                'nickname' => (string)($payload['nickname'] ?? ''),
                'identity' => (string)($payload['identity'] ?? ''),
                'phone' => (string)($payload['phone'] ?? ''),
                'email' => (string)($payload['email'] ?? ''),
                'status' => (int)($payload['status'] ?? Status::ENABLED),
                'super' => (int)($payload['super'] ?? 0),
                'remark' => (string)($payload['remark'] ?? ''),
                'extra' => SystemUser::ensureSessionExtra([]),
                'created_by' => 0,
                'updated_by' => 0,
            ]);

            return $user->fresh(['roles'])->toArray();
        }));
    }

    public function grantSuperAdmin(int $tenantId, int $userId, int $operatorId): array
    {
        return $this->changeUser($tenantId, $userId, $operatorId, static function (SystemUser $user): void {
            if ($user->trashed() || !Status::isEnabled((int)$user->status)) {
                throw new ErrorResponseException('只能授予已启用的业务账号');
            }
            $user->super = 1;
        });
    }

    public function revokeSuperAdmin(int $tenantId, int $userId, int $operatorId): array
    {
        return $this->changeUser($tenantId, $userId, $operatorId, function (SystemUser $user) use ($tenantId): void {
            if ($user->trashed()) {
                throw new ErrorResponseException('业务账号已删除');
            }
            if ($user->isSuper() && $this->enabledSuperCount($tenantId) <= 1) {
                throw new ErrorResponseException('客户至少需要保留一个有效业务超级管理员');
            }
            $user->super = 0;
        });
    }

    public function restore(int $tenantId, int $userId, int $operatorId): array
    {
        return $this->changeUser($tenantId, $userId, $operatorId, static function (SystemUser $user): void {
            $user->deleted_at = null;
            $user->status = Status::ENABLED;
        });
    }

    /** 平台重置密码同样撤销旧会话，不把平台数字 ID 记作业务更新人。 */
    public function resetPassword(int $tenantId, int $userId, string $password, int $operatorId): array
    {
        if (mb_strlen($password) < 6 || mb_strlen($password) > 255) {
            throw new ErrorResponseException('密码长度须为 6 至 255 位');
        }
        return $this->changeUser($tenantId, $userId, $operatorId, static function (SystemUser $user) use ($password): void {
            if ($user->trashed()) {
                throw new ErrorResponseException('业务账号已删除');
            }
            $user->password = $password;
        });
    }

    /** @return array{credential:string,expires_at:string,ttl:int,target:array<string,mixed>} */
    public function issueHandoff(int $tenantId, int $userId, int $platformUserId): array
    {
        $operator = $this->assertPlatformOperator($platformUserId);
        return TenantContext::withTenant($tenantId, fn (): array => Db::transaction(function () use ($tenantId, $userId, $operator): array {
            $user = $this->lockUser($tenantId, $userId);
            if (!$user->isAvailable()) {
                throw new ErrorResponseException('被代登录业务账号未启用');
            }
            $credential = bin2hex(random_bytes(32));
            $handoff = PlatformTenantImpersonation::query()->create([
                'tenant_id' => $tenantId, 'target_user_id' => $userId,
                'platform_user_id' => $operator->getId(),
                'platform_fingerprint' => $operator->loginClaims()['platform_session_version'],
                'token_hash' => hash('sha256', $credential),
                'expires_at' => Carbon::now()->addSeconds(self::HANDOFF_TTL),
            ]);
            // 数据库驱动可能按字符串返回时间字段，统一经过时间工具转换后再输出。
            return ['credential' => $credential, 'expires_at' => JwtTimeUtil::timestamp($handoff->expires_at)->toIso8601String(),
                'ttl' => self::HANDOFF_TTL, 'target' => $user->toArray()];
        }));
    }

    /** 一次性消费在同一事务内完成，必须绑定已解析的客户入口。 */
    public function consumeHandoff(string $credential, ?int $requestedTenantId = null): array
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $credential) || ($requestedTenantId ?? 0) <= 0) {
            throw new ErrorResponseException('代登录凭据或客户入口无效');
        }
        return TenantContext::withTenant($requestedTenantId, fn (): array => Db::transaction(function () use ($credential, $requestedTenantId): array {
            // 与账号治理一致先锁客户，消费和账号禁用不会形成反向锁序。
            $this->assertTenant($requestedTenantId, true);
            $handoff = PlatformTenantImpersonation::query()->where('token_hash', hash('sha256', $credential))->lockForUpdate()->first();
            if (!$handoff || $handoff->used_at !== null || $handoff->revoked_at !== null || !$handoff->expires_at || JwtTimeUtil::isPast($handoff->expires_at)) {
                throw new ErrorResponseException('代登录凭据无效或已过期');
            }
            $operator = PlatformUser::query()->find((int)$handoff->platform_user_id);
            $user = SystemUser::query()->whereKey((int)$handoff->target_user_id)->lockForUpdate()->first();
            if (!$operator || !$operator->isAvailable() || !$operator->hasPermission('platform.tenant.update')
                || !hash_equals((string)$handoff->platform_fingerprint, $operator->loginClaims()['platform_session_version'])
                || !$user || !$user->isAvailable()) {
                throw new ErrorResponseException('代登录双方账号或授权已失效');
            }
            $user->fill(['extra' => SystemUser::ensureSessionExtra($user->extra)])->save();
            $handoff->fill(['used_at' => Carbon::now(), 'session_expires_at' => Carbon::now()->addSeconds(self::IMPERSONATION_TTL)])->save();
            $this->token->setScene(SystemUser::class);
            $token = $this->token->create($user->loginClaims() + [
                'uid' => $user->getId(), 'class' => SystemUser::class, 'identity_domain' => 'system', 'tenant_id' => $requestedTenantId,
                'system_impersonated' => 1, 'platform_user_id' => $operator->getId(), 'handoff_id' => (int)$handoff->id,
            ], ttl: self::IMPERSONATION_TTL)->toString();
            return [
                'token' => $token, 'user' => $user->toArray(), 'auth_user_model' => SystemUser::class,
                'impersonated' => true, 'platform_user_id' => $operator->getId(), 'handoff_id' => (int)$handoff->id,
                'ttl' => self::IMPERSONATION_TTL, 'expires_at' => JwtTimeUtil::timestamp($handoff->session_expires_at)->toIso8601String(),
            ];
        }));
    }

    /** 撤销当前代登录记录；同时使已经排队、仍带该身份链的任务失效。 */
    public function revokeHandoff(SystemUser $user, array $claims): void
    {
        if ((int)($claims['system_impersonated'] ?? 0) === 1) {
            PlatformTenantImpersonation::query()->withoutGlobalScope('tenant_id')->where('tenant_id', $user->tenantId())
                ->whereKey((int)($claims['handoff_id'] ?? 0))->where('target_user_id', $user->getId())
                ->where('platform_user_id', (int)($claims['platform_user_id'] ?? 0))->update(['revoked_at' => Carbon::now()]);
            make(LoginService::class)->forgetUserContext(SystemUser::class, $user->getId());
        }
    }

    /** 客户是所有账号治理的首锁，与业务端启停、删除采用同一锁序。 */
    private function changeUser(int $tenantId, int $userId, int $operatorId, callable $change): array
    {
        $this->assertPlatformOperator($operatorId);
        return TenantContext::withTenant($tenantId, fn (): array => Db::transaction(function () use ($tenantId, $userId, $change): array {
            $user = $this->lockUser($tenantId, $userId);
            $change($user);
            $user->fill(['extra' => SystemUser::invalidateSessionExtra($user->extra), 'updated_by' => 0])->save();
            Context::destroy(sprintf('system_user_permissions_%d_%d', $tenantId, $userId));
            make(ScopeService::class)->clearUserContext($userId);
            make(LoginService::class)->forgetUserContext(SystemUser::class, $userId);
            return $user->fresh(['roles'])->toArray();
        }));
    }

    private function assertTenant(int $tenantId, bool $lock = false): PlatformTenant
    {
        if ($tenantId <= 0) {
            throw new ErrorResponseException('客户租户无效');
        }
        /** @var null|PlatformTenant $tenant */
        $tenant = $lock ? SystemAuthorizationService::tenantForUpdate($tenantId) : PlatformTenant::query()->find($tenantId);
        if (!$tenant || !Status::isEnabled((int)$tenant->status)) {
            throw new ErrorResponseException('客户不存在或已禁用');
        }
        $expiredAt = trim((string)($tenant->expired_at ?? ''));
        if ($expiredAt !== '' && strtotime($expiredAt) !== false && strtotime($expiredAt) < time()) {
            throw new ErrorResponseException('客户已过期');
        }
        return $tenant;
    }

    private function assertPlatformOperator(int $operatorId): PlatformUser
    {
        $operator = user(PlatformUser::class);
        if (!$operator instanceof PlatformUser || $operator->getId() !== $operatorId
            || !$operator->isAvailable() || !$operator->hasPermission('platform.tenant.update')) {
            throw new ErrorResponseException('平台操作者无效或无客户治理权限');
        }
        return $operator;
    }

    private function lockUser(int $tenantId, int $userId): SystemUser
    {
        $this->assertTenant($tenantId, true);
        /** @var null|SystemUser $user */
        $user = SystemUser::query()
            ->withoutGlobalScope('tenant_id')
            ->withTrashed()
            ->where('tenant_id', $tenantId)
            ->whereKey($userId)
            ->lockForUpdate()
            ->first();
        if (!$user) {
            throw new ErrorResponseException('业务用户不存在');
        }
        return $user;
    }

    private function enabledSuperCount(int $tenantId): int
    {
        return (int)SystemUser::query()
            ->withoutGlobalScope('tenant_id')
            ->where('tenant_id', $tenantId)
            ->where('super', 1)
            ->where('status', Status::ENABLED)
            ->count();
    }
}
