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
use Psr\SimpleCache\CacheInterface;

/**
 * Platform 常驻进程运行健康快照。
 *
 * 健康数据只写入运行时缓存，不进入业务表；缓存不可用时由读取方明确返回
 * available=false 和 unknown，避免把“没有观测到”误报成“进程已离线”。
 */
final class PlatformRuntimeHealthService extends CoreService
{
    private const HEARTBEAT_TTL = 45;

    private const CACHE_TTL = 90;

    /** @var array<string,array{name:string,display_name:string,expected_instances:int,enabled:bool}> */
    private const DEFINITIONS = [
        'platform.scheduler' => ['name' => 'platform.scheduler', 'display_name' => '平台任务调度', 'expected_instances' => 1, 'enabled' => true],
        'smart.ai' => ['name' => 'smart.ai', 'display_name' => 'Smart AI 任务', 'expected_instances' => 1, 'enabled' => true],
        'agent.runtime' => ['name' => 'agent.runtime', 'display_name' => 'Agent 任务', 'expected_instances' => 1, 'enabled' => true],
    ];

    public function __construct(private readonly CacheInterface $cache) {}

    /** @return array<string,array{name:string,display_name:string,expected_instances:int,enabled:bool}> */
    public function definitions(): array
    {
        return self::DEFINITIONS;
    }

    public function heartbeat(string $process, ?string $node = null, ?int $pid = null, ?string $error = null): bool
    {
        $definition = self::DEFINITIONS[$process] ?? null;
        if ($definition === null) {
            return false;
        }
        $node = trim($node ?: (gethostname() ?: 'unknown'));
        $now = time();
        $identifier = $this->identifier($process, $node);
        try {
            $previous = $this->cache->get($this->key($identifier), []);
            $lastSuccessAt = $error === null ? $now : (is_array($previous) ? ($previous['success_at'] ?? null) : null);
            $payload = [
                'name' => $process,
                'display_name' => $definition['display_name'],
                'node' => $node,
                'pid' => $pid ?? getmypid(),
                'heartbeat_at' => $now,
                'success_at' => $lastSuccessAt,
                // 进程异常可能携带 SQL、连接地址或业务正文；监控页只展示固定安全摘要。
                'error' => $error === null ? null : '运行心跳异常',
                'expires_at' => $now + self::HEARTBEAT_TTL,
            ];
            if (!$this->cache->set($this->key($identifier), $payload, self::CACHE_TTL)) {
                return false;
            }
            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /** @return array{available:bool,node:string,items:list<array<string,mixed>>} */
    public function snapshot(?string $node = null): array
    {
        $node = trim($node ?: (gethostname() ?: 'unknown'));
        try {
            $now = time();
            $items = [];
            foreach (self::DEFINITIONS as $process => $definition) {
                $records = [];
                $record = $this->cache->get($this->key($this->identifier($process, $node)));
                if (is_array($record)) {
                    $records[] = $record;
                }
                $online = array_values(array_filter($records, static fn (array $record): bool => (int)($record['expires_at'] ?? 0) > $now));
                $latest = $online[0] ?? ($records[0] ?? null);
                $status = match (true) {
                    !$definition['enabled'] => 'disabled',
                    $latest === null => 'unknown',
                    (int)($latest['expires_at'] ?? 0) <= $now => 'stale',
                    ($latest['error'] ?? null) !== null => 'degraded',
                    default => 'online',
                };
                $items[] = $definition + [
                    'node' => $node,
                    'online_instances' => count($online),
                    'status' => $status,
                    'pid' => $latest['pid'] ?? null,
                    'last_heartbeat_at' => $this->dateValue($latest['heartbeat_at'] ?? null),
                    'last_success_at' => $this->dateValue($latest['success_at'] ?? null),
                    'last_error' => $latest['error'] ?? null,
                ];
            }
            return ['available' => true, 'node' => $node, 'items' => $items];
        } catch (\Throwable) {
            return ['available' => false, 'node' => $node, 'items' => array_map(
                static fn (array $definition): array => $definition + [
                    'node' => $node, 'online_instances' => 0, 'status' => 'unknown', 'pid' => null,
                    'last_heartbeat_at' => null, 'last_success_at' => null, 'last_error' => null,
                ],
                self::DEFINITIONS
            )];
        }
    }

    private function identifier(string $process, string $node): string
    {
        return hash('sha256', $process . '|' . $node);
    }

    private function key(string $identifier): string
    {
        return 'platform:runtime:health:' . $identifier;
    }

    private function dateValue(mixed $timestamp): ?string
    {
        return is_numeric($timestamp) && (int)$timestamp > 0 ? date('Y-m-d H:i:s', (int)$timestamp) : null;
    }
}
