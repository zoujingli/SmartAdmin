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

use Hyperf\Database\Query\Builder;
use Hyperf\DbConnection\Db;
use Library\Constants\Status;
use Library\CoreService;
use Library\Exception\ErrorResponseException;
use Library\Interfaces\TenantWorkspaceInterface;
use Library\Service\ReleaseDatabaseService;
use Library\Support\TenantContext;
use Library\Support\WorkspaceConnectionResolver as Route;
use Platform\Mapper\TenantMapper;
use Platform\Model\PlatformTenant;
use Swoole\Coroutine;

use function Hyperf\Config\config;

/**
 * 客户登记、运行路由与维护工具共用物理库身份及归属核验。
 *
 * 连接密文和字段规范由 WorkspaceCredentialService 统一维护，本服务只负责客户、
 * 路由、维护状态、事务和连接探测。
 */
final class WorkspaceService extends CoreService implements TenantWorkspaceInterface
{
    private const CONNECTION_BACKOFF_SECONDS = 10;

    private const REQUEST_DRAIN_TIMEOUT_SECONDS = 10;

    private const REQUEST_DRAIN_POLL_MICROSECONDS = 100_000;

    public function __construct(
        private readonly TenantMapper $tenants,
        private readonly WorkspaceCredentialService $credentials,
    ) {}

    public function sources(): Builder
    {
        return Db::connection('platform_control')->table('platform_workspace_source');
    }

    public function tasks(): Builder
    {
        return Db::connection('platform_control')->table('platform_workspace_task');
    }

    /**
     * 测试独立数据库连接，只执行只读探测，不读取业务表或写入目标库。
     *
     * @param array<string,mixed> $connection
     * @return array{ok:bool,database:string,server_version:string}
     */
    public function testConnection(array $connection, int $tenantId = 0): array
    {
        $normalized = $this->credentials->normalize($connection, false);
        if ($normalized['password'] === '' && $tenantId > 0) {
            $source = $this->sources()->where('tenant_id', $tenantId)->first();
            if ($source && $this->credentials->sameFields($source, $normalized)) {
                $normalized['password'] = $this->credentials->stored($source)['password'];
            }
        }
        if ($normalized['password'] === '') {
            throw new ErrorResponseException('独立数据库密码不能为空');
        }
        $target = Route::makeConnection($this->buildConnectionConfig($normalized), 'workspace_test');
        try {
            $row = $target->selectOne('SELECT @@server_uuid AS server_uuid, DATABASE() AS database_name, VERSION() AS server_version');
            if (!$row || (string)($row->database_name ?? '') !== $normalized['database']) {
                throw new ErrorResponseException('连接成功但数据库名称不匹配');
            }
            $public = Db::connection('platform_control')->selectOne('SELECT @@server_uuid AS server_uuid, DATABASE() AS database_name');
            if ($public && hash_equals((string)$public->server_uuid . '/' . (string)$public->database_name, (string)$row->server_uuid . '/' . (string)$row->database_name)) {
                throw new ErrorResponseException('独立数据库不能指向平台公共库');
            }
            return ['ok' => true, 'database' => $normalized['database'], 'server_version' => (string)$row->server_version];
        } catch (\Throwable $exception) {
            if ($exception instanceof ErrorResponseException) {
                throw $exception;
            }
            throw new ErrorResponseException('独立数据库连接失败，请核对地址、端口、库名、账号和密码');
        } finally {
            $target->disconnect();
        }
    }

