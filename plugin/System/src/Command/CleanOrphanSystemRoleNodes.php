<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace System\Command;

use Hyperf\Command\Annotation\Command;
use Hyperf\Command\Command as HyperfCommand;
use Hyperf\DbConnection\Db;
use Library\Command\Concerns\CommandOutput;
use Library\Command\Concerns\SourceOnlyCommand;
use Library\Constants\System;
use Platform\Model\PlatformNode;
use Symfony\Component\Console\Input\InputOption;
use System\Support\SystemPermissionCatalog;

/**
 * 清理业务角色与孤立权限节点的历史关联。
 *
 * 该命令只清理 system_role_node 关系，保留 platform_node 注册记录，避免影响鉴权注册和超级管理员权限。
 */
#[Command(name: 'smart:system:role:clean-orphan-nodes', description: 'Clean orphan system role permission relations')]
final class CleanOrphanSystemRoleNodes extends HyperfCommand
{
    use CommandOutput;
    use SourceOnlyCommand;

    public function configure(): void
    {
        $this->setDescription('Clean orphan system role permission relations')
            ->addOption('apply', null, InputOption::VALUE_NONE, 'Apply the cleanup instead of dry-run')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only report orphan relations without writing')
            ->addOption('json', null, InputOption::VALUE_NONE, 'Emit the full report as JSON');

        if (System::isPharMode()) {
            $this->setHidden(true);
        }
    }

    public function handle(): void
    {
        // 默认只报告。显式传入 dry-run 时即使同时带有 apply 也保持无写入，避免复制命令参数时误删关系。
        $apply = (bool)$this->input->getOption('apply') && !(bool)$this->input->getOption('dry-run');
        $json = (bool)$this->input->getOption('json');
        $valid = array_keys(SystemPermissionCatalog::all());
        $platformNodeTable = (new PlatformNode())->getTable();
        // 关系表可能保留已删除 platform_node 的 node_id，必须通过左连接一并识别，避免清理后仍残留悬空关系。
        $orphanIds = Db::table('system_role_node as srn')
            ->leftJoin($platformNodeTable . ' as pn', 'pn.id', '=', 'srn.node_id')
            ->where(static function ($query) use ($valid): void {
                $query->whereNull('pn.id')
                    ->orWhereNull('pn.node')
                    ->orWhereNotIn('pn.node', $valid === [] ? [''] : $valid);
            })
            ->distinct()
            ->pluck('srn.node_id')
            ->map(static fn (mixed $id): int => (int)$id)
            ->all();
        $query = Db::table('system_role_node');
        $relationCount = $orphanIds === [] ? 0 : (clone $query)->whereIn('node_id', $orphanIds)->count();
        $roleCount = $orphanIds === [] ? 0 : (clone $query)->whereIn('node_id', $orphanIds)->distinct()->count('role_id');
        $tenantCount = $orphanIds === [] ? 0 : (clone $query)->whereIn('node_id', $orphanIds)->distinct()->count('tenant_id');

        if ($apply && $orphanIds !== []) {
            Db::transaction(static function () use ($query, $orphanIds): void {
                $query->whereIn('node_id', $orphanIds)->delete();
            });
        }

        $report = [
            'dry_run' => !$apply,
            'orphan_node_count' => count($orphanIds),
            'relation_count' => $relationCount,
            'role_count' => $roleCount,
            'tenant_count' => $tenantCount,
            'deleted_relations' => $apply ? $relationCount : 0,
        ];
        if ($json) {
            $this->outputJsonPayload($report);
            return;
        }
        $this->line(sprintf(
            '%s: orphan nodes %d, relations %d, roles %d, tenants %d',
            $apply ? 'Cleanup complete' : 'Dry run complete',
            $report['orphan_node_count'],
            $report['relation_count'],
            $report['role_count'],
            $report['tenant_count'],
        ));
    }
}
