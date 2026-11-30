<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace System\Model;

use Carbon\Carbon;
use Hyperf\Context\Context;
use Hyperf\Database\Model\Collection;
use Hyperf\Database\Model\Relations\BelongsToMany;
use Hyperf\Database\Model\SoftDeletes;
use Library\Auth\Constant\JwtTimeUtil;
use Library\Constants\Status;
use Library\CoreModel;
use Library\Interfaces\RbacUserInterface;
use Library\Support\WorkspaceConnectionResolver;
use Platform\Model\PlatformTenant;
use Platform\Model\PlatformTenantImpersonation;
use Platform\Model\PlatformUser;
use System\Support\SystemPermissionCatalog;

/**
 * @property int $id 主键ID
 * @property int $tenant_id 所属业务客户 ID，关联 system_tenant.id，必须为正数
 * @property string $username 业务用户名
 * @property string $nickname 用户昵称；NULL 表示未设置
 * @property string $identity 业务人员身份标签，供项目等模块展示；NULL 表示未设置
 * @property string $phone 手机号码；NULL 表示未设置
 * @property string $email 邮箱地址；NULL 表示未设置
 * @property string $avatar 头像地址；NULL 表示未设置
 * @property string $signed 个性签名；NULL 表示未设置
 * @property int $status 状态(1启用,0禁用)
 * @property int $super 业务超级管理员(1是,0否)
 * @property string $remark 备注；NULL 表示未设置
 * @property string $login_ip 最后登录IP；NULL 表示未设置
 * @property string $login_time 最后登录时间；NULL 表示未设置；应用时区
 * @property int $created_by 创建者用户 ID，0 表示初始化或系统任务；关联 system_user.id
 * @property int $updated_by 最后更新者用户 ID，0 表示初始化或系统任务；关联 system_user.id
 * @property Carbon $created_at 创建时间；NULL 表示未设置；应用时区
 * @property Carbon $updated_at 更新时间；NULL 表示未设置；应用时区
 * @property string $deleted_at 软删除时间；NULL 表示未设置；应用时区
 * @property mixed $password 密码哈希
 * @property array|mixed $extra 扩展数据(JSON)；NULL 表示未设置
 * @property null|Collection|SystemRole[] $roles
 * @property null|Collection|SystemDept[] $departments
 * @property null|Collection|SystemPost[] $posts
 */
final class SystemUser extends CoreModel implements RbacUserInterface
{
    use SoftDeletes;

    public const SESSION_VERSION_CLAIM = 'system_session_version';

    protected ?string $table = 'system_user';

    protected array $hidden = ['password', 'deleted_at'];

    protected array $fillable = ['id', 'tenant_id', 'username', 'nickname', 'identity', 'phone', 'email', 'password', 'avatar', 'signed', 'status', 'super', 'remark', 'login_ip', 'login_time', 'extra', 'created_by', 'updated_by', 'created_at', 'updated_at', 'deleted_at'];

    protected array $casts = ['id' => 'integer', 'tenant_id' => 'integer', 'status' => 'integer', 'super' => 'integer', 'created_by' => 'integer', 'updated_by' => 'integer', 'created_at' => 'datetime', 'updated_at' => 'datetime'];

    protected array $logRules = [
        'name' => '业务用户', 'title' => 'username',
        'ignore' => ['password', 'extra', 'login_ip', 'login_time'],
        'fields' => [
            'username' => '用户名', 'nickname' => '姓名', 'phone' => '手机号', 'email' => '邮箱',
            'identity' => '人员标签', 'avatar' => '头像', 'signed' => '签名', 'remark' => '备注',
            'status' => ['name' => '状态', 'values' => [0 => '禁用', 1 => '启用']],
            'super' => ['name' => '业务超级管理员', 'values' => [0 => '否', 1 => '是']],
        ],
    ];