    /**
     * 保存客户独立数据库配置。保存前重新探测，密码只以密文写入公共库。
     *
     * @param array<string,mixed> $connection
     */
    public function configure(int $tenantId, array $connection, int $revision = 0): int
    {
        $tenant = PlatformTenant::query()->find($tenantId);
        if (!$tenant) {
            throw new ErrorResponseException('客户不存在');
        }
        $source = $this->sources()->where('tenant_id', $tenantId)->first();
        $normalized = $this->credentials->normalize($connection, false);
        if ($normalized['password'] === '' && $source && $this->credentials->sameFields($source, $normalized)) {
            $normalized['password'] = $this->credentials->stored($source)['password'];
        }
        if ($normalized['password'] === '') {
            throw new ErrorResponseException('独立数据库密码不能为空');
        }
        $this->testConnection($normalized, $tenantId);

        return Db::connection('platform_control')->transaction(function () use ($tenantId, $normalized, $revision) {
            $tenant = PlatformTenant::query()->whereKey($tenantId)->lockForUpdate()->first();
            if (!$tenant) {
                throw new ErrorResponseException('客户不存在');
            }
            // 配置、切库和删除共用客户→路由→数据源锁顺序，排空期间拒绝改写目标连接。
            $route = Db::connection('platform_control')->table('platform_workspace_route')
                ->where('tenant_id', $tenantId)->lockForUpdate()->first();
            if ($route && (bool)$route->draining) {
                throw new ErrorResponseException('客户工作区正在切换，请稍后重试');
            }
            $source = $this->sources()->where('tenant_id', $tenantId)->lockForUpdate()->first();
            $sameConnection = $source && $this->credentials->sameFields($source, $normalized);
            $stored = $source ? $this->credentials->stored($source) : null;
            $keepActive = $source && (bool)$source->active && $sameConnection
                && $stored !== null && hash_equals($stored['password'], $normalized['password']);
            if ($source && ((bool)$source->maintenance || (int)$source->revision !== $revision || ((bool)$source->active && !$keepActive))) {
                throw new ErrorResponseException('请先切回公共数据库并等待维护任务结束');
            }
            $alias = $source?->alias ?: 'tenant_' . $tenantId;
            if ($source === null && $this->sources()->where('alias', $alias)->exists()) {
                $alias .= '_' . substr(bin2hex(random_bytes(4)), 0, 6);
            }
            $ciphertext = $this->credentials->encrypt($normalized);
            $values = [
                'alias' => $alias,
                'connection_ciphertext' => $ciphertext,
                'owner' => $source?->owner ?: bin2hex(random_bytes(16)),
                'physical' => $keepActive ? $source->physical : null,
                'managed_tables' => $keepActive ? $source->managed_tables : null,
                'state' => $keepActive ? $source->state : 'unchecked',
                'checked_at' => $keepActive ? $source->checked_at : null,
                'connection_state' => $keepActive ? $source->connection_state : 'unknown',
                'error' => $keepActive ? $source->error : '',
                'version' => $keepActive ? $source->version : '',
                'last_task' => $keepActive ? $source->last_task : 0,
                'failure_count' => $keepActive ? (int)($source->failure_count ?? 0) : 0,
                'next_check_at' => $keepActive ? ($source->next_check_at ?? null) : null,
                'active' => $keepActive ? 1 : 0,
                'maintenance' => 0,
                'revision' => $keepActive ? (int)$source->revision : ($source ? $revision + 1 : 1),
            ];
            if ($source) {
                $this->sources()->where('id', $source->id)->update($values);
                $id = (int)$source->id;
            } else {
                $id = (int)$this->sources()->insertGetId($values + ['tenant_id' => $tenantId]);
            }
            // 登记目标库不会自动切换业务路由。只有已就绪且保持启用的独立库才标记为当前模式。
            $tenant->update(['workspace_bound' => 1, 'database_mode' => $keepActive ? 'independent' : 'public']);
            return $id;
        });
    }

    /** 将旧版本独立库密文批量重加密为当前工作区密钥，失败项保留原密文并继续处理。 */
    /** @return array{updated:int,failed:array<int,int>} */
    public function rotateCredentialKeys(): array
    {
        if (trim((string)config('workspace.credential.active_key', '')) === '') {
            throw new ErrorResponseException('请先配置当前独立工作区加密密钥');
        }
        $updated = 0;
        $failed = [];
        foreach ($this->sources()->whereNotNull('connection_ciphertext')->orderBy('id')->get(['id', 'connection_ciphertext']) as $source) {
            try {
                $connection = $this->credentials->stored($source);
                $ciphertext = $this->credentials->encrypt($connection);
                if ($ciphertext === (string)$source->connection_ciphertext) {
                    continue;
                }
                $updated += $this->sources()->where('id', $source->id)->where('connection_ciphertext', $source->connection_ciphertext)->update(['connection_ciphertext' => $ciphertext]);
            } catch (\Throwable) {
                $failed[] = (int)$source->id;
            }
        }
        return ['updated' => $updated, 'failed' => $failed];
    }

