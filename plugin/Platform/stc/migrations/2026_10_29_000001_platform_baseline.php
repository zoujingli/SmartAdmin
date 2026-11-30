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
        Schema::create('platform_data', static function (Blueprint $table): void {
            $table->addColumn('bigInteger', 'id', ['autoIncrement' => true, 'unsigned' => true])->comment('主键ID');
            $table->addColumn('string', 'name', ['length' => 100])->nullable()->default('')->comment('配置名称；NULL 表示未设置');
            $table->addColumn('text', 'value')->nullable()->comment('配置内容；NULL 表示未设置');
            $table->addColumn('string', 'remark', ['length' => 255])->nullable()->default('')->comment('备注；NULL 表示未设置');
            $table->addColumn('bigInteger', 'created_by')->nullable()->default(0)->comment('创建者用户 ID，0 表示初始化或系统任务；关联 platform_user.id；NULL 表示未设置');
            $table->addColumn('bigInteger', 'updated_by')->nullable()->default(0)->comment('最后更新者用户 ID，0 表示初始化或系统任务；关联 platform_user.id；NULL 表示未设置');
            $table->addColumn('timestamp', 'created_at')->nullable()->comment('创建时间；NULL 表示未设置；应用时区');
            $table->addColumn('timestamp', 'updated_at')->nullable()->comment('更新时间；NULL 表示未设置；应用时区');
            $table->addColumn('timestamp', 'deleted_at')->nullable()->comment('删除时间；NULL 表示未设置；应用时区');
            $table->index(['deleted_at'], 'idx_sd_5ae1_deleted_at');
            $table->comment('系统配置数据表');
        });

        Schema::create('platform_dict', static function (Blueprint $table): void {
            $table->addColumn('bigInteger', 'id', ['autoIncrement' => true, 'unsigned' => true])->comment('主键ID');
            $table->addColumn('bigInteger', 'pid')->nullable()->default(0)->comment('父级字典ID，0表示字典分类；NULL 表示未设置');
            $table->addColumn('string', 'code', ['length' => 100])->nullable()->default('')->comment('字典编码，分类编码全局唯一，字典项编码在同分类下唯一；NULL 表示未设置');
            $table->addColumn('string', 'name', ['length' => 100])->nullable()->default('')->comment('字典名称；NULL 表示未设置');
            $table->addColumn('string', 'value', ['length' => 100])->nullable()->default('')->comment('字典值，字典项在同分类下唯一；NULL 表示未设置');
            $table->addColumn('text', 'extra')->nullable()->comment('扩展配置JSON；NULL 表示未设置');
            $table->addColumn('bigInteger', 'sort')->nullable()->default(0)->comment('排序权重；NULL 表示未设置');
            $table->addColumn('bigInteger', 'status')->nullable()->default(1)->comment('状态(1启用,0禁用)；NULL 表示未设置');
            $table->addColumn('string', 'remark', ['length' => 255])->nullable()->default('')->comment('备注；NULL 表示未设置');
            $table->addColumn('bigInteger', 'created_by')->nullable()->default(0)->comment('创建者用户 ID，0 表示初始化或系统任务；关联 platform_user.id；NULL 表示未设置');
            $table->addColumn('bigInteger', 'updated_by')->nullable()->default(0)->comment('最后更新者用户 ID，0 表示初始化或系统任务；关联 platform_user.id；NULL 表示未设置');
            $table->addColumn('timestamp', 'created_at')->nullable()->comment('创建时间；NULL 表示未设置；应用时区');
            $table->addColumn('timestamp', 'updated_at')->nullable()->comment('更新时间；NULL 表示未设置；应用时区');
            $table->addColumn('timestamp', 'deleted_at')->nullable()->comment('删除时间；NULL 表示未设置；应用时区');
            $table->unique(['pid', 'code'], 'uni_sdict_pid_code');
            $table->index(['deleted_at'], 'idx_sdict_deleted_at');
            $table->index(['pid'], 'idx_sdict_pid');
            $table->index(['sort'], 'idx_sdict_sort');
            $table->index(['status'], 'idx_sdict_status');
            $table->index(['value'], 'idx_sdict_value');
            $table->comment('系统数据字典表');
        });

        Schema::create('platform_file', static function (Blueprint $table): void {
            $table->addColumn('bigInteger', 'id', ['autoIncrement' => true, 'unsigned' => true])->comment('主键ID');
            $table->addColumn('string', 'identity_type', ['length' => 16])->comment('归属身份域，platform 平台、system 业务、anonymous 未认证事件');
            $table->addColumn('string', 'scene', ['length' => 20])->nullable()->comment('上传场景(image图片,file文件,video视频或业务自定义)；NULL 表示未设置');
            $table->addColumn('string', 'driver', ['length' => 20])->nullable()->comment('上传通道(local本地,oss阿里云OSS,qiniu七牛云,cos腾讯云COS,alist AList)；NULL 表示未设置');
            $table->addColumn('string', 'url', ['length' => 255])->nullable()->comment('文件地址；NULL 表示未设置');
            $table->addColumn('string', 'hash', ['length' => 64])->nullable()->comment('文件哈希；NULL 表示未设置');
            $table->addColumn('string', 'suffix', ['length' => 10])->nullable()->comment('文件后缀；NULL 表示未设置');
            $table->addColumn('integer', 'storage_mode')->nullable()->comment('存储方式(1本地,2阿里云OSS,3七牛云,4腾讯云COS,5Alist)；NULL 表示未设置');
            $table->addColumn('string', 'origin_name', ['length' => 255])->nullable()->comment('原始文件名；NULL 表示未设置');
            $table->addColumn('string', 'object_name', ['length' => 50])->nullable()->comment('存储文件名；NULL 表示未设置');
            $table->addColumn('string', 'storage_path', ['length' => 100])->nullable()->comment('存储路径；NULL 表示未设置');
            $table->addColumn('string', 'mime_type', ['length' => 255])->nullable()->comment('MIME类型；NULL 表示未设置');
            $table->addColumn('bigInteger', 'size_byte')->nullable()->comment('文件大小(字节)；NULL 表示未设置');
            $table->addColumn('string', 'size_info', ['length' => 50])->nullable()->comment('文件大小描述；NULL 表示未设置');
            $table->addColumn('string', 'remark', ['length' => 255])->nullable()->comment('备注；NULL 表示未设置');
            $table->addColumn('bigInteger', 'created_by')->nullable()->comment('创建者用户 ID，0 表示初始化或系统任务；身份域见 identity_type；NULL 表示未设置');
            $table->addColumn('bigInteger', 'updated_by')->nullable()->comment('最后更新者用户 ID，0 表示初始化或系统任务；身份域见 identity_type；NULL 表示未设置');
            $table->addColumn('timestamp', 'created_at')->nullable()->comment('创建时间；NULL 表示未设置；应用时区');
            $table->addColumn('timestamp', 'updated_at')->nullable()->comment('更新时间；NULL 表示未设置；应用时区');
            $table->addColumn('timestamp', 'deleted_at')->nullable()->comment('删除时间；NULL 表示未设置；应用时区');
            $table->addColumn('bigInteger', 'tenant_id')->default(0)->comment('客户 ID；identity_type=platform/anonymous 时为 0，system 时必须为正数');
            $table->index(['identity_type', 'deleted_at'], 'idx_sf_c455_deleted_at');
            $table->index(['identity_type', 'driver', 'hash'], 'idx_sf_c455_driver_843a2f44');
            $table->index(['identity_type', 'driver', 'storage_path', 'object_name'], 'idx_sf_c455_driver_c2138686');
            $table->index(['identity_type', 'scene'], 'idx_sf_c455_scene');
            $table->index(['identity_type', 'storage_path'], 'idx_sf_c455_storage_path');
            $table->index(['identity_type', 'tenant_id'], 'idx_sf_c455_tenant_id');
            $table->comment('系统上传文件表');
        });

        Schema::create('platform_file_upload', static function (Blueprint $table): void {
            $table->addColumn('bigInteger', 'id', ['autoIncrement' => true, 'unsigned' => true])->comment('主键ID');
            $table->addColumn('string', 'identity_type', ['length' => 16])->comment('归属身份域，platform 平台、system 业务、anonymous 未认证事件');
            $table->addColumn('string', 'session_id', ['length' => 64])->comment('上传会话编号');
            $table->addColumn('string', 'scene', ['length' => 20])->comment('上传场景(image图片,file文件,video视频或业务自定义)');
            $table->addColumn('string', 'driver', ['length' => 20])->comment('上传通道(local本地,oss阿里云OSS,qiniu七牛云,cos腾讯云COS,alist AList)');
            $table->addColumn('string', 'transport', ['length' => 30])->comment('上传方式(relay-single服务端单文件,relay-chunk服务端分片,direct-single客户端直传,direct-multipart客户端分片直传)');
            $table->addColumn('string', 'status', ['length' => 20])->comment('会话状态(initialized初始化,uploading上传中,aborted已中止)');
            $table->addColumn('string', 'origin_name', ['length' => 255])->comment('原始文件名');
            $table->addColumn('string', 'suffix', ['length' => 20])->nullable()->comment('文件后缀；NULL 表示未设置');
            $table->addColumn('string', 'mime_type', ['length' => 255])->nullable()->comment('MIME 类型；NULL 表示未设置');
            $table->addColumn('bigInteger', 'size_byte')->default(0)->comment('文件大小(字节)');
            $table->addColumn('string', 'hash', ['length' => 64])->nullable()->comment('文件哈希；NULL 表示未设置');
            $table->addColumn('string', 'object_name', ['length' => 255])->comment('对象文件名');
            $table->addColumn('string', 'storage_path', ['length' => 120])->comment('对象路径');
            $table->addColumn('string', 'upload_id', ['length' => 255])->nullable()->comment('OSS Multipart Upload ID；NULL 表示未设置');
            $table->addColumn('integer', 'part_size')->default(0)->comment('分片大小(字节)');
            $table->addColumn('integer', 'part_count')->default(1)->comment('分片数量');
            $table->addColumn('text', 'parts')->nullable()->comment('分片状态 JSON；NULL 表示未设置');
            $table->addColumn('string', 'complete_token', ['length' => 64])->comment('完成令牌');
            $table->addColumn('integer', 'file_id')->nullable()->comment('完成后的文件ID；NULL 表示未设置');
            $table->addColumn('dateTime', 'expired_at')->nullable()->comment('过期时间；NULL 表示未设置；应用时区');
            $table->addColumn('dateTime', 'completed_at')->nullable()->comment('完成时间；NULL 表示未设置；应用时区');
            $table->addColumn('dateTime', 'aborted_at')->nullable()->comment('中止时间；NULL 表示未设置；应用时区');
            $table->addColumn('bigInteger', 'created_by')->nullable()->comment('创建者用户 ID，0 表示初始化或系统任务；身份域见 identity_type；NULL 表示未设置');
            $table->addColumn('bigInteger', 'updated_by')->nullable()->comment('最后更新者用户 ID，0 表示初始化或系统任务；身份域见 identity_type；NULL 表示未设置');
            $table->addColumn('timestamp', 'created_at')->nullable()->comment('创建时间；NULL 表示未设置；应用时区');
            $table->addColumn('timestamp', 'updated_at')->nullable()->comment('更新时间；NULL 表示未设置；应用时区');
            $table->addColumn('bigInteger', 'tenant_id')->default(0)->comment('客户 ID；identity_type=platform/anonymous 时为 0，system 时必须为正数');
            $table->unique(['identity_type', 'session_id'], 'uni_sfu_b274_session_id');
            $table->index(['identity_type', 'scene', 'driver'], 'idx_sfu_b274_scene_58970328');
            $table->index(['identity_type', 'status'], 'idx_sfu_b274_status');
            $table->index(['identity_type', 'tenant_id'], 'idx_sfu_b274_tenant_id');
            $table->comment('系统文件上传会话表');
        });

        Schema::create('platform_logs_action', static function (Blueprint $table): void {
            $table->addColumn('bigInteger', 'id', ['autoIncrement' => true, 'unsigned' => true])->comment('主键ID');
            $table->addColumn('string', 'identity_type', ['length' => 16])->comment('归属身份域，platform 平台、system 业务、anonymous 未认证事件');
            $table->addColumn('bigInteger', 'tenant_id')->default(0)->comment('客户 ID；identity_type=platform/anonymous 时为 0，system 时必须为正数');
            $table->addColumn('string', 'username', ['length' => 20])->nullable()->default('')->comment('操作用户名；NULL 表示未设置');
            $table->addColumn('string', 'method', ['length' => 20])->nullable()->default('')->comment('HTTP请求方法(GET,POST,PUT,DELETE等)；NULL 表示未设置');
            $table->addColumn('string', 'router', ['length' => 500])->nullable()->default('')->comment('请求路由；NULL 表示未设置');
            $table->addColumn('string', 'name', ['length' => 30])->nullable()->default('')->comment('操作名称；NULL 表示未设置');
            $table->addColumn('string', 'remark', ['length' => 200])->nullable()->default('')->comment('操作摘要；NULL 表示未设置');
            $table->addColumn('string', 'ip', ['length' => 200])->nullable()->default('')->comment('请求IP；NULL 表示未设置');
            $table->addColumn('string', 'ip_location', ['length' => 200])->nullable()->default('')->comment('IP归属地；NULL 表示未设置');
            $table->addColumn('string', 'os', ['length' => 200])->nullable()->default('')->comment('客户端操作系统；NULL 表示未设置');
            $table->addColumn('string', 'browser', ['length' => 200])->nullable()->default('')->comment('客户端浏览器；NULL 表示未设置');
            $table->addColumn('text', 'request_data')->nullable()->comment('脱敏后的请求内容(JSON)；NULL 表示未设置');
            $table->addColumn('string', 'response_code', ['length' => 5])->nullable()->default('')->comment('业务响应码(200成功,401未认证,403无权限,404路由不存在,500业务失败)；NULL 表示未设置');
            $table->addColumn('text', 'response_data')->nullable()->comment('脱敏后的响应内容(JSON)；NULL 表示未设置');
            $table->addColumn('bigInteger', 'created_by')->nullable()->default(0)->comment('创建者用户 ID，0 表示初始化或系统任务；身份域见 identity_type；NULL 表示未设置');
            $table->addColumn('bigInteger', 'updated_by')->nullable()->default(0)->comment('最后更新者用户 ID，0 表示初始化或系统任务；身份域见 identity_type；NULL 表示未设置');
            $table->addColumn('timestamp', 'created_at')->nullable()->comment('创建时间；NULL 表示未设置；应用时区');
            $table->addColumn('timestamp', 'updated_at')->nullable()->comment('更新时间；NULL 表示未设置；应用时区');
            $table->addColumn('timestamp', 'deleted_at')->nullable()->comment('删除时间；NULL 表示未设置；应用时区');
            $table->addColumn('bigInteger', 'operator_id')->nullable()->comment('实际平台操作者ID，代登录业务操作使用；NULL 表示未设置');
            $table->addColumn('string', 'operator_type', ['length' => 40])->nullable()->default('')->comment('实际操作者类型(platform平台用户)；NULL 表示未设置');
            $table->index(['identity_type', 'deleted_at'], 'idx_sla_62c8_deleted_at');
            $table->index(['identity_type', 'created_at'], 'idx_sla_62c8_created_at');
            $table->index(['identity_type', 'response_code'], 'idx_sla_62c8_response_code');
            $table->index(['identity_type', 'tenant_id'], 'idx_sla_62c8_tenant_id');
            $table->index(['identity_type', 'operator_type', 'operator_id'], 'idx_platform_logs_action_operator');
            $table->comment('系统操作日志表');
        });

        Schema::create('platform_logs_change', static function (Blueprint $table): void {
            $table->addColumn('bigInteger', 'id', ['autoIncrement' => true, 'unsigned' => true])->comment('主键ID');
            $table->addColumn('string', 'identity_type', ['length' => 16])->comment('归属身份域，platform 平台、system 业务、anonymous 未认证事件');
            $table->addColumn('bigInteger', 'tenant_id')->default(0)->comment('客户 ID；identity_type=platform/anonymous 时为 0，system 时必须为正数');
            $table->addColumn('bigInteger', 'action_id')->nullable()->default(0)->comment('操作日志ID；NULL 表示未设置');
            $table->addColumn('string', 'username', ['length' => 20])->nullable()->default('')->comment('操作用户名；NULL 表示未设置');
            $table->addColumn('string', 'model', ['length' => 100])->nullable()->default('')->comment('模型短名；NULL 表示未设置');
            $table->addColumn('string', 'table_name', ['length' => 100])->nullable()->default('')->comment('业务表名；NULL 表示未设置');
            $table->addColumn('string', 'model_name', ['length' => 100])->nullable()->default('')->comment('业务对象名称；NULL 表示未设置');
            $table->addColumn('string', 'record_id', ['length' => 100])->nullable()->default('')->comment('业务记录ID；NULL 表示未设置');
            $table->addColumn('string', 'record_label', ['length' => 200])->nullable()->default('')->comment('业务记录展示名；NULL 表示未设置');
            $table->addColumn('string', 'event', ['length' => 50])->nullable()->default('')->comment('变更动作(created,updated,deleted,force_deleted,restored)；NULL 表示未设置');
            $table->addColumn('text', 'change_values')->nullable()->comment('字段变化明细(JSON)；NULL 表示未设置');
            $table->addColumn('text', 'change_remark')->nullable()->comment('可读变更描述；NULL 表示未设置');
            $table->addColumn('bigInteger', 'created_by')->nullable()->default(0)->comment('创建者用户 ID，0 表示初始化或系统任务；身份域见 identity_type；NULL 表示未设置');
            $table->addColumn('bigInteger', 'updated_by')->nullable()->default(0)->comment('最后更新者用户 ID，0 表示初始化或系统任务；身份域见 identity_type；NULL 表示未设置');
            $table->addColumn('timestamp', 'created_at')->nullable()->comment('创建时间；NULL 表示未设置；应用时区');
            $table->addColumn('timestamp', 'updated_at')->nullable()->comment('更新时间；NULL 表示未设置；应用时区');
            $table->addColumn('timestamp', 'deleted_at')->nullable()->comment('删除时间；NULL 表示未设置；应用时区');
            $table->index(['identity_type', 'action_id'], 'idx_slc_f1ad_action_id');
            $table->index(['identity_type', 'deleted_at'], 'idx_slc_f1ad_deleted_at');
            $table->index(['identity_type', 'model', 'record_id'], 'idx_slc_f1ad_model_fc1531a0');
            $table->index(['identity_type', 'tenant_id'], 'idx_slc_f1ad_tenant_id');
            $table->comment('系统变更日志表');
        });

        Schema::create('platform_menu', static function (Blueprint $table): void {
            $table->addColumn('bigInteger', 'id', ['autoIncrement' => true, 'unsigned' => true])->comment('主键ID');
            $table->addColumn('bigInteger', 'pid')->nullable()->default(0)->comment('父级菜单ID；NULL 表示未设置');
            $table->addColumn('string', 'level', ['length' => 500])->nullable()->default('')->comment('层级路径；NULL 表示未设置');
            $table->addColumn('string', 'name', ['length' => 50])->nullable()->default('')->comment('菜单名称；NULL 表示未设置');
            $table->addColumn('string', 'code', ['length' => 100])->nullable()->default('')->comment('菜单权限编码；NULL 表示未设置');
            $table->addColumn('string', 'icon', ['length' => 50])->nullable()->default('')->comment('菜单图标；NULL 表示未设置');
            $table->addColumn('string', 'type', ['length' => 50])->nullable()->default('')->comment('菜单类型(D目录,M菜单,B按钮,L外链,I内嵌页)；NULL 表示未设置');
            $table->addColumn('string', 'route', ['length' => 200])->nullable()->default('')->comment('前端路由地址；NULL 表示未设置');
            $table->addColumn('string', 'component', ['length' => 255])->nullable()->default('')->comment('前端路由组件；NULL 表示未设置');
            $table->addColumn('string', 'redirect', ['length' => 255])->nullable()->default('')->comment('重定向地址；NULL 表示未设置');
            $table->addColumn('string', 'link', ['length' => 255])->nullable()->default('')->comment('外部链接；NULL 表示未设置');
            $table->addColumn('string', 'iframe_src', ['length' => 255])->nullable()->default('')->comment('内嵌页面地址；NULL 表示未设置');
            $table->addColumn('integer', 'hide_in_menu')->nullable()->default(0)->comment('是否隐藏菜单(1隐藏,0显示)；NULL 表示未设置');
            $table->addColumn('integer', 'hide_in_breadcrumb')->nullable()->default(0)->comment('是否隐藏面包屑(1隐藏,0显示)；NULL 表示未设置');
            $table->addColumn('integer', 'hide_in_tab')->nullable()->default(0)->comment('是否隐藏标签页(1隐藏,0显示)；NULL 表示未设置');
            $table->addColumn('integer', 'keep_alive')->nullable()->default(0)->comment('是否缓存组件(1缓存,0不缓存)；NULL 表示未设置');
            $table->addColumn('integer', 'affix_tab')->nullable()->default(0)->comment('是否固定标签页(1固定,0不固定)；NULL 表示未设置');
            $table->addColumn('bigInteger', 'sort')->nullable()->default(0)->comment('排序权重；NULL 表示未设置');
            $table->addColumn('bigInteger', 'status')->nullable()->default(1)->comment('状态(1启用,0禁用)；NULL 表示未设置');
            $table->addColumn('string', 'remark', ['length' => 255])->nullable()->default('')->comment('备注；NULL 表示未设置');
            $table->addColumn('bigInteger', 'created_by')->nullable()->default(0)->comment('创建者用户 ID，0 表示初始化或系统任务；关联 platform_user.id；NULL 表示未设置');
            $table->addColumn('bigInteger', 'updated_by')->nullable()->default(0)->comment('最后更新者用户 ID，0 表示初始化或系统任务；关联 platform_user.id；NULL 表示未设置');
            $table->addColumn('timestamp', 'created_at')->nullable()->comment('创建时间；NULL 表示未设置；应用时区');
            $table->addColumn('timestamp', 'updated_at')->nullable()->comment('更新时间；NULL 表示未设置；应用时区');
            $table->addColumn('timestamp', 'deleted_at')->nullable()->comment('删除时间；NULL 表示未设置；应用时区');
            $table->index(['deleted_at'], 'idx_sm_09ec_deleted_at');
            $table->index(['code'], 'idx_sm_09ec_code');
            $table->index(['pid'], 'idx_sm_09ec_pid');
            $table->index(['sort'], 'idx_sm_09ec_sort');
            $table->index(['status'], 'idx_sm_09ec_status');
            $table->comment('系统菜单表');
        });

        Schema::create('platform_node', static function (Blueprint $table): void {
            $table->addColumn('bigInteger', 'id', ['autoIncrement' => true, 'unsigned' => true])->comment('主键ID');
            $table->addColumn('string', 'node', ['length' => 150])->nullable()->default('')->comment('权限节点编码；NULL 表示未设置');
            $table->addColumn('string', 'name', ['length' => 100])->nullable()->default('')->comment('节点名称；NULL 表示未设置');
            $table->addColumn('string', 'type', ['length' => 30])->nullable()->default('')->comment('节点类型(check授权校验,login登录校验)；NULL 表示未设置');
            $table->addColumn('string', 'source', ['length' => 30])->nullable()->default('')->comment('注册来源(annotation注解,menu菜单,platform系统)；NULL 表示未设置');
            $table->addColumn('string', 'ref', ['length' => 255])->nullable()->default('')->comment('来源引用；NULL 表示未设置');
            $table->addColumn('bigInteger', 'status')->nullable()->default(1)->comment('状态(1启用,0禁用)；NULL 表示未设置');
            $table->addColumn('text', 'meta')->nullable()->comment('元数据(JSON)；NULL 表示未设置');
            $table->addColumn('bigInteger', 'created_by')->nullable()->default(0)->comment('创建者用户 ID，0 表示初始化或系统任务；关联 platform_user.id；NULL 表示未设置');
            $table->addColumn('bigInteger', 'updated_by')->nullable()->default(0)->comment('最后更新者用户 ID，0 表示初始化或系统任务；关联 platform_user.id；NULL 表示未设置');
            $table->addColumn('timestamp', 'created_at')->nullable()->comment('创建时间；NULL 表示未设置；应用时区');
            $table->addColumn('timestamp', 'updated_at')->nullable()->comment('更新时间；NULL 表示未设置；应用时区');
            $table->unique(['node'], 'uni_sn_62e2_node');
            $table->index(['source'], 'idx_sn_62e2_source');
            $table->index(['status'], 'idx_sn_62e2_status');
            $table->comment('系统权限节点表');
        });

        Schema::create('platform_notice', static function (Blueprint $table): void {
            $table->addColumn('bigInteger', 'id', ['autoIncrement' => true, 'unsigned' => true])->comment('主键ID');
            $table->addColumn('string', 'title', ['length' => 120])->nullable()->default('')->comment('公告标题；NULL 表示未设置');
            $table->addColumn('text', 'content')->nullable()->comment('公告内容；NULL 表示未设置');
            $table->addColumn('string', 'level', ['length' => 20])->nullable()->default('info')->comment('公告级别(info信息,success成功,warning警告,error错误)；NULL 表示未设置');
            $table->addColumn('bigInteger', 'status')->nullable()->default(1)->comment('状态(1启用,0禁用)；NULL 表示未设置');
            $table->addColumn('timestamp', 'published_at')->nullable()->comment('发布时间；NULL 表示未设置；应用时区');
            $table->addColumn('timestamp', 'expired_at')->nullable()->comment('过期时间；NULL 表示未设置；应用时区');
            $table->addColumn('string', 'link', ['length' => 255])->nullable()->default('')->comment('附加跳转链接；NULL 表示未设置');
            $table->addColumn('bigInteger', 'created_by')->nullable()->default(0)->comment('创建者用户 ID，0 表示初始化或系统任务；关联 platform_user.id；NULL 表示未设置');
            $table->addColumn('bigInteger', 'updated_by')->nullable()->default(0)->comment('最后更新者用户 ID，0 表示初始化或系统任务；关联 platform_user.id；NULL 表示未设置');
            $table->addColumn('timestamp', 'created_at')->nullable()->comment('创建时间；NULL 表示未设置；应用时区');
            $table->addColumn('timestamp', 'updated_at')->nullable()->comment('更新时间；NULL 表示未设置；应用时区');
            $table->addColumn('timestamp', 'deleted_at')->nullable()->comment('删除时间；NULL 表示未设置；应用时区');
            $table->index(['deleted_at'], 'idx_sn_b705_deleted_at');
            $table->index(['expired_at'], 'idx_sn_b705_expired_at');
            $table->index(['level'], 'idx_sn_b705_level');
            $table->index(['published_at'], 'idx_sn_b705_published_at');
            $table->index(['status'], 'idx_sn_b705_status');
            $table->comment('系统公告表');
        });

        Schema::create('platform_notice_user', static function (Blueprint $table): void {
            $table->addColumn('bigInteger', 'id', ['autoIncrement' => true, 'unsigned' => true])->comment('主键ID');
            $table->addColumn('bigInteger', 'notice_id', ['unsigned' => true])->comment('公告ID');
            $table->addColumn('bigInteger', 'user_id', ['unsigned' => true])->comment('收件用户ID');
            $table->addColumn('bigInteger', 'is_read')->nullable()->default(0)->comment('是否已读(1已读,0未读)；NULL 表示未设置');
            $table->addColumn('timestamp', 'read_at')->nullable()->comment('已读时间；NULL 表示未设置；应用时区');
            $table->addColumn('timestamp', 'archived_at')->nullable()->comment('归档时间；NULL 表示未设置；应用时区');
            $table->addColumn('timestamp', 'created_at')->nullable()->comment('创建时间；NULL 表示未设置；应用时区');
            $table->addColumn('timestamp', 'updated_at')->nullable()->comment('更新时间；NULL 表示未设置；应用时区');
            $table->unique(['notice_id', 'user_id'], 'uni_snu_6526_notice_id_6dd26c86');
            $table->index(['notice_id'], 'idx_snu_6526_notice_id');
            $table->index(['user_id', 'archived_at'], 'idx_snu_6526_user_id_349898cb');
            $table->index(['user_id', 'is_read'], 'idx_snu_6526_user_id_41d78b4a');
            $table->comment('系统公告收件人表');
        });

        Schema::create('platform_role', static function (Blueprint $table): void {
            $table->addColumn('bigInteger', 'id', ['autoIncrement' => true, 'unsigned' => true])->comment('主键ID');
            $table->addColumn('string', 'name', ['length' => 100])->nullable()->default('')->comment('角色名称；NULL 表示未设置');
            $table->addColumn('bigInteger', 'sort')->nullable()->default(0)->comment('排序权重；NULL 表示未设置');
            $table->addColumn('bigInteger', 'status')->nullable()->default(1)->comment('状态(1启用,0禁用)；NULL 表示未设置');
            $table->addColumn('string', 'remark', ['length' => 200])->nullable()->default('')->comment('备注；NULL 表示未设置');
            $table->addColumn('bigInteger', 'created_by')->nullable()->default(0)->comment('创建者用户 ID，0 表示初始化或系统任务；关联 platform_user.id；NULL 表示未设置');
            $table->addColumn('bigInteger', 'updated_by')->nullable()->default(0)->comment('最后更新者用户 ID，0 表示初始化或系统任务；关联 platform_user.id；NULL 表示未设置');
            $table->addColumn('timestamp', 'created_at')->nullable()->comment('创建时间；NULL 表示未设置；应用时区');
            $table->addColumn('timestamp', 'updated_at')->nullable()->comment('更新时间；NULL 表示未设置；应用时区');
            $table->addColumn('timestamp', 'deleted_at')->nullable()->comment('删除时间；NULL 表示未设置；应用时区');
            $table->index(['deleted_at'], 'idx_sr_4b30_deleted_at');
            $table->index(['sort'], 'idx_sr_4b30_sort');
            $table->index(['status'], 'idx_sr_4b30_status');
            $table->comment('系统角色表');
        });

        Schema::create('platform_role_node', static function (Blueprint $table): void {
            $table->addColumn('bigInteger', 'id', ['autoIncrement' => true, 'unsigned' => true])->comment('主键ID');
            $table->addColumn('bigInteger', 'role_id', ['unsigned' => true])->comment('角色ID');
            $table->addColumn('bigInteger', 'node_id', ['unsigned' => true])->comment('节点ID');
            $table->addColumn('timestamp', 'created_at')->nullable()->comment('创建时间；NULL 表示未设置；应用时区');
            $table->addColumn('timestamp', 'updated_at')->nullable()->comment('更新时间；NULL 表示未设置；应用时区');
            $table->unique(['role_id', 'node_id'], 'uni_srn_8af5_role_id_9ac4d8e7');
            $table->index(['node_id'], 'idx_srn_8af5_node_id');
            $table->index(['role_id'], 'idx_srn_8af5_role_id');
            $table->comment('角色与权限节点关联表');
        });

        Schema::create('platform_scheduled_task', static function (Blueprint $table): void {
            $table->text('execution_identity')->nullable()->comment('执行者身份快照，含用户模型、用户及客户 ID、会话指纹和代登录链；NULL 时禁止执行，不保存凭据');
            $table->addColumn('bigInteger', 'id', ['autoIncrement' => true, 'unsigned' => true])->comment('主键ID');
            $table->addColumn('string', 'identity_type', ['length' => 16])->comment('归属身份域，platform 平台、system 业务、anonymous 未认证事件');
            $table->addColumn('bigInteger', 'tenant_id')->default(0)->comment('客户 ID；identity_type=platform/anonymous 时为 0，system 时必须为正数');
            $table->addColumn('string', 'owner_plugin', ['length' => 60])->nullable()->default('platform')->comment('归属插件；NULL 表示未设置');
            $table->addColumn('string', 'owner_type', ['length' => 60])->nullable()->default('platform')->comment('归属类型；NULL 表示未设置');
            $table->addColumn('bigInteger', 'owner_id')->nullable()->default(0)->comment('归属资源ID；NULL 表示未设置');
            $table->addColumn('string', 'owner_name', ['length' => 120])->nullable()->default('系统任务')->comment('归属资源名称；NULL 表示未设置');
            $table->addColumn('string', 'code', ['length' => 120])->nullable()->default('')->comment('任务编码；NULL 表示未设置');
            $table->addColumn('string', 'name', ['length' => 120])->nullable()->default('')->comment('任务名称；NULL 表示未设置');
            $table->addColumn('string', 'group_name', ['length' => 60])->nullable()->default('platform')->comment('任务分组；NULL 表示未设置');
            $table->addColumn('string', 'schedule_type', ['length' => 40])->nullable()->default('daily')->comment('周期类型；NULL 表示未设置');
            $table->addColumn('text', 'schedule_config')->nullable()->comment('周期配置JSON；NULL 表示未设置');
            $table->addColumn('text', 'params')->nullable()->comment('执行参数JSON；NULL 表示未设置');
            $table->addColumn('bigInteger', 'timeout')->nullable()->default(3600)->comment('超时时间秒；NULL 表示未设置');
            $table->addColumn('timestamp', 'next_run_at')->nullable()->comment('下次执行时间；NULL 表示未设置；应用时区');
            $table->addColumn('timestamp', 'last_run_at')->nullable()->comment('最后执行时间；NULL 表示未设置；应用时区');
            $table->addColumn('string', 'last_status', ['length' => 30])->nullable()->default('pending')->comment('最后执行状态；NULL 表示未设置');
            $table->addColumn('string', 'last_message', ['length' => 2000])->nullable()->default('')->comment('最后执行消息；NULL 表示未设置');
            $table->addColumn('bigInteger', 'running')->nullable()->default(0)->comment('是否执行中；NULL 表示未设置');
            $table->addColumn('timestamp', 'locked_until')->nullable()->comment('锁过期时间；NULL 表示未设置；应用时区');
            $table->addColumn('string', 'lock_token', ['length' => 64])->nullable()->default('')->comment('执行锁令牌；NULL 表示未设置');
            $table->addColumn('bigInteger', 'status')->nullable()->default(1)->comment('状态(1启用,0禁用)；NULL 表示未设置');
            $table->addColumn('string', 'remark', ['length' => 1000])->nullable()->default('')->comment('备注；NULL 表示未设置');
            $table->addColumn('bigInteger', 'created_by')->nullable()->default(0)->comment('创建者用户 ID，0 表示初始化或系统任务；身份域见 identity_type；NULL 表示未设置');
            $table->addColumn('bigInteger', 'updated_by')->nullable()->default(0)->comment('最后更新者用户 ID，0 表示初始化或系统任务；身份域见 identity_type；NULL 表示未设置');
            $table->addColumn('timestamp', 'created_at')->nullable()->comment('创建时间；NULL 表示未设置；应用时区');
            $table->addColumn('timestamp', 'updated_at')->nullable()->comment('更新时间；NULL 表示未设置；应用时区');
            $table->addColumn('timestamp', 'deleted_at')->nullable()->comment('删除时间；NULL 表示未设置；应用时区');
            $table->unique(['identity_type', 'tenant_id', 'owner_plugin', 'owner_type', 'owner_id', 'code'], 'uni_sched_task_owner_code');
            $table->index(['identity_type', 'tenant_id', 'status', 'next_run_at'], 'idx_sched_task_due');
            $table->index(['identity_type', 'owner_plugin', 'owner_type', 'owner_id'], 'idx_sched_task_owner');
            $table->index(['identity_type', 'running', 'locked_until'], 'idx_sched_task_lock');
            $table->index(['identity_type', 'lock_token'], 'idx_sched_task_lock_token');
            $table->index(['identity_type', 'deleted_at'], 'idx_sched_task_deleted');
            $table->comment('系统定时任务表');
        });

        Schema::create('platform_scheduled_task_log', static function (Blueprint $table): void {
            $table->unsignedBigInteger('user_id')->default(0)->comment('执行用户 ID，身份域见 identity_type；0 表示无效身份');
            $table->unsignedBigInteger('platform_user_id')->default(0)->comment('实际代登录平台操作者 ID；0 表示普通执行');
            $table->unsignedBigInteger('handoff_id')->default(0)->comment('代登录会话 ID；0 表示普通执行');
            $table->addColumn('bigInteger', 'id', ['autoIncrement' => true, 'unsigned' => true])->comment('主键ID');
            $table->addColumn('string', 'identity_type', ['length' => 16])->comment('归属身份域，platform 平台、system 业务、anonymous 未认证事件');
            $table->addColumn('bigInteger', 'tenant_id')->default(0)->comment('客户 ID；identity_type=platform/anonymous 时为 0，system 时必须为正数');
            $table->addColumn('bigInteger', 'task_id')->nullable()->default(0)->comment('任务ID；NULL 表示未设置');
            $table->addColumn('string', 'owner_plugin', ['length' => 60])->nullable()->default('platform')->comment('归属插件；NULL 表示未设置');
            $table->addColumn('string', 'owner_type', ['length' => 60])->nullable()->default('platform')->comment('归属类型；NULL 表示未设置');
            $table->addColumn('bigInteger', 'owner_id')->nullable()->default(0)->comment('归属资源ID；NULL 表示未设置');
            $table->addColumn('string', 'owner_name', ['length' => 120])->nullable()->default('系统任务')->comment('归属资源名称；NULL 表示未设置');
            $table->addColumn('string', 'task_code', ['length' => 120])->nullable()->default('')->comment('任务编码；NULL 表示未设置');
            $table->addColumn('string', 'task_name', ['length' => 120])->nullable()->default('')->comment('任务名称；NULL 表示未设置');
            $table->addColumn('string', 'trigger_type', ['length' => 30])->nullable()->default('auto')->comment('触发方式；NULL 表示未设置');
            $table->addColumn('string', 'status', ['length' => 30])->nullable()->default('running')->comment('状态；NULL 表示未设置');
            $table->addColumn('string', 'message', ['length' => 2000])->nullable()->default('')->comment('结果消息；NULL 表示未设置');
            $table->addColumn('text', 'result')->nullable()->comment('结果摘要JSON；NULL 表示未设置');
            $table->addColumn('timestamp', 'started_at')->nullable()->comment('开始时间；NULL 表示未设置；应用时区');
            $table->addColumn('timestamp', 'finished_at')->nullable()->comment('结束时间；NULL 表示未设置；应用时区');
            $table->addColumn('bigInteger', 'duration_ms')->nullable()->default(0)->comment('耗时毫秒；NULL 表示未设置');
            $table->addColumn('timestamp', 'created_at')->nullable()->comment('创建时间；NULL 表示未设置；应用时区');
            $table->addColumn('timestamp', 'updated_at')->nullable()->comment('更新时间；NULL 表示未设置；应用时区');
            $table->index(['identity_type', 'tenant_id', 'task_id', 'started_at'], 'idx_sched_log_task_started');
            $table->index(['identity_type', 'owner_plugin', 'owner_type', 'owner_id', 'started_at'], 'idx_sched_log_owner_started');
            $table->index(['identity_type', 'task_code', 'status'], 'idx_sched_log_code_status');
            $table->index(['identity_type', 'trigger_type', 'started_at'], 'idx_sched_log_trigger_started');
            $table->comment('系统定时任务执行日志表');
        });

        Schema::create('platform_tenant', static function (Blueprint $table): void {
            $table->addColumn('bigInteger', 'id', ['autoIncrement' => true, 'unsigned' => true])->comment('主键ID');
            $table->addColumn('string', 'code', ['length' => 50])->nullable()->default('')->comment('租户编码；NULL 表示未设置');
            $table->addColumn('string', 'name', ['length' => 100])->nullable()->default('')->comment('租户名称；NULL 表示未设置');
            $table->addColumn('string', 'contact_name', ['length' => 50])->nullable()->default('')->comment('联系人姓名；NULL 表示未设置');
            $table->addColumn('string', 'contact_phone', ['length' => 30])->nullable()->default('')->comment('联系电话；NULL 表示未设置');
            $table->addColumn('string', 'contact_email', ['length' => 100])->nullable()->default('')->comment('联系邮箱；NULL 表示未设置');
            $table->addColumn('string', 'package_code', ['length' => 50])->nullable()->default('basic')->comment('套餐编码；NULL 表示未设置');
            $table->addColumn('dateTime', 'expired_at')->nullable()->comment('到期时间；NULL 表示未设置；应用时区');
            $table->addColumn('bigInteger', 'status')->nullable()->default(1)->comment('状态(1启用,0禁用)；NULL 表示未设置');
            $table->addColumn('string', 'remark', ['length' => 255])->nullable()->default('')->comment('备注；NULL 表示未设置');
            $table->addColumn('bigInteger', 'created_by')->nullable()->default(0)->comment('创建者用户 ID，0 表示初始化或系统任务；关联 platform_user.id；NULL 表示未设置');
            $table->addColumn('bigInteger', 'updated_by')->nullable()->default(0)->comment('最后更新者用户 ID，0 表示初始化或系统任务；关联 platform_user.id；NULL 表示未设置');
            $table->addColumn('dateTime', 'deleted_at')->nullable()->comment('删除时间；NULL 表示未设置；应用时区');
            $table->addColumn('dateTime', 'created_at')->nullable()->comment('创建时间；NULL 表示未设置；应用时区');
            $table->addColumn('dateTime', 'updated_at')->nullable()->comment('更新时间；NULL 表示未设置；应用时区');
            $table->unique(['code'], 'uni_st_80ca_code');
            $table->index(['deleted_at'], 'idx_st_80ca_deleted_at');
            $table->index(['expired_at'], 'idx_st_80ca_expired_at');
            $table->index(['status'], 'idx_st_80ca_status');
            $table->comment('租户管理表');
        });

        Schema::create('platform_tenant_domain', static function (Blueprint $table): void {
            $table->addColumn('bigInteger', 'id', ['autoIncrement' => true, 'unsigned' => true])->comment('主键ID');
            $table->addColumn('bigInteger', 'tenant_id')->comment('所属业务客户 ID，关联 platform_tenant.id，必须为正数');
            $table->addColumn('string', 'domain', ['length' => 255])->comment('标准化域名(不含协议和端口)');
            $table->addColumn('string', 'type', ['length' => 20])->default('custom')->comment('域名类型(custom自定义,subdomain子域名)');
            $table->addColumn('bigInteger', 'primary_domain')->default(0)->comment('是否主入口域名(1是,0否)');
            $table->addColumn('bigInteger', 'status')->default(1)->comment('状态(1启用,0禁用)');
            $table->addColumn('string', 'remark', ['length' => 255])->nullable()->default('')->comment('备注；NULL 表示未设置');
            $table->addColumn('bigInteger', 'created_by')->default(0)->comment('创建者用户 ID，0 表示初始化或系统任务；关联 platform_user.id');
            $table->addColumn('bigInteger', 'updated_by')->default(0)->comment('最后更新者用户 ID，0 表示初始化或系统任务；关联 platform_user.id');
            $table->addColumn('timestamp', 'created_at')->nullable()->comment('创建时间；NULL 表示未设置；应用时区');
            $table->addColumn('timestamp', 'updated_at')->nullable()->comment('更新时间；NULL 表示未设置；应用时区');
            $table->addColumn('timestamp', 'deleted_at')->nullable()->comment('软删除时间；NULL 表示未设置；应用时区');
            $table->unique(['domain'], 'uni_platform_tenant_domain');
            $table->index(['tenant_id', 'status'], 'idx_platform_tenant_domain_tenant');
            $table->comment('客户业务入口域名表');
        });

        Schema::create('platform_tenant_impersonation', static function (Blueprint $table): void {
            $table->addColumn('bigInteger', 'id', ['autoIncrement' => true, 'unsigned' => true])->comment('主键ID');
            $table->addColumn('bigInteger', 'tenant_id')->comment('所属业务客户 ID，关联 platform_tenant.id，必须为正数');
            $table->addColumn('bigInteger', 'target_user_id')->comment('被代登录的业务用户ID，关联system_user.id');
            $table->addColumn('bigInteger', 'platform_user_id')->comment('发起代登录的平台用户ID，关联platform_user.id');
            $table->addColumn('string', 'token_hash', ['length' => 64])->comment('一次性交接凭据SHA-256摘要，不保存原始凭据');
            $table->addColumn('timestamp', 'expires_at')->comment('交接凭据失效时间，签发后默认60秒；应用时区');
            $table->addColumn('timestamp', 'used_at')->nullable()->comment('交接凭据消费时间，非空后不可重放；NULL 表示未设置；应用时区');
            $table->addColumn('timestamp', 'created_at')->nullable()->comment('创建时间；NULL 表示未设置；应用时区');
            $table->addColumn('timestamp', 'updated_at')->nullable()->comment('更新时间；NULL 表示未设置；应用时区');
            $table->addColumn('timestamp', 'deleted_at')->nullable()->comment('软删除时间；NULL 表示未设置；应用时区');
            $table->addColumn('timestamp', 'session_expires_at')->nullable()->comment('代登录会话截止时间，NULL 表示尚未消费；应用时区');
            $table->addColumn('timestamp', 'revoked_at')->nullable()->comment('主动撤销时间，NULL 表示未撤销；应用时区');
            $table->addColumn('string', 'platform_fingerprint', ['length' => 64])->comment('平台操作者会话指纹 SHA-256，改密后失效');
            $table->unique(['token_hash'], 'uni_platform_tenant_impersonation_token');
            $table->index(['tenant_id', 'target_user_id', 'expires_at'], 'idx_platform_tenant_impersonation_target');
            $table->index(['platform_user_id', 'created_at'], 'idx_platform_tenant_impersonation_operator');
            $table->comment('平台代登录一次性交接凭据表');
        });

        Schema::create('platform_business_menu', static function (Blueprint $table): void {
            $table->unsignedBigInteger('id')->primary()->comment('公共业务菜单单例 ID，固定为 1');
            $table->unsignedBigInteger('version')->default(0)->comment('公共菜单版本，任一内容变更递增');
            $table->longText('payload')->comment('完整公共菜单树 JSON，页面引用注册表稳定 ID');
            $table->longText('seeded_ids')->comment('已初始化的清单 ID 数组，防止同步恢复人工删除条目');
            $table->unsignedBigInteger('updated_by')->default(0)->comment('最后更新的平台用户 ID，0 表示初始化');
            $table->timestamp('created_at')->nullable()->comment('创建时间，应用时区；NULL 表示尚未记录');
            $table->timestamp('updated_at')->nullable()->comment('更新时间，应用时区；NULL 表示尚未记录');
            $table->comment('平台公共业务菜单基线');
        });

        Schema::create('platform_tenant_menu_profile', static function (Blueprint $table): void {
            $table->addColumn('bigInteger', 'tenant_id')->comment('所属业务客户 ID，关联 platform_tenant.id，必须为正数');
            $table->addColumn('string', 'mode', ['length' => 20])->default('public')->comment('菜单模式(public公共,custom自定义)');
            $table->addColumn('bigInteger', 'has_custom')->default(0)->comment('是否存在自定义菜单副本(1是,0否)');
            $table->addColumn('bigInteger', 'public_version')->default(1)->comment('公共菜单版本');
            $table->addColumn('bigInteger', 'custom_version')->default(0)->comment('自定义菜单版本');
            $table->addColumn('text', 'custom_payload')->nullable()->comment('自定义菜单副本(JSON数组)；NULL 表示未设置');
            $table->addColumn('bigInteger', 'updated_by')->default(0)->comment('最后更新者用户 ID，0 表示初始化或系统任务；关联 platform_user.id');
            $table->addColumn('timestamp', 'created_at')->nullable()->comment('创建时间；NULL 表示未设置；应用时区');
            $table->addColumn('timestamp', 'updated_at')->nullable()->comment('更新时间；NULL 表示未设置；应用时区');
            $table->unique(['tenant_id'], 'uni_platform_tenant_menu_profile');
            $table->comment('客户业务菜单模式与自定义副本表');
        });

        Schema::create('platform_tenant_ui_config', static function (Blueprint $table): void {
            $table->addColumn('bigInteger', 'tenant_id')->comment('所属业务客户 ID，关联 platform_tenant.id，必须为正数');
            $table->addColumn('string', 'app_name', ['length' => 80])->nullable()->default('')->comment('业务端应用名称，空值沿用客户名称；NULL 表示未设置');
            $table->addColumn('string', 'app_description', ['length' => 255])->nullable()->default('')->comment('业务端应用描述；NULL 表示未设置');
            $table->addColumn('string', 'login_title', ['length' => 120])->nullable()->default('')->comment('业务登录页标题，空值沿用客户名称；NULL 表示未设置');
            $table->addColumn('string', 'login_description', ['length' => 255])->nullable()->default('')->comment('业务登录页说明；NULL 表示未设置');
            $table->addColumn('string', 'logo_url', ['length' => 500])->nullable()->default('')->comment('业务端 Logo 地址；NULL 表示未设置');
            $table->addColumn('bigInteger', 'logo_file_id')->default(0)->comment('业务端 Logo 文件ID，0表示未关联文件');
            $table->addColumn('bigInteger', 'copyright_enable')->default(1)->comment('业务端是否显示版权(1显示,0隐藏)');
            $table->addColumn('string', 'company_name', ['length' => 120])->nullable()->default('')->comment('业务端版权公司名称；NULL 表示未设置');
            $table->addColumn('string', 'company_site_link', ['length' => 500])->nullable()->default('')->comment('业务端版权公司网址；NULL 表示未设置');
            $table->addColumn('string', 'copyright_date', ['length' => 20])->nullable()->default('')->comment('业务端版权年份或日期；NULL 表示未设置');
            $table->addColumn('string', 'icp', ['length' => 120])->nullable()->default('')->comment('业务端备案号；NULL 表示未设置');
            $table->addColumn('string', 'icp_link', ['length' => 500])->nullable()->default('')->comment('业务端备案链接；NULL 表示未设置');
            $table->addColumn('text', 'ui_preferences')->nullable()->comment('业务端默认布局主题配置(JSON)，不包含权限和路由；NULL 表示未设置');
            $table->addColumn('bigInteger', 'updated_by')->default(0)->comment('最后更新者用户 ID，0 表示初始化或系统任务；关联 platform_user.id');
            $table->addColumn('timestamp', 'created_at')->nullable()->comment('创建时间；NULL 表示未设置；应用时区');
            $table->addColumn('timestamp', 'updated_at')->nullable()->comment('更新时间；NULL 表示未设置；应用时区');
            $table->unique(['tenant_id'], 'uni_platform_tenant_ui_config');
            $table->comment('客户业务端品牌和默认界面样式配置表');
        });

        Schema::create('platform_upload_config', static function (Blueprint $table): void {
            $table->addColumn('bigInteger', 'id', ['autoIncrement' => true, 'unsigned' => true])->comment('主键ID');
            $table->addColumn('text', 'value')->nullable()->comment('上传通道配置；NULL 表示未设置');
            $table->addColumn('string', 'remark', ['length' => 255])->nullable()->default('')->comment('备注；NULL 表示未设置');
            $table->addColumn('bigInteger', 'created_by')->nullable()->default(0)->comment('创建者用户 ID，0 表示初始化或系统任务；关联 platform_user.id；NULL 表示未设置');
            $table->addColumn('bigInteger', 'updated_by')->nullable()->default(0)->comment('最后更新者用户 ID，0 表示初始化或系统任务；关联 platform_user.id；NULL 表示未设置');
            $table->addColumn('timestamp', 'created_at')->nullable()->comment('创建时间；NULL 表示未设置；应用时区');
            $table->addColumn('timestamp', 'updated_at')->nullable()->comment('更新时间；NULL 表示未设置；应用时区');
            $table->addColumn('timestamp', 'deleted_at')->nullable()->comment('删除时间；NULL 表示未设置；应用时区');
            $table->index(['deleted_at'], 'idx_suc_deleted_at');
            $table->comment('租户上传通道配置表');
        });

        Schema::create('platform_user', static function (Blueprint $table): void {
            $table->addColumn('bigInteger', 'id', ['autoIncrement' => true, 'unsigned' => true])->comment('主键ID');
            $table->addColumn('string', 'username', ['length' => 20])->nullable()->default('')->comment('用户名；NULL 表示未设置');
            $table->addColumn('string', 'nickname', ['length' => 30])->nullable()->default('')->comment('用户昵称；NULL 表示未设置');
            $table->addColumn('string', 'phone', ['length' => 11])->nullable()->default('')->comment('手机号码；NULL 表示未设置');
            $table->addColumn('string', 'email', ['length' => 50])->nullable()->default('')->comment('邮箱地址；NULL 表示未设置');
            $table->addColumn('string', 'password', ['length' => 100])->nullable()->default('')->comment('密码哈希；NULL 表示未设置');
            $table->addColumn('string', 'avatar', ['length' => 255])->nullable()->default('')->comment('用户头像；NULL 表示未设置');
            $table->addColumn('string', 'signed', ['length' => 255])->nullable()->default('')->comment('个性签名；NULL 表示未设置');
            $table->addColumn('bigInteger', 'status')->nullable()->default(1)->comment('状态(1启用,0禁用)；NULL 表示未设置');
            $table->addColumn('string', 'remark', ['length' => 255])->nullable()->default('')->comment('备注；NULL 表示未设置');
            $table->addColumn('string', 'login_ip', ['length' => 45])->nullable()->default('')->comment('最后登录IP；NULL 表示未设置');
            $table->addColumn('timestamp', 'login_time')->nullable()->comment('最后登录时间；NULL 表示未设置；应用时区');
            $table->addColumn('text', 'extra')->nullable()->comment('扩展数据(JSON)；NULL 表示未设置');
            $table->addColumn('bigInteger', 'created_by')->nullable()->default(0)->comment('创建者用户 ID，0 表示初始化或系统任务；关联 platform_user.id；NULL 表示未设置');
            $table->addColumn('bigInteger', 'updated_by')->nullable()->default(0)->comment('最后更新者用户 ID，0 表示初始化或系统任务；关联 platform_user.id；NULL 表示未设置');
            $table->addColumn('timestamp', 'created_at')->nullable()->comment('创建时间；NULL 表示未设置；应用时区');
            $table->addColumn('timestamp', 'updated_at')->nullable()->comment('更新时间；NULL 表示未设置；应用时区');
            $table->addColumn('timestamp', 'deleted_at')->nullable()->comment('删除时间；NULL 表示未设置；应用时区');
            $table->unique(['username'], 'uni_su_ddf2_username');
            $table->index(['deleted_at'], 'idx_su_ddf2_deleted_at');
            $table->index(['status'], 'idx_su_ddf2_status');
            $table->comment('系统用户表');
        });

        Schema::create('platform_user_role', static function (Blueprint $table): void {
            $table->addColumn('bigInteger', 'user_id', ['unsigned' => true])->comment('用户ID');
            $table->addColumn('bigInteger', 'role_id', ['unsigned' => true])->comment('角色ID');
            $table->primary(['user_id', 'role_id']);
            $table->comment('用户与角色关联表');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_user_role');
        Schema::dropIfExists('platform_user');
        Schema::dropIfExists('platform_upload_config');
        Schema::dropIfExists('platform_tenant_ui_config');
        Schema::dropIfExists('platform_tenant_menu_profile');
        Schema::dropIfExists('platform_business_menu');
        Schema::dropIfExists('platform_tenant_impersonation');
        Schema::dropIfExists('platform_tenant_domain');
        Schema::dropIfExists('platform_tenant');
        Schema::dropIfExists('platform_scheduled_task_log');
        Schema::dropIfExists('platform_scheduled_task');
        Schema::dropIfExists('platform_role_node');
        Schema::dropIfExists('platform_role');
        Schema::dropIfExists('platform_notice_user');
        Schema::dropIfExists('platform_notice');
        Schema::dropIfExists('platform_node');
        Schema::dropIfExists('platform_menu');
        Schema::dropIfExists('platform_logs_change');
        Schema::dropIfExists('platform_logs_action');
        Schema::dropIfExists('platform_file_upload');
        Schema::dropIfExists('platform_file');
        Schema::dropIfExists('platform_dict');
        Schema::dropIfExists('platform_data');
    }
};
