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

/* 平台控制端只保留 RBAC；历史库中的平台部门、岗位及关联表不再属于当前标准。 */
return new class extends Migration {
    public function up(): void
    {
        foreach ([
            'platform_user_post',
            'platform_user_dept',
            'platform_post',
            'platform_dept',
        ] as $table) {
            Schema::dropIfExists($table);
        }
    }

    public function down(): void
    {
        // 当前标准不再创建已移除的平台组织表，回滚只回退迁移记录。
    }
};
