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

use Doctrine\DBAL\Exception\ConnectionException;
use Doctrine\DBAL\Exception\ConstraintViolationException;
use Hyperf\DbConnection\Db;
use Library\Constants\Status;
use Library\CoreService;
use Library\Exception\ErrorResponseException;
use Library\Exception\NotAllowResponseException;
use Library\Service\ReleaseDatabaseService;
use Library\Support\BackgroundIdentity;
use Library\Support\TenantContext;
use Library\Support\WorkspaceConnectionResolver as Route;
use Platform\Model\PlatformTenant;
use Platform\Model\PlatformUser;
use Swoole\Coroutine;
use Swoole\Timer;

use function Hyperf\Config\config;

/** 持久化工具队列。领取、排空、断点和目标版本都以公共库记录为准。 */
final class WorkspaceTaskService extends CoreService
{
    public const PERMISSIONS = ['check' => 'check', 'initialize' => 'initialize', 'upgrade' => 'upgrade', 'reset' => 'reset', 'resume' => 'reset', 'restore' => 'reset'];

    private const RESET_STEPS = ['resetting', 'rebuilding', 'verifying', 'restoring'];

    public function __construct(private WorkspaceService $workspaces, private ReleaseDatabaseService $release, private PasswordCryptoService $crypto, private TenantService $tenants) {}

    public function submit(int $id, string $operation, array $input, PlatformUser $actor): int
    {
        $s = $this->workspaces->visibleSource($id);
        if (!isset(self::PERMISSIONS[$operation]) || !$actor->hasPermission('platform.workspace.' . self::PERMISSIONS[$operation])) {
            throw new NotAllowResponseException('无客户数据库工具权限');
        }
        $revision = (int)($input['revision'] ?? 0);
        $recovery = in_array($operation, ['restore', 'resume'], true);
        $proof = null;
        if ($operation === 'reset' || $recovery) {
            $payload = $input['admin_password'] ?? null;
            $purpose = sprintf('platform.workspace.%s.%d.%d.%d.%d.%d', $operation, $actor->getId(), $s->tenant_id, $id, $revision, (int)($input['task_id'] ?? 0));
            if (!$actor->passVerify($this->crypto->decryptPassword($payload, $purpose, 'admin_password'))) {
                // 操作日志从业务响应获取目标；验密失败不生成任务。
                throw new ErrorResponseException('平台管理员密码校验失败', ['tenant_id' => (int)$s->tenant_id, 'source_id' => $id, 'alias' => $s->alias, 'active' => (bool)$s->active]);
            }
            $proof = hash('sha256', $payload['nonce']);
        }
        $username = '';
        $verifier = null;
        if (in_array($operation, ['initialize', 'reset'], true)) {
            $data = _vali(['username.required' => '请填写新管理员账号', 'username.max:20' => '管理员账号最多20位',
                'password.required' => '请填写初始密码', 'password.min:6' => '初始密码至少6位', 'password.max:72' => '初始密码最多72位'], [
                    'username' => trim((string)($input['username'] ?? '')), 'password' => $this->crypto->decryptPassword($input['password'] ?? null, 'platform.workspace.initialize.password'),
                ]);
            $username = $data['username'];
            $verifier = password_hash($data['password'], PASSWORD_DEFAULT);
        }
        $db = Db::connection('platform_control');
        return $db->transaction(function () use ($db, $s, $revision, $operation, $actor, $recovery, $input, $username, $verifier, $proof) {
            // 维护任务提交与切库、改绑、删除统一按客户→路由→数据源加锁，避免逆序死锁。
            $tenant = PlatformTenant::query()->whereKey((int)$s->tenant_id)->lockForUpdate()->first();
            if (!$tenant) {
                throw new ErrorResponseException('客户不存在');
            }
            $route = $db->table('platform_workspace_route')->where('tenant_id', (int)$s->tenant_id)->lockForUpdate()->first();
            if (!$route) {
                $db->table('platform_workspace_route')->insertOrIgnore(['tenant_id' => (int)$s->tenant_id]);
                $route = $db->table('platform_workspace_route')->where('tenant_id', (int)$s->tenant_id)->lockForUpdate()->first();
            }
            if (!$route || (bool)$route->draining) {
                throw new ErrorResponseException('客户工作区正在切换，请稍后重试');
            }
            $source = $this->workspaces->sources()->where('id', $s->id)->lockForUpdate()->first();
            if (!$source || (int)$source->revision !== $revision) {
                $tenant = $source ? PlatformTenant::query()->find($source->tenant_id) : null;
                throw new ErrorResponseException('业务数据源或绑定已变化，请核对后重新确认', $tenant ? ['source_id' => (int)$source->id,
                    'name' => $tenant->name, 'code' => $tenant->code, 'alias' => $source->alias, 'active' => (bool)$source->active, 'revision' => (int)$source->revision] : null);
            }
            $last = $this->workspaces->tasks()->where('id', $source->last_task)->first();
            $identity = json_encode(BackgroundIdentity::capture($actor), JSON_THROW_ON_ERROR);
            if ($recovery) {
                if (!$last || $last->status !== 'recovery' || $last->operation !== 'reset' || (int)$last->id !== (int)($input['task_id'] ?? 0)) {
                    throw new ErrorResponseException('任务当前不可恢复');
                }
                if ($last->step === 'restoring' && $operation !== 'restore') {
                    throw new ErrorResponseException('备份恢复已开始，请继续恢复原备份');
                }
                if ($operation === 'resume' && $last->version !== ReleaseDatabaseService::installationVersion()) {
                    throw new ErrorResponseException('目标发布版本已变化，请恢复本次原备份后升级');
                }
                $id = (int)$last->id;
                $this->workspaces->tasks()->where('id', $id)->update(['directive' => $operation, 'status' => 'queued', 'actor' => $identity, 'actions' => $this->action($last->actions, $operation, (int)$actor->id), 'finished_at' => null]);
            } else {
                $confirmId = (int)($input['confirm_task_id'] ?? 0);
                if ($last && in_array($last->status, ['queued', 'running', 'recovery'], true)) {
                    if ($last->operation === $operation && $last->status !== 'recovery' && (int)$last->operator_id === $actor->getId() && $last->username === $username && (int)$last->revision === $revision && (int)$last->confirm_task_id === $confirmId) {
                        return (int)$last->id;
                    }
                    throw new ErrorResponseException('目标库已有维护任务');
                }
                if ($confirmId && ($operation !== 'upgrade' || !$last || (int)$last->id !== $confirmId || $last->status !== 'awaiting_confirmation'
                    || (int)$last->revision !== $revision || $last->version !== ReleaseDatabaseService::installationVersion())) {
                    throw new ErrorResponseException('待确认的结构差异已失效，请重新检查');
                }
                $id = $this->enqueue($source, $operation, (int)$actor->id, $identity, $username, $confirmId);
            }
            if ($proof !== null) {
                if (!$db->table('platform_workspace_authorization')->insertOrIgnore(['digest' => $proof, 'task_id' => $id])) {
                    throw new ErrorResponseException('重置授权已消费');
                }
            }
            if ($verifier !== null) {
                $db->table('platform_workspace_credential')->insert(['task_id' => $id, 'verifier' => $verifier]);
            }
            return $id;
        });
    }

