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
use Library\Constants\DataField;
use Library\CoreMapper;
use System\Model\SystemUser;
use System\Model\SystemUserSocial;

/** System 社交账号绑定查询。 */
final class SystemUserSocialMapper extends CoreMapper
{
    public function __construct(protected string $model = SystemUserSocial::class) {}

    public function findIdentity(int $tenantId, string $provider, string $productType, array $identity): ?SystemUserSocial
    {
        $query = SystemUserSocial::query()->withoutGlobalScope(DataField::TENANT)
            ->where('tenant_id', $tenantId)->where('provider', $provider)->where('product_type', $productType);
        $values = array_values(array_filter([
            trim((string)($identity['provider_user_id'] ?? '')),
            trim((string)($identity['openid'] ?? '')),
            trim((string)($identity['unionid'] ?? '')),
        ]));
        if ($values === []) {
            return null;
        }
        $query->where(static function (Builder $builder) use ($values): void {
            foreach (['provider_user_id', 'openid', 'unionid'] as $field) {
                $builder->orWhereIn($field, $values);
            }
        });
        return $query->first();
    }

    public function account(SystemUserSocial $binding): ?SystemUser
    {
        return SystemUser::query()->withoutGlobalScope(DataField::TENANT)
            ->where('tenant_id', (int)$binding->tenant_id)->whereKey((int)$binding->user_id)->first();
    }

    /** @return array<int, SystemUserSocial> */
    public function byUser(int $tenantId, int $userId): array
    {
        return SystemUserSocial::query()->withoutGlobalScope(DataField::TENANT)
            ->where('tenant_id', $tenantId)->where('user_id', $userId)->orderBy('provider')->orderBy('product_type')->get()->all();
    }

    protected function handleSearch(Builder $query, array $params): Builder
    {
        return $query;
    }
}
