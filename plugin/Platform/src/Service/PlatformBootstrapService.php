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

use Hyperf\Database\Schema\Schema;
use Hyperf\DbConnection\Db;
use Library\Interfaces\ReleaseBootstrapInterface;
use Library\Support\PluginManifestCatalog;
use Platform\Support\PlatformAppMeta;
use Platform\Support\PlatformBootstrapSeed;
use Platform\Support\PlatformNodeRegistry;

use function Hyperf\Support\env;

/**
 * 系统基础数据引导服务。
 *
 * 本地开发迁移、发布包 install 初始化和发布升级兜底共用同一套幂等逻辑，避免正式二进制继续依赖 migrate。
 */
final class PlatformBootstrapService implements ReleaseBootstrapInterface
{
    public function __construct(
        private AuthRegistryService $authRegistry
    ) {}

    /**
     * 同步超级管理员、清单鉴权节点、通配授权和系统展示参数。
     *
     * 菜单目录不落库，运行时由对应身份域的 plugin.json 生成。
     *
     * @return array<string, mixed>
     */
    public function syncWithReport(bool $dryRun = false, bool $workspace = false): array
    {
        if ($workspace) {
            return ['auth' => $this->authRegistry->syncWithReport(true, true, $dryRun)];
        }

        $superUserId = $this->syncSuperAdmin($dryRun);
        $auth = $this->authRegistry->syncWithReport(true, true, $dryRun);
        $wildcardNodeId = $this->ensureWildcardNode($dryRun);
        $wildcardBinding = $this->ensureSuperAdminWildcardBinding($wildcardNodeId, $dryRun);
        $appMeta = $this->syncPlatformAppMeta($dryRun);
        return [
            'super_user_id' => $superUserId,
            'menu' => [
                'source' => 'plugin.json',
                'count' => count(PluginManifestCatalog::rows('platform')),
            ],
            'auth' => $auth,
            'wildcard_node_id' => $wildcardNodeId,
            'wildcard_binding' => $wildcardBinding,
            'app_meta' => $appMeta,
        ];
    }

    private function syncSuperAdmin(bool $dryRun): int
    {
        $configuredUserId = (int)env('APP_SUPER_USER', 1);
        if (!Schema::hasTable('platform_user') || !Schema::hasTable('platform_role') || !Schema::hasTable('platform_user_role')) {
            return $configuredUserId;
        }

        $now = date('Y-m-d H:i:s');
        $superUserId = $this->resolveOrCreateSuperAdminUser($configuredUserId, $now, $dryRun);
        $superRoleId = $this->resolveOrCreateSuperAdminRole($superUserId, $now, $dryRun);

        $exists = Db::table('platform_user_role')
            ->where('user_id', $superUserId)
            ->where('role_id', $superRoleId)
            ->exists();
        if (!$exists && !$dryRun) {
            Db::table('platform_user_role')->insert(PlatformBootstrapSeed::superAdminRoleBindingRow($superUserId, $superRoleId));
        }

        return $superUserId;
    }

    private function resolveOrCreateSuperAdminUser(int $configuredUserId, string $now, bool $dryRun): int
    {
        $existingUser = Db::table('platform_user')
            ->where('id', $configuredUserId)
            ->whereNull('deleted_at')
            ->first();
        if ($existingUser) {
            return (int)$existingUser->id;
        }

        $existingUsername = Db::table('platform_user')
            ->where('username', PlatformBootstrapSeed::SUPER_USERNAME)
            ->whereNull('deleted_at')
            ->first();
        if ($existingUsername) {
            return (int)$existingUsername->id;
        }

        if (!$dryRun) {
            Db::table('platform_user')->insert(PlatformBootstrapSeed::superAdminUserRow($configuredUserId, $now));
        }

        return $configuredUserId;
    }

    private function resolveOrCreateSuperAdminRole(int $superUserId, string $now, bool $dryRun): int
    {
        $existingRole = Db::table('platform_role')
            ->where('id', PlatformBootstrapSeed::SUPER_ROLE_ID)
            ->whereNull('deleted_at')
            ->first();
        if (!$existingRole) {
            // 角色不再维护内部 code；历史库若超级管理员角色 ID 被调整，按平台角色名称兜底识别。
            $existingRole = Db::table('platform_role')
                ->where('name', '超级管理员')
                ->whereNull('deleted_at')
                ->first();
        }
        if ($existingRole) {
            return (int)$existingRole->id;
        }

        if (!$dryRun) {
            Db::table('platform_role')->insert(PlatformBootstrapSeed::superAdminRoleRow($superUserId, $now));
        }

        return PlatformBootstrapSeed::SUPER_ROLE_ID;
    }