    /** 设置客户当前选择的数据库模式，公共模式保留已登记的独立库供维护工具使用。 */
    public function setMode(int $tenantId, string $mode, int $revision = 0): void
    {
        if (!in_array($mode, ['public', 'independent'], true)) {
            throw new ErrorResponseException('数据库模式无效');
        }
        $tenant = PlatformTenant::query()->find($tenantId);
        if (!$tenant) {
            throw new ErrorResponseException('客户不存在');
        }
        $source = $this->sources()->where('tenant_id', $tenantId)->first();
        if ($mode === 'independent' && !$source) {
            throw new ErrorResponseException('请先配置独立数据库连接');
        }
        if ($source && (bool)$source->active !== ($mode === 'independent')) {
            // 所有切换统一走排空、物理身份和代际复核流程，避免客户编辑页绕过数据源切换保护。
            $this->switchSource((int)$source->id, $revision, $mode === 'independent');
            return;
        }
        if ((string)$tenant->database_mode !== $mode) {
            PlatformTenant::query()->whereKey($tenantId)->update(['database_mode' => $mode]);
        }
    }

    /** 删除客户前封锁其工作区入口并等待已登记请求结束。 */
    public function drainTenant(int $tenantId): void
    {
        $db = Db::connection('platform_control');
        $db->transaction(function () use ($db, $tenantId): void {
            if (!PlatformTenant::query()->whereKey($tenantId)->lockForUpdate()->first()) {
                throw new ErrorResponseException('客户不存在');
            }
            $route = $db->table('platform_workspace_route')->where('tenant_id', $tenantId)->lockForUpdate()->first();
            if (!$route) {
                $db->table('platform_workspace_route')->insertOrIgnore(['tenant_id' => $tenantId]);
                $route = $db->table('platform_workspace_route')->where('tenant_id', $tenantId)->lockForUpdate()->first();
            }
            if (!$route) {
                throw new ErrorResponseException('客户工作区正在切换，请稍后重试');
            }
            if ((bool)$route->draining) {
                throw new ErrorResponseException('客户工作区正在切换，请稍后重试');
            }
            $db->table('platform_workspace_route')->where('tenant_id', $tenantId)->update(['draining' => 1]);
        });
        if (!$this->waitForRequestsToDrain($tenantId)) {
            $this->endMaintenance($tenantId);
            throw new ErrorResponseException('删除等待在途请求超时，请稍后重试');
        }
    }

    /** 返回客户表单所需的数据库配置，密码永不回显。 */
    public function settings(int $tenantId): array
    {
        $tenant = PlatformTenant::query()->find($tenantId);
        if (!$tenant) {
            throw new ErrorResponseException('客户不存在');
        }
        $source = $this->sources()->where('tenant_id', $tenantId)->first();
        $stored = $source ? $this->credentials->stored($source) : null;
        return [
            'database_mode' => (string)($tenant->database_mode ?: ($source && $source->active ? 'independent' : 'public')),
            'workspace_revision' => (int)($source->revision ?? 0),
            'workspace_active' => (bool)($source->active ?? false),
            'workspace_state' => (string)($source->state ?? 'unchecked'),
            'workspace_connection' => $stored ? [
                'host' => $stored['host'],
                'port' => $stored['port'],
                'database' => $stored['database'],
                'username' => $stored['username'],
            ] : null,
        ];
    }

