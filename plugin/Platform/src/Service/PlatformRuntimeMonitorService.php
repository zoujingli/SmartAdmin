<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace Platform\Service;

use Library\CoreService;
use Platform\Support\PlatformAppMeta;
use Psr\SimpleCache\CacheInterface;

/** 平台服务监控只读编排；不创建运行指标业务表，也不接受外部路径或命令参数。 */
final class PlatformRuntimeMonitorService extends CoreService
{
    private const CPU_SAMPLE_TTL = 300;

    /**
     * Linux CPU 计数器的上一次读数；不等待下一秒，用相邻请求计算增量。
     * 首次读取没有可比较的基线时返回未知，避免把累计计数误当成瞬时占用率。
     *
     * @var null|array{busy:int,total:int,sampled_at?:int}
     */
    private ?array $previousCpuSample = null;

    public function __construct(
        private readonly PlatformRuntimeHealthService $health,
        private readonly OverviewService $overview,
        private readonly CacheInterface $cache,
    ) {}

    /** @return array<string,mixed> */
    public function index(): array
    {
        $node = gethostname() ?: 'unknown';
        $cpu = $this->cpu($node);
        $memory = $this->memory();
        $disk = $this->disk();
        $warnings = [];
        foreach (['cpu' => $cpu, 'memory' => $memory, 'disk' => $disk] as $name => $metric) {
            if (($metric['sample_mode'] ?? '') === 'unavailable') {
                $warnings[] = $name . '_unavailable';
            }
        }
        if (($memory['service_sample_mode'] ?? '') === 'unavailable') {
            $warnings[] = 'service_memory_unavailable';
        }
        $processes = $this->health->snapshot($node);
        if (!$processes['available']) {
            $warnings[] = 'process_health_unavailable';
        }
        return [
            'sampled_at' => date('Y-m-d H:i:s'),
            'node' => ['name' => $node, 'hostname' => $node],
            'cpu' => $cpu,
            'memory' => $memory,
            'disk' => $disk,
            'environment' => $this->environment(),
            'processes' => $processes,
            'warnings' => $warnings,
        ];
    }

    /** @return array<string,mixed> */
    public function about(): array
    {
        $environment = $this->environment();
        $platform = $this->overview->getPlatformInfo();
        return [
            'name' => (string)($platform['name'] ?? 'SmartAdmin'),
            'version' => (string)($platform['version'] ?? PlatformAppMeta::defaults()['app_version']),
            'os' => $environment['os'],
            'timezone' => $environment['timezone'],
            'started_at' => $environment['started_at'],
            'uptime_seconds' => $environment['uptime_seconds'],
            'uptime_text' => $environment['uptime_text'],
            'release_notes' => [],
        ];
    }

