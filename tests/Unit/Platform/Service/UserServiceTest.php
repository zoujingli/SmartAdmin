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

use Hyperf\Context\Context;
use Library\Auth\Token;
use Library\Constants\Status;
use Library\Constants\System;
use Library\Exception\ErrorResponseException;
use Library\Interfaces\UserModelInterface;
use Library\Service\LoginService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Platform\Mapper\UserMapper;
use Platform\Service\AuthCacheService;
use Platform\Service\OnlineUserService;
use Platform\Service\PlatformUserSessionService;
use Platform\Service\UserAuthorizationBoundaryService;
use Platform\Service\UserListSnapshotService;
use Platform\Service\UserPreferenceService;
use Platform\Service\UserRelationAssignmentService;
use Platform\Service\UserService;
use Psr\SimpleCache\CacheInterface;

/**
 * @internal
 */
#[CoversClass(UserService::class)]
#[CoversClass(PlatformUserSessionService::class)]
#[CoversClass(UserPreferenceService::class)]
#[CoversClass(UserAuthorizationBoundaryService::class)]
#[CoversClass(UserRelationAssignmentService::class)]
#[CoversClass(UserListSnapshotService::class)]
#[UsesClass(Token::class)]
final class UserServiceTest extends TestCase
{
    public function testGetUserRejectsNonPlatformUserTokenWhenUserModelIsMissing(): void
    {
        $service = $this->newInstanceWithoutConstructor(PlatformUserSessionService::class);
        $token = $this->getMockBuilder(Token::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getHeaderToken', 'getParserData'])
            ->getMock();
        $token->expects($this->never())->method('getHeaderToken');
        $token->expects($this->once())->method('getParserData')->with('business-token')->willReturn([
            'uid' => 11,
            'class' => FakeFrontendUser::class,
        ]);

        $this->setProtectedProperty($service, 'token', $token);
        $this->setProtectedProperty($service, 'authService', new LoginService($token));
        $this->setProtectedProperty($service, 'onlineUsers', new OnlineUserService($this->createStub(CacheInterface::class), $token));

        Context::destroy('platform_user_object_11');
        try {
            $user = $service->getUser('business-token', null);

            // System 登录态服务不再根据 claims 切换用户体系；非 PlatformUser Token 必须直接拒绝。
            $this->assertNull($user);
            $this->assertFalse(Context::has('platform_user_object_11'));
        } finally {
            Context::destroy('platform_user_object_11');
        }
    }

    public function testNormalizeUiPreferencesInputFiltersInvalidKeysAndTypes(): void
    {
        $service = new UserPreferenceService();

        $result = $service->normalizeUiPreferencesInput([
            'app' => [
                'locale' => 'en-US',
                'name' => 'ignored',
                'watermark' => true,
                'enableCheckUpdates' => 'yes',
            ],
            'theme' => [
                'fontSize' => 18,
                'mode' => 'light',
                'semiDarkHeader' => false,
            ],
            'timezone' => 'Asia/Shanghai',
            'widget' => [
                'refresh' => false,
                'timezone' => true,
            ],
            'logo' => [
                'enable' => false,
            ],
        ]);

        $this->assertSame([
            'app' => [
                'locale' => 'en-US',
                'watermark' => true,
            ],
            'timezone' => 'Asia/Shanghai',
            'theme' => [
                'fontSize' => 18,
                'mode' => 'light',
                'semiDarkHeader' => false,
            ],
            'widget' => [
                'refresh' => false,
            ],
        ], $result);
    }

    public function testNormalizeUiPreferencesInputRejectsInvalidTimezone(): void
    {
        $service = new UserPreferenceService();

        $this->assertSame([], $service->normalizeUiPreferencesInput([
            'timezone' => 'Not/A_Timezone',
        ]));
        $this->assertSame(['timezone' => 'UTC'], $service->normalizeUiPreferencesInput([
            'timezone' => 'UTC',
        ]));
    }

    public function testMergeUserExtraUiPreferencesKeepsOtherExtraFieldsAndClearsEmptyPayload(): void
    {
        $service = new UserPreferenceService();

        $merged = $service->mergeUserExtraUiPreferences([
            'foo' => 'bar',
            'ui_preferences' => [
                'app' => ['locale' => 'zh-CN'],
            ],
        ], [
            'theme' => ['mode' => 'light'],
        ]);

        $this->assertSame([
            'foo' => 'bar',
            'ui_preferences' => [
                'theme' => ['mode' => 'light'],
            ],
        ], $merged);

        $cleared = $service->mergeUserExtraUiPreferences([
            'foo' => 'bar',
            'ui_preferences' => [
                'theme' => ['mode' => 'light'],
            ],
        ], []);

        $this->assertSame([
            'foo' => 'bar',
        ], $cleared);
    }

    public function testWarmDefaultUserListSnapshotDoesNotTouchCacheWithoutRequestContext(): void
    {
        $cache = $this->createMock(CacheInterface::class);
        $cache->expects($this->never())->method('get');
        $cache->expects($this->never())->method('set');

        $service = new UserListSnapshotService(new UserMapper(), $cache);

        // 登录链路不再预热用户列表，避免在无完整登录/租户上下文时写入 fail-closed 空快照。
        $service->warmDefaultUserListSnapshotAsync(System::getSuperId());
        $this->addToAssertionCount(1);
    }

    public function testChangeStatusRejectsDisablingSuperAdmin(): void
    {
        $service = $this->makeUserServiceWithBoundary();

        $this->expectException(ErrorResponseException::class);
        $this->expectExceptionMessage('超级管理员账号不允许禁用');

        $service->changeStatus(System::getSuperId(), Status::DISABLED);
    }

    public function testUpdateRejectsDisablingSuperAdmin(): void
    {
        $service = $this->makeUserServiceWithBoundary();

        $this->expectException(ErrorResponseException::class);
        $this->expectExceptionMessage('超级管理员账号不允许禁用');

        $service->update(System::getSuperId(), ['status' => Status::DISABLED]);
    }

    public function testDeleteRejectsSuperAdmin(): void
    {
        $service = $this->makeUserServiceWithBoundary();

        $this->expectException(ErrorResponseException::class);
        $this->expectExceptionMessage('超级管理员账号不允许删除');

        $service->delete([System::getSuperId()]);
    }

    public function testRealDeleteRejectsSuperAdmin(): void
    {
        $service = $this->makeUserServiceWithBoundary();

        $this->expectException(ErrorResponseException::class);
        $this->expectExceptionMessage('超级管理员账号不允许彻底删除');

        $service->delreal([System::getSuperId()]);
    }

    private function makeUserServiceWithBoundary(): UserService
    {
        $service = $this->newInstanceWithoutConstructor(UserService::class);
        $mapper = new UserMapper();
        $boundary = new UserAuthorizationBoundaryService($mapper);
        $relations = new UserRelationAssignmentService(
            $mapper,
            new AuthCacheService($this->createStub(CacheInterface::class)),
            $boundary,
        );

        $this->setProtectedProperty($service, 'boundary', $boundary);
        $this->setProtectedProperty($service, 'relations', $relations);

        return $service;
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @return T
     */
    private function newInstanceWithoutConstructor(string $class): object
    {
        return (new \ReflectionClass($class))->newInstanceWithoutConstructor();
    }

    private function setProtectedProperty(object $object, string $property, mixed $value): void
    {
        $reflection = new \ReflectionProperty($object, $property);
        $reflection->setValue($object, $value);
    }
}

final class FakeFrontendUser implements UserModelInterface
{
    public function __construct(
        private readonly int $id,
        private readonly string $name,
    ) {}

    public function getId(): int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function isSuper(): bool
    {
        return false;
    }

    public function getPermissions(): array
    {
        return [];
    }

    public function hasPermission(string $permission): bool
    {
        return false;
    }

    public function toArray(): array
    {
        return ['id' => $this->id, 'name' => $this->name];
    }
}