    public function run(int $tenantId, callable $callback): mixed
    {
        if ($tenantId <= 0) {
            return Route::run($tenantId, 'default', '', $callback);
        }
        $tenant = PlatformTenant::query()->find($tenantId);
        if (!$tenant || !Status::isEnabled((int)$tenant->status)
            || (($expiredAt = trim((string)($tenant->expired_at ?? ''))) !== '' && strtotime($expiredAt) !== false && strtotime($expiredAt) < time())) {
            throw new ErrorResponseException('客户不存在、已禁用或已过期');
        }
        // 所有客户请求都登记在途计数。未登记独立库仍使用公共连接，但删除、切库和维护可以可靠排空并发请求。
        $source = $this->beginRequest($tenantId);
        $pinned = null;
        try {
            if (!$source || !$source->active) {
                return Route::run($tenantId, 'default', '', $callback);
            }
            if ($source->maintenance) {
                throw new ErrorResponseException('独立工作区正在维护');
            }
            if ($this->connectionBackoff($source)) {
                throw new ErrorResponseException('独立工作区连接暂不可用，请稍后重试');
            }
            $config = $this->connectionConfig($source);
            $pool = 'workspace_' . $source->alias;
            $verified = false;
            try {
                $pinned = Route::makeConnection($config, $pool);
                return Route::run($tenantId, $pool, '', function () use ($callback, $source, &$verified) {
                    $this->physical($source);
                    $owner = $this->owner($source);
                    // 物理身份和库内归属复检成功后清除连接退避，恢复后的首个请求即可重新参与调度。
                    if ((string)($source->connection_state ?? '') !== 'online'
                        || (int)($source->failure_count ?? 0) !== 0 || !empty($source->next_check_at)) {
                        $this->sources()->where('id', $source->id)->where('revision', $source->revision)->update([
                            'connection_state' => 'online', 'checked_at' => date('Y-m-d H:i:s'),
                            'failure_count' => 0, 'next_check_at' => null, 'error' => '',
                        ]);
                    }
                    $verified = true;
                    return Route::run((int)$source->tenant_id, Route::pool(), $owner->generation, $callback, null, Route::targetConfig());
                }, $pinned, $config);
            } catch (\Throwable $exception) {
                if (!$verified) {
                    $this->recordConnectionFailure($source, $exception);
                }
                throw $exception;
            }
        } finally {
            if ($pinned !== null) {
                $pinned->disconnect();
            }
            $this->finishRequest($tenantId);
        }
    }

    /** 公共库仅扫描存在候选业务的客户，各独立库按登记状态独立调度。 */
    public function queueTenants(array $publicTenants): array
    {
        $now = time();
        $active = [];
        $bound = [];
        $base = $this->sources()->join('platform_tenant as t', 't.id', '=', 'platform_workspace_source.tenant_id')
            ->where('platform_workspace_source.active', 1)
            ->where('t.status', Status::ENABLED);
        $bound = $base->clone()->pluck('platform_workspace_source.tenant_id')->map(static fn (mixed $id): int => (int)$id)->all();
        $rows = $base->where(static function ($query) use ($now): void {
            $query->whereNull('platform_workspace_source.next_check_at')
                ->orWhere('platform_workspace_source.next_check_at', '<=', date('Y-m-d H:i:s', $now));
        })
            ->select(['platform_workspace_source.tenant_id', 'platform_workspace_source.maintenance', 'platform_workspace_source.connection_state', 'platform_workspace_source.checked_at', 't.expired_at'])
            ->orderByRaw('CASE WHEN platform_workspace_source.next_check_at IS NULL THEN 0 ELSE 1 END')
            ->orderBy('platform_workspace_source.next_check_at')
            ->orderBy('platform_workspace_source.id')
            ->limit((int)config('workspace.scheduler.max_candidates', 128))
            ->get();
        foreach ($rows as $row) {
            $expiredAt = trim((string)($row->expired_at ?? ''));
            if ($expiredAt !== '' && strtotime($expiredAt) !== false && strtotime($expiredAt) < $now) {
                continue;
            }
            if ((bool)$row->maintenance || $this->connectionBackoff($row, $now)) {
                continue;
            }
            $active[(int)$row->tenant_id] = true;
        }
        $publicIds = array_values(array_unique(array_map('intval', $publicTenants)));
        $public = $publicIds === [] ? [] : PlatformTenant::query()->whereIn('id', $publicIds)
            ->where('status', Status::ENABLED)
            ->where(static function ($query) use ($now): void {
                $query->whereNull('expired_at')->orWhere('expired_at', '')->orWhere('expired_at', '>=', date('Y-m-d H:i:s', $now));
            })->pluck('id')->map(static fn (mixed $id): int => (int)$id)->all();
        // 已启用独立库即使离线或退避也不能降级到公共库，避免业务任务误写错误数据源。
        $public = array_diff($public, $bound);
        $maxCandidates = (int)config('workspace.scheduler.max_candidates', 128);
        if (count($public) > $maxCandidates) {
            // 每轮从不同位置开始，避免固定前缀客户长期占满调度配额。
            $offset = (int)(intdiv($now, max(1, self::CONNECTION_BACKOFF_SECONDS)) % count($public));
            $public = array_merge(array_slice($public, $offset), array_slice($public, 0, $offset));
            $public = array_slice($public, 0, $maxCandidates);
        }
        $available = array_keys($active);
        return array_values(array_unique([0, ...$public, ...$available]));
    }

