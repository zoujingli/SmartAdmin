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
use System\Model\SystemSocialConfig;

/** System 社交配置查询。 */
final class SystemSocialConfigMapper extends CoreMapper
{
    public function __construct(protected string $model = SystemSocialConfig::class) {}

    public function byTenant(int $tenantId, string $provider = '', string $productType = ''): ?SystemSocialConfig
    {
        if ($tenantId <= 0) {
            return null;
        }
        $query = SystemSocialConfig::query()->withoutGlobalScope('tenant_id')->where('tenant_id', $tenantId);
        if ($provider !== '') {
            $query->where('provider', $provider);
        }
        if ($productType !== '') {
            $query->where('product_type', $productType);
        }
        return $query->first();
    }

    /** @return array<int, SystemSocialConfig> */
    public function listByTenant(int $tenantId): array
    {
        return SystemSocialConfig::query()->withoutGlobalScope('tenant_id')
            ->where('tenant_id', $tenantId)->orderBy('provider')->orderBy('product_type')->get()->all();
    }

    protected function handleSearch(Builder $query, array $params): Builder
    {
        return $query;
    }
}