    /** 两个正式发布入口先升级公共库，再逐库运行客户维护任务。成功与失败均保留本次操作的备份编号。 */
    public function restorePublicRelease(string $command, bool $force, bool $dryRun, bool $withData = false): array
    {
        $progress = [];
        try {
            $report = $this->release->restore(true, $withData, $force, $dryRun, progress: $progress);
        } catch (\Throwable $failure) {
            if (!$dryRun) {
                $this->recordPublicRelease($command, $force, $progress, $failure);
            }
            throw $failure;
        }
        if (!$dryRun) {
            $this->recordPublicRelease($command, $force, $progress, null);
        }
        $report['workspaces'] = $this->releaseAll($force, $dryRun);
        return $report;
    }

    /** 调度进程扫描有限数量的任务；过期租约仍须取得服务端会话锁后才能接管。 */
    public function pending(): array
    {
        return $this->workspaces->tasks()->where(function ($q) {
            // 发布进程优先领取刚提交的任务；崩溃后由运行同版本的调度器接管。
            $q->where('status', 'queued')->where(function ($q) {
                $q->where('operation', '!=', 'release')->orWhere('heartbeat_at', '<', date('Y-m-d H:i:s', time() - 60));
            });
        })->orWhere(function ($q) {
            $q->where('status', 'running')->where('heartbeat_at', '<', date('Y-m-d H:i:s', time() - 60));
        })->orderBy('id')->limit(4)->pluck('id')->all();
    }

    public function detail(int $sourceId, int $taskId): array
    {
        $this->workspaces->visibleSource($sourceId);
        $job = $this->workspaces->tasks()->where('source_id', $sourceId)->where('id', $taskId)->first([
            'id', 'source_id', 'revision', 'tenant_id', 'operation', 'operator_id', 'version', 'step', 'status', 'username', 'started_at', 'finished_at', 'heartbeat_at', 'backup', 'error', 'differences', 'target_alias', 'target_active', 'actions', 'confirm_task_id',
        ]);
        if (!$job) {
            throw new ErrorResponseException('客户维护任务不存在');
        }
        $job->actions = json_decode($job->actions ?? '[]', true, flags: JSON_THROW_ON_ERROR);
        return (array)$job;
    }

