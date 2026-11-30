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
use System\Model\SystemDept;
use System\Model\SystemUser;

/**
 * 客户部门数据访问。
 *
 * 负责查询、分页和数据范围，只由对应 Service 调用。不承载业务流程。
 */
final class SystemDeptMapper extends CoreMapper
{
    public function __construct(protected string $model = SystemDept::class) {}

    protected function handleSearch(Builder $query, array $params): Builder
    {
        $keyword = trim((string)($params['keyword'] ?? ''));
        if ($keyword !== '') {
            $query->where(static fn (Builder $q) => $q->where('code', 'like', '%' . $keyword . '%')->orWhere('name', 'like', '%' . $keyword . '%'));
        }
        _query($query, $params)->equal('status');
        return $query;
    }

    protected function applyDataScope(Builder $query, string $userField = 'created_by', ?string $deptField = null): Builder
    {
        return ScopeProcessor::applyScope($query, user(SystemUser::class), 'created_by', 'system_dept.id');
    }
}
