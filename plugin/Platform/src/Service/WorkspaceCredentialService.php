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

use Library\Exception\ErrorResponseException;
use Library\Helper\CoderHelper;

use function Hyperf\Config\config;

/**
 * 工作区数据库凭据服务。
 *
 * 统一负责连接配置规范化、密文封装、旧密钥兼容解密和连接字段比较。
 * 工作区路由与维护状态由 WorkspaceService 负责，避免凭据规则散落到多个入口。
 */
final class WorkspaceCredentialService
{
    /**
     * @return array{host:string,port:int,database:string,username:string,password:string}
     */
    public function stored(object $source): array
    {
        if (!empty($source->connection_ciphertext)) {
            $ciphertext = (string)$source->connection_ciphertext;
            [$keyId, $payload] = $this->splitEnvelope($ciphertext);
            foreach ($this->keys($keyId) as $key) {
                try {
                    $decoded = CoderHelper::decrypt($payload, $key['key']);
                    if (is_array($decoded)) {
                        return $this->normalize($decoded);
                    }
                } catch (\Throwable) {
                    // 密钥轮换期间允许旧密钥只读解密，候选密钥全部失败后再返回统一错误。
                }
            }
            throw new ErrorResponseException('独立数据库连接配置不可解密');
        }

        throw new ErrorResponseException('独立数据库连接未配置');
    }

    /**
     * @param array<string,mixed> $connection
     * @return array{host:string,port:int,database:string,username:string,password:string}
     */
    public function normalize(array $connection, bool $requirePassword = true): array
    {
        $host = trim((string)($connection['host'] ?? ''));
        $database = trim((string)($connection['database'] ?? ''));
        $username = trim((string)($connection['username'] ?? ''));
        $password = (string)($connection['password'] ?? '');
        $port = (int)($connection['port'] ?? 3306);
        if ($host === '' || strlen($host) > 255 || $database === '' || strlen($database) > 64 || !preg_match('/^[A-Za-z0-9_$-]+$/', $database)
            || $username === '' || strlen($username) > 128 || $port < 1 || $port > 65535) {
            throw new ErrorResponseException('独立数据库地址、端口、库名或账号格式无效');
        }
        if ($requirePassword && $password === '') {
            throw new ErrorResponseException('独立数据库密码不能为空');
        }

        return compact('host', 'port', 'database', 'username', 'password');
    }

    /**
     * @param array{host:string,port:int,database:string,username:string,password:string} $connection
     */
    public function encrypt(array $connection): string
    {
        return $this->keyId() . ':' . CoderHelper::encrypt($connection, $this->activeKey());
    }

    /**
     * @param array{host:string,port:int,database:string,username:string,password:string} $connection
     */
    public function sameFields(object $source, array $connection): bool
    {
        try {
            $stored = $this->stored($source);
            return $stored['host'] === $connection['host'] && $stored['port'] === $connection['port']
                && $stored['database'] === $connection['database'] && $stored['username'] === $connection['username'];
        } catch (\Throwable) {
            return false;
        }
    }

    private function activeKey(): string
    {
        $key = trim((string)config('workspace.credential.active_key', ''));
        if ($key !== '') {
            return $key;
        }

        if (in_array(strtolower((string)config('app_env', 'dev')), ['prod', 'production'], true)) {
            throw new ErrorResponseException('生产环境必须配置独立工作区加密密钥');
        }

        // 开发环境兼容旧派生方式，生产环境必须显式注入 WORKSPACE_CREDENTIAL_KEY。
        $secret = trim((string)config('jwt.secret', ''));
        if ($secret === '') {
            throw new ErrorResponseException('独立工作区加密密钥未配置');
        }

        return $this->legacyKey($secret);
    }

    private function keyId(): string
    {
        return trim((string)config('workspace.credential.active_id', 'v1')) ?: 'v1';
    }

    /** @return array{0:?string,1:string} */
    private function splitEnvelope(string $ciphertext): array
    {
        $position = strpos($ciphertext, ':');
        if ($position === false) {
            return [null, $ciphertext];
        }

        $keyId = substr($ciphertext, 0, $position);
        $payload = substr($ciphertext, $position + 1);
        if ($keyId === '' || $payload === '' || preg_match('/^[A-Za-z0-9._-]{1,32}$/', $keyId) !== 1) {
            return [null, $ciphertext];
        }

        return [$keyId, $payload];
    }

    /** @return list<array{id:string,key:string}> */
    private function keys(?string $preferredId): array
    {
        $config = (array)config('workspace.credential', []);
        $keys = [];
        $activeKey = trim((string)($config['active_key'] ?? ''));
        $activeId = trim((string)($config['active_id'] ?? 'v1')) ?: 'v1';
        if ($activeKey !== '') {
            $keys[] = ['id' => $activeId, 'key' => $activeKey];
        }

        $previousKey = trim((string)($config['previous_key'] ?? ''));
        $previousId = trim((string)($config['previous_id'] ?? ''));
        if ($previousKey !== '' && $previousId !== '') {
            $keys[] = ['id' => $previousId, 'key' => $previousKey];
        }

        $secret = trim((string)config('jwt.secret', ''));
        if ($secret !== '') {
            $keys[] = ['id' => 'legacy-v1', 'key' => $this->legacyKey($secret)];
        }

        $keys = array_values(array_filter(
            $keys,
            static fn (array $item): bool => $preferredId === null || $item['id'] === $preferredId
        ));
        if ($keys === [] && $preferredId !== null) {
            throw new ErrorResponseException('独立数据库连接密钥版本不可用');
        }

        $unique = [];
        foreach ($keys as $item) {
            $unique[$item['id']] = $item;
        }

        return array_values($unique);
    }

    private function legacyKey(string $secret): string
    {
        return hash('sha256', $secret . '|platform.workspace.database.password.v1');
    }
}