    /** @return array<string,mixed> */
    private function cpu(string $node): array
    {
        $cores = function_exists('swoole_cpu_num') ? max(1, (int)swoole_cpu_num()) : max(1, (int)($this->readLoad()[1] ?? 1));
        $usage = null;
        $sampleMode = 'unavailable';
        if (PHP_OS_FAMILY === 'Linux') {
            $current = $this->readLinuxCpuCounters();
            if ($current !== null) {
                $previous = $this->previousCpuSample;
                $cachedUsage = null;
                try {
                    $cached = $this->cache->get($this->cpuCacheKey($node));
                    if (is_array($cached) && isset($cached['busy'], $cached['total'], $cached['sampled_at'])) {
                        $age = time() - (int)$cached['sampled_at'];
                        if ($age >= 0 && $age <= self::CPU_SAMPLE_TTL) {
                            $previous = [
                                'busy' => (int)$cached['busy'],
                                'total' => (int)$cached['total'],
                                'sampled_at' => (int)$cached['sampled_at'],
                            ];
                            if (is_numeric($cached['usage_rate'] ?? null)) {
                                $cachedUsage = (float)$cached['usage_rate'];
                            }
                        }
                    }
                } catch (\Throwable) {
                    // 缓存不可用时保留当前 Worker 的短期基线；没有可比基线则安全返回未知。
                }
                if ($previous !== null) {
                    $totalDelta = $current['total'] - $previous['total'];
                    $busyDelta = $current['busy'] - $previous['busy'];
                    if ($totalDelta > 0) {
                        $usage = round(min(100, max(0, $busyDelta / $totalDelta * 100)), 2);
                    }
                }
                if ($usage === null && $cachedUsage !== null) {
                    $usage = round(min(100, max(0, $cachedUsage)), 2);
                    $sampleMode = 'procfs_cached';
                }
                if ($usage === null) {
                    $load = $this->readLoad()[0] ?? null;
                    if (is_numeric($load)) {
                        $usage = round(min(100, max(0, ((float)$load / $cores) * 100)), 2);
                        $sampleMode = 'estimated';
                    }
                }
                $sampledAt = time();
                $this->previousCpuSample = $current + ['sampled_at' => $sampledAt, 'usage_rate' => $usage];
                try {
                    $this->cache->set($this->cpuCacheKey($node), $this->previousCpuSample, self::CPU_SAMPLE_TTL);
                } catch (\Throwable) {
                    // 采样结果本身仍可返回；下一次请求会重新建立基线。
                }
                if ($usage === null) {
                    $sampleMode = 'unavailable';
                } elseif ($sampleMode === 'unavailable') {
                    $sampleMode = 'procfs';
                }
            }
        } elseif (PHP_OS_FAMILY === 'Darwin') {
            $load = $this->readLoad()[0] ?? null;
            if (is_numeric($load)) {
                $usage = round(min(100, max(0, ((float)$load / $cores) * 100)), 2);
                $sampleMode = 'estimated';
            }
        }
        return [
            // PHP 的 uname 模式不支持 p；使用合法的 m 模式返回机器架构，避免监控请求抛出 ValueError。
            'model' => trim((string)php_uname('m')) ?: null,
            'logical_cores' => $cores,
            'physical_cores' => null,
            'cache' => null,
            'usage_rate' => $usage,
            'idle_rate' => $usage === null ? null : round(100 - $usage, 2),
            'sample_mode' => $sampleMode,
        ];
    }

    private function cpuCacheKey(string $node): string
    {
        return 'platform:runtime:monitor:cpu:' . hash('sha256', $node);
    }

    /** @return null|array{busy:int,total:int} */
    private function readLinuxCpuCounters(): ?array
    {
        if (!is_readable('/proc/stat')) {
            return null;
        }
        $line = strtok((string)@file_get_contents('/proc/stat'), "\n");
        if (!is_string($line) || preg_match('/^cpu\s+(\d+)\s+(\d+)\s+(\d+)\s+(\d+)\s*(.*)$/', trim($line), $matches) !== 1) {
            return null;
        }
        $values = array_map('intval', preg_split('/\s+/', trim($matches[5])) ?: []);
        $user = (int)$matches[1];
        $nice = (int)$matches[2];
        $system = (int)$matches[3];
        $idle = (int)$matches[4];
        $iowait = $values[0] ?? 0;
        $irq = $values[1] ?? 0;
        $softirq = $values[2] ?? 0;
        $steal = $values[3] ?? 0;
        $busy = $user + $nice + $system + $irq + $softirq + $steal;
        return ['busy' => $busy, 'total' => $busy + $idle + $iowait];
    }

    /** @return array<string,mixed> */
    private function memory(): array
    {
        $total = $available = null;
        if (is_readable('/proc/meminfo')) {
            $text = (string)@file_get_contents('/proc/meminfo');
            foreach (['MemTotal' => 'total', 'MemAvailable' => 'available'] as $label => $key) {
                if (preg_match('/^' . $label . ':\s+(\d+)\s+kB$/m', $text, $matches) === 1) {
                    ${$key} = (int)$matches[1] * 1024;
                }
            }
        } elseif (PHP_OS_FAMILY === 'Darwin') {
            $rawTotal = trim((string)@shell_exec('sysctl -n hw.memsize'));
            $total = ctype_digit($rawTotal) ? (int)$rawTotal : null;
            $vm = (string)@shell_exec('vm_stat');
            $pageSize = 4096;
            $freePages = 0;
            foreach (['Pages free', 'Pages inactive', 'Pages speculative'] as $label) {
                if (preg_match('/^' . preg_quote($label, '/') . ':\s+(\d+)\./m', $vm, $matches) === 1) {
                    $freePages += (int)$matches[1];
                }
            }
            $available = $freePages > 0 ? $freePages * $pageSize : null;
        }
        $used = $total !== null && $available !== null ? max(0, $total - $available) : null;
        $serviceBytes = $this->serviceMemory();
        return [
            'total_bytes' => $total,
            'used_bytes' => $used,
            'free_bytes' => $available,
            'service_bytes' => $serviceBytes,
            'display_total' => $this->formatBytes($total),
            'display_used' => $this->formatBytes($used),
            'display_free' => $this->formatBytes($available),
            'service_display' => $this->formatBytes($serviceBytes),
            'usage_rate' => $total !== null && $used !== null && $total > 0 ? round($used / $total * 100, 2) : null,
            'sample_mode' => $total === null || $available === null ? 'unavailable' : 'measured',
            'service_sample_mode' => $serviceBytes === null ? 'unavailable' : 'process_rss',
        ];
    }

