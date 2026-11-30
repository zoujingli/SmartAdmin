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

/*
 * 客户数据库模式与独立连接凭据。
 *
 * 连接参数只保存为运行密钥加密后的载荷，密码不会进入接口返回、操作日志或任务记录。
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('platform_tenant', static function (Blueprint $table) {
            $table->string('database_mode', 16)->default('public')->comment('数据库模式：公共数据库或独立数据库');
        });
        Schema::table('platform_workspace_source', static function (Blueprint $table) {
            $table->text('connection_ciphertext')->nullable()->comment('独立数据库连接参数密文');
        });
    }

    public function down(): void
    {
        Schema::table('platform_workspace_source', static fn (Blueprint $table) => $table->dropColumn('connection_ciphertext'));
        Schema::table('platform_tenant', static fn (Blueprint $table) => $table->dropColumn('database_mode'));
    }
};