    /** 领取和执行均持有当前工作区的共享锁，切换或重置之后不接手旧代际的任务。 */
    public function inQueue(int $tenantId, ?string $expected, callable $callback): mixed
    {
        if ($tenantId === 0) {
            return TenantContext::withTenant(0, $callback, allowPlatform: true);
        }
        return $this->run($tenantId, static function () use ($expected, $callback, $tenantId) {
            if ($expected !== null && $expected !== Route::generation()) {
                throw new ErrorResponseException('队列工作区或代际已改变');
            }
            return TenantContext::withTenant($tenantId, $callback);
        });
    }

    public function visibleSource(int $id): object
    {
        $source = $this->sources()->where('id', $id)->first();
        if (!$source || !$this->tenants->read($source->tenant_id)) {
            throw new ErrorResponseException('客户数据源不可访问');
        }
        return $source;
    }

    /**
     * 获取登记独立库时可访问的客户选项。
     *
     * 工作区维护权限与客户列表权限可以独立授予，因此由客户 Mapper 使用
     * 工作区数据范围查询，避免下拉越权展示。
     */
    public function tenantOptions(array $params = []): array
    {
        return $this->tenants->getWorkspaceOptions($params);
    }

    public function listing(int $page, int $size): array
    {
        // 只查公共库，客户范围与既有客户列表一致。版本显示使用当前安装包标识。
        $q = $this->sources()->join('platform_tenant as t', 't.id', '=', 'platform_workspace_source.tenant_id')
            ->whereIn('t.id', $this->tenants->visibleIds())->leftJoin('platform_workspace_task as job', 'job.id', '=', 'platform_workspace_source.last_task');
        $size = min(100, max(1, $size));
        $total = $q->count();
        $items = $q->select(['platform_workspace_source.id', 'platform_workspace_source.tenant_id', 't.name', 't.code', 't.database_mode', 'alias', 'active', 'maintenance', 'state', 'connection_state', 'checked_at', 'platform_workspace_source.version', 'platform_workspace_source.revision', 'last_task', 'platform_workspace_source.error', 'platform_workspace_source.connection_ciphertext', 'job.status as task_status'])
            ->orderByDesc('platform_workspace_source.id')->forPage(max(1, $page), $size)->get()->all();
        foreach ($items as $item) {
            try {
                $item->database = $this->credentials->stored($item)['database'];
            } catch (ErrorResponseException) {
                $item->database = '';
            }
            unset($item->connection_ciphertext);
        }
        return ['items' => $items, 'total' => $total, 'target_version' => ReleaseDatabaseService::installationVersion()];
    }

    /** 维护活动独立库前设置排空标记，并在事务外等待已登记请求结束。 */
    public function beginMaintenance(int $sourceId, int $tenantId, int $revision, int $taskId): bool
    {
        $db = Db::connection('platform_control');
        $active = $db->transaction(function () use ($db, $sourceId, $tenantId, $revision, $taskId): bool {
            if (!PlatformTenant::query()->whereKey($tenantId)->lockForUpdate()->first()) {
                throw new ErrorResponseException('客户不存在');
            }
            $route = $db->table('platform_workspace_route')->where('tenant_id', $tenantId);
            if (!$route->exists()) {
                $route->insertOrIgnore(['tenant_id' => $tenantId]);
            }
            $route = $route->lockForUpdate()->first();
            if (!$route) {
                throw new ErrorResponseException('客户工作区正在切换，请稍后重试');
            }
            if ((bool)$route->draining) {
                throw new ErrorResponseException('客户工作区正在切换，请稍后重试');
            }
            $source = $this->sources()->where('id', $sourceId)->lockForUpdate()->first();
            if (!$source || (int)$source->tenant_id !== $tenantId || (int)$source->revision !== $revision || (int)$source->last_task !== $taskId) {
                throw new ErrorResponseException('维护任务绑定已失效');
            }
            if (!(bool)$source->active) {
                return false;
            }
            $db->table('platform_workspace_route')->where('tenant_id', $tenantId)->update(['draining' => 1]);
            return true;
        });
        if ($active && !$this->waitForRequestsToDrain($tenantId)) {
            $this->endMaintenance($tenantId);
            throw new ErrorResponseException('维护等待在途请求超时，原数据源继续提供服务');
        }
        return $active;
    }

