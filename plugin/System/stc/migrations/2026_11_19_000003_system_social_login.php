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

/* System 社交登录配置与用户绑定关系。 */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('system_social_config', static function (Blueprint $table): void {
            $table->addColumn('bigInteger', 'id', ['autoIncrement' => true, 'unsigned' => true])->comment('主键ID');
            $table->addColumn('bigInteger', 'tenant_id')->comment('所属业务客户 ID');
            $table->addColumn('string', 'provider', ['length' => 30])->comment('平台标识(dingtalk/wechat/qq)');
            $table->addColumn('string', 'product_type', ['length' => 40])->comment('平台产品类型');
            $table->addColumn('string', 'name', ['length' => 120])->comment('配置名称');
            $table->addColumn('bigInteger', 'status')->default(0)->comment('状态(1启用,0禁用)');
            $table->addColumn('string', 'client_id', ['length' => 255])->nullable()->default('')->comment('客户端 ID 或应用 ID');
            $table->addColumn('text', 'client_secret')->nullable()->comment('客户端密钥密文');
            $table->addColumn('string', 'corp_id', ['length' => 120])->nullable()->default('')->comment('钉钉组织 ID');
            $table->addColumn('string', 'scope', ['length' => 120])->nullable()->default('')->comment('OAuth 授权范围');
            $table->addColumn('string', 'base_url', ['length' => 500])->nullable()->default('')->comment('业务入口地址');
            $table->addColumn('text', 'extra')->nullable()->comment('平台扩展配置 JSON');
            $table->addColumn('bigInteger', 'created_by')->default(0)->comment('创建者');
            $table->addColumn('bigInteger', 'updated_by')->default(0)->comment('更新者');
            $table->addColumn('timestamp', 'created_at')->nullable()->comment('创建时间');
            $table->addColumn('timestamp', 'updated_at')->nullable()->comment('更新时间');
            $table->addColumn('timestamp', 'deleted_at')->nullable()->comment('软删除时间');
            $table->unique(['tenant_id', 'provider', 'product_type'], 'uni_system_social_config_identity');
            $table->index(['tenant_id', 'status'], 'idx_system_social_config_status');
            $table->comment('业务端第三方登录配置');
        });

        Schema::create('system_user_social', static function (Blueprint $table): void {
            $table->addColumn('bigInteger', 'id', ['autoIncrement' => true, 'unsigned' => true])->comment('主键ID');
            $table->addColumn('bigInteger', 'tenant_id')->comment('所属业务客户 ID');
            $table->addColumn('bigInteger', 'user_id')->comment('业务用户 ID');
            $table->addColumn('string', 'provider', ['length' => 30])->comment('平台标识');
            $table->addColumn('string', 'product_type', ['length' => 40])->comment('平台产品类型');
            $table->addColumn('string', 'provider_user_id', ['length' => 255])->nullable()->default('')->comment('平台用户唯一标识');
            $table->addColumn('string', 'openid', ['length' => 255])->nullable()->default('')->comment('微信或平台 OpenID');
            $table->addColumn('string', 'unionid', ['length' => 255])->nullable()->default('')->comment('平台 UnionID');
            $table->addColumn('string', 'display_name', ['length' => 120])->nullable()->default('')->comment('平台昵称');
            $table->string('avatar', 500)->nullable()->default('')->comment('平台头像地址');
            $table->text('extra')->nullable()->comment('平台原始摘要 JSON');
            $table->addColumn('timestamp', 'created_at')->nullable()->comment('创建时间');
            $table->addColumn('timestamp', 'updated_at')->nullable()->comment('更新时间');
            $table->unique(['tenant_id', 'provider', 'product_type', 'provider_user_id'], 'uni_system_user_social_provider');
            $table->index(['tenant_id', 'user_id'], 'idx_system_user_social_user');
            $table->index(['tenant_id', 'provider', 'openid'], 'idx_system_user_social_openid');
            $table->index(['tenant_id', 'provider', 'unionid'], 'idx_system_user_social_unionid');
            $table->comment('业务用户第三方登录绑定');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('system_user_social');
        Schema::dropIfExists('system_social_config');
    }
};
