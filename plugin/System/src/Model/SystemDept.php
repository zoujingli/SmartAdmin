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

/**
 * @property int $id 主键ID
 * @property int $tenant_id 所属业务客户 ID，关联 system_tenant.id，必须为正数
 * @property int $pid 上级部门ID
 * @property string $code 部门编码
 * @property string $name 部门名称
 * @property int $sort 排序权重
 * @property int $status 状态(1启用,0禁用)
 * @property int $created_by 创建者用户 ID，0 表示初始化或系统任务；关联 system_user.id
 * @property int $updated_by 最后更新者用户 ID，0 表示初始化或系统任务；关联 system_user.id
 * @property Carbon $created_at 创建时间；NULL 表示未设置；应用时区
 * @property Carbon $updated_at 更新时间；NULL 表示未设置；应用时区
 * @property string $deleted_at 软删除时间；NULL 表示未设置；应用时区
 */
final class SystemDept extends CoreModel
{
    use SoftDeletes;

    protected ?string $table = 'system_dept';

    protected array $fillable = ['id', 'tenant_id', 'pid', 'code', 'name', 'sort', 'status', 'created_by', 'updated_by', 'created_at', 'updated_at', 'deleted_at'];

    protected array $casts = ['id' => 'integer', 'tenant_id' => 'integer', 'pid' => 'integer', 'sort' => 'integer', 'status' => 'integer', 'created_by' => 'integer', 'updated_by' => 'integer', 'created_at' => 'datetime', 'updated_at' => 'datetime'];
}
