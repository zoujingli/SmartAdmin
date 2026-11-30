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
use Platform\Service\PlatformBootstrapService;

use function Hyperf\Support\make;

/** 平台必要初始化；重复执行仅补齐缺失基线。 */
final class PlatformBootstrap extends Seeder
{
    public function run(): void
    {
        make(PlatformBootstrapService::class)->syncWithReport(false);
    }
}
