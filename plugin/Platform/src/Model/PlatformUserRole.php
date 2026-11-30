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

use Library\CoreModel;

/**
 * @property int $user_id 用户ID
 * @property int $role_id 角色ID
 */
final class PlatformUserRole extends CoreModel
{
    // 关联表由复合主键维护关系，不包含 created_at/updated_at 字段，避免模型保存时写入不存在列。
    public bool $timestamps = false;

    public bool $incrementing = false;

    /** 平台身份和授权关系只从治理库读取。 */
    protected ?string $connection = 'platform_control';

    protected string $primaryKey = 'user_id';

    protected ?string $table = 'platform_user_role';

    protected array $fillable = ['user_id', 'role_id'];

    protected array $casts = ['user_id' => 'integer', 'role_id' => 'integer'];
}
