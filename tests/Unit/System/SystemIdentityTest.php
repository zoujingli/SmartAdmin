<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace Tests\Unit\System;

use Hyperf\Context\Context;
use Library\Support\WorkspaceConnectionResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Platform\Model\PlatformUser;
use System\Model\SystemUser;

/**
 * @internal
 */
#[CoversClass(SystemUser::class)]
#[CoversClass(PlatformUser::class)]
final class SystemIdentityTest extends TestCase
{
    public function testSuperSystemistratorsCannotCrossIdentityDomains(): void
    {
        $platform = new PlatformUser(['id' => 1, 'status' => 1]);
        $business = new SystemUser(['id' => 1, 'tenant_id' => 7, 'status' => 1, 'super' => 1]);
        self::assertTrue($platform->hasPermission('platform.user.list'));
        self::assertFalse($platform->hasPermission('system.user.list'));
        self::assertFalse($business->hasPermission('platform.user.list'));
        self::assertFalse($business->hasPermission('*'));
        Context::set('system_user_permissions_7_1', ['system.user.index']);
        self::assertTrue($business->hasPermission('system.user.index'));
        Context::destroy('system_user_permissions_7_1');
    }

    public function testPublicTaskIdentityKeepsItsOriginalClaimsAndWorkspaceIdentityIncludesGeneration(): void
    {
        $user = new SystemUser(['tenant_id' => 7, 'extra' => ['session_version' => 'existing']]);
        $claims = [SystemUser::SESSION_VERSION_CLAIM => 'existing'];
        self::assertSame($claims, $user->loginClaims());
        WorkspaceConnectionResolver::run(7, 'workspace_customer', 'generation-a', static function () use ($user, $claims): void {
            self::assertSame($claims + ['workspace' => 'generation-a'], $user->loginClaims());
            self::assertFalse($user->isSessionTokenValid($claims));
        });
    }

    public function testTargetUserAuthorizationDoesNotUseOperatorsSessionClaims(): void
    {
        $target = new SystemUser(['id' => 2, 'tenant_id' => 7, 'status' => 1, 'super' => 1,
            'extra' => ['session_version' => 'target-session']]);
        self::assertTrue($target->isSuper());
        self::assertFalse($target->isSessionTokenValid(['system_session_version' => 'operator-session']));
    }
}