    public function execute(int $id): void
    {
        $db = Db::connection('platform_control');
        $jobs = $this->workspaces->tasks();
        $job = $jobs->where('id', $id)->first();
        if (!$job) {
            return;
        }
        $lock = 'smart.workspace.' . substr(hash('sha256', $db->getDatabaseName() . '/' . $job->source_id), 0, 48);
        if (!(int)$db->selectOne('SELECT GET_LOCK(?, 0) AS acquired', [$lock])->acquired) {
            return;
        }
        $timer = null;
        $s = null;
        $draining = false;
        try {
            // 领取前再次按任务编号读取，不能因为共享 Builder 被复用而误取其它客户的首条任务。
            $job = $this->workspaces->tasks()->where('id', $id)->first();
            if (!$job) {
                return;
            }
            if (!in_array($job->status, ['queued', 'running'], true)) {
                return;
            }
            // 普通后台任务不因客户失效继续写入；显式发布命令仍需逐库完成结构升级，避免版本分裂。
            if ((int)$job->operator_id === 0 && (int)$job->tenant_id > 0 && $job->operation !== 'release') {
                $tenant = PlatformTenant::query()->find((int)$job->tenant_id);
                $expiredAt = trim((string)($tenant?->expired_at ?? ''));
                if (!$tenant || !Status::isEnabled((int)$tenant->status)
                    || ($expiredAt !== '' && strtotime($expiredAt) !== false && strtotime($expiredAt) < time())) {
                    throw new ErrorResponseException('客户不存在、已禁用或已过期');
                }
            }
            $protect = $job->operation === 'reset' && in_array($job->step, self::RESET_STEPS, true);
            if ($job->status === 'running' && $protect) {
                // 接管崩溃的重置任务时由同一任务清理残留排空标记，避免恢复入口被旧进程状态阻塞。
                $this->workspaces->endMaintenance((int)$job->tenant_id);
                $this->finish($job, 'recovery', '工作进程中断，请重新验密后恢复');
                return;
            }
            if ($job->operation !== 'check') {
                $draining = $this->workspaces->beginMaintenance((int)$job->source_id, (int)$job->tenant_id, (int)$job->revision, (int)$job->id);
            }
            $s = $db->transaction(function () use ($job, $jobs) {
                // 排空正在使用的工作区；备用库维护无需等待公共库业务。先取路由锁再锁登记行。
                $s = $this->workspaces->sources()->where('id', $job->source_id)->lockForUpdate()->first();
                if (!$s || (int)$s->revision !== (int)$job->revision || (int)$s->last_task !== (int)$job->id || (int)$s->tenant_id !== (int)$job->tenant_id) {
                    throw new ErrorResponseException('任务绑定已失效');
                }
                // 只有重新验密的原备份恢复读取任务绑定的快照。续建与升级仍须使用提交时的发布包。
                if (!($job->operation === 'reset' && $job->directive === 'restore') && $job->version !== ReleaseDatabaseService::installationVersion()) {
                    throw new ErrorResponseException('目标发布版本已变化');
                }
                $jobs->where('id', $job->id)->update(['status' => 'running', 'started_at' => $job->started_at ?? date('Y-m-d H:i:s'), 'heartbeat_at' => date('Y-m-d H:i:s')]);
                if ($job->operation !== 'check') {
                    $this->workspaces->sources()->where('id', $s->id)->update(['maintenance' => 1]);
                }
                return $s;
            });
            if (Coroutine::getCid() > 0) {
                $timer = Timer::tick(15000, function () use ($id) {
                    try {
                        $this->workspaces->tasks()->where('id', $id)->where('status', 'running')->update(['heartbeat_at' => date('Y-m-d H:i:s')]);
                    } catch (\Throwable) {
                        // 心跳暂时不可用时数据库会话锁仍保护执行者，由下一个周期续约。
                        error_log('客户库维护任务心跳失败 #' . $id);
                    }
                });
            }
            $perform = function () use ($s, $job) {
                if ($job->operator_id) {
                    $this->workspaces->visibleSource((int)$s->id);
                }
                $online = false;
                try {
                    return Route::maintain((int)$s->tenant_id, 'workspace_' . $s->alias, $job->generation, function () use ($s, $job, &$online) {
                        $physical = $this->workspaces->physical($s);
                        $online = true;
                        $this->workspaces->sources()->where('id', $s->id)->where('revision', $job->revision)->update([
                            'physical' => $physical,
                            'connection_state' => 'online',
                            'checked_at' => date('Y-m-d H:i:s'),
                            'failure_count' => 0,
                            'next_check_at' => null,
                        ]);
                        // 物理核验、会话锁、DDL 和归属复检共享一条禁止自动重放的连接。
                        $target = Db::connection();
                        if (!(int)$target->selectOne('SELECT GET_LOCK(?, 0) AS acquired', [$physical])->acquired) {
                            throw new ErrorResponseException('独立库已被占用');
                        }
                        try {
                            return $this->maintain($s, $job, $job->operation === 'release' && $job->directive === 'approved');
                        } finally {
                            $target->selectOne('SELECT RELEASE_LOCK(?)', [$physical]);
                        }
                    }, $this->workspaces->connectionConfig($s));
                } catch (\Throwable $exception) {
                    if (!$online) {
                        $this->workspaces->sources()->where('id', $s->id)->where('revision', $job->revision)->update([
                            'connection_state' => $exception instanceof ErrorResponseException ? 'invalid' : 'offline',
                            'checked_at' => date('Y-m-d H:i:s'),
                            'failure_count' => min(255, (int)($s->failure_count ?? 0) + 1),
                            'next_check_at' => date('Y-m-d H:i:s', time() + min((int)config('workspace.scheduler.max_backoff_seconds', 300), 10 * (2 ** min(8, (int)($s->failure_count ?? 0))))),
                        ]);
                    }
                    throw $exception;
                }
            };
            $state = $job->operation === 'release' && !(int)$job->operator_id ? $perform() : BackgroundIdentity::run(
                json_decode($job->actor, true, flags: JSON_THROW_ON_ERROR),
                PlatformUser::class,
                'platform.workspace.' . self::PERMISSIONS[$job->operation],
                $perform
            );
            $taskStatus = (string)($state['task_status'] ?? 'done');
            unset($state['task_status']);
            $db->transaction(function () use ($s, $job, $state, $taskStatus, $db) {
                $status = $taskStatus;
                $this->finish($job, $status);
                $this->workspaces->sources()->where('id', $s->id)->where('revision', $job->revision)->update($state + ['maintenance' => $job->operation === 'check' && $s->maintenance ? 1 : 0, 'error' => '']);
                $db->table('platform_workspace_credential')->where('task_id', $job->id)->delete();
            });
            $final = $this->workspaces->tasks()->where('id', $job->id)->first(['status', 'backup', 'error']);
            $this->recordTaskAudit($job, (string)($final?->status ?? $taskStatus), (string)($final?->error ?? ''), (string)($final?->backup ?? ''));
        } catch (\Throwable $exception) {
            $step = $this->workspaces->tasks()->where('id', $job->id)->value('step');
            $recover = $job->operation === 'reset' && in_array($step, self::RESET_STEPS, true);
            $freeze = $recover || (in_array($job->operation, ['release', 'upgrade'], true) && in_array($step, ['schema', 'verifying'], true))
                || (bool)($s?->maintenance ?? false);
            $error = $exception instanceof ErrorResponseException ? $exception->getMessage() : '数据库操作失败，请核对连接、权限和任务步骤';
            $db->transaction(function () use ($job, $recover, $freeze, $error, $db) {
                $this->finish($job, $recover ? 'recovery' : 'failed', $error);
                $this->workspaces->sources()->where('id', $job->source_id)->where('revision', $job->revision)->where('last_task', $job->id)
                    ->update(['state' => 'error', 'maintenance' => $freeze ? 1 : 0, 'error' => $error]);
                if (!$recover) {
                    $db->table('platform_workspace_credential')->where('task_id', $job->id)->delete();
                }
            });
            $final = $this->workspaces->tasks()->where('id', $job->id)->first(['status', 'backup', 'error']);
            $this->recordTaskAudit($job, (string)($final?->status ?? ($recover ? 'recovery' : 'failed')), (string)($final?->error ?? $error), (string)($final?->backup ?? $job->backup));
        } finally {
            if ($timer) {
                Timer::clear($timer);
            }
            if ($draining) {
                try {
                    $this->workspaces->endMaintenance((int)$job->tenant_id);
                } catch (\Throwable) {
                    error_log('客户工作区维护排空标记恢复失败 #' . $job->id);
                }
            }
            $db->selectOne('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }

    private function enqueue(object $s, string $operation, int $operator, ?string $actor = null, string $username = '', int $confirmId = 0): int
    {
        $id = (int)$this->workspaces->tasks()->insertGetId(['source_id' => $s->id, 'revision' => $s->revision, 'tenant_id' => $s->tenant_id,
            'operator_id' => $operator, 'actor' => $actor, 'operation' => $operation,
            'target_alias' => $s->alias, 'target_active' => (int)$s->active, 'confirm_task_id' => $confirmId,
            'actions' => $this->action(null, $confirmId ? 'confirm' : $operation, $operator), 'version' => ReleaseDatabaseService::installationVersion(),
            'generation' => bin2hex(random_bytes(16)), 'username' => $username, 'status' => 'queued', 'heartbeat_at' => date('Y-m-d H:i:s')]);
        $this->workspaces->sources()->where('id', $s->id)->update(['last_task' => $id]);
        return $id;
    }

    /** 任务历史只记录操作和执行者，保留最初提交人以及每位恢复人的记录。 */
    private function action(?string $history, string $action, int $operator, array $outcome = []): string
    {
        $entries = json_decode($history ?? '[]', true, flags: JSON_THROW_ON_ERROR);
        $entries[] = ['action' => $action, 'operator_id' => $operator, 'at' => date('Y-m-d H:i:s')] + $outcome;
        return json_encode($entries, JSON_THROW_ON_ERROR);
    }

    /** 恢复可再次使用原任务；逐次保存结果，后一次成功仍可追溯上一次失败的步骤和原因。 */
    private function finish(object $job, string $status, string $error = ''): void
    {
        $row = $this->workspaces->tasks()->where('id', $job->id);
        $current = $row->first(['actions', 'step', 'backup']);
        $operator = (int)(json_decode($job->actor ?? '{}', true)['user_id'] ?? $job->operator_id);
        $history = $this->action($current->actions, $status, $operator, ['step' => $current->step, 'backup' => $current->backup, 'error' => $error]);
        $row->update(['status' => $status, 'step' => $error === '' ? $status : $current->step, 'error' => $error,
            'finished_at' => date('Y-m-d H:i:s'), 'actions' => $history]);
    }

    /** 公共库的命令执行与客户维护任务共用平台审计，预演不写入记录。 */
    private function recordPublicRelease(string $command, bool $force, array $progress, ?\Throwable $failure): void
    {
        try {
            $db = Db::connection('platform_control');
            $schema = $db->getSchemaBuilder();
            // 首装失败可能还没有日志表；误将独立库指定为公共库时禁止向该库写任何记录。
            if (!$schema->hasTable('platform_logs_action') || ($schema->hasTable('platform_workspace_owner') && $db->table('platform_workspace_owner')->exists())) {
                return;
            }
            // 异常原文可能携带 SQL、绑定参数或连接信息，日志只保留固定故障类别和已经完成的备份编号。
            $reason = match (true) {
                $failure === null => '',
                $failure instanceof ConstraintViolationException => '数据库约束冲突',
                $failure instanceof ConnectionException => '数据库连接失败',
                default => '请核对该步骤的命令报告',
            };
            make(LogsActionService::class)->write(['identity_type' => 'platform', 'tenant_id' => 0, 'username' => '发布命令',
                'method' => 'CLI', 'router' => $command, 'name' => '公共库发布升级', 'remark' => $failure ? $progress['step'] . '失败，' . $reason : '执行完成',
                'request_data' => json_encode(['target' => 'default', 'force' => $force], JSON_THROW_ON_ERROR),
                'response_code' => $failure ? '500' : '200', 'response_data' => json_encode(['backup' => $progress['backup'], 'step' => $progress['step'], 'error' => $reason], JSON_THROW_ON_ERROR)]);
        } catch (\Throwable $exception) {
            if ($failure === null) {
                throw $exception;
            }
            // 公共库离线时以命令的原始失败为准，不让审计异常覆盖诊断。
            error_log('发布命令失败，公共库操作日志暂不可写');
        }
    }

    /** 发布命令逐库执行与后台相同的预检。未开通、离线和审批失败各自留痕。 */
    private function releaseAll(bool $force, bool $dryRun): array
    {
        $results = [];
        // 首次安装或从旧版预演时，公共库元数据表也可能尚未建立。
        if (!Db::connection('platform_control')->getSchemaBuilder()->hasTable('platform_workspace_source')) {
            return [];
        }
        foreach ($this->workspaces->sources()->orderBy('id')->get() as $source) {
            $id = (int)$source->id;
            $target = ['source_id' => $id, 'tenant_id' => (int)$source->tenant_id, 'alias' => $source->alias, 'active' => (bool)$source->active];
            try {
                if ($dryRun) {
                    $results[$id] = $target + Route::maintain((int)$source->tenant_id, 'workspace_' . $source->alias, '', function () use ($source) {
                        $this->workspaces->physical($source);
                        return $this->maintain($source, (object)['operation' => 'preview', 'version' => ReleaseDatabaseService::installationVersion()], false);
                    }, $this->workspaces->connectionConfig($source));
                    continue;
                }
                $job = Db::connection('platform_control')->transaction(function () use ($id, $force) {
                    $candidate = $this->workspaces->sources()->where('id', $id)->first();
                    if (!$candidate) {
                        throw new ErrorResponseException('客户数据源不存在');
                    }
                    $tenant = PlatformTenant::query()->whereKey((int)$candidate->tenant_id)->lockForUpdate()->first();
                    if (!$tenant) {
                        throw new ErrorResponseException('客户不存在');
                    }
                    $db = Db::connection('platform_control');
                    $route = $db->table('platform_workspace_route')->where('tenant_id', (int)$candidate->tenant_id)->lockForUpdate()->first();
                    if (!$route) {
                        $db->table('platform_workspace_route')->insertOrIgnore(['tenant_id' => (int)$candidate->tenant_id]);
                        $route = $db->table('platform_workspace_route')->where('tenant_id', (int)$candidate->tenant_id)->lockForUpdate()->first();
                    }
                    if (!$route || (bool)$route->draining) {
                        throw new ErrorResponseException('客户工作区正在切换，请稍后重试');
                    }
                    $s = $this->workspaces->sources()->where('id', $id)->lockForUpdate()->first();
                    if (!$s) {
                        throw new ErrorResponseException('客户数据源不存在');
                    }
                    $busy = $this->workspaces->tasks()->where('id', $s->last_task)->whereIn('status', ['running', 'queued', 'recovery'])->value('id');
                    if ($busy !== null) {
                        return ['task_id' => (int)$busy, 'status' => 'blocked'];
                    }
                    $id = $this->enqueue($s, 'release', 0);
                    if ($force) {
                        $this->workspaces->tasks()->where('id', $id)->update(['directive' => 'approved']);
                    }
                    return $id;
                });
                if (is_array($job)) {
                    $results[$id] = $target + $job;
                    continue;
                }
                $this->execute($job);
                $result = $this->workspaces->tasks()->where('id', $job)->first(['status', 'backup', 'error']);
                $results[$id] = $target + ['task_id' => $job, 'status' => $result->status, 'backup' => $result->backup, 'error' => $result->error];
            } catch (\Throwable $e) {
                $results[$id] = $target + ['status' => $e instanceof \PDOException ? 'offline' : 'blocked',
                    'error' => $e instanceof ErrorResponseException ? $e->getMessage() : '无法连接或预检目标数据库'];
            }
        }
        return $results;
    }

    /** 任务最终状态写入平台操作日志，密码、连接密文和原始异常只保留在受控任务字段。 */
    private function recordTaskAudit(object $job, string $status, string $error = '', string $backup = ''): void
    {
        try {
            make(LogsActionService::class)->write([
                'identity_type' => 'platform',
                'tenant_id' => 0,
                'username' => $job->operator_id ? '平台管理员' : '发布命令',
                'method' => 'WORKSPACE_TASK',
                'router' => 'platform/workspace/task/' . $job->id,
                'name' => '客户独立库维护任务',
                'remark' => $status . ($error === '' ? '' : '：' . $error),
                'request_data' => json_encode(['task_id' => (int)$job->id, 'tenant_id' => (int)$job->tenant_id, 'source_id' => (int)$job->source_id, 'operation' => $job->operation], JSON_THROW_ON_ERROR),
                'response_code' => in_array($status, ['done', 'ready'], true) ? '200' : '500',
                'response_data' => json_encode(['task_id' => (int)$job->id, 'status' => $status, 'backup' => $backup, 'error' => $error], JSON_THROW_ON_ERROR),
            ]);
        } catch (\Throwable) {
            error_log('客户独立库维护任务审计写入失败 #' . $job->id);
        }
    }

    private function maintain(object $s, object $job, bool $force): array
    {
        $db = Db::connection();
        $tables = $db->select('SELECT TABLE_NAME AS name, ENGINE AS engine FROM information_schema.tables WHERE table_schema = DATABASE()');
        $empty = $tables === [];
        $owner = $empty ? null : $this->workspaces->owner($s);
        $reset = $job->operation === 'reset';
        $recovery = $reset && $job->directive !== '';
        $restoring = $reset && $job->directive === 'restore';
        if ($recovery) {
            // 即使目标已删空，仍须核对原物理库、任务断点、备份摘要和备份内的归属行。
            if (!$s->maintenance || !$s->physical || !in_array($job->step, self::RESET_STEPS, true)) {
                throw new ErrorResponseException('原任务备份或恢复步骤校验失败');
            }
            $this->release->verifyWorkspaceBackup($job->backup, $s, $job->digest);
        }
        // 重置直接对照发布快照。半成品可能缺少业务表，此时不能要求旧数据先通过升级修复。
        $preview = $reset ? null : $this->release->restore(install: true, dryRun: true);
        $allowed = $reset ? array_map(static fn ($table) => $table->getName(), $this->release->workspaceInstallSchema()->getTables()) : $preview['meta']['schema_tables'];
        // 旧清单随绑定保存。旧版正式表的 DROP 仍需审批；任何单次检查都不能把外来表收为已知表。
        $managed = json_decode($s->managed_tables ?? '[]', true, flags: JSON_THROW_ON_ERROR);
        $retiring = array_diff(array_column($tables, 'name'), $allowed);
        $unknown = array_diff($retiring, $managed);
        if ($unknown && $restoring) {
            $plan = $this->release->restore(withData: true, dryRun: true, backupId: $job->backup);
            $unknown = array_diff($unknown, $plan['meta']['schema_tables']);
        }
        if ($unknown || array_diff(array_column($tables, 'engine'), ['InnoDB']) !== []) {
            throw new ErrorResponseException('存在未识别的表或非事务表');
        }
        $dirty = $preview && ($preview['safe_sql'] || $preview['destructive_sql'] || $preview['data_repair_preview']['required']);
        $initializing = $owner !== null && $owner->generation === '' && $owner->version === '';
        $state = $empty || $initializing ? 'empty' : ($dirty || $owner->version !== $job->version ? 'outdated' : 'ready');
        if ($job->operation === 'preview') {
            return ['status' => $state, 'safe_sql' => $preview['safe_sql'], 'destructive_sql' => $preview['destructive_sql']];
        }
        // 开通事务已提交而任务尚未确认时，租约接管只复检，不再次创建账号或回报开通失败。
        $initialized = $job->operation === 'initialize' && $state === 'ready' && $owner?->generation === $job->generation;
        $jobs = $this->workspaces->tasks()->where('id', $job->id);
        $actualSql = $preview['destructive_sql'] ?? [];
        $jobs->update(['differences' => json_encode($actualSql, JSON_THROW_ON_ERROR), 'heartbeat_at' => date('Y-m-d H:i:s')]);
        if ($initialized || $job->operation === 'check' || ($job->operation === 'release' && $state !== 'outdated')) {
            $result = ['state' => $state, 'version' => $owner->version ?? ''];
            if ($state === 'ready') {
                $result['managed_tables'] = json_encode($allowed, JSON_THROW_ON_ERROR);
            }
            return $result;
        }
        if (($job->operation === 'initialize' && ($state !== 'empty' || (!$initializing && $s->state !== 'empty') || !$s->physical))
            || ($reset && !$recovery && $state === 'empty')
            || ($job->operation === 'upgrade' && $state !== 'outdated' && $state !== 'ready')) {
            throw new ErrorResponseException('当前结构或归属不满足操作条件，请重新检查');
        }
        $approvedSql = null;
        if ($job->operation === 'upgrade') {
            // 确认依据取自上一次不可变的任务记录，客户端仅提交编号。
            $approvedSql = $job->confirm_task_id ? json_decode((string)$this->workspaces->tasks()->where('id', $job->confirm_task_id)->value('differences'), true, flags: JSON_THROW_ON_ERROR) : [];
            // DDL 可逐条提交；接管原任务时只执行原确认清单中尚未完成的 SQL。
            if ($job->backup !== '' && $job->step === 'schema' && array_values(array_intersect($approvedSql, $actualSql)) === $actualSql) {
                $approvedSql = $actualSql;
            }
            $force = $approvedSql !== [] && $approvedSql === $actualSql;
        }
        if ($actualSql && !$force) {
            return ['state' => 'outdated', 'version' => $owner->version ?? '', 'task_status' => 'awaiting_confirmation', 'maintenance' => (int)$s->maintenance];
        }
        if ($job->operation === 'upgrade' && $state === 'ready' && $job->step === 'queued') {
            return ['state' => 'ready', 'version' => $owner->version, 'managed_tables' => json_encode($allowed, JSON_THROW_ON_ERROR)];
        }
        $backup = function (array $report) use ($jobs, $s, $reset) {
            $id = $report['backup_id'];
            $digest = $this->release->verifyWorkspaceBackup($id, $s);
            $jobs->update(['backup' => $id, 'digest' => $digest, 'step' => $reset ? 'backup' : 'schema', 'heartbeat_at' => date('Y-m-d H:i:s')]);
        };
        // release v3 不备份触发器。全库重建或批准删除旧表时，先确认待删表可完整恢复。
        if ($reset || ($force && $retiring)) {
            $triggers = $db->select('SELECT DISTINCT event_object_table AS name FROM information_schema.triggers WHERE trigger_schema = DATABASE()');
            if ($reset ? $triggers : array_intersect($retiring, array_column($triggers, 'name'))) {
                throw new ErrorResponseException('目标库存在安装包无法恢复的触发器');
            }
        }
        if ($reset && !$recovery) {
            $jobs->update(['step' => 'backup']);
            if ($job->backup === '') {
                $backup($this->release->backup(withData: true));
            } else {
                $this->release->verifyWorkspaceBackup($job->backup, $s, $job->digest);
            }
        }
        // 只在初次清理或已确认上次 DROP 尚未生效时删表。重建中的库直接续跑同一安装入口。
        if ($reset && $job->directive !== 'restore' && !$empty && !$initializing && $owner->generation !== $job->generation) {
            if ($recovery && $job->step !== 'resetting') {
                throw new ErrorResponseException('工作区与重建断点不符，请恢复原备份');
            }
            $jobs->update(['step' => 'resetting']);
            $schema = $db->getSchemaBuilder();
            $schema->disableForeignKeyConstraints();
            try {
                // 分开删除归属表，即使多表 DDL 只完成了一部分，下次仍能验证剩余表的归属。
                $ownerTable = $db->getTablePrefix() . 'platform_workspace_owner';
                $businessTables = array_diff(array_column($tables, 'name'), [$ownerTable]);
                if ($businessTables) {
                    $db->statement($db->getSchemaGrammar()->compileDropAllTables($businessTables));
                }
                $schema->drop('platform_workspace_owner');
            } finally {
                $schema->enableForeignKeyConstraints();
            }
            if ($schema->getAllTables() !== []) {
                throw new ErrorResponseException('删表后仍有数据表，需核实目标');
            }
            $empty = true;
            $owner = null;
        }
        if ($empty) {
            $this->release->createWorkspaceOwner(['id' => 1, 'tenant_id' => $s->tenant_id, 'owner' => $s->owner, 'generation' => '', 'version' => '']);
        }
        if ($restoring) {
            $jobs->update(['step' => 'restoring']);
            // 用原全量备份补齐缺失表和数据。DDL 可续做，数据导入完成后再轮换旧凭据。
            $this->release->restore(withData: true, force: true, backupId: $job->backup);
            $owner = $this->workspaces->owner($s);
            $check = $this->release->restore(withData: true, dryRun: true, backupId: $job->backup);
            if ($check['safe_sql'] || $check['destructive_sql']) {
                throw new ErrorResponseException('恢复后的结构与原备份不一致');
            }
            $db->table('platform_workspace_owner')->where('id', 1)->update(['generation' => bin2hex(random_bytes(16))]);
            if ($owner->version !== ReleaseDatabaseService::installationVersion()) {
                // 原备份已经完整恢复。使用中的旧库暂停业务，单独升级并复检后再开放。
                return ['state' => 'outdated', 'version' => $owner->version, 'maintenance' => (int)$s->active,
                    'managed_tables' => json_encode($check['meta']['schema_tables'], JSON_THROW_ON_ERROR)];
            }
            $preview = $this->release->restore(install: true, dryRun: true);
            $ready = $owner->version === $job->version && !$preview['safe_sql'] && !$preview['destructive_sql'] && !$preview['data_repair_preview']['required'];
            return ['state' => $ready ? 'ready' : 'outdated', 'version' => $owner->version,
                'maintenance' => $ready ? 0 : (int)$s->active, 'managed_tables' => json_encode($check['meta']['schema_tables'], JSON_THROW_ON_ERROR)];
        }
        $opening = $job->operation === 'initialize' || $reset;
        if (!$opening || $owner?->generation !== $job->generation) {
            $original = $job->backup !== '' && !$opening ? ['id' => $job->backup, 'digest' => $job->digest, 'source' => $s] : null;
            $jobs->update(['step' => $reset ? 'rebuilding' : ($opening || $original ? 'schema' : 'backup')]);
            $applied = $this->release->restore(install: true, force: $force, onBackup: $opening ? null : $backup, originalBackup: $original, approvedSql: $approvedSql);
            if (!empty($applied['confirmation_required'])) {
                $jobs->update(['differences' => json_encode($applied['destructive_sql'], JSON_THROW_ON_ERROR)]);
                return ['state' => 'outdated', 'version' => $owner->version ?? '', 'task_status' => 'awaiting_confirmation', 'maintenance' => (int)$s->maintenance];
            }
            if ($opening) {
                $this->provision($s, $job);
            } else {
                $db->table('platform_workspace_owner')->where('id', 1)->update(['version' => $job->version]);
            }
        }
        $jobs->update(['step' => 'verifying']);
        $owner = $this->workspaces->owner($s);
        $verify = $this->release->restore(install: true, dryRun: true);
        if ($owner->version !== $job->version || $verify['safe_sql'] || $verify['destructive_sql'] || $verify['data_repair_preview']['required']) {
            throw new ErrorResponseException('工作区复检失败');
        }
        return ['state' => 'ready', 'version' => $owner->version, 'managed_tables' => json_encode($verify['meta']['schema_tables'], JSON_THROW_ON_ERROR)];
    }

    private function provision(object $s, object $job): void
    {
        $db = Db::connection();
        $verifier = Db::connection('platform_control')->table('platform_workspace_credential')->where('task_id', $job->id)->value('verifier');
        $tenant = PlatformTenant::query()->findOrFail($s->tenant_id);
        if (!is_string($verifier) || !password_get_info($verifier)['algo']) {
            throw new ErrorResponseException('开通凭据失效');
        }
        // 首次开通与清空重建使用同一客户开通事务，管理员和工作区代际一起提交。
        $db->transaction(function () use ($db, $tenant, $s, $job, $verifier) {
            $db->table('platform_workspace_owner')->updateOrInsert(['id' => 1], ['owner' => $s->owner, 'tenant_id' => $s->tenant_id, 'generation' => $job->generation, 'version' => $job->version]);
            TenantContext::withTenant((int)$s->tenant_id, fn () => TenantContext::withExplicitTenantWrite(fn () => $this->tenants->provisionTenantWorkspace(
                $tenant,
                ['username' => $job->username, 'nickname' => '客户管理员', 'email' => '', 'phone' => ''],
                $verifier
            )));
            $admin = $db->table('system_user')->where('tenant_id', $s->tenant_id)->where('username', $job->username)->where('super', 1)->first();
            if (!$admin || !hash_equals($verifier, $admin->password) || !$db->table('system_user_dept')->where('user_id', $admin->id)->exists()
                || !$db->table('system_user_role')->where('user_id', $admin->id)->exists()) {
                throw new ErrorResponseException('新管理员或默认组织角色复检失败');
            }
        });
    }
}