    /** 维护完成或失败后解除排空标记，保证备用库维护不影响公共库路由。 */
    public function endMaintenance(int $tenantId): void
    {
        Db::connection('platform_control')->table('platform_workspace_route')->where('tenant_id', $tenantId)->update(['draining' => 0]);
    }

    public function switchSource(int $id, int $revision, bool $active): void
    {
        $source = $this->visibleSource($id);
        if ((bool)$source->active === $active) {
            return;
        }
        $db = Db::connection('platform_control');
        $tenantId = (int)$source->tenant_id;
        $draining = false;
        try {
            $db->transaction(function () use ($db, $id, $active, $revision, $tenantId, &$draining): void {
                if (!PlatformTenant::query()->whereKey($tenantId)->lockForUpdate()->first()) {
                    throw new ErrorResponseException('客户不存在');
                }
                $route = $db->table('platform_workspace_route')->where('tenant_id', $tenantId)->lockForUpdate()->first();
                if (!$route) {
                    $db->table('platform_workspace_route')->insertOrIgnore(['tenant_id' => $tenantId]);
                    $route = $db->table('platform_workspace_route')->where('tenant_id', $tenantId)->lockForUpdate()->first();
                }
                if (!$route) {
                    throw new ErrorResponseException('客户工作区路由不可用');
                }
                if ((bool)$route->draining) {
                    throw new ErrorResponseException('客户工作区正在切换，请稍后重试');
                }
                $s = $this->sources()->where('id', $id)->lockForUpdate()->first();
                if (!$s) {
                    throw new ErrorResponseException('客户数据源不存在');
                }
                if ((bool)$s->active === $active) {
                    return;
                }
                if ((int)$s->revision !== $revision || $s->maintenance) {
                    throw new ErrorResponseException('数据源已变更或正在维护');
                }
                if ($this->tasks()->where('id', $s->last_task)->whereIn('status', ['queued', 'running', 'recovery'])->sharedLock()->first()) {
                    throw new ErrorResponseException('请等待当前维护任务结束后切换');
                }
                $db->table('platform_workspace_route')->where('tenant_id', $tenantId)->update(['draining' => 1]);
                $draining = true;
            });

            if (!$draining) {
                return;
            }
            if (!$this->waitForRequestsToDrain($tenantId)) {
                throw new ErrorResponseException('切换等待在途请求超时，原数据源继续提供服务');
            }

            // 目标库核验不放在公共库事务内，避免连接探测和归属查询长时间占用路由锁。
            $target = $db->table('platform_workspace_source')->where('id', $id)->first();
            if (!$target) {
                throw new ErrorResponseException('客户数据源不存在');
            }
            if ($active) {
                Route::maintain((int)$target->tenant_id, 'workspace_' . $target->alias, '', function () use ($target) {
                    $this->physical($target);
                    if (!$target->physical || $target->state !== 'ready' || $this->owner($target)->version !== ReleaseDatabaseService::installationVersion()) {
                        throw new ErrorResponseException('独立工作区尚未就绪');
                    }
                }, $this->connectionConfig($target));
            }

            $db->transaction(function () use ($db, $id, $active, $revision, $tenantId): void {
                if (!PlatformTenant::query()->whereKey($tenantId)->lockForUpdate()->first()) {
                    throw new ErrorResponseException('客户不存在');
                }
                $route = $db->table('platform_workspace_route')->where('tenant_id', $tenantId)->lockForUpdate()->first();
                $s = $this->sources()->where('id', $id)->lockForUpdate()->first();
                if (!$route || !$s || !(bool)$route->draining || (int)$route->active_requests !== 0) {
                    throw new ErrorResponseException('切换请求状态已变化，请稍后重试');
                }
                if ((bool)$s->active === $active) {
                    $db->table('platform_workspace_route')->where('tenant_id', $tenantId)->update(['draining' => 0]);
                    return;
                }
                if ((int)$s->revision !== $revision || $s->maintenance) {
                    throw new ErrorResponseException('数据源已变更或正在维护');
                }
                $this->sources()->where('id', $id)->update(['active' => $active, 'revision' => $revision + 1]);
                PlatformTenant::query()->whereKey($tenantId)->update(['database_mode' => $active ? 'independent' : 'public']);
                $db->table('platform_workspace_route')->where('tenant_id', $tenantId)->update(['draining' => 0]);
            });
            $draining = false;
        } catch (\PDOException $exception) {
            if ((int)($exception->errorInfo[1] ?? 0) === 1205) {
                throw new ErrorResponseException('切换等待在途请求或任务超时，原数据源继续提供服务');
            }
            throw $exception;
        } finally {
            if ($draining) {
                try {
                    $db->table('platform_workspace_route')->where('tenant_id', $tenantId)->update(['draining' => 0]);
                } catch (\Throwable) {
                    error_log('客户工作区排空标记恢复失败 #' . $tenantId);
                }
            }
        }
    }

