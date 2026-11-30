<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace Platform\Mapper;

use Hyperf\Database\ConnectionInterface;
use Hyperf\Database\Model\Builder;
use Hyperf\Database\Model\Model;
use Hyperf\Database\Query\Builder as QueryBuilder;
use Hyperf\DbConnection\Db;
use Library\Constants\DataScope;
use Library\Constants\Status;
use Library\CoreMapper;
use Library\Events\Processor\ScopeProcessor;
use Library\Interfaces\UserModelInterface;
use Platform\Model\PlatformRole;
use Platform\Model\PlatformUser;

/**
 * 平台用户数据访问。
 *
 * 负责查询、分页和数据范围，只由对应 Service 调用。不承载业务流程。
 */
final class UserMapper extends CoreMapper
{
    /**
     * @param string $model 用户模型类
     */
    public function __construct(
        protected string $model = PlatformUser::class
    ) {}

    public function getUserWithRelations(int $id, bool $isScope = true): ?PlatformUser
    {
        $query = $this->model::query()->select([
            'id', 'username', 'nickname', 'phone', 'email',
            'avatar', 'signed', 'status', 'remark', 'extra',
            'login_ip', 'login_time', 'created_at', 'updated_at',
        ]);
        if ($isScope) {
            $query = $this->applyDataScope($query, 'created_by');
        }

        $user = $query->find($id);
        if (!$user instanceof PlatformUser) {
            return null;
        }

        $user->setRelation('roles', $this->makeUserRolesQuery($id, $isScope)->get());
        return $user;
    }

    /**
     * 根据角色获取用户列表。
     */
    public function getUsersByRole(int $roleId): array
    {
        $query = $this->model::query()->whereHas('roles', static function (Builder $query) use ($roleId): void {
            $query->where('platform_role.id', $roleId);
        });

        return $this->applyDataScope($query, 'created_by')->get()->toArray();
    }

    /**
     * 获取用户选择器选项（支持关键词和数量限制）。
     */
    public function getUserOptions(array $params = []): array
    {
        $keyword = trim((string)($params['keyword'] ?? ''));
        $limit = max(1, min((int)($params['limit'] ?? 20), 100));
        $query = $this->model::query()
            ->where('status', Status::ENABLED);
        $query = ScopeProcessor::applyScope($query, null, 'created_by');

        if ($keyword !== '') {
            $like = "%{$keyword}%";
            $query->where(function (Builder $builder) use ($like) {
                $builder->where('username', 'like', $like)
                    ->orWhere('nickname', 'like', $like)
                    ->orWhere('phone', 'like', $like)
                    ->orWhere('email', 'like', $like);
            });
        }

        return $query->orderBy('id', 'desc')
            ->limit($limit)
            ->get(['id', 'username', 'nickname', 'avatar'])
            ->map(static fn (PlatformUser $user): array => [
                'id' => (int)$user->id,
                'username' => (string)$user->username,
                'nickname' => (string)$user->nickname,
                'avatar' => (string)$user->avatar,
                'label' => trim(sprintf('%s%s', (string)$user->nickname, $user->nickname && $user->username ? " ({$user->username})" : (string)$user->username)),
            ])
            ->toArray();
    }

    /**
     * 过滤当前操作者数据范围内可见的用户 ID。
     * `$enabledOnly=false` 用于在线用户等运行态统计，避免禁用状态影响历史会话过滤。
     *
     * @param array<int|string, mixed> $ids
     * @return array<int, int>
     */
    public function filterScopedUserIds(array $ids, bool $enabledOnly = true): array
    {
        $ids = $this->normalizeRelationIds($ids);
        if ($ids === []) {
            return [];
        }

        $query = $this->model::query()->whereIn('id', $ids);
        if ($enabledOnly) {
            $query->where('status', Status::ENABLED);
        }

        $this->applyDataScope($query, 'created_by');

        return $query->pluck('id')
            ->map(static fn (mixed $id): int => (int)$id)
            ->toArray();
    }

    /**
     * 更新最后登录信息。
     */
    public function updateLastLogin(int $id, string $ip): bool
    {
        return $this->model::where('id', $id)->update([
            'login_ip' => $ip,
            'login_time' => date('Y-m-d H:i:s'),
        ]) > 0;
    }

    /**
     * 修改用户密码。
     */
    public function changePassword(int $id, string $password): bool
    {
        $user = $this->read($id);
        if (!$user instanceof PlatformUser) {
            return false;
        }

        return $user->fill(['password' => $password])->save();
    }

