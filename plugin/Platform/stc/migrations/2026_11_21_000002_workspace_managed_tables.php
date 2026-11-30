<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */
use Hyperf\Database\Migrations\Migration;
use Hyperf\Database\Schema\Blueprint;
use Hyperf\Database\Schema\Schema;

/* 在公共库记录已核实的结构清单，跨版本识别原安装包中已退役的表。 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('platform_workspace_source', static function (Blueprint $table) {
            $table->text('managed_tables')->nullable()->comment('最近验证通过的工作区物理表名清单');
        });
    }

    public function down(): void
    {
        Schema::table('platform_workspace_source', static fn (Blueprint $table) => $table->dropColumn('managed_tables'));
    }
};
