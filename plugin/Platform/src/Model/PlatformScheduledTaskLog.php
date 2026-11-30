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
use Library\CoreModel;

/**
 * @property int $user_id 执行用户 ID，身份域见 identity_type；0 表示无效身份
 * @property int $platform_user_id 实际代登录平台操作者 ID；0 表示普通执行
 * @property int $handoff_id 代登录会话 ID；0 表示普通执行
 * @property int $id 主键ID
 * @property string $identity_type 归属身份域，platform 平台、system 业务、anonymous 未认证事件
 * @property int $tenant_id 客户 ID；identity_type=platform/anonymous 时为 0，system 时必须为正数
 * @property int $task_id 任务ID；NULL 表示未设置
 * @property string $owner_plugin 归属插件；NULL 表示未设置
 * @property string $owner_type 归属类型；NULL 表示未设置
 * @property int $owner_id 归属资源ID；NULL 表示未设置
 * @property string $owner_name 归属资源名称；NULL 表示未设置
 * @property string $task_code 任务编码；NULL 表示未设置
 * @property string $task_name 任务名称；NULL 表示未设置
 * @property string $trigger_type 触发方式；NULL 表示未设置
 * @property string $status 状态；NULL 表示未设置
 * @property string $message 结果消息；NULL 表示未设置
 * @property string $started_at 开始时间；NULL 表示未设置；应用时区
 * @property string $finished_at 结束时间；NULL 表示未设置；应用时区
 * @property int $duration_ms 耗时毫秒；NULL 表示未设置
 * @property Carbon $created_at 创建时间；NULL 表示未设置；应用时区
 * @property Carbon $updated_at 更新时间；NULL 表示未设置；应用时区
 * @property string $execution_key 执行标识，自动计划同一窗口唯一
 * @property string $scheduled_at 自动触发的原定执行时间
 * @property array|mixed $result 结果摘要JSON；NULL 表示未设置
 */
final class PlatformScheduledTaskLog extends CoreModel
{
    public const TRIGGER_AUTO = 'auto';

    public const TRIGGER_MANUAL = 'manual';

    protected ?string $table = 'platform_scheduled_task_log';

    protected array $fillable = ['execution_key', 'scheduled_at', 'user_id', 'platform_user_id', 'handoff_id', 'id', 'identity_type', 'tenant_id', 'task_id', 'owner_plugin', 'owner_type', 'owner_id', 'owner_name', 'task_code', 'task_name', 'trigger_type', 'status', 'message', 'result', 'started_at', 'finished_at', 'duration_ms', 'created_at', 'updated_at'];

    public function setResultAttribute(mixed $value): string
    {
        return $this->_toJson($value, 'result');
    }

    public function getResultAttribute(mixed $value): array
    {
        return $this->_toArray($value);
    }
}
