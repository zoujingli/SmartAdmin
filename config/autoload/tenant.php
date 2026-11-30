<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */
use function Hyperf\Support\env;

// 主域名必须显式配置；转发 Host 只信任列出的代理 IP，不接受任意来源声明。
return [
    'platform_hosts' => array_values(array_filter(array_map('trim', explode(',', strtolower((string)env('APP_PLATFORM_HOSTS', '')))))),
    'trusted_proxies' => array_values(array_filter(array_map('trim', explode(',', (string)env('APP_TRUSTED_PROXIES', ''))))),
];
