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
 * @property string $username 操作用户名；NULL 表示未设置
 * @property string $method HTTP请求方法(GET,POST,PUT,DELETE等)；NULL 表示未设置
 * @property string $router 请求路由；NULL 表示未设置
 * @property string $name 操作名称；NULL 表示未设置
 * @property string $remark 操作摘要；NULL 表示未设置
 * @property string $ip 请求IP；NULL 表示未设置
 * @property string $ip_location IP归属地；NULL 表示未设置
 * @property string $os 客户端操作系统；NULL 表示未设置
 * @property string $browser 客户端浏览器；NULL 表示未设置
 * @property string $request_data 脱敏后的请求内容(JSON)；NULL 表示未设置
 * @property string $response_code 业务响应码(200成功,401未认证,403无权限,404路由不存在,500业务失败)；NULL 表示未设置
 * @property string $response_data 脱敏后的响应内容(JSON)；NULL 表示未设置
 * @property int $created_by 创建者用户 ID，0 表示初始化或系统任务；身份域见 identity_type；NULL 表示未设置
 * @property int $updated_by 最后更新者用户 ID，0 表示初始化或系统任务；身份域见 identity_type；NULL 表示未设置
 * @property Carbon $created_at 创建时间；NULL 表示未设置；应用时区
 * @property Carbon $updated_at 更新时间；NULL 表示未设置；应用时区
 * @property string $deleted_at 删除时间；NULL 表示未设置；应用时区
 * @property int $operator_id 实际平台操作者ID，代登录业务操作使用；NULL 表示未设置
 * @property string $operator_type 实际操作者类型(platform平台用户)；NULL 表示未设置
 */
final class PlatformLogsAction extends CoreModel implements AuditLogModelInterface
{
    use SoftDeletes;

    protected ?string $connection = 'platform_control';

    protected ?string $table = 'platform_logs_action';

    /**
     * 操作日志只保存接口行为主体；具体业务字段变化写入 platform_logs_change，通过 action_id 关联。
     */
    protected array $fillable = ['id', 'identity_type', 'tenant_id', 'username', 'method', 'router', 'name', 'remark', 'ip', 'ip_location', 'os', 'browser', 'request_data', 'response_code', 'response_data', 'created_by', 'updated_by', 'created_at', 'updated_at', 'deleted_at', 'operator_id', 'operator_type'];
}
