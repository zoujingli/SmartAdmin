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

use Hyperf\Context\Context;
use Library\Auth\Token;
use Library\Exception\ErrorResponseException;
use Library\Interfaces\UserModelInterface;
use Platform\Model\PlatformUser;
use Psr\SimpleCache\CacheInterface;

/**
 * 基于 Hyperf Cache 维护在线用户索引。
 *
 * 这里不依赖 Redis 的集合能力，而是统一缓存一份会话索引，
 * 让 `file`、`redis`、`memory` 等驱动都可以切换使用。
 */
final class OnlineUserService
{
    private const INDEX_KEY = 'platform:online-users';

    private const REVOKED_KEY_PREFIX = 'platform:revoked-session:';

    private const CACHE_GRACE_SECONDS = 60;

    private const LOCK_FILE = 'platform-online-users.lock';

    /**
     * @param CacheInterface $cache 在线索引缓存
     * @param Token $token Token 服务
     */
    public function __construct(
        private CacheInterface $cache,
        private Token $token,
    ) {}

    /**
     * 标记用户会话在线。
     */
    public function markOnline(UserModelInterface $user, ?string $rawToken = null, ?int $ttl = null): void
    {
        $rawToken = $rawToken ?: $this->token->getHeaderToken();
        if ($rawToken === '') {
            return;
        }

        $ttl = max(1, $ttl ?? $this->resolveTtl($rawToken));
        $tokenKey = $this->getTokenKey($rawToken);
        $this->withIndexLock(function () use ($user, $tokenKey, $ttl): void {
            // 与撤销操作使用同一索引锁，避免认证检查后并发撤销的会话被重新登记。
            if ($this->isTokenKeyRevoked($tokenKey)) {
                return;
            }

            $now = time();
            $entries = $this->getActiveEntriesWithoutLock();
            $entries[$tokenKey] = [
                'session_id' => $entries[$tokenKey]['session_id'] ?? bin2hex(random_bytes(16)),
                'user_id' => (int)$user->getId(),
                'username' => $user->getName(),
                'nickname' => $user instanceof PlatformUser ? (string)($user->nickname ?: $user->username) : $user->getName(),
                'user_model' => get_class($user),
                'last_active_at' => date('Y-m-d H:i:s', $now),
                'expires_at' => $now + $ttl,
            ];

            $this->saveEntries($entries);
        });
    }

    /**
     * 在当前协程内刷新一次在线状态。
     */
    public function touchCurrent(UserModelInterface $user, ?string $rawToken = null): void
    {
        $rawToken = $rawToken ?: $this->token->getHeaderToken();
        if ($rawToken === '') {
            return;
        }

        $contextKey = 'platform_online_touched_' . $this->getTokenKey($rawToken);
        if (Context::has($contextKey)) {
            return;
        }

        $this->markOnline($user, $rawToken);
        Context::set($contextKey, true);
    }

    /**
     * 标记当前 token 离线。
     */
    public function markOffline(?string $rawToken = null): void
    {
        $rawToken = $rawToken ?: $this->token->getHeaderToken();
        if ($rawToken === '') {
            return;
        }

        $this->withIndexLock(function () use ($rawToken): void {
            $entries = $this->getActiveEntriesWithoutLock();
            unset($entries[$this->getTokenKey($rawToken)]);
            $this->saveEntries($entries);
        });
    }

    /**
     * 标记指定用户全部会话离线。
     */
    public function markUserOffline(int $userId): void
    {
        if ($userId <= 0) {
            return;
        }

        $this->withIndexLock(function () use ($userId): void {
            $entries = array_filter(
                $this->getActiveEntriesWithoutLock(),
                static fn (array $entry): bool => (int)($entry['user_id'] ?? 0) !== $userId
            );

            $this->saveEntries($entries);
        });
    }

    /**
     * 判断当前 Token 对应的平台会话是否已由管理员撤销。
     */
    public function isTokenRevoked(?string $rawToken): bool
    {
        if ($rawToken === null || $rawToken === '') {
            return false;
        }

        return (bool)$this->cache->get($this->revokedKey($this->getTokenKey($rawToken)), false);
    }

