#!/usr/bin/env php
<?php

declare(strict_types=1);

use Hyperf\Contract\ApplicationInterface;
use Hyperf\Di\ClassLoader;
use Library\Bootstrap;

defined('BASE_PATH') || define('BASE_PATH', dirname(__DIR__));
defined('START_TIME') || define('START_TIME', time());

require BASE_PATH . '/vendor/autoload.php';

Bootstrap::prepare();
ClassLoader::init();

$container = require BASE_PATH . '/config/container.php';
Bootstrap::assertDatabaseGuard($container);
$container->get(ApplicationInterface::class)->run();
