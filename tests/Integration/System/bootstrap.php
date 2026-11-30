<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */
use Hyperf\Contract\ConfigInterface;
use Hyperf\DbConnection\Db;
use Hyperf\DbConnection\Listener\RegisterConnectionResolverListener;
use Hyperf\Framework\Event\BootApplication;

// 业务端集成测试只允许专用本地测试库，读取配置后再建立 Hyperf 容器。
$root = dirname(__DIR__, 3);
require $root . '/vendor/autoload.php';
$values = Dotenv\Dotenv::createArrayBacked($root, '.env.local')->load();
$values['DB_DATABASE'] = 'smartadmin_saas_dev';
$values['APP_WRITE_XSQL'] = 'false';
$values['APP_WRITE_XLOG'] = 'false';
$values['APP_DEBUG_XSQL'] = 'false';
$values['APP_DEBUG_XLOG'] = 'false';
if (($values['DB_HOST'] ?? '') !== '127.0.0.1' || (int)($values['DB_PORT'] ?? 0) !== 13307 || ($values['DB_DRIVER'] ?? '') !== 'mysql') {
    throw new RuntimeException('业务端测试拒绝非本地连接');
}
foreach ($values as $key => $value) {
    putenv($key . '=' . $value);
    $_ENV[$key] = $_SERVER[$key] = $value;
}
require dirname(__DIR__) . '/bootstrap.php';
$config = $container->get(ConfigInterface::class)->get('databases.default');
if ($config['host'] !== '127.0.0.1' || (int)$config['port'] !== 13307 || $config['database'] !== 'smartadmin_saas_dev'
    || Db::connection()->selectOne('SELECT DATABASE() AS db')->db !== 'smartadmin_saas_dev') {
    throw new RuntimeException('业务端测试最终连接校验失败');
}
$container->get(RegisterConnectionResolverListener::class)->process(new BootApplication());