    /**
     * @param null|array<string, mixed> $params
     * @return array{
     *   items:array<int, array{
     *     session_id:string,
     *     user_id:int,
     *     username:string,
     *     nickname:string,
     *     last_active_at:string,
     *     expires_at:int
     *   }>,
     *   pageInfo:array{total:int,totalPage:int,currentPage:int},
     *   extra:array{statistics:array{user_count:int,session_count:int}}
     * }
     */
    public function getSessionPage(?array $params = null): array
    {
        $params ??= [];
        $entries = $this->withIndexLock(fn (): array => $this->sortEntries($this->getActiveEntriesWithoutLock(true)));
        $userIds = [];
        foreach ($entries as $entry) {
            $userIds[(int)($entry['user_id'] ?? 0)] = true;
        }
        $sessionCount = count($entries);

        $keyword = trim((string)($params['keyword'] ?? ''));
        if ($keyword !== '') {
            $entries = array_filter(
                $entries,
                static fn (array $entry): bool => stripos((string)($entry['username'] ?? ''), $keyword) !== false
                || stripos((string)($entry['nickname'] ?? ''), $keyword) !== false
            );
        }

        $items = array_map(static fn (array $entry): array => [
            'session_id' => (string)$entry['session_id'],
            'user_id' => (int)($entry['user_id'] ?? 0),
            'username' => (string)($entry['username'] ?? ''),
            'nickname' => (string)($entry['nickname'] ?? ''),
            'last_active_at' => (string)($entry['last_active_at'] ?? ''),
            'expires_at' => (int)($entry['expires_at'] ?? 0),
        ], array_values($entries));
        $pageSize = max(1, min(100, (int)($params['pageSize'] ?? $params['page_size'] ?? 15)));
        $currentPage = max(1, (int)($params['page'] ?? 1));
        $total = count($items);

        return [
            'items' => array_slice($items, ($currentPage - 1) * $pageSize, $pageSize),
            'pageInfo' => [
                'total' => $total,
                'totalPage' => (int)ceil($total / $pageSize),
                'currentPage' => $currentPage,
            ],
            'extra' => [
                'statistics' => [
                    'user_count' => count($userIds),
                    'session_count' => $sessionCount,
                ],
            ],
        ];
    }

    /**
     * 撤销索引中指定会话，并保留拒绝记录至原 Token 到期，避免只删展示记录后旧 Token 仍可使用。
     *
     * @return array{username:string,nickname:string}
     */
    public function revokeSession(string $sessionId): array
    {
        $sessionId = trim($sessionId);
        if ($sessionId === '') {
            throw new ErrorResponseException('会话标识不能为空。');
        }
        if (preg_match('/\A[a-f0-9]{32}\z/', $sessionId) !== 1) {
            throw new ErrorResponseException('会话标识格式无效。');
        }

        return $this->withIndexLock(function () use ($sessionId): array {
            $entries = $this->getActiveEntriesWithoutLock(true);
            foreach ($entries as $tokenKey => $entry) {
                if (!hash_equals((string)($entry['session_id'] ?? ''), $sessionId)) {
                    continue;
                }

                $ttl = (int)($entry['expires_at'] ?? 0) - time();
                if ($ttl <= 0) {
                    throw new ErrorResponseException('在线会话不存在或已过期。');
                }
                if (!$this->cache->set($this->revokedKey((string)$tokenKey), true, $ttl)) {
                    throw new \RuntimeException('在线会话撤销失败，请重试。');
                }

                unset($entries[$tokenKey]);
                $this->saveEntries($entries);

                return [
                    'username' => (string)($entry['username'] ?? ''),
                    'nickname' => (string)($entry['nickname'] ?? ''),
                ];
            }

            throw new ErrorResponseException('在线会话不存在或已过期。');
        });
    }

    /**
     * 清空在线索引。
     */
    public function clearAll(): void
    {
        $this->withIndexLock(function (): void {
            $this->cache->delete(self::INDEX_KEY);
        });
    }

    /**
     * @return array{
     *   user_count:int,
     *   session_count:int,
     *   users:array<int, array{
     *     user_id:int,
     *     username:string,
     *     nickname:string,
     *     user_model:string,
     *     last_active_at:string,
     *     expires_at:int
     *   }>
     * }
     */
    public function getSummary(int $limit = 10): array
    {
        $entries = $this->withIndexLock(fn (): array => $this->sortEntries($this->getActiveEntriesWithoutLock(true)));
        $userIds = [];
        foreach ($entries as $entry) {
            $userIds[(int)($entry['user_id'] ?? 0)] = true;
        }

        return [
            'user_count' => count($userIds),
            'session_count' => count($entries),
            'users' => array_map(static function (array $entry): array {
                unset($entry['session_id']);

                return $entry;
            }, $limit > 0 ? array_slice(array_values($entries), 0, $limit) : array_values($entries)),
        ];
    }

    /**
     * 统计当前在线用户数（去重后）。
     */
    public function countOnlineUsers(): int
    {
        return $this->getSummary(0)['user_count'];
    }

