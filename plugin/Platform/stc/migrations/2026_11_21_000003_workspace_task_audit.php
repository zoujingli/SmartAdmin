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

/* 库绑定可变化，维护历史保存提交时看到的目标及后续人工操作。 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('platform_workspace_task', function (Blueprint $table) {
            $table->string('target_alias', 32)->default('')->comment('提交时目标数据库别名');
            $table->boolean('target_active')->nullable()->comment('提交时业务是否使用独立库');
            $table->text('actions')->nullable()->comment('任务提交、确认及恢复操作记录');
            $table->unsignedBigInteger('confirm_task_id')->default(0)->comment('本次人工确认的差异来源任务');
        });
    }

    public function down(): void
    {
        Schema::table('platform_workspace_task', fn (Blueprint $table) => $table->dropColumn(['target_alias', 'target_active', 'actions', 'confirm_task_id']));
    }
};
