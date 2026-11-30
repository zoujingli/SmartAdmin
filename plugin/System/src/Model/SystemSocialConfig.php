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
use Hyperf\Database\Model\SoftDeletes;
use Library\CoreModel;
use System\Support\SystemSocialSecret;

/**
 * @property int $id 主键ID
 * @property int $tenant_id 所属业务客户 ID
 * @property string $provider 平台标识(dingtalk/wechat/qq)
 * @property string $product_type 平台产品类型
 * @property string $name 配置名称
 * @property int $status 状态(1启用,0禁用)
 * @property string $client_id 客户端 ID 或应用 ID
 * @property string $corp_id 钉钉组织 ID
 * @property string $scope OAuth 授权范围
 * @property string $base_url 业务入口地址
 * @property int $created_by 创建者
 * @property int $updated_by 更新者
 * @property Carbon $created_at 创建时间
 * @property Carbon $updated_at 更新时间
 * @property string $deleted_at 软删除时间
 * @property array|mixed $extra 平台扩展配置 JSON
 * @property string $client_secret 客户端密钥密文
 */
final class SystemSocialConfig extends CoreModel
{
    use SoftDeletes;

    protected ?string $table = 'system_social_config';

    protected array $fillable = ['id', 'tenant_id', 'provider', 'product_type', 'name', 'status', 'client_id', 'client_secret', 'corp_id', 'scope', 'base_url', 'extra', 'created_by', 'updated_by', 'created_at', 'updated_at', 'deleted_at'];

    protected array $casts = ['id' => 'integer', 'tenant_id' => 'integer', 'status' => 'integer', 'created_by' => 'integer', 'updated_by' => 'integer', 'created_at' => 'datetime', 'updated_at' => 'datetime'];

    protected array $hidden = ['client_secret', 'deleted_at'];

    public function setExtraAttribute(mixed $value): void
    {
        $this->attributes['extra'] = $this->_toJson(is_array($value) ? $value : [], 'extra');
    }

    public function getExtraAttribute(mixed $value): array
    {
        return $this->_toArray($value);
    }

    public function getClientSecretAttribute(mixed $value): string
    {
        return SystemSocialSecret::mask((string)$value);
    }
}