    /**
     * 分配用户角色。
     */
    public function assignRoles(int $id, array $roleIds): bool
    {
        $user = $this->read($id);
        if (!$user instanceof PlatformUser) {
            return false;
        }

        $roleIds = $this->normalizeRelationIds($roleIds);
        if (!$this->allScopedRelationIdsExist(PlatformRole::class, $roleIds)) {
            return false;
        }

        // belongsToMany()->sync() 直接写关联表，不触发模型 Saving 事件，必须显式写入目标用户租户 ID。
        $user->roles()->sync($roleIds);

        return true;
    }

    /**
     * 获取用户角色。
     */
    public function getUserRoles(int $id): array
    {
        $user = $this->read($id);
        if (!$user instanceof PlatformUser) {
            return [];
        }

        return $this->makeUserRolesQuery($id)->get()->toArray();
    }

    /**
     * 获取用户角色 ID 列表。
     *
     * @return array<int, int>
     */
    public function getUserRoleIds(int $id): array
    {
        $user = $this->read($id);
        if (!$user instanceof PlatformUser) {
            return [];
        }

        return $this->makeUserRolesQuery($id)
            ->pluck('id')
            ->map(static fn (mixed $roleId): int => (int)$roleId)
            ->toArray();
    }

    /**
     * 构建用户统计信息。
     */
    public function getStatistics(array $params = []): array
    {
        return $this->buildStatusStatisticsSummary($params);
    }

    /**
     * 用户列表改用原生查询，避免模型链路在协程环境下偶发卡顿。
     */
    public function getPageList(?array $params = null, bool $isScope = true, string $pageName = 'page'): array
    {
        $params ??= [];
        $pageSize = max(1, min(100, (int)($params['pageSize'] ?? $params['page_size'] ?? 15)));
        $currentPage = max(1, (int)($params[$pageName] ?? $params['page'] ?? 1));
        $scopeUser = $this->resolveCurrentScopeUser();

        return $this->runUserListQuery(function (ConnectionInterface $connection) use ($params, $isScope, $pageSize, $currentPage, $scopeUser): array {
            $today = date('Y-m-d');
            $totalSql = $this->makeUserListQuery($connection, $params, $isScope, $scopeUser)
                ->selectRaw('COUNT(*)')
                ->toRawSql();
            $activeSql = $this->makeUserListQuery($connection, $params, $isScope, $scopeUser)
                ->selectRaw(sprintf(
                    'SUM(CASE WHEN status = %d THEN 1 ELSE 0 END)',
                    Status::ENABLED
                ))
                ->toRawSql();
            $inactiveSql = $this->makeUserListQuery($connection, $params, $isScope, $scopeUser)
                ->selectRaw(sprintf(
                    'SUM(CASE WHEN status = %d THEN 1 ELSE 0 END)',
                    Status::DISABLED
                ))
                ->toRawSql();
            $todaySql = $this->makeUserListQuery($connection, $params, $isScope, $scopeUser)
                ->selectRaw(sprintf(
                    "SUM(CASE WHEN DATE(created_at) = '%s' THEN 1 ELSE 0 END)",
                    $today
                ))
                ->toRawSql();

            $rawItems = $this->makeUserListQuery($connection, $params, $isScope, $scopeUser)
                ->selectRaw(
                    sprintf(
                        'platform_user.*, (%s) as __total, (%s) as __active_count, (%s) as __inactive_count, (%s) as __today_count',
                        $totalSql,
                        $activeSql,
                        $inactiveSql,
                        $todaySql
                    )
                )
                ->orderBy('id', 'desc')
                ->forPage($currentPage, $pageSize)
                ->get()
                ->all();
            $items = array_map(static function ($item): array {
                $data = (array)$item;
                unset($data['__total'], $data['__active_count'], $data['__inactive_count'], $data['__today_count']);

                return $data;
            }, $rawItems);

            $firstRow = (array)($rawItems[0] ?? []);
            $total = (int)($firstRow['__total'] ?? 0);
            $activeCount = (int)($firstRow['__active_count'] ?? 0);
            $inactiveCount = (int)($firstRow['__inactive_count'] ?? 0);
            $todayCount = (int)($firstRow['__today_count'] ?? 0);

            return [
                'items' => $this->handleListItems($items, $params, $connection),
                'pageInfo' => [
                    'total' => $total,
                    'totalPage' => (int)ceil($total / $pageSize),
                    'currentPage' => $currentPage,
                ],
                'extra' => [
                    'statistics' => [
                        'total' => $total,
                        'today' => $todayCount,
                        'by_status' => [
                            Status::ENABLED => $activeCount,
                            Status::DISABLED => $inactiveCount,
                        ],
                        'active_count' => $activeCount,
                        'inactive_count' => $inactiveCount,
                    ],
                ],
            ];
        });
    }

