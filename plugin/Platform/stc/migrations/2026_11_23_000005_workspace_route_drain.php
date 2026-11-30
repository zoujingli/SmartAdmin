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

/* 工作区切换使用短事务登记在途请求，排空期间拒绝新请求。 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('platform_workspace_route', static function (Blueprint $table): void {
            $table->unsignedInteger('active_requests')->default(0)->comment('当前在途业务请求数');
            $table->boolean('draining')->default(false)->comment('正在排空并切换数据源');
        });
    }

    public function down(): void
    {
        Schema::table('platform_workspace_route', static function (Blueprint $table): void {
            $table->dropColumn(['active_requests', 'draining']);
        });
    }
};
