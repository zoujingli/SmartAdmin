<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace System\Service;

use Library\CoreService;
use Library\Exception\ErrorResponseException;
use System\Mapper\SystemAuditChangeMapper;
use System\Mapper\SystemAuditMapper;

/** 审计详情与列表使用同一数据范围，明细不能通过猜测父日志 ID 越权。 */
final class SystemAuditService extends CoreService
{
    public function __construct(
        protected SystemAuditMapper $mapper,
        protected SystemAuditChangeMapper $changeMapper
    ) {}

    public function getChangePageList(array $params = []): array
    {
        return $this->changeMapper->getPageList($params);
    }

    public function getChangeDetails(int $id): array
    {
        $change = $this->changeMapper->read($id);
        if (!$change) {
            throw new ErrorResponseException('变更记录不存在');
        }

        $action = $this->mapper->read((int)$change->action_id);
        if (!$action) {
            throw new ErrorResponseException('变更记录不存在');
        }

        return [
            'change' => array_intersect_key($change->toArray(), array_fill_keys([
                'id', 'action_id', 'username', 'model', 'table_name', 'model_name',
                'record_id', 'record_label', 'event', 'change_values', 'change_remark', 'created_at',
            ], true)),
            'action' => array_intersect_key($action->toArray(), array_fill_keys([
                'id', 'username', 'method', 'name', 'remark', 'router', 'response_code', 'created_at',
            ], true)),
        ];
    }

    public function details(int $id): array
    {
        $log = $this->mapper->read($id);
        if (!$log) {
            throw new ErrorResponseException('审计记录不存在');
        }
        return ['log' => $log->toArray(), 'changes' => $this->mapper->changes($id)];
    }
}
