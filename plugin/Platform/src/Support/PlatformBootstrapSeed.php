<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace Platform\Support;

use Library\Constants\Status;

use function Hyperf\Support\env;

/**
 * 平台初始数据。
 *
 * 写入平台启动必需的基础记录。不写入客户业务数据。
 */
final class PlatformBootstrapSeed
{
    public const SUPER_ROLE_ID = 1;

    public const SUPER_USERNAME = 'admin';

    public const DEFAULT_PASSWORD = 'admin';

    public static function superAdminUserRow(int $userId, ?string $now = null): array
    {
        $now ??= date('Y-m-d H:i:s');

        $password = trim((string)env('SYSTEM_ADMIN_PASSWORD', '')) ?: self::DEFAULT_PASSWORD;
        if (mb_strlen($password) < 5) {
            throw new \RuntimeException('初始化平台密码 SYSTEM_ADMIN_PASSWORD 至少 5 位');
        }

        return [
            'id' => $userId,
            'username' => trim((string)env('SYSTEM_ADMIN_USERNAME', '')) ?: self::SUPER_USERNAME,
            'nickname' => '管理员',
            'phone' => '',
            'email' => '',
            // 默认初始化密码为 admin，部署配置可通过 SYSTEM_ADMIN_PASSWORD 覆盖。
            'password' => password_hash($password, PASSWORD_DEFAULT),
            'avatar' => '',
            'signed' => '系统超级管理员',
            'status' => Status::ENABLED,
            'remark' => '初始化超级管理员账号',
            'login_ip' => '127.0.0.1',
            'login_time' => $now,
            'extra' => json_encode([], JSON_UNESCAPED_UNICODE),
            'created_by' => 0,
            'updated_by' => 0,
            'created_at' => $now,
            'updated_at' => $now,
            'deleted_at' => null,
        ];
    }

    public static function superAdminRoleRow(int $userId, ?string $now = null): array
    {
        $now ??= date('Y-m-d H:i:s');

        return [
            'id' => self::SUPER_ROLE_ID,
            'name' => '超级管理员',
            'remark' => '初始化超级管理员角色',
            'status' => Status::ENABLED,
            'sort' => 0,
            'created_by' => $userId,
            'updated_by' => $userId,
            'created_at' => $now,
            'updated_at' => $now,
            'deleted_at' => null,
        ];
    }

    public static function superAdminRoleBindingRow(int $userId, int $roleId = self::SUPER_ROLE_ID): array
    {
        return [
            'user_id' => $userId,
            'role_id' => $roleId,
        ];
    }
}
