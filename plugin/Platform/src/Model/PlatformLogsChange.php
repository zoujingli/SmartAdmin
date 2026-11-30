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
use Library\Interfaces\AuditLogModelInterface;

/**
 * @property int $id 主键ID
 * @property string $identity_type 归属身份域，platform 平台、system 业务、anonymous 未认证事件
 * @property int $tenant_id 客户 ID；identity_type=platform/anonymous 时为 0，system 时必须为正数
 * @property int $action_id 操作日志ID；NULL 表示未设置
 * @property string $username 操作用户名；NULL 表示未设置
 * @property string $model 模型短名；NULL 表示未设置
 * @property string $table_name 业务表名；NULL 表示未设置
 * @property string $model_name 业务对象名称；NULL 表示未设置
 * @property string $record_id 业务记录ID；NULL 表示未设置
 * @property string $record_label 业务记录展示名；NULL 表示未设置
 * @property string $event 变更动作(created,updated,deleted,force_deleted,restored)；NULL 表示未设置
 * @property string $change_values 字段变化明细(JSON)；NULL 表示未设置
 * @property string $change_remark 可读变更描述；NULL 表示未设置
 * @property int $created_by 创建者用户 ID，0 表示初始化或系统任务；身份域见 identity_type；NULL 表示未设置
 * @property int $updated_by 最后更新者用户 ID，0 表示初始化或系统任务；身份域见 identity_type；NULL 表示未设置
 * @property Carbon $created_at 创建时间；NULL 表示未设置；应用时区
 * @property Carbon $updated_at 更新时间；NULL 表示未设置；应用时区
 * @property string $deleted_at 删除时间；NULL 表示未设置；应用时区
 */
final class PlatformLogsChange extends CoreModel implements AuditLogModelInterface
{
    use SoftDeletes;

    protected ?string $connection = 'platform_control';

    protected ?string $table = 'platform_logs_change';

    /**
     * 变更日志按业务对象拆分，一条记录只描述一个对象在一次操作中的字段变化。
     */
    protected array $fillable = ['id', 'identity_type', 'tenant_id', 'action_id', 'username', 'model', 'table_name', 'model_name', 'record_id', 'record_label', 'event', 'change_values', 'change_remark', 'created_by', 'updated_by', 'created_at', 'updated_at', 'deleted_at'];
}
