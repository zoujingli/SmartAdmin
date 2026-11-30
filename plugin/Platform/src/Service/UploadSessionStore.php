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

use Library\Exception\UnauthorizedResponseException;

/**
 * 上传会话。
 *
 * 保存一次上传的临时状态。不把文件写入业务表。
 */
final class UploadSessionStore
{
    private const CACHE_PREFIX = 'upload_session:';

    /**
     * 写入上传会话。
     *
     * @param array<string, mixed> $session
     */
    public function put(array $session): void
    {
        $sessionId = (string)($session['session_id'] ?? '');
        if ($sessionId === '') {
            return;
        }

        _cache($this->key($sessionId), $session, $this->ttl($session));
    }

    /**
     * 读取上传会话。
     *
     * @return null|array<string, mixed>
     */
    public function get(string $sessionId): ?array
    {
        $session = _cache($this->key($sessionId), '');
        return is_array($session) ? $session : null;
    }

    /**
     * 删除上传会话。
     */
    public function delete(string $sessionId): void
    {
        _cache($this->key($sessionId), null);
    }

    /**
     * @param array<string, mixed> $session
     */
    private function ttl(array $session): int
    {
        $expiresAt = (int)($session['expires_at'] ?? 0);
        return max(60, $expiresAt - time());
    }

    /**
     * 生成会话缓存键。
     */
    private function key(string $sessionId): string
    {
        $claims = auth_claims();
        $domain = (string)($claims['identity_domain'] ?? '');
        $tenant = (int)($claims['tenant_id'] ?? -1);
        $userId = (int)($claims['uid'] ?? 0);
        if ($userId <= 0 || !in_array($domain, ['platform', 'system'], true) || ($domain === 'system' ? $tenant <= 0 : $tenant !== 0)) {
            throw new UnauthorizedResponseException('上传会话身份无效');
        }
        return self::CACHE_PREFIX . $domain . ':' . $tenant . ':' . $userId . ':' . $sessionId;
    }
}
