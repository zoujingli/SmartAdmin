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
use Hyperf\Database\Model\SoftDeletes;
use Library\CoreModel;

/**
 * @property int $id 主键ID
 * @property int $tenant_id 所属业务客户 ID，关联 platform_tenant.id，必须为正数
 * @property int $target_user_id 被代登录的业务用户ID，关联system_user.id
 * @property int $platform_user_id 发起代登录的平台用户ID，关联platform_user.id
 * @property string $token_hash 一次性交接凭据SHA-256摘要，不保存原始凭据
 * @property Carbon $expires_at 交接凭据失效时间，签发后默认60秒；应用时区
 * @property Carbon $used_at 交接凭据消费时间，非空后不可重放；NULL 表示未设置；应用时区
 * @property Carbon $created_at 创建时间；NULL 表示未设置；应用时区
 * @property Carbon $updated_at 更新时间；NULL 表示未设置；应用时区
 * @property Carbon $deleted_at 软删除时间；NULL 表示未设置；应用时区
 * @property Carbon $session_expires_at 代登录会话截止时间，NULL 表示尚未消费；应用时区
 * @property Carbon $revoked_at 主动撤销时间，NULL 表示未撤销；应用时区
 * @property string $platform_fingerprint 平台操作者会话指纹 SHA-256，改密后失效
 */
final class PlatformTenantImpersonation extends CoreModel
{
    use SoftDeletes;

    protected ?string $table = 'platform_tenant_impersonation';

    protected array $fillable = ['id', 'tenant_id', 'target_user_id', 'platform_user_id', 'token_hash', 'expires_at', 'used_at', 'created_at', 'updated_at', 'deleted_at', 'session_expires_at', 'revoked_at', 'platform_fingerprint'];

    protected array $hidden = ['token_hash', 'platform_fingerprint'];

    protected array $casts = ['id' => 'integer', 'tenant_id' => 'integer', 'target_user_id' => 'integer', 'platform_user_id' => 'integer', 'expires_at' => 'datetime', 'used_at' => 'datetime', 'session_expires_at' => 'datetime', 'revoked_at' => 'datetime', 'created_at' => 'datetime', 'updated_at' => 'datetime', 'deleted_at' => 'datetime'];
}
