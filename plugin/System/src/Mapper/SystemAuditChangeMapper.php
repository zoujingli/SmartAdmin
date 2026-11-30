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
use Platform\Model\PlatformLogsChange;

/** 客户变更日志查询复用模型租户范围和 CoreMapper 的用户数据范围。 */
final class SystemAuditChangeMapper extends CoreMapper
{
    public function __construct(protected string $model = PlatformLogsChange::class) {}

    protected function handleListItems(array $items, array $params = []): array
    {
        $fields = array_fill_keys([
            'id', 'action_id', 'username', 'model', 'table_name', 'model_name',
            'record_id', 'record_label', 'event', 'change_values', 'change_remark', 'created_at',
        ], true);

        return array_map(static function (PlatformLogsChange $item) use ($fields): array {
            return array_intersect_key($item->toArray(), $fields);
        }, $items);
    }

    protected function handleSearch(Builder $query, array $params): Builder
    {
        _query($query, $params)
            ->like('username|model_name|record_id|record_label|change_remark#keyword')
            ->equal('event');

        return $query->where('identity_type', 'system')->orderByDesc('id');
    }
}
