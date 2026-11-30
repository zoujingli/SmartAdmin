<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace Platform\Support\Scheduler;

/** 程序计划的本机业务键。平台固定使用客户 0，业务插件只能绑定正数客户。 */
final readonly class LocalTaskKey
{
    public function __construct(public string $plugin, public int $tenant, public string $key)
    {
        if (!preg_match('/^[a-z][a-z0-9_-]{0,59}$/D', $plugin) || $key === '' || strlen($key) > 120
            || ($plugin === 'platform' ? $tenant !== 0 : $tenant <= 0)) {
            throw new \InvalidArgumentException('本实例任务的插件、租户或业务键无效');
        }
    }

    public function id(): string
    {
        // Swoole Table 的行键长度有限，使用固定长度摘要隔离同名业务键。
        return 'l' . substr(hash('sha256', json_encode([$this->plugin, $this->tenant, $this->key], JSON_THROW_ON_ERROR)), 0, 60);
    }
}
