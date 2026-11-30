<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace Tests\Unit\Platform\Controller;

use Hyperf\HttpServer\Annotation\Controller;
use Library\Events\Annotation\Auth;
use Library\Support\PluginManifestRegistry;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Platform\Controller\OverviewController;

/**
 * 页面、权限与真实视图须同时可被现有插件注册表消费，防止改名后菜单存在但页面打不开。
 * @internal
 */
#[CoversNothing]
final class OverviewControllerTest extends TestCase
{
    public function testPlatformOverviewKeepsMenuIdsAndUsesRegisteredView(): void
    {
        $rows = array_column(PluginManifestRegistry::menuRows(0), null, 'id');
        self::assertSame('/platform/setting', $rows[600]['redirect']);
        self::assertSame('平台概览', $rows[180]['name']);
        self::assertSame('/platform/overview', $rows[180]['route']);
        self::assertSame('@plugin/Platform/views/overview/index.vue', $rows[180]['component']);
        self::assertSame('platform.overview.index', $rows[180]['code']);
        self::assertSame('platform.overview.save', $rows[1801]['code']);
        self::assertSame('platform.overview.clear-cache', $rows[1802]['code']);
    }

    public function testControllerUsesNewPrefixAndPreservesAuthRequirements(): void
    {
        $controller = new \ReflectionClass(OverviewController::class);
        self::assertSame('platform/overview', $controller->getAttributes(Controller::class)[0]->newInstance()->prefix);
        foreach (['index', 'info', 'config', 'capabilities', 'todos'] as $method) {
            $auth = $controller->getMethod($method)->getAttributes(Auth::class)[0]->newInstance();
            self::assertSame(Auth::CHECK, $auth->type);
            self::assertSame('platform.overview.index', $auth->code);
        }
        foreach (['clearCache', 'uiMeta'] as $method) {
            self::assertSame(Auth::LOGIN, $controller->getMethod($method)->getAttributes(Auth::class)[0]->newInstance()->type);
        }
        self::assertSame('platform.overview.save', $controller->getMethod('updateConfig')->getAttributes(Auth::class)[0]->newInstance()->code);
    }
}
