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
use Hyperf\Database\Model\Relations\BelongsTo;
use Library\CoreModel;

/**
 * @property int $id 主键ID
 * @property int $tenant_id 所属业务客户 ID
 * @property int $user_id 业务用户 ID
 * @property string $provider 平台标识
 * @property string $product_type 平台产品类型
 * @property string $provider_user_id 平台用户唯一标识
 * @property string $openid 微信或平台 OpenID
 * @property string $unionid 平台 UnionID
 * @property string $display_name 平台昵称
 * @property string $avatar 平台头像地址
 * @property Carbon $created_at 创建时间
 * @property Carbon $updated_at 更新时间
 * @property null|SystemUser $user
 * @property array|mixed $extra 平台原始摘要 JSON
 */
final class SystemUserSocial extends CoreModel
{
    protected ?string $table = 'system_user_social';

    protected array $fillable = ['id', 'tenant_id', 'user_id', 'provider', 'product_type', 'provider_user_id', 'openid', 'unionid', 'display_name', 'avatar', 'extra', 'created_at', 'updated_at'];

    protected array $casts = ['id' => 'integer', 'tenant_id' => 'integer', 'user_id' => 'integer', 'created_at' => 'datetime', 'updated_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(SystemUser::class, 'user_id', 'id');
    }

    public function setExtraAttribute(mixed $value): void
    {
        $this->attributes['extra'] = $this->_toJson(is_array($value) ? $value : [], 'extra');
    }

    public function getExtraAttribute(mixed $value): array
    {
        return $this->_toArray($value);
    }
}
