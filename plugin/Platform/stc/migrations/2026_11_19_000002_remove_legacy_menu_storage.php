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
use Hyperf\Database\Schema\Schema;

/*
 * plugin.json 接管菜单和权限清单后，删除历史运行期菜单副本表。
 *
 * 该迁移只删除不再有业务读写入口的旧表。执行前应通过
 * smart:menu:clean-legacy-storage --json 完成 dry-run 核对。
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::dropIfExists('platform_tenant_menu_profile');
        Schema::dropIfExists('platform_business_menu');
        Schema::dropIfExists('platform_menu');
    }

    public function down(): void
    {
        // 旧表数据结构和历史数据无法从 plugin.json 还原，回滚时保留空表恢复由后续版本处理。
    }
};
