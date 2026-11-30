<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace System\Support;

use Platform\Support\UiPreferences;

/** 业务端唯一内置默认值；开通与恢复默认都不会读取控制端配置。 */
final class SystemAppMeta
{
    public static function defaults(string $customerName = '系统工作台'): array
    {
        $uiPreferences = UiPreferences::defaults();
        $uiPreferences['app']['authPageLayout'] = 'panel-center';

        return [
            'app_name' => $customerName, 'app_description' => '',
            'login_title' => $customerName, 'login_description' => '登录后进入您的系统工作台',
            'logo_url' => '', 'logo_file_id' => 0, 'copyright_enable' => true,
            'company_name' => $customerName, 'company_site_link' => '', 'copyright_date' => date('Y'),
            'icp' => '', 'icp_link' => '', 'ui_preferences' => $uiPreferences,
        ];
    }
}
