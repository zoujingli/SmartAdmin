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
use Platform\Model\PlatformLogsAction;
use Platform\Model\PlatformLogsChange;

/** 业务审计按身份、客户和操作人数据范围查询，不依赖某个私有插件的路由前缀。 */
final class SystemAuditMapper extends CoreMapper
{
    public function __construct(protected string $model = PlatformLogsAction::class) {}

    /** 仅在已验证父日志可见后读取明细；CoreModel 同时限制身份域及客户。 */
    public function changes(int $actionId): array
    {
        return PlatformLogsChange::query()->where('identity_type', 'system')->where('action_id', $actionId)
            ->orderBy('id')->get()->toArray();
    }

    protected function handleSearch(Builder $query, array $params): Builder
    {
        _query($query, $params)->like('username|name|router|remark#keyword');
        return $query->where('identity_type', 'system')->orderByDesc('id');
    }
}