    /**
     * 撤销标记仅在列表/统计路径批量核对；认证活跃刷新由调用方单独核对当前 Token。
     *
     * @return array<string, array{
     *   session_id?:string,
     *   user_id:int,
     *   username:string,
     *   nickname:string,
     *   user_model:string,
     *   last_active_at:string,
     *   expires_at:int
     * }>
     */
    private function getActiveEntriesWithoutLock(bool $checkRevoked = false): array
    {
        $entries = $this->readEntries();
        if (!is_array($entries)) {
            return [];
        }

        $now = time();
        $active = [];
        $changed = false;
        foreach ($entries as $tokenKey => $entry) {
            if (!is_array($entry)
                || (int)($entry['expires_at'] ?? 0) <= $now
                || ($checkRevoked && $this->isTokenKeyRevoked((string)$tokenKey))) {
                $changed = true;
                continue;
            }
            if (!is_string($entry['session_id'] ?? null) || $entry['session_id'] === '') {
                $entry['session_id'] = bin2hex(random_bytes(16));
                $changed = true;
            }
            $active[$tokenKey] = $entry;
        }

        if ($changed) {
            $this->saveEntries($active);
        }

        /* @var array<string, array{user_id:int,username:string,nickname:string,user_model:string,last_active_at:string,expires_at:int}> $active */
        return $active;
    }

    /**
     * 读取在线索引；文件缓存并发写入或进程中断可能留下半截序列化内容，读取失败时清理后重建。
     */
    private function readEntries(): mixed
    {
        try {
            return $this->cache->get(self::INDEX_KEY);
        } catch (\Throwable) {
            try {
                $this->cache->delete(self::INDEX_KEY);
            } catch (\Throwable) {
                // 清理失败也不能影响主流程，下一次写入会覆盖在线索引。
            }

            return [];
        }
    }

    /**
     * @param array<string, array{
     *   session_id?:string,
     *   user_id:int,
     *   username:string,
     *   nickname:string,
     *   user_model:string,
     *   last_active_at:string,
     *   expires_at:int
     * }> $entries
     */
    private function saveEntries(array $entries): void
    {
        if ($entries === []) {
            $this->cache->delete(self::INDEX_KEY);

            return;
        }

        $maxExpiresAt = max(array_map(static fn (array $entry): int => (int)$entry['expires_at'], $entries));
        $ttl = max(self::CACHE_GRACE_SECONDS, $maxExpiresAt - time() + self::CACHE_GRACE_SECONDS);

        $this->cache->set(self::INDEX_KEY, $entries, $ttl);
    }

    /**
     * 用本地文件锁保护在线索引的读改写，避免多进程同时写文件缓存造成序列化内容损坏。
     */
    private function withIndexLock(callable $callback): mixed
    {
        // 锁文件放在 runtime 下；目录不可写时回退系统临时目录，保证线上异常时仍可继续服务。
        $basePath = defined('BASE_PATH') ? BASE_PATH : sys_get_temp_dir();
        $directory = $basePath . DIRECTORY_SEPARATOR . 'runtime' . DIRECTORY_SEPARATOR . 'cache-locks';
        if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
            $directory = sys_get_temp_dir();
        }

        $handle = @fopen($directory . DIRECTORY_SEPARATOR . self::LOCK_FILE, 'c');
        if ($handle === false) {
            return $callback();
        }

        $locked = false;
        try {
            $locked = flock($handle, LOCK_EX);
            if (!$locked) {
                return $callback();
            }

            return $callback();
        } finally {
            if ($locked) {
                flock($handle, LOCK_UN);
            }
            fclose($handle);
        }
    }

    /**
     * 解析 token 对应的动态 TTL。
     */
    private function resolveTtl(string $rawToken): int
    {
        try {
            $ttl = $this->token->getTokenDynamicCacheTime($rawToken);

            return $ttl > 0 ? $ttl : max(1, $this->token->getTTL());
        } catch (\Throwable) {
            return max(1, $this->token->getTTL());
        }
    }

    /**
     * 生成 token 索引键。
     */
    private function getTokenKey(string $rawToken): string
    {
        return sha1($rawToken);
    }

    private function isTokenKeyRevoked(string $tokenKey): bool
    {
        return (bool)$this->cache->get($this->revokedKey($tokenKey), false);
    }

    private function revokedKey(string $tokenKey): string
    {
        return self::REVOKED_KEY_PREFIX . $tokenKey;
    }

    /**
     * @param array<string, array{
     *   session_id?:string,
     *   user_id:int,
     *   username:string,
     *   nickname:string,
     *   user_model:string,
     *   last_active_at:string,
     *   expires_at:int
     * }> $entries
     * @return array<string, array{
     *   session_id?:string,
     *   user_id:int,
     *   username:string,
     *   nickname:string,
     *   user_model:string,
     *   last_active_at:string,
     *   expires_at:int
     * }>
     */
    private function sortEntries(array $entries): array
    {
        uasort($entries, static fn (array $left, array $right): int => [$right['last_active_at'], $right['user_id']] <=> [$left['last_active_at'], $left['user_id']]);

        return $entries;
    }
}
