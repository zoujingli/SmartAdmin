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
use Platform\Service\WorkspaceService;

/**
 * 客户独立库维护的关键并发与调度约束。
 * @internal
 */
#[CoversNothing]
final class WorkspaceMaintenanceContractTest extends TestCase
{
    public function testWorkerReloadsTheRequestedTaskAfterAcquiringTheLock(): void
    {
        $root = dirname(__DIR__, 4);
        $source = (string)file_get_contents($root . '/plugin/Platform/src/Service/WorkspaceTaskService.php');

        self::assertStringContainsString("\$job = \$this->workspaces->tasks()->where('id', \$id)->first();", $source);
        self::assertStringNotContainsString('$job = $jobs->first();', $source);
    }

    public function testWorkspaceQueueSkipsUnavailableTenantsAndBacksOffFailedConnections(): void
    {
        $root = dirname(__DIR__, 4);
        $source = (string)file_get_contents($root . '/plugin/Platform/src/Service/WorkspaceService.php');

        self::assertStringContainsString('Status::isEnabled((int)$tenant->status)', $source);
        self::assertStringContainsString("['offline', 'invalid']", $source);
        self::assertStringContainsString('CONNECTION_BACKOFF_SECONDS = 10', $source);
        self::assertStringContainsString("'connection_state' => \$state", $source);
    }

    public function testPlatformQueueUsesTheSharedTenantScopeEntry(): void
    {
        $root = dirname(__DIR__, 4);
        $source = (string)file_get_contents($root . '/plugin/Platform/src/Service/WorkspaceService.php');
        $start = strpos($source, 'public function inQueue(');
        self::assertNotFalse($start);
        $inQueue = substr($source, $start, strpos($source, 'public function visibleSource(', $start) - $start);

        self::assertStringContainsString('TenantContext::withTenant(0, $callback, allowPlatform: true)', $inQueue);
        self::assertStringNotContainsString("Route::run(0, 'default', '', \$callback)", $inQueue);
    }

    public function testMaintenanceDrainsActiveWorkspaceBeforeWriting(): void
    {
        $root = dirname(__DIR__, 4);
        $workspace = (string)file_get_contents($root . '/plugin/Platform/src/Service/WorkspaceService.php');
        $task = (string)file_get_contents($root . '/plugin/Platform/src/Service/WorkspaceTaskService.php');

        self::assertStringContainsString('beginMaintenance(', $task);
        self::assertStringContainsString('endMaintenance(', $task);
        self::assertStringContainsString("'draining' => 1", $workspace);
        self::assertStringContainsString('waitForRequestsToDrain', $workspace);
        self::assertStringContainsString("'active_requests' => max(0", $workspace);
    }

    public function testPlatformAuditModelsAlwaysUseTheControlConnection(): void
    {
        $root = dirname(__DIR__, 4);
        foreach (['PlatformLogsAction.php', 'PlatformLogsChange.php'] as $file) {
            $source = (string)file_get_contents($root . '/plugin/Platform/src/Model/' . $file);
            self::assertStringContainsString("protected ?string \$connection = 'platform_control';", $source);
        }
    }

    public function testConnectionBackoffExpiresAfterTenSeconds(): void
    {
        $service = (new \ReflectionClass(WorkspaceService::class))->newInstanceWithoutConstructor();
        $method = (new \ReflectionClass(WorkspaceService::class))->getMethod('connectionBackoff');
        $source = (object)['connection_state' => 'offline', 'checked_at' => date('Y-m-d H:i:s', 100)];

        self::assertTrue($method->invoke($service, $source, 109));
        self::assertFalse($method->invoke($service, $source, 110));
        self::assertTrue($method->invoke($service, (object)['connection_state' => 'invalid', 'checked_at' => date('Y-m-d H:i:s', 100)], 109));
    }

    public function testWorkspaceSwitchUsesShortRequestDrainTransactions(): void
    {
        $root = dirname(__DIR__, 4);
        $service = (string)file_get_contents($root . '/plugin/Platform/src/Service/WorkspaceService.php');
        $migration = (string)file_get_contents($root . '/plugin/Platform/stc/migrations/2026_11_23_000005_workspace_route_drain.php');

        self::assertStringContainsString("'active_requests' => max(0, (int)\$route->active_requests) + 1", $service);
        self::assertStringContainsString("'active_requests' => max(0, (int)\$route->active_requests - 1", $service);
        self::assertStringContainsString("'draining' => 1", $service);
        self::assertStringContainsString('waitForRequestsToDrain', $service);
        self::assertStringContainsString("'active_requests'", $migration);
        self::assertStringContainsString("'draining'", $migration);
    }

    public function testPublicWorkspaceRequestsAreAlsoCountedDuringTenantDeletion(): void
    {
        $root = dirname(__DIR__, 4);
        $workspace = (string)file_get_contents($root . '/plugin/Platform/src/Service/WorkspaceService.php');
        $tenant = (string)file_get_contents($root . '/plugin/Platform/src/Service/TenantService.php');

        self::assertStringNotContainsString('if (!(bool)$tenant->workspace_bound)', $workspace);
        self::assertStringContainsString("whereIn('id', \$tenantIds)->pluck('id')", $tenant);
    }
}
