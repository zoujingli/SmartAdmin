<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace Tests\Integration\System;

use Hyperf\Context\ApplicationContext;
use Library\Command\BuildModel;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

/**
 * 使用真实表结构同步临时模型，覆盖外部命令的默认行为与显式重建。
 * @internal
 */
#[CoversNothing]
final class BuildModelIntegrationTest extends TestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testSyncPreservesModelPolicyUnlessRebuildIsRequested(): void
    {
        $files = new Filesystem();
        $directory = sys_get_temp_dir() . '/smartadmin-model-' . bin2hex(random_bytes(8));
        $model = $directory . '/app/Model/SyncFixture.php';
        $previous = getcwd();
        try {
            // 扫描范围只含测试模型，借用调度日志表的字段，命令仅读取 MySQL 元数据。
            $files->dumpFile($model, <<<'PHP'
<?php
declare(strict_types=1);
namespace Tests\Integration\System;
use Library\CoreModel;
final class SyncFixture extends CoreModel
{
    protected ?string $table = 'platform_scheduled_task_log';
    protected ?string $connection = 'platform_control';
    public bool $timestamps = false;
    protected array $fillable = ['message'];
    protected array $casts = ['duration_ms' => 'string'];
}
PHP);
            if (!class_exists(SyncFixture::class, false)) {
                require $model;
            }
            self::assertTrue(chdir($directory));
            // 在测试进程的临时工作目录执行，避免新建协程后工作目录回到项目根。
            $command = new CommandTester(new class(ApplicationContext::getContainer()) extends BuildModel {
                protected bool $coroutine = false;
            });
            self::assertSame(0, $command->execute([]));
            $content = file_get_contents($model);
            self::assertStringContainsString('@property string $duration_ms', $content);
            self::assertStringContainsString("protected array \$fillable = ['message'];", $content);
            self::assertStringContainsString("'duration_ms' => 'string'", $content);
            self::assertStringContainsString("protected ?string \$connection = 'platform_control';", $content);
            self::assertStringContainsString('public bool $timestamps = false;', $content);

            self::assertSame(0, $command->execute(['--refresh-fillable' => true, '--force-casts' => true]));
            $content = file_get_contents($model);
            self::assertStringContainsString("'execution_key'", $content);
            self::assertStringContainsString("'duration_ms' => 'integer'", $content);
            self::assertStringContainsString("protected ?string \$connection = 'platform_control';", $content);
            self::assertStringContainsString('public bool $timestamps = false;', $content);
        } finally {
            chdir($previous);
            $files->remove($directory);
        }
    }
}
