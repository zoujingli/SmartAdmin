<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace Tests\Unit\Platform\Model;

use Hyperf\Context\Context;
use Library\Constants\Status;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Platform\Model\PlatformUser;

/**
 * @internal
 */
#[CoversClass(PlatformUser::class)]
final class PlatformUserTest extends TestCase
{
    public function testDisabledUserHasNoPermission(): void
    {
        $user = new PlatformUser();
        $user->id = 2;
        $user->status = Status::DISABLED;

        Context::set('platform_user_permissions_set_2', ['platform.user.index' => true]);

        $this->assertSame([], $user->getPermissions());
        $this->assertFalse($user->hasPermission('platform.user.index'));
    }
}
