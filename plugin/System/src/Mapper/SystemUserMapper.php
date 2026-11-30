<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace System\Mapper;

use Hyperf\Database\Model\Builder;
use Library\CoreMapper;
use Library\Events\Processor\ScopeProcessor;
use System\Model\SystemUser;

/** 业务人员查询统一使用本人 ID/部门范围，不能把创建者当成人员本人。 */
final class SystemUserMapper extends CoreMapper
{
    public function __construct(protected string $model = SystemUser::class) {}

    public function getByLoginName(int $tenantId, string $username): ?SystemUser
    {
        return $tenantId > 0 && trim($username) !== ''
            ? SystemUser::query()->withoutGlobalScope('tenant_id')->where('tenant_id', $tenantId)->where('username', trim($username))->first()
            : null;
    }

    public function getByTenantAndId(int $tenantId, int $id): ?SystemUser
    {
        return $tenantId > 0 && $id > 0
            ? SystemUser::query()->withoutGlobalScope('tenant_id')->where('tenant_id', $tenantId)->whereKey($id)->first()
            : null;
    }

    public function lock(int $id): ?SystemUser
    {
        return $this->makeOperationQuery([$id])->lockForUpdate()->first();
    }

    /** 仅接受已通过认证的模型，登录审计不依赖尚未建立的请求数据范围。 */
    public function updateLoginTrace(SystemUser $user, string $ip): void
    {
        SystemUser::query()->withoutGlobalScope('tenant_id')->where('tenant_id', $user->tenantId())->whereKey($user->getId())
            ->update(['login_ip' => mb_substr($ip, 0, 45), 'login_time' => date('Y-m-d H:i:s')]);
    }

    protected function applyDataScope(Builder $query, string $userField = 'created_by', ?string $deptField = null): Builder
    {
        return ScopeProcessor::applyScope($query, user(SystemUser::class), 'system_user.id');
    }

    protected function handleSearch(Builder $query, array $params): Builder
    {
        $keyword = trim((string)($params['keyword'] ?? $params['username'] ?? ''));
        if ($keyword !== '') {
            $query->where(static fn (Builder $q) => $q->where('username', 'like', '%' . $keyword . '%')
                ->orWhere('nickname', 'like', '%' . $keyword . '%')->orWhere('phone', 'like', '%' . $keyword . '%'));
        }
        _query($query, $params)->equal('status');
        return $query->with(['roles', 'departments', 'posts']);
    }
}
