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
 * @property string $identity_type 归属身份域，platform 平台、system 业务、anonymous 未认证事件
 * @property int $tenant_id 客户 ID；identity_type=platform/anonymous 时为 0，system 时必须为正数
 * @property string $owner_plugin 归属插件；NULL 表示未设置
 * @property string $owner_type 归属类型；NULL 表示未设置
 * @property int $owner_id 归属资源ID；NULL 表示未设置
 * @property string $owner_name 归属资源名称；NULL 表示未设置
 * @property string $code 任务编码；NULL 表示未设置
 * @property string $name 任务名称；NULL 表示未设置
 * @property string $group_name 任务分组；NULL 表示未设置
 * @property string $schedule_type 周期类型；NULL 表示未设置
 * @property int $timeout 超时时间秒；NULL 表示未设置
 * @property string $next_run_at 下次执行时间；NULL 表示未设置；应用时区
 * @property string $last_run_at 最后执行时间；NULL 表示未设置；应用时区
 * @property string $last_status 最后执行状态；NULL 表示未设置
 * @property string $last_message 最后执行消息；NULL 表示未设置
 * @property int $running 是否执行中；NULL 表示未设置
 * @property string $locked_until 锁过期时间；NULL 表示未设置；应用时区
 * @property string $lock_token 执行锁令牌；NULL 表示未设置
 * @property int $status 状态(1启用,0禁用)；NULL 表示未设置
 * @property string $remark 备注；NULL 表示未设置
 * @property int $created_by 创建者用户 ID，0 表示初始化或系统任务；身份域见 identity_type；NULL 表示未设置
 * @property int $updated_by 最后更新者用户 ID，0 表示初始化或系统任务；身份域见 identity_type；NULL 表示未设置
 * @property Carbon $created_at 创建时间；NULL 表示未设置；应用时区
 * @property Carbon $updated_at 更新时间；NULL 表示未设置；应用时区
 * @property string $deleted_at 删除时间；NULL 表示未设置；应用时区
 * @property array|mixed $execution_identity 执行者身份快照，含用户模型、用户及客户 ID、会话指纹和代登录链；NULL 时禁止执行，不保存凭据
 * @property array|mixed $schedule_config 周期配置JSON；NULL 表示未设置
 * @property array|mixed $params 执行参数JSON；NULL 表示未设置
 */
final class PlatformScheduledTask extends CoreModel
{
    use SoftDeletes;

    public const STATUS_SUCCESS = 'success';

    public const STATUS_FAILED = 'failed';

    public const STATUS_RUNNING = 'running';

    public const STATUS_PENDING = 'pending';

    /** 领取事务创建的执行记录，仅在当前调用中传递。 */
    public ?PlatformScheduledTaskLog $claimedLog = null;

    protected ?string $table = 'platform_scheduled_task';

    protected array $fillable = ['execution_identity', 'id', 'identity_type', 'tenant_id', 'owner_plugin', 'owner_type', 'owner_id', 'owner_name', 'code', 'name', 'group_name', 'schedule_type', 'schedule_config', 'params', 'timeout', 'next_run_at', 'last_run_at', 'last_status', 'last_message', 'running', 'locked_until', 'lock_token', 'status', 'remark', 'created_by', 'updated_by', 'created_at', 'updated_at', 'deleted_at'];

    protected array $hidden = ['deleted_at', 'execution_identity', 'lock_token'];

    protected array $logRules = [
        'name' => '定时任务',
        'title' => 'name',
        'fields' => [
            'name' => '任务名称',
            'owner_plugin' => '归属插件',
            'owner_type' => '归属类型',
            'owner_id' => '归属资源ID',
            'owner_name' => '归属资源',
            'code' => '任务编码',
            'schedule_type' => '周期类型',
            'schedule_config' => '周期配置',
            'params' => '执行参数',
            'next_run_at' => '下次执行时间',
            'status' => ['name' => '状态', 'values' => [Status::DISABLED => '禁用', Status::ENABLED => '启用']],
            'remark' => '备注',
        ],
    ];

    public function setExecutionIdentityAttribute(mixed $value): string
    {
        return $this->_toJson($value, 'execution_identity');
    }

    public function getExecutionIdentityAttribute(mixed $value): array
    {
        return $this->_toArray($value);
    }

    public function setScheduleConfigAttribute(mixed $value): string
    {
        return $this->_toJson($value, 'schedule_config');
    }

    public function getScheduleConfigAttribute(mixed $value): array
    {
        return $this->_toArray($value);
    }

    public function setParamsAttribute(mixed $value): string
    {
        return $this->_toJson($value, 'params');
    }

    public function getParamsAttribute(mixed $value): array
    {
        return $this->_toArray($value);
    }
}
