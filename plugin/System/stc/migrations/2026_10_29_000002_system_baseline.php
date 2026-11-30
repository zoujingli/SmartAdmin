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

/* 新库线性基线；结构来自源码迁移，后续变更另建增量迁移。 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('system_dept', static function (Blueprint $table): void {
            $table->addColumn('bigInteger', 'id', ['autoIncrement' => true, 'unsigned' => true])->comment('主键ID');
            $table->addColumn('bigInteger', 'tenant_id')->comment('所属业务客户 ID，关联 system_tenant.id，必须为正数');
            $table->addColumn('bigInteger', 'pid')->default(0)->comment('上级部门ID');
            $table->addColumn('string', 'code', ['length' => 80])->comment('部门编码');
            $table->addColumn('string', 'name', ['length' => 100])->comment('部门名称');
            $table->addColumn('bigInteger', 'sort')->default(0)->comment('排序权重');
            $table->addColumn('bigInteger', 'status')->default(1)->comment('状态(1启用,0禁用)');
            $table->addColumn('bigInteger', 'created_by')->default(0)->comment('创建者用户 ID，0 表示初始化或系统任务；关联 system_user.id');
            $table->addColumn('bigInteger', 'updated_by')->default(0)->comment('最后更新者用户 ID，0 表示初始化或系统任务；关联 system_user.id');
            $table->addColumn('timestamp', 'created_at')->nullable()->comment('创建时间；NULL 表示未设置；应用时区');
            $table->addColumn('timestamp', 'updated_at')->nullable()->comment('更新时间；NULL 表示未设置；应用时区');
            $table->addColumn('timestamp', 'deleted_at')->nullable()->comment('软删除时间；NULL 表示未设置；应用时区');
            $table->unique(['tenant_id', 'code'], 'uni_system_dept_tenant_code');
            $table->index(['tenant_id', 'pid'], 'idx_system_dept_parent');
            $table->comment('业务端部门表');
        });

        Schema::create('system_post', static function (Blueprint $table): void {
            $table->addColumn('bigInteger', 'id', ['autoIncrement' => true, 'unsigned' => true])->comment('主键ID');
            $table->addColumn('bigInteger', 'tenant_id')->comment('所属业务客户 ID，关联 system_tenant.id，必须为正数');
            $table->addColumn('string', 'code', ['length' => 80])->comment('岗位编码');
            $table->addColumn('string', 'name', ['length' => 100])->comment('岗位名称');
            $table->addColumn('bigInteger', 'sort')->default(0)->comment('排序权重');
            $table->addColumn('bigInteger', 'status')->default(1)->comment('状态(1启用,0禁用)');
            $table->addColumn('string', 'remark', ['length' => 255])->nullable()->default('')->comment('备注；NULL 表示未设置');
            $table->addColumn('bigInteger', 'created_by')->default(0)->comment('创建者用户 ID，0 表示初始化或系统任务；关联 system_user.id');
            $table->addColumn('bigInteger', 'updated_by')->default(0)->comment('最后更新者用户 ID，0 表示初始化或系统任务；关联 system_user.id');
            $table->addColumn('timestamp', 'created_at')->nullable()->comment('创建时间；NULL 表示未设置；应用时区');
            $table->addColumn('timestamp', 'updated_at')->nullable()->comment('更新时间；NULL 表示未设置；应用时区');
            $table->addColumn('timestamp', 'deleted_at')->nullable()->comment('软删除时间；NULL 表示未设置；应用时区');
            $table->unique(['tenant_id', 'code'], 'uni_system_post_tenant_code');
            $table->index(['tenant_id', 'status'], 'idx_system_post_tenant_status');
            $table->comment('业务端岗位表');
        });

        Schema::create('system_role', static function (Blueprint $table): void {
            $table->addColumn('bigInteger', 'id', ['autoIncrement' => true, 'unsigned' => true])->comment('主键ID');
            $table->addColumn('bigInteger', 'tenant_id')->comment('所属业务客户 ID，关联 system_tenant.id，必须为正数');
            $table->addColumn('string', 'code', ['length' => 80])->comment('角色编码');
            $table->addColumn('string', 'name', ['length' => 100])->comment('角色名称');
            $table->addColumn('bigInteger', 'scope')->default(4)->comment('数据范围(1全部,2本部门,3部门及下级,4仅本人)');
            $table->addColumn('bigInteger', 'sort')->default(0)->comment('排序权重');
            $table->addColumn('bigInteger', 'status')->default(1)->comment('状态(1启用,0禁用)');
            $table->addColumn('string', 'remark', ['length' => 255])->nullable()->default('')->comment('备注；NULL 表示未设置');
            $table->addColumn('bigInteger', 'created_by')->default(0)->comment('创建者用户 ID，0 表示初始化或系统任务；关联 system_user.id');
            $table->addColumn('bigInteger', 'updated_by')->default(0)->comment('最后更新者用户 ID，0 表示初始化或系统任务；关联 system_user.id');
            $table->addColumn('timestamp', 'created_at')->nullable()->comment('创建时间；NULL 表示未设置；应用时区');
            $table->addColumn('timestamp', 'updated_at')->nullable()->comment('更新时间；NULL 表示未设置；应用时区');
            $table->addColumn('timestamp', 'deleted_at')->nullable()->comment('软删除时间；NULL 表示未设置；应用时区');
            $table->unique(['tenant_id', 'code'], 'uni_system_role_tenant_code');
            $table->index(['tenant_id', 'status'], 'idx_system_role_tenant_status');
            $table->comment('业务端角色表');
        });

        Schema::create('system_role_node', static function (Blueprint $table): void {
            $table->addColumn('bigInteger', 'role_id')->comment('业务角色ID');
            $table->addColumn('bigInteger', 'node_id')->comment('公共权限节点ID');
            $table->addColumn('bigInteger', 'tenant_id')->comment('所属业务客户 ID，关联 system_tenant.id，必须为正数');
            $table->addColumn('timestamp', 'created_at')->nullable()->comment('创建时间；NULL 表示未设置；应用时区');
            $table->unique(['tenant_id', 'role_id', 'node_id'], 'uni_system_role_node');
            $table->index(['tenant_id', 'node_id'], 'idx_system_role_node_node');
            $table->comment('业务角色权限节点关联表');
        });

        Schema::create('system_user', static function (Blueprint $table): void {
            $table->addColumn('bigInteger', 'id', ['autoIncrement' => true, 'unsigned' => true])->comment('主键ID');
            $table->addColumn('bigInteger', 'tenant_id')->comment('所属业务客户 ID，关联 system_tenant.id，必须为正数');
            $table->addColumn('string', 'username', ['length' => 80])->comment('业务用户名');
            $table->addColumn('string', 'nickname', ['length' => 120])->nullable()->default('')->comment('用户昵称；NULL 表示未设置');
            $table->addColumn('string', 'identity', ['length' => 80])->nullable()->default('')->comment('业务人员身份标签，供项目等模块展示；NULL 表示未设置');
            $table->addColumn('string', 'phone', ['length' => 30])->nullable()->default('')->comment('手机号码；NULL 表示未设置');
            $table->addColumn('string', 'email', ['length' => 120])->nullable()->default('')->comment('邮箱地址；NULL 表示未设置');
            $table->addColumn('string', 'password', ['length' => 255])->comment('密码哈希');
            $table->addColumn('string', 'avatar', ['length' => 500])->nullable()->default('')->comment('头像地址；NULL 表示未设置');
            $table->addColumn('string', 'signed', ['length' => 255])->nullable()->default('')->comment('个性签名；NULL 表示未设置');
            $table->addColumn('bigInteger', 'status')->default(1)->comment('状态(1启用,0禁用)');
            $table->addColumn('bigInteger', 'super')->default(0)->comment('业务超级管理员(1是,0否)');
            $table->addColumn('string', 'remark', ['length' => 255])->nullable()->default('')->comment('备注；NULL 表示未设置');
            $table->addColumn('string', 'login_ip', ['length' => 45])->nullable()->default('')->comment('最后登录IP；NULL 表示未设置');
            $table->addColumn('timestamp', 'login_time')->nullable()->comment('最后登录时间；NULL 表示未设置；应用时区');
            $table->addColumn('text', 'extra')->nullable()->comment('扩展数据(JSON)；NULL 表示未设置');
            $table->addColumn('bigInteger', 'created_by')->default(0)->comment('创建者用户 ID，0 表示初始化或系统任务；关联 system_user.id');
            $table->addColumn('bigInteger', 'updated_by')->default(0)->comment('最后更新者用户 ID，0 表示初始化或系统任务；关联 system_user.id');
            $table->addColumn('timestamp', 'created_at')->nullable()->comment('创建时间；NULL 表示未设置；应用时区');
            $table->addColumn('timestamp', 'updated_at')->nullable()->comment('更新时间；NULL 表示未设置；应用时区');
            $table->addColumn('timestamp', 'deleted_at')->nullable()->comment('软删除时间；NULL 表示未设置；应用时区');
            $table->unique(['tenant_id', 'username'], 'uni_system_user_tenant_username');
            $table->index(['tenant_id', 'status'], 'idx_system_user_tenant_status');
            $table->index(['tenant_id', 'super', 'status'], 'idx_system_user_tenant_super');
            $table->index(['tenant_id', 'phone'], 'idx_system_user_phone');
            $table->comment('业务端统一用户表');
        });

        Schema::create('system_user_dept', static function (Blueprint $table): void {
            $table->addColumn('bigInteger', 'user_id')->comment('业务用户ID');
            $table->addColumn('bigInteger', 'dept_id')->comment('部门ID');
            $table->addColumn('bigInteger', 'tenant_id')->comment('所属业务客户 ID，关联 system_tenant.id，必须为正数');
            $table->unique(['tenant_id', 'user_id', 'dept_id'], 'uni_system_user_dept');
            $table->comment('业务用户部门关联表');
        });

        Schema::create('system_user_post', static function (Blueprint $table): void {
            $table->addColumn('bigInteger', 'tenant_id')->comment('所属业务客户 ID，关联 system_tenant.id，必须为正数');
            $table->addColumn('bigInteger', 'user_id')->comment('业务用户ID');
            $table->addColumn('bigInteger', 'post_id')->comment('岗位ID');
            $table->addColumn('timestamp', 'created_at')->nullable()->comment('创建时间；NULL 表示未设置；应用时区');
            $table->unique(['tenant_id', 'user_id', 'post_id'], 'uni_system_user_post');
            $table->index(['tenant_id', 'post_id'], 'idx_system_user_post_post');
            $table->comment('业务用户岗位关联表');
        });

        Schema::create('system_user_role', static function (Blueprint $table): void {
            $table->addColumn('bigInteger', 'user_id')->comment('业务用户ID');
            $table->addColumn('bigInteger', 'role_id')->comment('业务角色ID');
            $table->addColumn('bigInteger', 'tenant_id')->comment('所属业务客户 ID，关联 system_tenant.id，必须为正数');
            $table->addColumn('timestamp', 'created_at')->nullable()->comment('创建时间；NULL 表示未设置；应用时区');
            $table->unique(['tenant_id', 'user_id', 'role_id'], 'uni_system_user_role');
            $table->index(['tenant_id', 'role_id'], 'idx_system_user_role_role');
            $table->comment('业务用户角色关联表');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('system_user_role');
        Schema::dropIfExists('system_user_post');
        Schema::dropIfExists('system_user_dept');
        Schema::dropIfExists('system_user');
        Schema::dropIfExists('system_role_node');
        Schema::dropIfExists('system_role');
        Schema::dropIfExists('system_post');
        Schema::dropIfExists('system_dept');
    }
};
