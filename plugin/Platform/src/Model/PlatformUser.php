<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace Platform\Model;

use Carbon\Carbon;
use Hyperf\Context\Context;
use Hyperf\Database\Model\Collection;
use Hyperf\Database\Model\Relations\BelongsToMany;
use Hyperf\Database\Model\SoftDeletes;
use Library\Constants\Status;
use Library\Constants\System;
use Library\CoreModel;
use Library\Interfaces\PlatformUserInterface;
use Platform\Service\AuthCacheService;
use Psr\SimpleCache\CacheInterface;

use function Hyperf\Config\config;

/**
 * @property int $id 主键ID
 * @property string $username 用户名；NULL 表示未设置
 * @property string $nickname 用户昵称；NULL 表示未设置
 * @property string $phone 手机号码；NULL 表示未设置
 * @property string $email 邮箱地址；NULL 表示未设置
 * @property string $avatar 用户头像；NULL 表示未设置
 * @property string $signed 个性签名；NULL 表示未设置
 * @property int $status 状态(1启用,0禁用)；NULL 表示未设置
 * @property string $remark 备注；NULL 表示未设置
 * @property string $login_ip 最后登录IP；NULL 表示未设置
 * @property string $login_time 最后登录时间；NULL 表示未设置；应用时区
 * @property int $created_by 创建者用户 ID，0 表示初始化或系统任务；关联 platform_user.id；NULL 表示未设置
 * @property int $updated_by 最后更新者用户 ID，0 表示初始化或系统任务；关联 platform_user.id；NULL 表示未设置
 * @property Carbon $created_at 创建时间；NULL 表示未设置；应用时区
 * @property Carbon $updated_at 更新时间；NULL 表示未设置；应用时区
 * @property string $deleted_at 删除时间；NULL 表示未设置；应用时区
 * @property null|Collection|PlatformRole[] $roles
 * @property array|mixed $extra 扩展数据(JSON)；NULL 表示未设置
 * @property mixed $password 密码哈希；NULL 表示未设置
 */
final class PlatformUser extends CoreModel implements PlatformUserInterface
{
    use SoftDeletes;

    /** 平台身份和授权关系只从治理库读取。 */
    protected ?string $connection = 'platform_control';

    protected array $hidden = ['password'];

    protected array $fillable = ['id', 'username', 'nickname', 'phone', 'email', 'password', 'avatar', 'signed', 'status', 'remark', 'login_ip', 'login_time', 'extra', 'created_by', 'updated_by', 'created_at', 'updated_at', 'deleted_at'];

    protected array $logRules = [
        'name' => '系统用户',
        'title' => 'username',
        'ignore' => ['password', 'extra', 'login_ip', 'login_time'],
        'fields' => [
            'username' => '用户名',
            'nickname' => '用户昵称',
            'phone' => '手机号码',
            'email' => '邮箱地址',
            'avatar' => '头像',
            'signed' => '个性签名',
            'status' => ['name' => '状态', 'values' => [Status::DISABLED => '禁用', Status::ENABLED => '启用']],
            'remark' => '备注',
        ],
    ];

    /**
     * 用户-角色关联。
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(PlatformRole::class, 'platform_user_role', 'user_id', 'role_id');
    }

    /**
     * 扩展字段写入访问器。
     */
    public function setExtraAttribute(mixed $value): string
    {
        return $this->_toJson($value, 'extra');
    }

    /**
     * 扩展字段读取访问器。
     */
    public function getExtraAttribute(mixed $value): array
    {
        return $this->_toArray($value);
    }

    /**
     * 密码写入访问器（自动哈希）。
     */
    public function setPasswordAttribute(string $value): void
    {
        $this->attributes['password'] = password_hash($value, PASSWORD_DEFAULT);
    }

    /**
     * 校验明文密码。
     */
    public function passVerify(string $pass): bool
    {
        return password_verify($pass, $this->getOriginal('password'));
    }

    /**
     * 获取用户主键 ID。
     */
    public function getId(): int
    {
        return $this->id;
    }

    /**
     * 获取用户名。
     */
    public function getName(): string
    {
        return $this->username;
    }

    /**
     * 返回平台身份域。
     */
    public function identityDomain(): string
    {
        return 'platform';
    }

    public function tenantId(): int
    {
        return 0;
    }

    public function isAvailable(): bool
    {
        return Status::isEnabled((int)$this->status) && !$this->trashed();
    }

    /** 改密立即废弃旧会话，不依赖 Token 的剩余有效期。 */
    public function loginClaims(): array
    {
        return ['platform_session_version' => hash('sha256', (string)$this->getRawOriginal('password'))];
    }

    public function isSessionTokenValid(array $claims): bool
    {
        return hash_equals($this->loginClaims()['platform_session_version'], (string)($claims['platform_session_version'] ?? ''));
    }

    public function isSuper(): bool
    {
        return $this->isAvailable() && $this->id == System::getSuperId();
    }

    /**
     * 获取用户权限节点集合。
     *
     * 优先读取请求上下文与缓存，未命中时按角色关联回源计算。
     */
    public function getPermissions(): array
    {
        if (!Status::isEnabled((int)$this->status)) {
            return [];
        }

        if ($this->isSuper()) {
            return ['*'];
        }

        $ckey = 'platform_user_permissions_' . $this->id;
        $cached = Context::get($ckey);
        if (is_array($cached)) {
            return $cached;
        }

        $cache = _once(CacheInterface::class);
        $cacheKey = _once(AuthCacheService::class)->getUserCacheKey($this->id);
        $hit = $cache->get($cacheKey);
        if (is_array($hit)) {
            Context::set($ckey, $hit);
            return $hit;
        }

        $roleIds = $this->roles()
            ->where('platform_role.status', Status::ENABLED)
            ->pluck('platform_role.id')
            ->toArray();

        if ($roleIds === []) {
            Context::set($ckey, []);
            return [];
        }

        $permissions = PlatformNode::on('platform_control')
            ->where('platform_node.status', Status::ENABLED)
            ->where('platform_node.node', 'like', 'platform.%')
            ->whereHas('roles', function ($query) use ($roleIds) {
                $query->whereIn('platform_role.id', $roleIds)
                    ->where('platform_role.status', Status::ENABLED);
            })
            ->pluck('platform_node.node')
            ->toArray();

        $permissions = array_values(array_unique(array_filter(array_map('strval', $permissions))));

        $ttl = (int)config('permission.cache_ttl', 600);
        $cache->set($cacheKey, $permissions, $ttl);
        Context::set($ckey, $permissions);

        return $permissions;
    }

    /**
     * 判断是否拥有指定权限节点。
     */
    public function hasPermission(string $permission): bool
    {
        // 身份域先于超级管理员判断，平台权限不能用于业务端。
        if (!str_starts_with($permission, 'platform.') || !Status::isEnabled((int)$this->status)) {
            return false;
        }

        if ($this->isSuper()) {
            return true;
        }

        $skey = 'platform_user_permissions_set_' . $this->id;
        $set = Context::get($skey);
        if (!is_array($set)) {
            $list = $this->getPermissions();
            $set = array_fill_keys($list, true);
            Context::set($skey, $set);
        }

        return isset($set['*']) || isset($set[$permission]);
    }
}
