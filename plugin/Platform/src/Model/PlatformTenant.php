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
use Hyperf\Database\Model\Collection;
use Hyperf\Database\Model\Relations\HasMany;
use Hyperf\Database\Model\SoftDeletes;
use Library\Constants\Status;
use Library\CoreModel;

/**
 * @property int $id 主键ID
 * @property string $code 租户编码；NULL 表示未设置
 * @property string $name 租户名称；NULL 表示未设置
 * @property string $contact_name 联系人姓名；NULL 表示未设置
 * @property string $contact_phone 联系电话；NULL 表示未设置
 * @property string $contact_email 联系邮箱；NULL 表示未设置
 * @property string $package_code 套餐编码；NULL 表示未设置
 * @property string $expired_at 到期时间；NULL 表示未设置；应用时区
 * @property int $status 状态(1启用,0禁用)；NULL 表示未设置
 * @property string $remark 备注；NULL 表示未设置
 * @property int $created_by 创建者用户 ID，0 表示初始化或系统任务；关联 platform_user.id；NULL 表示未设置
 * @property int $updated_by 最后更新者用户 ID，0 表示初始化或系统任务；关联 platform_user.id；NULL 表示未设置
 * @property string $deleted_at 删除时间；NULL 表示未设置；应用时区
 * @property Carbon $created_at 创建时间；NULL 表示未设置；应用时区
 * @property Carbon $updated_at 更新时间；NULL 表示未设置；应用时区
 * @property int $workspace_bound 已登记独立库
 * @property string $database_mode 数据库模式：公共数据库或独立数据库
 * @property string $status_text
 * @property null|Collection|PlatformTenantDomain[] $domains
 */
final class PlatformTenant extends CoreModel
{
    use SoftDeletes;

    // 治理与平台身份始终使用公共库。
    protected ?string $connection = 'platform_control';

    protected ?string $table = 'platform_tenant';

    /**
     * 可批量赋值的属性。
     */
    protected array $fillable = ['id', 'code', 'name', 'contact_name', 'contact_phone', 'contact_email', 'package_code', 'expired_at', 'status', 'remark', 'created_by', 'updated_by', 'deleted_at', 'created_at', 'updated_at', 'workspace_bound', 'database_mode'];

    protected array $logRules = [
        'name' => '租户',
        'title' => 'name',
        'fields' => [
            'code' => '租户编码',
            'name' => '租户名称',
            'contact_name' => '联系人',
            'contact_phone' => '联系电话',
            'contact_email' => '联系邮箱',
            'package_code' => '套餐编码',
            'expired_at' => '到期时间',
            'status' => ['name' => '状态', 'values' => [Status::DISABLED => '禁用', Status::ENABLED => '启用']],
            'remark' => '备注',
        ],
    ];

    /** @return HasMany<PlatformTenantDomain> */
    public function domains(): HasMany
    {
        return $this->hasMany(PlatformTenantDomain::class, 'tenant_id', 'id');
    }

    public function getStatusTextAttribute(): string
    {
        return Status::getText((int)$this->status);
    }
}
