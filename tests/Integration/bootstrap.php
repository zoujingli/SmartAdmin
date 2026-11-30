<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */
use Hyperf\Database\SQLite\Listener\RegisterConnectionListener;
use Hyperf\Di\ClassLoader;
use Hyperf\Framework\Event\BootApplication;
use Library\Events\Listener\RegisterModelEventsListener;

defined('BASE_PATH') || define('BASE_PATH', dirname(__DIR__, 2));
defined('START_TIME') || define('START_TIME', time());
defined('SWOOLE_HOOK_FLAGS') || define('SWOOLE_HOOK_FLAGS', SWOOLE_HOOK_ALL);

require BASE_PATH . '/vendor/autoload.php';

// 集成测试优先读取本地开发配置，避免普通 .env 指向远程库；本地库统一使用 smartadmin_saas_dev。
$localEnv = BASE_PATH . '/.env.local';
if (is_file($localEnv)) {
    $values = Dotenv\Dotenv::createArrayBacked(BASE_PATH, '.env.local')->load();
    foreach ($values as $key => $value) {
        putenv($key . '=' . $value);
        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;
    }
}

date_default_timezone_set('Asia/Shanghai');
ClassLoader::init();
$container = require BASE_PATH . '/config/container.php';
// PHPUnit 不启动 Application；显式连接生产模型事件，避免遗漏创建人、归属校验和审计。
$container->get(RegisterModelEventsListener::class)->process(new BootApplication());
if (strtolower((string)getenv('DB_DRIVER')) === 'sqlite') {
    // PHPUnit 不运行 Hyperf Application::run()，需显式注册 SQLite connection resolver。
    $container->get(RegisterConnectionListener::class)->process(new BootApplication());
}
