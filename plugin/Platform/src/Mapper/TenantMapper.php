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

use Hyperf\Database\Model\Builder;
use Library\CoreMapper;
use Platform\Model\PlatformTenant;

/**
 * 平台客户数据访问。
 *
 * 负责查询、分页和数据范围，只由对应 Service 调用。不承载业务流程。
 */
final class TenantMapper extends CoreMapper
{
    public function __construct(
        protected string $model = PlatformTenant::class
    ) {}

    /** 数据管理列表沿用客户查询的数据范围。 */
    public function visibleIds(): Builder
    {
        return $this->makeFilteredQuery([], true)->select('platform_tenant.id');
    }

    public function getStatistics(array $params = []): array
    {
        return $this->buildStatusStatisticsSummary($params);
    }

    /**
     * 获取启用租户选项，供平台账号创建用户时选择租户空间。
     */
    public function getNormalOptions(array $params = []): array
    {
        return $this->getTenantOptions($params);
    }

    /**
     * 获取当前管理员可维护的客户选项，供独立库登记使用。
     */
    public function getWorkspaceOptions(array $params = []): array
    {
        return $this->getTenantOptions($params, true);
    }

    /**
     * 获取登录前公开的客户编号选项；只返回启用且未过期客户的最小展示字段。
     *
     * @return array{items:array<int,array{id:int,code:string,name:string,label:string}>,total:int}
     */
    public function getPublicOptions(array $params = []): array
    {
        $keyword = trim((string)($params['keyword'] ?? ''));
        $limit = max(1, min((int)($params['limit'] ?? 50), 100));
        $tenantId = max(0, (int)($params['id'] ?? 0));
        $query = $this->model::query()
            ->where('status', 1)
            ->where(static function (Builder $builder): void {
                $builder->whereNull('expired_at')->orWhere('expired_at', '>', date('Y-m-d H:i:s'));
            });

        if ($tenantId > 0) {
            $query->whereKey($tenantId);
        }

        if ($keyword !== '') {
            // 与现有客户选项查询保持一致，百分号和下划线按数据库 LIKE 通配符处理，避免不同方言的转义差异。
            $like = "%{$keyword}%";
            $query->where(static function (Builder $builder) use ($like): void {
                $builder->where('code', 'like', $like)->orWhere('name', 'like', $like);
            });
        }

        $total = (clone $query)->count();
        $items = $query
            ->orderBy('name')
            ->orderBy('id')
            ->limit($limit)
            ->get(['id', 'code', 'name'])
            ->map(static fn (PlatformTenant $tenant): array => [
                'id' => (int)$tenant->id,
                'code' => (string)$tenant->code,
                'name' => (string)$tenant->name,
                'label' => sprintf('%s（%s）', (string)$tenant->name, (string)$tenant->code),
            ])
            ->values()
            ->all();

        return ['items' => $items, 'total' => (int)$total];
    }

    protected function handleSearch(Builder $query, array $params): Builder
    {
        $builder = _query($query, $params)
            ->like('name,code,contact_name,contact_phone,contact_email,package_code,remark')
            ->equal('status')
            ->dateBetween('created_at')
            ->getQuery();

        $keyword = trim((string)($params['keyword'] ?? ''));
        if ($keyword !== '') {
            $builder->where(function (Builder $subQuery) use ($keyword) {
                $like = "%{$keyword}%";
                $subQuery->where('name', 'like', $like)
                    ->orWhere('code', 'like', $like)
                    ->orWhere('contact_name', 'like', $like)
                    ->orWhere('contact_phone', 'like', $like)
                    ->orWhere('contact_email', 'like', $like)
                    ->orWhere('package_code', 'like', $like)
                    ->orWhere('remark', 'like', $like);
            });
        }

        return $builder;
    }

    protected function handleListExtra(array $params = [], bool $isScope = true): array
    {
        return $this->buildStatusListExtra($params, $isScope);
    }

    /**
     * 统一客户选项查询，工作区场景额外应用客户数据范围。
     */
    private function getTenantOptions(array $params, bool $isScope = false): array
    {
        $keyword = trim((string)($params['keyword'] ?? ''));
        $limit = max(1, min((int)($params['limit'] ?? 100), 500));
        $query = ($isScope ? $this->makeFilteredQuery([], true) : $this->model::query())->where('status', 1);

        if ($keyword !== '') {
            $query->where(function (Builder $subQuery) use ($keyword): void {
                $like = "%{$keyword}%";
                $subQuery->where('name', 'like', $like)
                    ->orWhere('code', 'like', $like);
            });
        }

        $query->orderBy($isScope ? 'name' : 'id', $isScope ? 'asc' : 'desc');
        if ($isScope) {
            $query->orderBy('id');
        }

        return $query
            ->limit($limit)
            ->get(['id', 'code', 'name'])
            ->map(static fn (PlatformTenant $tenant): array => [
                'id' => (int)$tenant->id,
                'code' => (string)$tenant->code,
                'name' => (string)$tenant->name,
                'label' => sprintf('%s（%s）', (string)$tenant->name, (string)$tenant->code),
            ])
            ->toArray();
    }
}