    private function ensureWildcardNode(bool $dryRun): int
    {
        if (!Schema::hasTable('platform_node')) {
            return 0;
        }

        $wildcardNode = Db::table('platform_node')->where('node', '*')->first();
        if ($wildcardNode) {
            return (int)$wildcardNode->id;
        }

        if ($dryRun) {
            return 0;
        }

        Db::table('platform_node')->insert(PlatformNodeRegistry::platformRecord('*', date('Y-m-d H:i:s')));

        return (int)(Db::table('platform_node')->where('node', '*')->value('id') ?? 0);
    }

    private function ensureSuperAdminWildcardBinding(int $nodeId, bool $dryRun): bool
    {
        if ($nodeId <= 0 || !Schema::hasTable('platform_role') || !Schema::hasTable('platform_role_node')) {
            return false;
        }

        $superRole = Db::table('platform_role')
            ->where('id', PlatformBootstrapSeed::SUPER_ROLE_ID)
            ->whereNull('deleted_at')
            ->first();
        if (!$superRole) {
            // 无角色 code 后，通配授权兜底只能依赖平台超级管理员角色名称，避免新库访问不存在字段。
            $superRole = Db::table('platform_role')
                ->where('name', '超级管理员')
                ->whereNull('deleted_at')
                ->first();
        }
        if (!$superRole) {
            return false;
        }
        $roleId = (int)$superRole->id;

        $exists = Db::table('platform_role_node')
            ->where('role_id', $roleId)
            ->where('node_id', $nodeId)
            ->exists();
        if ($exists) {
            return true;
        }

        if (!$dryRun) {
            $now = date('Y-m-d H:i:s');
            Db::table('platform_role_node')->insert([
                'role_id' => $roleId,
                'node_id' => $nodeId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        return true;
    }

    /**
     * 同步系统显示配置；已有配置只补默认项，不覆盖管理员已保存值。
     *
     * @return array{created:bool,updated:bool,skipped:bool}
     */
    private function syncPlatformAppMeta(bool $dryRun): array
    {
        if (!Schema::hasTable('platform_data')) {
            return ['created' => false, 'updated' => false, 'skipped' => true];
        }

        $now = date('Y-m-d H:i:s');
        $config = $this->loadConfig();
        $record = Db::table('platform_data')
            ->where('name', PlatformAppMeta::CONFIG_NAME)
            ->whereNull('deleted_at')
            ->first();
        if ($record) {
            $current = $this->decodeValue($record->value ?? null);
            $merged = PlatformAppMeta::mergeDefaults($current, $config);
            if ($merged !== $current && !$dryRun) {
                Db::table('platform_data')->where('id', $record->id)->update([
                    'value' => $this->encodeValue($merged),
                    'remark' => '系统参数配置',
                    'updated_at' => $now,
                ]);
            }

            return ['created' => false, 'updated' => $merged !== $current, 'skipped' => false];
        }

        if (!$dryRun) {
            Db::table('platform_data')->insert([
                'name' => PlatformAppMeta::CONFIG_NAME,
                'value' => $this->encodeValue(PlatformAppMeta::mergeDefaults([], $config)),
                'remark' => '系统参数配置',
                'created_by' => 0,
                'updated_by' => 0,
                'created_at' => $now,
                'updated_at' => $now,
                'deleted_at' => null,
            ]);
        }

        return ['created' => true, 'updated' => false, 'skipped' => false];
    }

    /**
     * @param array<string, mixed> $value
     */
    private function encodeValue(array $value): string
    {
        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeValue(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        if (!is_string($value) || trim($value) === '') {
            return [];
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @return array<string, mixed>
     */
    private function loadConfig(): array
    {
        $rows = Db::table('platform_data')
            ->where('name', 'like', 'config_%')
            ->whereNull('deleted_at')
            ->get(['name', 'value']);

        $config = [];
        foreach ($rows as $row) {
            $name = str_replace('config_', '', (string)($row->name ?? ''));
            if ($name === '') {
                continue;
            }

            $config[$name] = $this->decodeConfigValue($row->value ?? null);
        }

        return $config;
    }

    private function decodeConfigValue(mixed $value): mixed
    {
        if (is_array($value)) {
            return $value;
        }
        if (!is_string($value) || trim($value) === '') {
            return null;
        }

        $decoded = json_decode($value, true);

        return json_last_error() === JSON_ERROR_NONE ? $decoded : $value;
    }
}
