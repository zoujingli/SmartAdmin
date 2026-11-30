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
use Hyperf\Database\Schema\Schema;
use Hyperf\DbConnection\Db;
use Library\Command\Concerns\CommandOutput;
use Library\Command\Concerns\SourceOnlyCommand;
use Library\Constants\System;
use Symfony\Component\Console\Input\InputOption;

/**
 * 清理 plugin.json 接管菜单后不再使用的数据库菜单存储。
 *
 * 默认只统计待清理表和数据量。必须显式传入 --apply 才会删除旧表，避免部署脚本误删仍在使用的历史数据。
 */
#[Command(name: 'smart:menu:clean-legacy-storage', description: 'Clean legacy database menu storage')]
final class CleanLegacyMenuStorage extends HyperfCommand
{
    use CommandOutput;
    use SourceOnlyCommand;

    /** @var array<int, string> */
    private const TABLES = [
        'platform_menu',
        'platform_business_menu',
        'platform_tenant_menu_profile',
    ];

    public function configure(): void
    {
        $this->setDescription('Clean legacy database menu storage')
            ->addOption('apply', null, InputOption::VALUE_NONE, 'Drop legacy menu tables')
            ->addOption('json', null, InputOption::VALUE_NONE, 'Emit the full report as JSON');

        if (System::isPharMode()) {
            $this->setHidden(true);
        }
    }

    public function handle(): void
    {
        $apply = (bool)$this->input->getOption('apply');
        $json = (bool)$this->input->getOption('json');
        $tables = [];
        foreach (self::TABLES as $table) {
            if (!Schema::hasTable($table)) {
                continue;
            }
            $tables[$table] = (int)Db::table($table)->count();
        }

        if ($apply) {
            // DROP TABLE 属于 DDL，MySQL 会在执行时隐式提交，不能包在事务中等待统一回滚。
            // 先完成 dry-run 统计，再按固定顺序逐表删除，避免连接在隐式提交后尝试回滚。
            foreach (self::TABLES as $table) {
                Schema::dropIfExists($table);
            }
        }

        $report = [
            'dry_run' => !$apply,
            'tables' => $tables,
            'table_count' => count($tables),
            'row_count' => array_sum($tables),
            'dropped_tables' => $apply ? array_keys($tables) : [],
        ];
        if ($json) {
            $this->outputJsonPayload($report);
            return;
        }

        $this->line(sprintf(
            '%s: tables %d, rows %d',
            $apply ? 'Legacy menu cleanup complete' : 'Legacy menu cleanup dry run',
            $report['table_count'],
            $report['row_count'],
        ));
    }
}