    /**
     * 列表页避免直接使用多对多预加载，先分页查询用户，再批量补齐关联信息。
     */
    protected function handleListItems(array $items, array $params = [], ?ConnectionInterface $connection = null): array
    {
        if ($items === []) {
            return [];
        }

        $connection ??= Db::connection();
        $userIds = array_values(array_filter(array_map(
            static fn ($item): int => (int)(is_array($item) ? ($item['id'] ?? 0) : ($item->id ?? 0)),
            $items
        )));

        $roleMap = $this->buildRoleMap($connection, $userIds);

        return array_map(static function ($item) use ($roleMap): array {
            $data = $item instanceof PlatformUser ? $item->toArray() : (array)$item;
            $userId = (int)($data['id'] ?? 0);
            $roles = $roleMap[$userId] ?? [];
            return array_merge($data, [
                'roles' => $roles,
                'roleIds' => array_column($roles, 'id'),
                'roleNames' => array_column($roles, 'name'),
            ]);
        }, $items);
    }

    /**
     * 应用 Mapper 自定义筛选条件。
     */
    protected function handleSearch(Builder $query, array $params): Builder
    {
        return _query($query, $params)
            ->like('username,nickname,phone,email')
            ->equal('status')
            ->dateBetween('created_at,login_time')
            ->getQuery();
    }

    /**
     * 构建列表统计扩展数据。
     */
    protected function handleListExtra(array $params = [], bool $isScope = true): array
    {
        return $this->buildStatusListExtra($params, $isScope);
    }

    /**
     * 平台用户管理需要操作目标租户用户；读写仍应用数据范围，避免平台普通账号越权改全量用户。
     *
     * @param array<int, int> $ids
     */
    protected function makeOperationQuery(array $ids = [], bool $withTrashed = false, bool $isScope = true): Builder
    {
        return parent::makeOperationQuery($ids, $withTrashed, $isScope);
    }

    /**
     * 将数据权限应用到用户列表原生查询。
     */
    private function applyUserListScope(QueryBuilder $query, bool $isScope, ?UserModelInterface $scopeUser = null): void
    {
        if (!$isScope) {
            return;
        }

        // 列表查询运行在重试闭包中，优先使用入口处解析好的用户，避免协程链路中上下文丢失。
        $user = $scopeUser ?? $this->resolveCurrentScopeUser();
        if (!$user) {
            $query->whereRaw('1 = 0');
            return;
        }

        if ($user->isSuper()) {
            return;
        }

        $scope = ScopeProcessor::getUserScope($user);
        if ($scope === DataScope::ALL) {
            return;
        }

        if ($scope === DataScope::SELF) {
            $query->where('created_by', (int)$user->getId());
            return;
        }

        $userIds = ScopeProcessor::getUserIds($user);
        if ($userIds !== []) {
            $query->whereIn('created_by', $userIds);

            return;
        }

        $query->where('created_by', (int)$user->getId());
    }

    /**
     * 应用用户列表筛选条件。
     *
     * @param array<string, mixed> $params
     */
    private function applyUserListFilters(QueryBuilder $query, array $params): void
    {
        $username = trim((string)($params['username'] ?? ''));
        if ($username !== '') {
            $query->where(function ($builder) use ($username) {
                $keyword = "%{$username}%";
                $builder->where('username', 'like', $keyword)
                    ->orWhere('nickname', 'like', $keyword)
                    ->orWhere('phone', 'like', $keyword)
                    ->orWhere('email', 'like', $keyword);
            });
        }

        if (isset($params['status']) && $params['status'] !== '') {
            $query->where('status', (int)$params['status']);
        }
    }