    /** MySQL 以实例 UUID 和实际库名识别目标，DNS、端口转发和连接别名均不能冒充隔离。 */
    public function physical(object $s): string
    {
        $fingerprint = static function ($connection): string {
            $r = $connection->selectOne('SELECT @@server_uuid AS uuid, DATABASE() AS db');
            if (empty($r->uuid) || empty($r->db)) {
                throw new ErrorResponseException('无法识别物理数据库');
            }
            return hash('sha256', strtolower($r->uuid . '/' . $r->db));
        };
        $pool = 'workspace_' . $s->alias;
        $temporary = Route::pool() !== $pool;
        $target = $temporary ? Route::makeConnection($this->connectionConfig($s), $pool) : Db::connection();
        try {
            $physical = $fingerprint($target);
            $public = $fingerprint(Db::connection('platform_control'));
            if ($physical === $public || ($s->physical !== null && $s->physical !== $physical)) {
                throw new ErrorResponseException('独立库物理身份不符或指向公共库');
            }
            return $physical;
        } finally {
            if ($temporary) {
                $target->disconnect();
            }
        }
    }

    public function owner(object $s): object
    {
        $row = Db::connection()->table('platform_workspace_owner')->where('id', 1)->first();
        if (!$row || (int)$row->tenant_id !== (int)$s->tenant_id || !hash_equals($s->owner, $row->owner)) {
            throw new ErrorResponseException('独立库归属不符');
        }
        return $row;
    }

    /** 返回动态连接参数，连接密文由平台运行密钥解开后只在当前调用栈使用。 */
    public function connectionConfig(object $source): array
    {
        $stored = $this->credentials->stored($source);
        return $this->buildConnectionConfig($stored);
    }

    /** 在途请求登记只锁定路由行，提交后释放数据库事务。 */
    private function beginRequest(int $tenantId): ?object
    {
        $db = Db::connection('workspace_guard');
        return $db->transaction(function () use ($db, $tenantId): ?object {
            $route = $db->table('platform_workspace_route')->where('tenant_id', $tenantId)->lockForUpdate()->first();
            if (!$route) {
                $db->table('platform_workspace_route')->insertOrIgnore(['tenant_id' => $tenantId]);
                $route = $db->table('platform_workspace_route')->where('tenant_id', $tenantId)->lockForUpdate()->first();
            }
            if (!$route) {
                throw new ErrorResponseException('客户工作区路由不可用');
            }
            if ((bool)$route->draining) {
                throw new ErrorResponseException('客户工作区正在切换，请稍后重试');
            }

            $source = $db->table('platform_workspace_source')->where('tenant_id', $tenantId)->lockForUpdate()->first();
            if (!$source && PlatformTenant::query()->find($tenantId)?->workspace_bound) {
                throw new ErrorResponseException('客户数据库绑定缺失');
            }
            if ($source && $source->active && $source->maintenance) {
                throw new ErrorResponseException('独立工作区正在维护');
            }
            if ($source && $source->active && $this->connectionBackoff($source)) {
                throw new ErrorResponseException('独立工作区连接暂不可用，请稍后重试');
            }

            $db->table('platform_workspace_route')->where('tenant_id', $tenantId)->update([
                'active_requests' => max(0, (int)$route->active_requests) + 1,
            ]);
            return $source;
        });
    }

