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
 * @property int $tenant_id 所属业务客户 ID，关联 platform_tenant.id，必须为正数
 * @property string $app_name 业务端应用名称，空值沿用客户名称；NULL 表示未设置
 * @property string $app_description 业务端应用描述；NULL 表示未设置
 * @property string $login_title 业务登录页标题，空值沿用客户名称；NULL 表示未设置
 * @property string $login_description 业务登录页说明；NULL 表示未设置
 * @property string $logo_url 业务端 Logo 地址；NULL 表示未设置
 * @property int $logo_file_id 业务端 Logo 文件ID，0表示未关联文件
 * @property int $copyright_enable 业务端是否显示版权(1显示,0隐藏)
 * @property string $company_name 业务端版权公司名称；NULL 表示未设置
 * @property string $company_site_link 业务端版权公司网址；NULL 表示未设置
 * @property string $copyright_date 业务端版权年份或日期；NULL 表示未设置
 * @property string $icp 业务端备案号；NULL 表示未设置
 * @property string $icp_link 业务端备案链接；NULL 表示未设置
 * @property int $updated_by 最后更新者用户 ID，0 表示初始化或系统任务；关联 platform_user.id
 * @property Carbon $created_at 创建时间；NULL 表示未设置；应用时区
 * @property Carbon $updated_at 更新时间；NULL 表示未设置；应用时区
 * @property array $ui_preferences 业务端默认布局主题配置(JSON)，不包含权限和路由；NULL 表示未设置
 */
final class PlatformTenantUiConfig extends CoreModel
{
    public bool $incrementing = false;

    protected ?string $table = 'platform_tenant_ui_config';

    // 客户 UI 配置表以 tenant_id 作为唯一主键，保存时必须按客户键更新。
    protected string $primaryKey = 'tenant_id';

    protected array $fillable = ['tenant_id', 'app_name', 'app_description', 'login_title', 'login_description', 'logo_url', 'logo_file_id', 'copyright_enable', 'company_name', 'company_site_link', 'copyright_date', 'icp', 'icp_link', 'ui_preferences', 'updated_by', 'created_at', 'updated_at'];

    protected array $casts = ['tenant_id' => 'integer', 'logo_file_id' => 'integer', 'copyright_enable' => 'integer', 'updated_by' => 'integer', 'created_at' => 'datetime', 'updated_at' => 'datetime'];

    public function getUiPreferencesAttribute(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        if (!is_string($value) || trim($value) === '') {
            return [];
        }

        $decoded = json_decode($value, true);
        return is_array($decoded) ? $decoded : [];
    }

    public function setUiPreferencesAttribute(mixed $value): void
    {
        $this->attributes['ui_preferences'] = json_encode(
            is_array($value) ? $value : [],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        );
    }
}