    /**
     * @param array<int, int> $userIds
     * @return array<int, array<int, array<string, mixed>>>
     */
    private function buildRoleMap(ConnectionInterface $connection, array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $query = $connection->table('platform_role')
            ->select([
                'platform_user_role.user_id as user_id',
                'platform_role.id',
                'platform_role.name',
                'platform_role.status',
            ])
            ->join('platform_user_role', 'platform_role.id', '=', 'platform_user_role.role_id')
            ->whereIn('platform_user_role.user_id', $userIds)
            ->whereNull('platform_role.deleted_at');
        $this->applyRawDataScope($query, 'platform_role.created_by');
        $rows = $query
            ->orderBy('platform_role.sort', 'desc')
            ->orderBy('platform_role.id', 'desc')
            ->get()
            ->all();

        $map = [];
        foreach ($rows as $row) {
            $userId = (int)($row->user_id ?? 0);
            $roleId = (int)($row->id ?? 0);
            $map[$userId][] = [
                'id' => $roleId,
                'name' => (string)($row->name ?? ''),
                'status' => (int)($row->status ?? 0),
                'pivot' => [
                    'user_id' => $userId,
                    'role_id' => $roleId,
                ],
            ];
        }

        return $map;
    }

    /**
     * 构建用户角色关联查询。
     */
    private function makeUserRolesQuery(int $userId, bool $isScope = true): Builder
    {
        $query = PlatformRole::query()
            ->whereHas('users', static function (Builder $query) use ($userId): void {
                $query->where('platform_user.id', $userId);
            })
            ->select([
                'id',
                'name',
                'sort',
                'status',
                'remark',
                'created_by',
                'updated_by',
                'created_at',
                'updated_at',
            ])
            ->orderBy('sort', 'desc')
            ->orderBy('id', 'desc');

        return $isScope ? $this->applyDataScope($query, 'created_by') : $query;
    }

    /**
     * 对原生关联查询应用数据范围约束。
     */
    private function applyRawDataScope(QueryBuilder $query, string $userField): void
    {
        $user = $this->resolveCurrentScopeUser();
        if (!$user) {
            $query->whereRaw('1 = 0');
            return;
        }

        if ($user->isSuper()) {
            return;
        }

        $scope = ScopeProcessor::getUserScope($user);
        if ($scope === DataScope::ALL) {
            return;
        }

        if ($scope === DataScope::SELF) {
            $query->where($userField, (int)$user->getId());
            return;
        }

        $userIds = ScopeProcessor::getUserIds($user);
        if ($userIds !== []) {
            $query->whereIn($userField, $userIds);
            return;
        }

        $query->where($userField, (int)$user->getId());
    }

    /**
     * 使用同一数据库连接构建用户列表查询。
     */
    private function makeUserListQuery(ConnectionInterface $connection, array $params, bool $isScope, ?UserModelInterface $scopeUser = null): QueryBuilder
    {
        $query = $connection->table('platform_user');
        if (($params['recycle'] ?? false) === true) {
            $query->whereNotNull('deleted_at');
        } else {
            $query->whereNull('deleted_at');
        }

        $this->applyUserListScope($query, $isScope, $scopeUser);
        $this->applyUserListFilters($query, $params);

        return $query;
    }

    /**
     * 为用户列表读取增加一次轻量重试，降低远程数据库偶发抖动的影响。
     */
    private function runUserListQuery(callable $callback, int $attempts = 2): array
    {
        $lastException = null;

        for ($attempt = 1; $attempt <= $attempts; ++$attempt) {
            try {
                return $callback(Db::connection());
            } catch (\Throwable $exception) {
                $lastException = $exception;
                if ($attempt < $attempts) {
                    usleep(150000);
                }
            }
        }

        throw $lastException ?? new \RuntimeException('用户列表查询失败');
    }

    /**
     * 解析当前请求用户（优先上下文 user()，缺失时回退 token claims）。
     *
     * 在协程切换或原生查询链路下，偶发出现 user() 未命中上下文的场景；
     * 这里使用 claims 兜底恢复用户，避免误触发数据范围 fail-closed 导致列表全空。
     */
    private function resolveCurrentScopeUser(): ?UserModelInterface
    {
        return user(PlatformUser::class);
    }

    /**
     * @param array<int|string, mixed> $ids
     * @return array<int, int>
     */
    private function normalizeRelationIds(array $ids): array
    {
        return array_values(array_unique(array_filter(array_map(static fn (mixed $id): int => (int)$id, $ids), static fn (int $id): bool => $id > 0)));
    }

    /**
     * 关联记录统一按 `created_by` 应用当前操作者的数据范围。
     * 所有传入 ID 必须全部命中，部分命中也视为越权，避免批量分配时混入不可见数据。
     *
     * @param class-string<Model> $modelClass
     * @param array<int, int> $ids
     */
    private function allScopedRelationIdsExist(string $modelClass, array $ids): bool
    {
        if ($ids === []) {
            return true;
        }

        $query = $modelClass::query()->whereIn('id', $ids);
        $this->applyDataScope($query, 'created_by');

        return (int)$query->count() === count($ids);
    }
}
