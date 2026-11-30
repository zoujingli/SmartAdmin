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

/* 自动触发窗口唯一；旧日志没有执行键，升级时可原样保留。 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('platform_scheduled_task_log', static function (Blueprint $table): void {
            $table->string('execution_key', 64)->nullable()->comment('执行标识，自动计划同一窗口唯一');
            $table->dateTime('scheduled_at')->nullable()->comment('自动触发的原定执行时间');
            $table->index(['task_id', 'status', 'updated_at', 'tenant_id'], 'idx_sched_log_abandoned');
            $table->unique('execution_key', 'uni_sched_log_execution_key');
        });
    }

    public function down(): void
    {
        Schema::table('platform_scheduled_task_log', static function (Blueprint $table): void {
            $table->dropIndex('idx_sched_log_abandoned');
            $table->dropUnique('uni_sched_log_execution_key');
            $table->dropColumn(['execution_key', 'scheduled_at']);
        });
    }
};
