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

/* 平台登记与任务持久化在公共库；物理库内的唯一归属行用于每次核验目标。 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('platform_tenant', function (Blueprint $t) {
            $t->boolean('workspace_bound')->default(false)->comment('已登记独立库');
        });
        Schema::create('platform_workspace_source', function (Blueprint $t) {
            $t->comment('客户独立数据库登记');
            $t->bigIncrements('id')->comment('数据源编号');
            $t->unsignedBigInteger('tenant_id')->unique()->comment('绑定客户编号');
            $t->string('alias', 32)->unique()->comment('部署预注册连接别名');
            $t->string('physical', 64)->nullable()->unique()->comment('实例及实际库名指纹');
            $t->string('owner', 32)->comment('库内归属随机标识');
            $t->unsignedInteger('revision')->default(1)->comment('绑定版本');
            $t->boolean('active')->default(false)->comment('业务使用独立库');
            $t->boolean('maintenance')->default(false)->comment('独立库维护中');
            $t->string('connection_state', 12)->default('unknown')->comment('最近连接结果');
            $t->dateTime('checked_at')->nullable()->comment('最近连接检查时间');
            $t->string('state', 24)->default('unchecked')->comment('最近检查状态');
            $t->string('version', 64)->default('')->comment('最近核验的发布版本');
            $t->unsignedBigInteger('last_task')->default(0)->comment('最近任务编号');
            $t->string('error')->default('')->comment('最近脱敏错误');
        });
        Schema::create('platform_workspace_owner', function (Blueprint $t) {
            $t->comment('独立库工作区身份');
            $t->unsignedInteger('id')->primary()->comment('固定为一的归属槽');
            $t->unsignedBigInteger('tenant_id')->comment('所属客户编号');
            $t->string('owner', 32)->comment('与公共库匹配的随机标识');
            $t->string('generation', 32)->comment('工作区代际');
            $t->string('version', 64)->comment('当前发布版本');
        });
        Schema::create('platform_workspace_task', function (Blueprint $t) {
            $t->comment('独立库维护任务');
            $t->bigIncrements('id')->comment('任务编号');
            $t->unsignedBigInteger('source_id')->index()->comment('目标数据源');
            $t->unsignedBigInteger('tenant_id')->comment('提交时客户');
            $t->unsignedInteger('revision')->comment('提交时绑定版本');
            $t->unsignedBigInteger('operator_id')->comment('平台操作人，发布命令为零');
            $t->text('actor')->nullable()->comment('工作身份失效指纹');
            $t->string('operation', 24)->comment('工具名称');
            $t->string('version', 64)->comment('目标发布版本');
            $t->string('status', 24)->index()->comment('排队、运行、成功、失败或待恢复');
            $t->string('step', 32)->default('queued')->comment('最近持久步骤');
            $t->string('backup', 64)->default('')->comment('全量备份编号');
            $t->string('digest', 64)->default('')->comment('备份校验摘要');
            $t->string('generation', 32)->comment('本次开通代际');
            $t->string('username', 20)->default('')->comment('新客户管理员');
            $t->string('directive', 16)->default('')->comment('经二次验证的恢复方式');
            $t->text('differences')->nullable()->comment('需审查的结构差异');
            $t->string('error')->default('')->comment('脱敏错误');
            $t->dateTime('started_at')->nullable()->comment('领取时间');
            $t->dateTime('finished_at')->nullable()->comment('结束时间');
            $t->dateTime('heartbeat_at')->nullable()->comment('最近工作心跳');
        });
        Schema::create('platform_workspace_authorization', function (Blueprint $t) {
            $t->comment('一次性维护授权消费凭证');
            $t->string('digest', 64)->primary()->comment('已消费的随机数摘要');
            $t->unsignedBigInteger('task_id')->comment('唯一授权任务');
        });
        Schema::create('platform_workspace_credential', function (Blueprint $t) {
            $t->comment('开通任务一次性密码校验材料');
            $t->unsignedBigInteger('task_id')->primary()->comment('关联开通任务');
            $t->string('verifier')->comment('新管理员单向密码散列');
        });
    }

    public function down(): void
    {
        Schema::table('platform_tenant', fn (Blueprint $t) => $t->dropColumn('workspace_bound'));
        Schema::dropIfExists('platform_workspace_authorization');
        Schema::dropIfExists('platform_workspace_credential');
        Schema::dropIfExists('platform_workspace_task');
        Schema::dropIfExists('platform_workspace_owner');
        Schema::dropIfExists('platform_workspace_source');
    }
};
