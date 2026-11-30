<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace Tests\Unit\Platform\Service;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/** @internal */
#[CoversNothing]
final class TenantOptionsContractTest extends TestCase
{
    public function testPublicTenantOptionsExposeIdAndSupportTargetedLookup(): void
    {
        $root = dirname(__DIR__, 4);
        $mapper = (string)file_get_contents($root . '/plugin/Platform/src/Mapper/TenantMapper.php');
        $document = (string)file_get_contents($root . '/docs/接口参考/业务端接口.md');

        self::assertStringContainsString("\$params['id']", $mapper);
        self::assertStringContainsString("->get(['id', 'code', 'name'])", $mapper);
        self::assertStringContainsString("'id' => (int)\$tenant->id", $mapper);
        self::assertStringContainsString('客户主体 ID', $document);
        self::assertStringContainsString('"id": 1', $document);
    }

    public function testWorkspaceTenantOptionsUseMaintenancePermissionAndCustomerScope(): void
    {
        $root = dirname(__DIR__, 4);
        $controller = (string)file_get_contents($root . '/plugin/Platform/src/Controller/WorkspaceController.php');
        $mapper = (string)file_get_contents($root . '/plugin/Platform/src/Mapper/TenantMapper.php');
        $service = (string)file_get_contents($root . '/plugin/Platform/src/Service/WorkspaceService.php');
        $frontend = (string)file_get_contents($root . '/plugin/Platform/stc/view/api/tenant.ts');

        self::assertStringContainsString("path: 'tenant-options'", $controller);
        self::assertStringContainsString("code: 'platform.workspace.bind'", $controller);
        self::assertStringContainsString('public function getWorkspaceOptions(array $params = []): array', $mapper);
        self::assertStringContainsString('return $this->getTenantOptions($params, true);', $mapper);
        self::assertStringContainsString('return $this->tenants->getWorkspaceOptions($params);', $service);
        self::assertStringContainsString("'platform/workspace/tenant-options'", $frontend);
    }
}
