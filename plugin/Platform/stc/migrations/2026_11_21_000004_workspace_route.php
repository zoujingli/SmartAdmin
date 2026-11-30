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

/* 独立的路由锁行使停用中的独立库维护与公共工作区流量互不干扰。 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('platform_workspace_route', static function (Blueprint $table) {
            $table->comment('客户工作区切换与请求排空锁');
            $table->unsignedBigInteger('tenant_id')->primary()->comment('业务客户编号');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_workspace_route');
    }
};
