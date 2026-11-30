<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace Tests\Unit\System;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

/**
 * Hyperf 入口及其启动配置负责本地配置加载和数据库防误连，不再维护重复的 local.php 包装入口。
 * @internal
 */
#[CoversNothing]
final class HyperfEntryTest extends TestCase
{
    #[DataProvider('invalidConnections')]
    public function testIncompleteOrUnsafeConnectionNeverReachesApplication(string $key, ?string $value): void
    {
        $process = $this->runEntry([$key => $value], ['migrate']);
        self::assertFalse($process->isSuccessful());
        self::assertStringContainsString('本地数据库配置', $process->getOutput() . $process->getErrorOutput());
        self::assertStringNotContainsString('BOOTSTRAP_REACHED', $process->getOutput());
    }

    public static function invalidConnections(): array
    {
        return [
            'missing username' => ['DB_USERNAME', null],
            'missing password' => ['DB_PASSWORD', null],
            'empty username' => ['DB_USERNAME', ''],
            'empty password' => ['DB_PASSWORD', ''],
            'remote host' => ['DB_HOST', 'db.example.invalid'],
            'wrong port' => ['DB_PORT', '3306'],
            'unapproved database' => ['DB_DATABASE', 'other_database'],
        ];
    }

    public function testCompleteConfigurationReachesApplicationThroughHyperfEntry(): void
    {
        $process = $this->runEntry([], ['migrate', '--force']);
        self::assertTrue($process->isSuccessful(), $process->getErrorOutput() . $process->getOutput());
        self::assertSame('BOOTSTRAP_REACHED smartadmin_saas_dev ["migrate","--force"]', trim($process->getOutput()));
    }

    public function testSqliteDevelopmentConfigurationDoesNotRequireMysqlCredentials(): void
    {
        $process = $this->runEntry([
            'DB_DRIVER' => 'sqlite',
            'DB_DATABASE' => 'runtime/test.sqlite',
            'DB_USERNAME' => null,
            'DB_PASSWORD' => null,
        ], ['migrate']);

        self::assertTrue($process->isSuccessful(), $process->getErrorOutput() . $process->getOutput());
        self::assertSame(
            'BOOTSTRAP_REACHED runtime/test.sqlite ["migrate"]',
            trim($process->getOutput())
        );
    }

    public function testMissingLocalConfigurationRejectsDevelopmentMysqlBeforeContainer(): void
    {
        $process = $this->runEntry([], ['migrate'], false);
        self::assertFalse($process->isSuccessful());
        self::assertStringContainsString('缺少 .env.local', $process->getOutput() . $process->getErrorOutput());
        self::assertStringNotContainsString('BOOTSTRAP_REACHED', $process->getOutput());
    }

    public function testDocumentationCheckDoesNotRequireLocalDatabaseConfiguration(): void
    {
        $process = $this->runEntry([], ['smart:docs:check'], false);
        self::assertTrue($process->isSuccessful(), $process->getErrorOutput() . $process->getOutput());
        self::assertStringContainsString('BOOTSTRAP_REACHED', $process->getOutput());
    }

    public function testPackageLayoutCheckDoesNotRequireLocalDatabaseConfiguration(): void
    {
        $process = $this->runEntry([], ['smart:package:check'], false);
        self::assertTrue($process->isSuccessful(), $process->getErrorOutput() . $process->getOutput());
        self::assertStringContainsString('BOOTSTRAP_REACHED', $process->getOutput());
    }

    #[DataProvider('staticArguments')]
    public function testGlobalStaticOptionsDoNotRequireLocalDatabaseConfiguration(array $arguments): void
    {
        $process = $this->runEntry([], $arguments, false);
        self::assertTrue($process->isSuccessful(), $process->getErrorOutput() . $process->getOutput());
    }

    public static function staticArguments(): array
    {
        return [
            'option before list' => [['--no-ansi', 'list']],
            'short version' => [['-V']],
            'short help' => [['-h']],
            'help before database command' => [['--help', 'migrate']],
            'phar build' => [['smart:build:phar', '--help']],
        ];
    }

    public function testExplicitDatabaseEnvironmentOverridesLocalConfiguration(): void
    {
        $process = $this->runEntry([], ['migrate', '--force'], true, [
            'DB_DRIVER' => 'mysql',
            'DB_HOST' => '127.0.0.1',
            'DB_PORT' => '3306',
            'DB_DATABASE' => 'smartsystem_project_test',
            'DB_USERNAME' => 'root',
            'DB_PASSWORD' => 'root',
            'DB_PREFIX' => 'external_',
            'CI' => 'true',
        ]);
        self::assertTrue($process->isSuccessful(), $process->getErrorOutput() . $process->getOutput());
        self::assertSame('BOOTSTRAP_REACHED smartsystem_project_test ["migrate","--force"]', trim($process->getOutput()));
    }

