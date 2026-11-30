<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace Tests\Support;

use Hyperf\Database\Model\Relations\BelongsToMany;
use Library\CoreModel;
use Library\Interfaces\RbacUserInterface;

/** 公共包自包含身份夹具；不得依赖宿主插件或读取业务数据库。 */
final class RbacTestUser extends CoreModel implements RbacUserInterface
{
    public int $serializations = 0;

    protected array $fillable = ['id', 'tenant_id', 'username', 'status', 'identity_type', 'super'];

    public function getId(): int
    {
        return (int)$this->id;
    }

    public function getName(): string
    {
        return (string)$this->username;
    }

    public function isSuper(): bool
    {
        return (bool)$this->super;
    }

    public function identityDomain(): string
    {
        return (string)($this->identity_type ?? 'system');
    }

    public function tenantId(): int
    {
        return (int)$this->tenant_id;
    }

    public function isAvailable(): bool
    {
        return (int)$this->status === 1;
    }

    public function getPermissions(): array
    {
        return [];
    }

    public function hasPermission(string $permission): bool
    {
        return false;
    }

    public function roles(): BelongsToMany
    {
        throw new \LogicException('身份快照不得读取角色关系');
    }

    public function depts(): BelongsToMany
    {
        throw new \LogicException('身份快照不得读取部门关系');
    }

    public function toArray(): array
    {
        ++$this->serializations;
        return parent::toArray();
    }
}
