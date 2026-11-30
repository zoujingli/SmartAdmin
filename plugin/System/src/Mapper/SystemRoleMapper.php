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
use System\Model\SystemRole;

/**
 * 客户角色数据访问。
 *
 * 负责查询、分页和数据范围，只由对应 Service 调用。不承载业务流程。
 */
final class SystemRoleMapper extends CoreMapper
{
    public function __construct(protected string $model = SystemRole::class) {}

    protected function handleSearch(Builder $query, array $params): Builder
    {
        $keyword = trim((string)($params['keyword'] ?? ''));
        if ($keyword !== '') {
            $query->where(static fn (Builder $q) => $q->where('code', 'like', '%' . $keyword . '%')->orWhere('name', 'like', '%' . $keyword . '%'));
        }
        _query($query, $params)->equal('status');
        // 节点关系按角色 tenant_id 单独读取，避免带租户条件的批量预加载丢失授权关系。
        return $query;
    }
}