    public function testUnmanagedExplicitRemoteDatabaseStillRequiresLocalConfiguration(): void
    {
        $process = $this->runEntry([], ['migrate'], false, [
            'DB_DRIVER' => 'mysql',
            'DB_HOST' => 'db.example.invalid',
            'DB_PORT' => '3306',
            'DB_DATABASE' => 'remote_database',
            'DB_USERNAME' => 'remote',
            'DB_PASSWORD' => 'remote',
            'CI' => 'false',
            'GITHUB_ACTIONS' => 'false',
        ]);
        self::assertFalse($process->isSuccessful());
        self::assertStringContainsString('缺少 .env.local', $process->getOutput() . $process->getErrorOutput());
    }

    public function testExplicitRemoteDevelopmentDatabaseReachesApplication(): void
    {
        $process = $this->runEntry([
            'DB_HOST' => 'thinkadmin.top',
            'DB_PORT' => '3306',
            'DB_DATABASE' => 'smart_dev_2.0',
            'DB_USERNAME' => 'smart_dev_2.0',
            'DB_PASSWORD' => 'remote-secret',
            'SMARTADMIN_REMOTE_DEV' => '1',
        ], ['migrate', '--force']);
        self::assertTrue($process->isSuccessful(), $process->getErrorOutput() . $process->getOutput());
        self::assertSame('BOOTSTRAP_REACHED smart_dev_2.0 ["migrate","--force"]', trim($process->getOutput()));
    }

    public function testRemoteDevelopmentDatabaseRequiresExplicitOptIn(): void
    {
        $process = $this->runEntry([
            'DB_HOST' => 'thinkadmin.top',
            'DB_PORT' => '3306',
            'DB_DATABASE' => 'smart_dev_2.0',
            'DB_USERNAME' => 'smart_dev_2.0',
            'DB_PASSWORD' => 'remote-secret',
            'SMARTADMIN_REMOTE_DEV' => null,
        ], ['migrate', '--force']);
        self::assertFalse($process->isSuccessful());
        self::assertStringContainsString('本地数据库配置无效', $process->getOutput() . $process->getErrorOutput());
        self::assertStringNotContainsString('BOOTSTRAP_REACHED', $process->getOutput());
    }

    public function testRemoteDevelopmentDatabaseIsLimitedToDevEnvironment(): void
    {
        $process = $this->runEntry([
            'DB_HOST' => 'thinkadmin.top',
            'DB_PORT' => '3306',
            'DB_DATABASE' => 'smart_dev_2.0',
            'DB_USERNAME' => 'smart_dev_2.0',
            'DB_PASSWORD' => 'remote-secret',
            'SMARTADMIN_REMOTE_DEV' => '1',
        ], ['migrate', '--force'], true, ['APP_ENV' => 'demo']);
        self::assertFalse($process->isSuccessful());
        self::assertStringContainsString('仅允许在 APP_ENV=dev 下使用', $process->getOutput() . $process->getErrorOutput());
        self::assertStringNotContainsString('BOOTSTRAP_REACHED', $process->getOutput());
    }

    public function testRemoteDevelopmentDatabaseRequiresCompleteConnection(): void
    {
        $process = $this->runEntry([
            'DB_HOST' => 'thinkadmin.top',
            'DB_PORT' => null,
            'DB_DATABASE' => 'smart_dev_2.0',
            'DB_USERNAME' => 'smart_dev_2.0',
            'DB_PASSWORD' => 'remote-secret',
            'SMARTADMIN_REMOTE_DEV' => '1',
        ], ['migrate', '--force']);
        self::assertFalse($process->isSuccessful());
        self::assertStringContainsString('远程开发数据库配置无效', $process->getOutput() . $process->getErrorOutput());
        self::assertStringNotContainsString('BOOTSTRAP_REACHED', $process->getOutput());
    }

    public function testProductionEnvironmentDoesNotReadLocalConfiguration(): void
    {
        $process = $this->runEntry(['DB_DATABASE' => 'local_database', 'APP_ENV' => 'dev'], [], true, [
            'APP_ENV' => 'prod',
            'DB_DRIVER' => 'sqlite',
            'DB_DATABASE' => 'production_database',
        ]);
        self::assertTrue($process->isSuccessful(), $process->getErrorOutput() . $process->getOutput());
        self::assertSame('BOOTSTRAP_REACHED production_database []', trim($process->getOutput()));
    }

    public function testLocalEntrypointHasBeenRemoved(): void
    {
        $project = dirname(__DIR__, 3);
        self::assertFileDoesNotExist($project . '/bin/local.php');
        self::assertFileExists($project . '/bin/hyperf.php');
    }