    /**
     * 读取当前服务进程的常驻内存，避免把运行时分配量误当作服务实际占用。
     * Linux 和 macOS 使用系统进程指标，采集失败时返回未知。
     */
    private function serviceMemory(): ?int
    {
        if (PHP_OS_FAMILY === 'Linux' && is_readable('/proc/self/status')) {
            $status = (string)@file_get_contents('/proc/self/status');
            if (preg_match('/^VmRSS:\s+(\d+)\s+kB$/m', $status, $matches) === 1) {
                return (int)$matches[1] * 1024;
            }
        }
        if (PHP_OS_FAMILY === 'Darwin') {
            $pid = getmypid();
            if (is_int($pid) && $pid > 0) {
                $raw = trim((string)@shell_exec(sprintf('ps -o rss= -p %d', $pid)));
                if (ctype_digit($raw)) {
                    return (int)$raw * 1024;
                }
            }
        }
        return null;
    }

    /** @return array<string,mixed> */
    private function disk(): array
    {
        // Phar 模式下 BASE_PATH 指向包内 phar:// 路径，磁盘 API 无法读取其挂载空间；运行目录才是实际部署卷。
        $path = runpath();
        $total = @disk_total_space($path);
        $free = @disk_free_space($path);
        $total = is_float($total) || is_int($total) ? (int)$total : null;
        $free = is_float($free) || is_int($free) ? (int)$free : null;
        $used = $total !== null && $free !== null ? max(0, $total - $free) : null;
        return [
            'mount' => 'application', 'filesystem' => null, 'total_bytes' => $total, 'used_bytes' => $used, 'free_bytes' => $free,
            'display_total' => $this->formatBytes($total), 'display_used' => $this->formatBytes($used), 'display_free' => $this->formatBytes($free),
            'usage_rate' => $total !== null && $used !== null && $total > 0 ? round($used / $total * 100, 2) : null,
            'sample_mode' => $total === null || $free === null ? 'unavailable' : 'measured',
        ];
    }

    /** @return array<string,mixed> */
    private function environment(): array
    {
        $started = defined('START_TIME') ? (int)START_TIME : time();
        $uptime = max(0, time() - $started);
        return [
            'os' => PHP_OS,
            'timezone' => date_default_timezone_get(),
            'started_at' => date('Y-m-d H:i:s', $started),
            'uptime_seconds' => $uptime,
            'uptime_text' => $this->formatUptime($uptime),
        ];
    }

    /** @return array{0:?float,1:int} */
    private function readLoad(): array
    {
        $load = function_exists('sys_getloadavg') ? sys_getloadavg() : [];
        return [isset($load[0]) ? (float)$load[0] : null, function_exists('swoole_cpu_num') ? max(1, (int)swoole_cpu_num()) : 1];
    }

    private function formatUptime(int $seconds): string
    {
        $days = intdiv($seconds, 86400);
        $hours = intdiv($seconds % 86400, 3600);
        $minutes = intdiv($seconds % 3600, 60);
        return sprintf('%d天%d小时%d分钟', $days, $hours, $minutes);
    }

    private function formatBytes(?int $bytes): ?string
    {
        if ($bytes === null || $bytes < 0) {
            return null;
        }
        if ($bytes >= 1024 ** 3) {
            return round($bytes / (1024 ** 3), 2) . ' GB';
        }
        if ($bytes >= 1024 ** 2) {
            return round($bytes / (1024 ** 2), 2) . ' MB';
        }
        return round($bytes / 1024, 2) . ' KB';
    }
}