    /** 请求结束后短事务递减在途计数，失败时保留原请求结果并记录诊断。 */
    private function finishRequest(int $tenantId): void
    {
        try {
            $db = Db::connection('workspace_guard');
            $db->transaction(function () use ($db, $tenantId): void {
                $route = $db->table('platform_workspace_route')->where('tenant_id', $tenantId)->lockForUpdate()->first();
                if (!$route) {
                    return;
                }
                $db->table('platform_workspace_route')->where('tenant_id', $tenantId)->update([
                    'active_requests' => max(0, (int)$route->active_requests - 1),
                ]);
            });
        } catch (\Throwable) {
            error_log('客户工作区在途请求计数释放失败 #' . $tenantId);
        }
    }

    private function waitForRequestsToDrain(int $tenantId): bool
    {
        $deadline = microtime(true) + self::REQUEST_DRAIN_TIMEOUT_SECONDS;
        $db = Db::connection('platform_control');
        while (true) {
            $count = (int)$db->table('platform_workspace_route')->where('tenant_id', $tenantId)->value('active_requests');
            if ($count <= 0) {
                return true;
            }
            if (microtime(true) >= $deadline) {
                return false;
            }
            if (class_exists(Coroutine::class) && Coroutine::getCid() > 0) {
                Coroutine::sleep(self::REQUEST_DRAIN_POLL_MICROSECONDS / 1_000_000);
            } else {
                usleep(self::REQUEST_DRAIN_POLL_MICROSECONDS);
            }
        }
    }

    /** 独立库连接失败后短暂退避，避免三个调度进程每秒重复建立失败连接。 */
    private function connectionBackoff(object $source, ?int $now = null): bool
    {
        if (!in_array((string)($source->connection_state ?? ''), ['offline', 'invalid'], true) || empty($source->checked_at)) {
            return false;
        }

        $checkedAt = strtotime((string)$source->checked_at);
        return $checkedAt !== false && ($now ?? time()) - $checkedAt < self::CONNECTION_BACKOFF_SECONDS;
    }

    /** 仅在物理身份或归属校验完成前记录连接失败，业务 SQL 异常不会把库误标为离线。 */
    private function recordConnectionFailure(object $source, \Throwable $exception): void
    {
        $connectionFailure = $exception instanceof \PDOException
            || str_contains(strtolower($exception::class), 'connectionexception')
            || str_contains(strtolower($exception->getMessage()), 'connection');
        $state = $connectionFailure ? 'offline' : 'invalid';
        try {
            $this->sources()->where('id', $source->id)->where('revision', $source->revision)->update([
                'connection_state' => $state,
                'checked_at' => date('Y-m-d H:i:s'),
                'failure_count' => min(255, (int)($source->failure_count ?? 0) + 1),
                'next_check_at' => date('Y-m-d H:i:s', time() + $this->connectionBackoffDelay((int)($source->failure_count ?? 0) + 1)),
                'error' => $exception instanceof ErrorResponseException ? $exception->getMessage() : '独立数据库连接或归属校验失败',
            ]);
        } catch (\Throwable) {
            // 公共库自身不可用时无法更新检查结果，保留原始失败供上层处理。
        }
    }

    private function connectionBackoffDelay(int $failureCount): int
    {
        $max = (int)config('workspace.scheduler.max_backoff_seconds', 300);
        return min($max, 10 * (2 ** min(8, max(0, $failureCount - 1))));
    }
}