    /**
     * @param array<string, null|string> $overrides
     * @param list<string> $arguments
     * @param array<string, false|string> $environment
     */
    private function runEntry(array $overrides, array $arguments = [], bool $withLocal = true, array $environment = []): Process
    {
        $project = dirname(__DIR__, 3);
        $root = sys_get_temp_dir() . '/hyperf-entry-' . bin2hex(random_bytes(8));
        mkdir($root . '/bin', 0700, true);
        mkdir($root . '/vendor', 0700, true);
        mkdir($root . '/config', 0700, true);
        try {
            copy($project . '/bin/hyperf.php', $root . '/bin/hyperf.php');
            file_put_contents(
                $root . '/vendor/autoload.php',
                <<<'PHP'
<?php
namespace Hyperf\Di {
    final class ClassLoader
    {
        public static function init(): void
        {
        }
    }
}

namespace {
    defined('SWOOLE_HOOK_ALL') || define('SWOOLE_HOOK_ALL', 0);
    require PROJECT_AUTOLOAD;
}
PHP
            );
            $autoload = file_get_contents($root . '/vendor/autoload.php');
            file_put_contents($root . '/vendor/autoload.php', str_replace('PROJECT_AUTOLOAD', var_export($project . '/vendor/autoload.php', true), (string)$autoload));
            file_put_contents($root . '/config/container.php', $this->fakeContainer());
            file_put_contents($root . '/.env', "APP_ENV=dev\nDB_DRIVER=mysql\nDB_HOST=remote.example.invalid\nDB_PORT=3306\nDB_DATABASE=remote_database\n");
            if ($withLocal) {
                $values = array_replace([
                    'APP_ENV' => 'dev',
                    'DB_DRIVER' => 'mysql',
                    'DB_HOST' => '127.0.0.1',
                    'DB_PORT' => '13307',
                    'DB_DATABASE' => 'smartadmin_saas_dev',
                    'DB_USERNAME' => 'fixture',
                    'DB_PASSWORD' => 'fixture # quoted',
                    'DB_PREFIX' => 'local_',
                ], $overrides);
                $env = '';
                foreach ($values as $key => $value) {
                    if ($value !== null) {
                        $env .= $key . '="' . $value . '"' . "\n";
                    }
                }
                file_put_contents($root . '/.env.local', $env);
            }
            $processEnvironment = array_replace([
                'APP_ENV' => 'dev',
                // 清除宿主发布/CI 环境，避免入口夹具被外层 DB_* 或构建标记污染。
                'DB_DRIVER' => false,
                'DB_HOST' => false,
                'DB_PORT' => false,
                'DB_DATABASE' => false,
                'DB_USERNAME' => false,
                'DB_PASSWORD' => false,
                'DB_PREFIX' => false,
                'SMARTADMIN_REMOTE_DEV' => false,
                'SMARTADMIN_BUILD' => false,
                'CI' => false,
                'GITHUB_ACTIONS' => false,
            ], $environment);
            $process = new Process([PHP_BINARY, $root . '/bin/hyperf.php', ...$arguments], $root, $processEnvironment);
            $process->run();
            return $process;
        } finally {
            foreach (['.env.local', '.env', 'vendor/autoload.php', 'config/container.php', 'bin/hyperf.php'] as $file) {
                if (is_file($root . '/' . $file)) {
                    unlink($root . '/' . $file);
                }
            }
            rmdir($root . '/vendor');
            rmdir($root . '/config');
            rmdir($root . '/bin');
            rmdir($root);
        }
    }

    private function fakeContainer(): string
    {
        return <<<'PHP'
<?php
final class FakeConfig
{
    public function get(string $key): array
    {
        return [
            'driver' => getenv('DB_DRIVER'),
            'host' => getenv('DB_HOST'),
            'port' => (int)getenv('DB_PORT'),
            'database' => getenv('DB_DATABASE'),
        ];
    }
}

final class FakeConnection
{
    public function selectOne(string $query): object
    {
        return (object)['database_name' => getenv('DB_DATABASE')];
    }
}

final class FakeDb
{
    public function connection(): FakeConnection
    {
        return new FakeConnection();
    }
}

final class FakeApplication
{
    public function run(): void
    {
        if (getenv('CI') === 'true' && getenv('DB_PREFIX') !== 'external_') {
            throw new RuntimeException('Explicit environment value mismatch');
        }
        echo 'BOOTSTRAP_REACHED ' . (getenv('DB_DATABASE') ?: '') . ' ' . json_encode(array_slice($_SERVER['argv'], 1));
    }
}

return new class {
    public function get(string $id): object
    {
        return match ($id) {
            'Hyperf\\Contract\\ConfigInterface' => new FakeConfig(),
            'Hyperf\\DbConnection\\Db' => new FakeDb(),
            'Hyperf\\Contract\\ApplicationInterface' => new FakeApplication(),
            default => throw new RuntimeException('Unexpected container lookup: ' . $id),
        };
    }
};
PHP;
    }
}
