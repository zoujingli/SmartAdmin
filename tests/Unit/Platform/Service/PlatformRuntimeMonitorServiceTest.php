<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace Tests\Unit\Platform\Service;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Platform\Service\PlatformRuntimeMonitorService;

/**
 * @internal
 */
#[CoversClass(PlatformRuntimeMonitorService::class)]
final class PlatformRuntimeMonitorServiceTest extends TestCase
{
    public function testCpuModelUsesAValidPhpUnameMode(): void
    {
        $source = (string)file_get_contents(dirname(__DIR__, 4) . '/plugin/Platform/src/Service/PlatformRuntimeMonitorService.php');

        self::assertStringNotContainsString("php_uname('p')", $source);
        self::assertStringContainsString("php_uname('m')", $source);
        self::assertStringContainsString('CacheInterface $cache', $source);
        self::assertStringContainsString('platform:runtime:monitor:cpu:', $source);
        self::assertStringContainsString('CPU_SAMPLE_TTL = 300', $source);
        self::assertStringContainsString('$this->cache->set($this->cpuCacheKey($node)', $source);
        self::assertStringContainsString("\$sampleMode = 'procfs_cached'", $source);
        self::assertStringContainsString("\$cached['usage_rate']", $source);
        self::assertStringContainsString("\$sampleMode = 'estimated'", $source);
        self::assertStringContainsString('$path = runpath();', $source);
        self::assertStringContainsString("'service_bytes' =>", $source);
        self::assertStringContainsString("'service_display' =>", $source);
        self::assertStringContainsString('VmRSS', $source);
        self::assertStringNotContainsString('memory_get_usage(true)', $source);
        self::assertStringNotContainsString("'php_bytes' =>", $source);
        self::assertStringNotContainsString("'php_display' =>", $source);
        self::assertStringNotContainsString("'php_version' =>", $source);
        self::assertStringNotContainsString("'hyperf_version' =>", $source);
        self::assertStringNotContainsString("'swoole_version' =>", $source);
    }
}