    /** @return BelongsToMany<SystemRole> */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(SystemRole::class, 'system_user_role', 'user_id', 'role_id')
            ->withPivot('tenant_id')
            ->wherePivot('tenant_id', (int)$this->tenant_id);
    }

    /** @return BelongsToMany<SystemDept> */
    public function departments(): BelongsToMany
    {
        return $this->belongsToMany(SystemDept::class, 'system_user_dept', 'user_id', 'dept_id')->withPivot('tenant_id');
    }

    /** 公共数据范围使用 RBAC 合同关系，接口展示沿用 departments 字段。 @return BelongsToMany<SystemDept> */
    public function depts(): BelongsToMany
    {
        return $this->departments();
    }

    /** @return BelongsToMany<SystemPost> */
    public function posts(): BelongsToMany
    {
        return $this->belongsToMany(SystemPost::class, 'system_user_post', 'user_id', 'post_id')->withPivot('tenant_id');
    }

    public function setPasswordAttribute(string $value): void
    {
        $this->attributes['password'] = password_hash($value, PASSWORD_DEFAULT);
    }

    public function passVerify(string $password): bool
    {
        return password_verify($password, (string)$this->getOriginal('password'));
    }

    public function setExtraAttribute(mixed $value): void
    {
        $this->attributes['extra'] = $this->_toJson($value, 'extra');
    }

    public function getExtraAttribute(mixed $value): array
    {
        return $this->_toArray($value);
    }

    public function getId(): int
    {
        return (int)$this->id;
    }

    public function getName(): string
    {
        return (string)$this->username;
    }

    /** @return array<string, string> */
    public function loginClaims(): array
    {
        $version = trim((string)($this->extra['session_version'] ?? ''));
        if ($version === '') {
            return [];
        }
        // 公共库沿用既有声明及后台任务指纹，独立库另外绑定本次开通代际。
        $claims = [self::SESSION_VERSION_CLAIM => $version];
        if (($generation = WorkspaceConnectionResolver::generation()) !== '') {
            $claims['workspace'] = $generation;
        }
        return $claims;
    }

    /** @return array<string, mixed> */
    public static function ensureSessionExtra(mixed $extra): array
    {
        $data = is_array($extra) ? $extra : [];
        $data['session_version'] ??= bin2hex(random_bytes(16));
        return $data;
    }

    /** @return array<string, mixed> */
    public static function invalidateSessionExtra(mixed $extra): array
    {
        $data = is_array($extra) ? $extra : [];
        $data['session_invalid_before'] = date('Y-m-d H:i:s');
        $data['session_version'] = bin2hex(random_bytes(16));
        return $data;
    }

    /** @param null|array<string, mixed> $claims */
    public function isSessionTokenValid(?array $claims = null): bool
    {
        $claims ??= auth_claims();
        $version = trim((string)($this->extra['session_version'] ?? ''));
        if (!hash_equals(WorkspaceConnectionResolver::generation(), (string)($claims['workspace'] ?? ''))
            || $version === '' || !hash_equals($version, (string)($claims[self::SESSION_VERSION_CLAIM] ?? ''))) {
            return false;
        }
        if ((int)($claims['system_impersonated'] ?? 0) !== 1) {
            return true;
        }
        // 代登录不仅校验目标账号，还校验一次性记录、平台账号、授权、改密和固定截止时间。
        $handoff = PlatformTenantImpersonation::query()->withoutGlobalScope('tenant_id')
            ->where('tenant_id', $this->tenantId())->where('target_user_id', $this->getId())
            ->where('platform_user_id', (int)($claims['platform_user_id'] ?? 0))->find((int)($claims['handoff_id'] ?? 0));
        if (!$handoff || $handoff->used_at === null || $handoff->revoked_at !== null
            || !$handoff->session_expires_at || JwtTimeUtil::isPast($handoff->session_expires_at)) {
            return false;
        }
        $operator = PlatformUser::query()->find((int)$handoff->platform_user_id);
        return $operator && $operator->isAvailable() && $operator->hasPermission('platform.tenant.update')
            && hash_equals((string)$handoff->platform_fingerprint, $operator->loginClaims()['platform_session_version']);
    }

    public function identityDomain(): string
    {
        return 'system';
    }

    public function tenantId(): int
    {
        return (int)$this->tenant_id;
    }

    public function isAvailable(): bool
    {
        if (!Status::isEnabled((int)$this->status) || $this->trashed() || $this->tenantId() <= 0) {
            return false;
        }
        $tenant = PlatformTenant::query()->find($this->tenantId());
        if (!$tenant || !Status::isEnabled((int)$tenant->status)) {
            return false;
        }
        $expiry = $tenant->expired_at;
        return $expiry === null || $expiry === '' || strtotime((string)$expiry) >= time();
    }

    public function isSuper(): bool
    {
        return Status::isEnabled((int)$this->status)
            && (int)$this->tenant_id > 0
            && (int)$this->super === 1;
    }

    /** @return array<int, string> */
    public function roleCodes(): array
    {
        $roles = $this->relationLoaded('roles') ? $this->roles : $this->roles()->get();
        return $roles->filter(static fn (SystemRole $role): bool => Status::isEnabled((int)$role->status))
            ->pluck('code')->map(static fn (mixed $value): string => (string)$value)->unique()->values()->all();
    }

    /** @return array<int, string> */
    public function getPermissions(): array
    {
        if (!Status::isEnabled((int)$this->status) || $this->tenantId() <= 0) {
            return [];
        }
        $key = sprintf('system_user_permissions_%d_%d', $this->tenantId(), $this->getId());
        if (is_array($cached = Context::get($key))) {
            return $cached;
        }
        $catalog = SystemPermissionCatalog::nodeCodes();
        if ($catalog === []) {
            Context::set($key, []);
            return [];
        }
        if ($this->isSuper()) {
            // 业务超级管理员的全量权限以 system 域 plugin.json 为准，不因开发库尚未完成节点同步而失去既有访问能力。
            Context::set($key, $catalog);
            return $catalog;
        }
        // 角色权限读取统一复用 SystemRole 的客户条件、启用状态和祖先补齐逻辑，
        // 避免历史按钮-only 关系绕过菜单祖先，也避免用二次 node_id 查询丢失租户条件。
        $permissions = [];
        foreach ($this->roles()->where('system_role.status', Status::ENABLED)->get() as $role) {
            foreach ($role->getPermissionNodes() as $permission) {
                $permissions[$permission] = true;
            }
        }
        $permissions = array_keys($permissions);
        Context::set($key, $permissions);
        return $permissions;
    }

    public function baseName(): string
    {
        return trim((string)$this->nickname) ?: (trim((string)$this->username) ?: '-');
    }

    public function identityText(): string
    {
        return trim((string)$this->identity);
    }

    public function displayName(): string
    {
        $name = $this->baseName();
        $identity = $this->identityText();
        return $identity !== '' && $name !== '-' ? sprintf('%s(%s)', $name, $identity) : $name;
    }

    public function hasPermission(string $permission): bool
    {
        // 会话校验由认证入口执行；业务人员资格查询不能使用操作者的 Token 校验目标人员。
        if (!SystemPermissionCatalog::has(trim($permission))
            || !Status::isEnabled((int)$this->status) || (int)$this->tenant_id <= 0) {
            return false;
        }
        return in_array($permission, $this->getPermissions(), true);
    }

    public function toArray(): array
    {
        $data = parent::toArray();
        if (isset($data['extra']) && is_array($data['extra'])) {
            unset($data['extra']['session_version'], $data['extra']['session_invalid_before']);
        }
        $data['role_codes'] = $this->roleCodes();
        $data['base_name'] = $this->baseName();
        $data['identity_text'] = $this->identityText();
        $data['display_name'] = $this->displayName();
        return $data;
    }
}
