<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */
use Hyperf\Database\Seeders\Seeder;
use Platform\Model\PlatformTenant;
use Platform\Service\TenantService;

use function Hyperf\Support\env;

/** 演示数据只在本地开发或测试显式启用，复用正式客户开通入口。 */
final class DevelopmentDemo extends Seeder
{
    public function run(): void
    {
        if (!in_array(strtolower((string)env('APP_ENV', '')), ['dev', 'test'], true) || (string)env('DEMO_SEED_ENABLED', '0') !== '1') {
            return;
        }
        $password = (string)env('DEMO_ADMIN_PASSWORD', '');
        if (mb_strlen($password) < 6) {
            throw new RuntimeException('DEMO_ADMIN_PASSWORD 至少 6 位');
        }
        foreach ([
            [(string)env('DEMO_TENANT_CODE', 'demo'), (string)env('DEMO_TENANT_NAME', '演示客户')],
            [(string)env('DEMO_SECOND_TENANT_CODE', 'demo2'), (string)env('DEMO_SECOND_TENANT_NAME', '第二演示客户')],
        ] as [$code, $name]) {
            if (PlatformTenant::query()->withTrashed()->where('code', $code)->exists()) {
                continue;
            }
            make(TenantService::class)->create([
                'code' => $code, 'name' => $name, 'system_username' => (string)env('DEMO_ADMIN_USERNAME', 'system'),
                'system_password' => $password, 'system_nickname' => '系统管理员', 'remark' => '本地演示客户',
            ]);
        }
    }
}
