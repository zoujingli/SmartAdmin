<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace Platform\Command;

use Hyperf\Command\Annotation\Command;
use Hyperf\Command\Command as HyperfCommand;
use Hyperf\Di\Annotation\Inject;
use Library\Command\Concerns\CommandOutput;
use Library\Constants\System;
use Platform\Service\AuthRegistryService;
use Symfony\Component\Console\Input\InputOption;

/**
 * 同步鉴权节点到 `platform_node` 注册表。
 *
 * 支持注解(@Auth)与 plugin.json 清单节点双来源注册，可输出 JSON 报告供 CI 消费。
 */
#[Command(name: 'smart:node:sync', description: 'Register auth nodes to platform_node (sources: @Auth and plugin.json)')]
final class SyncAuthNodes extends HyperfCommand
{
    use CommandOutput;

    /**
     * 鉴权节点注册表同步服务（负责差异计算与落库）。
     */
    #[Inject]
    protected AuthRegistryService $authRegistry;

    /**
     * 定义命令参数。
     *
     * - only: 仅注册 annotation/manifest 单一来源
     * - dry-run: 仅输出差异，不写库
     * - details/json/exit-code: 控制输出明细与脚本退出码
     */
    public function configure(): void
    {
        $this->setDescription('Register auth nodes to platform_node (sources: @Auth and plugin.json)')
            ->addOption('only', null, InputOption::VALUE_OPTIONAL, 'Only register one source: annotation or manifest', '')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Show the diff without writing to the database')
            ->addOption('details', null, InputOption::VALUE_NONE, 'Print node details for add, update, and disable changes')
            ->addOption('json', null, InputOption::VALUE_NONE, 'Emit the full report as JSON for CI or scripts')
            ->addOption('exit-code', null, InputOption::VALUE_NONE, 'Return a bitmask exit code: added=1, updated=2, disabled=4');

        if (System::isPharMode()) {
            // 发布包中的节点同步仅用于权限注册表应急修复，避免生产 list 继续提示常规发布后执行。
            $this->setHidden(true);
        }
    }

    /**
     * 执行节点同步主流程并输出文本/JSON 结果。
     *
     * 启用 `--exit-code` 时返回位掩码：added=1、updated=2、disabled=4。
     */
    public function handle(): void
    {
        $only = (string)$this->input->getOption('only');
        $dryRun = (bool)$this->input->getOption('dry-run');
        $details = (bool)$this->input->getOption('details');
        $json = (bool)$this->input->getOption('json');
        $exitCodeFlag = (bool)$this->input->getOption('exit-code');
        $syncAnnotation = true;
        $syncMenu = true;

        if ($only !== '') {
            if (!in_array($only, ['annotation', 'menu'], true)) {
                $this->error('Invalid --only value. Allowed values: annotation, menu (plugin.json).');
                exit(1);
            }

            $syncAnnotation = $only === 'annotation';
            $syncMenu = $only === 'menu';
        }

        $result = $this->authRegistry->syncWithReport($syncAnnotation, $syncMenu, $dryRun);

        $exitCode = 0;
        if (($result['added'] ?? 0) > 0) {
            $exitCode |= 1;
        }
        if (($result['updated'] ?? 0) > 0) {
            $exitCode |= 2;
        }
        if (($result['disabled'] ?? 0) > 0) {
            $exitCode |= 4;
        }

        if ($json) {
            $payload = [
                'meta' => [
                    'timestamp' => date('c'),
                    'dry_run' => $dryRun,
                    'only' => $only,
                    'sources' => [
                        'annotation' => $syncAnnotation,
                        'menu' => $syncMenu,
                    ],
                    'exit_code' => $exitCode,
                ],
                'summary' => [
                    'added' => (int)($result['added'] ?? 0),
                    'updated' => (int)($result['updated'] ?? 0),
                    'disabled' => (int)($result['disabled'] ?? 0),
                    'touched' => (int)($result['touched'] ?? 0),
                ],
                'details' => [
                    'added_nodes' => $details ? (array)($result['added_nodes'] ?? []) : [],
                    'updated_nodes' => $details ? (array)($result['updated_nodes'] ?? []) : [],
                    'disabled_nodes' => $details ? (array)($result['disabled_nodes'] ?? []) : [],
                    'details_included' => $details,
                ],
            ];
            $this->outputJsonPayload($payload);
            if ($exitCodeFlag) {
                exit($exitCode);
            }
            return;
        }

        $this->line(sprintf(
            '%s: added %d, updated %d, disabled %d, touched %d',
            $dryRun ? 'Dry run complete' : 'Sync complete',
            $result['added'],
            $result['updated'],
            $result['disabled'],
            $result['touched']
        ));

        if ($details) {
            $this->line('--- Added Nodes ---');
            foreach ($result['added_nodes'] as $node) {
                $this->line((string)$node);
            }
            $this->line('--- Updated Nodes ---');
            foreach ($result['updated_nodes'] as $node) {
                $this->line((string)$node);
            }
            $this->line('--- Disabled Nodes ---');
            foreach ($result['disabled_nodes'] as $node) {
                $this->line((string)$node);
            }
        }

        if ($exitCodeFlag) {
            exit($exitCode);
        }
    }
}
