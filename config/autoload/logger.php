<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */
use Library\Logger\Handler\StdoutLoggerHandler;
use Library\Logger\Processor\ExceptionContextProcessor;
use Library\Logger\Processor\RequestIdProcessor;
use Monolog\Formatter\LineFormatter;
use Monolog\Handler\RotatingFileHandler;
use Monolog\Level;

use function Hyperf\Support\env;

/**
 * 将 .env 中的字符串配置解析为布尔值。
 * 兼容 true/false、on/off、yes/no、1/0 等常见写法，无法识别时回退默认值。
 */
$envBool = static function (string $key, bool $default): bool {
    $value = env($key, $default);
    if (is_bool($value)) {
        return $value;
    }

    $parsed = filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);
    return $parsed ?? $default;
};

// 应用日志通道：文件写入与控制台输出分别由 APP_WRITE_XLOG、APP_DEBUG_XLOG 控制。
$logs = $envBool('APP_WRITE_XLOG', true) ? ['logWrite'] : [];
if ($envBool('APP_DEBUG_XLOG', false)) {
    $logs[] = 'stdout';
}

// SQL 日志通道：文件写入与控制台输出分别由 APP_WRITE_XSQL、APP_DEBUG_XSQL 控制。
$sqls = $envBool('APP_WRITE_XSQL', true) ? ['sqlWrite'] : [];
if ($envBool('APP_DEBUG_XSQL', false)) {
    $sqls[] = 'stdout';
}

return [
    'default' => 'log',
    'channels' => [
        'log' => [
            'handlers' => $logs,
            'processors' => [
                [
                    'class' => ExceptionContextProcessor::class,
                ],
                [
                    'class' => RequestIdProcessor::class,
                ],
            ],
        ],
        'sql' => [
            'handlers' => $sqls,
            'processors' => [
                [
                    'class' => ExceptionContextProcessor::class,
                ],
                [
                    'class' => RequestIdProcessor::class,
                ],
            ],
        ],
        // 屏幕输出日志 - 使用 StdoutLogger 支持颜色
        'stdout' => [
            'handler' => [
                'class' => StdoutLoggerHandler::class,
                'constructor' => [
                    'level' => Level::Info,
                ],
            ],
        ],
        // 操作日志记录配置
        'logWrite' => [
            'handler' => [
                'class' => RotatingFileHandler::class,
                'constructor' => [
                    'level' => Level::Info,
                    'filename' => runpath('runtime/logger/debug/console.log'),
                    'maxFiles' => 7,
                ],
            ],
            'formatter' => [
                'class' => LineFormatter::class,
                'constructor' => [
                    'format' => null,
                    'dateFormat' => 'Y-m-d H:i:s',
                    'allowInlineLineBreaks' => true,
                ],
            ],
        ],
        // sql 日志记录配置
        'sqlWrite' => [
            'handler' => [
                'class' => RotatingFileHandler::class,
                'constructor' => [
                    'level' => Level::Info,
                    'filename' => runpath('runtime/logger/sql/sql.log'),
                    'maxFiles' => 7,
                ],
            ],
            'formatter' => [
                'class' => LineFormatter::class,
                'constructor' => [
                    'format' => null,
                    'dateFormat' => 'Y-m-d H:i:s',
                    'allowInlineLineBreaks' => true,
                ],
            ],
        ],
    ],
];
