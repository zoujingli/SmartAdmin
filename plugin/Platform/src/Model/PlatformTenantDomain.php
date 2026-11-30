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
use Library\Constants\Status;
use Library\CoreModel;

/**
 * @property int $id 主键ID
 * @property int $tenant_id 所属业务客户 ID，关联 platform_tenant.id，必须为正数
 * @property string $domain 标准化域名(不含协议和端口)
 * @property string $type 域名类型(custom自定义,subdomain子域名)
 * @property int $primary_domain 是否主入口域名(1是,0否)
 * @property int $status 状态(1启用,0禁用)
 * @property string $remark 备注；NULL 表示未设置
 * @property int $created_by 创建者用户 ID，0 表示初始化或系统任务；关联 platform_user.id
 * @property int $updated_by 最后更新者用户 ID，0 表示初始化或系统任务；关联 platform_user.id
 * @property Carbon $created_at 创建时间；NULL 表示未设置；应用时区
 * @property Carbon $updated_at 更新时间；NULL 表示未设置；应用时区
 * @property string $deleted_at 软删除时间；NULL 表示未设置；应用时区
 * @property string $status_text
 */
final class PlatformTenantDomain extends CoreModel
{
    use SoftDeletes;

    // 治理与平台身份始终使用公共库。
    protected ?string $connection = 'platform_control';

    protected ?string $table = 'platform_tenant_domain';

    protected array $fillable = ['id', 'tenant_id', 'domain', 'type', 'primary_domain', 'status', 'remark', 'created_by', 'updated_by', 'created_at', 'updated_at', 'deleted_at'];

    protected array $casts = ['id' => 'integer', 'tenant_id' => 'integer', 'primary_domain' => 'integer', 'status' => 'integer', 'created_by' => 'integer', 'updated_by' => 'integer', 'created_at' => 'datetime', 'updated_at' => 'datetime'];

    // 客户是被治理对象，修改人始终是平台人员；不能把平台 ID 写成业务用户 ID。
    protected array $logRules = [
        'name' => '客户域名', 'title' => 'domain', 'identity_domain' => 'platform',
        'fields' => ['domain' => '域名', 'type' => ['name' => '类型', 'values' => ['custom' => '独立域名', 'subdomain' => '子域名']],
            'primary_domain' => ['name' => '主域名', 'values' => [0 => '否', 1 => '是']],
            'status' => ['name' => '状态', 'values' => [0 => '禁用', 1 => '启用']]],
    ];

    public function getStatusTextAttribute(): string
    {
        return Status::getText((int)$this->status);
    }
}
