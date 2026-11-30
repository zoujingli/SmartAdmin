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

/* 独立库调度使用下一次检查时间和失败次数，避免离线客户占满每轮调度。 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('platform_workspace_source', static function (Blueprint $table): void {
            $table->unsignedTinyInteger('failure_count')->default(0)->comment('连续连接失败次数');
            $table->dateTime('next_check_at')->nullable()->index()->comment('下一次允许调度检查时间');
        });
    }

    public function down(): void
    {
        Schema::table('platform_workspace_source', static function (Blueprint $table): void {
            $table->dropColumn(['failure_count', 'next_check_at']);
        });
    }
};
