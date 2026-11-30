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

use Library\Auth\Token;
use Library\Exception\ErrorResponseException;
use Library\Interfaces\UserModelInterface;
use Library\Service\LoginService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Platform\Mapper\UserMapper;
use Platform\Service\OnlineUserService;
use Platform\Service\PlatformUserSessionService;
use Platform\Service\UserListSnapshotService;
use Psr\SimpleCache\CacheInterface;

/**
 * @internal
 */
#[CoversClass(OnlineUserService::class)]
#[CoversClass(PlatformUserSessionService::class)]
final class OnlineUserServiceTest extends TestCase
{
    public function testSessionListFiltersAndPaginatesWithoutChangingSummaryShape(): void
    {
        $cache = new OnlineUserServiceArrayCache();
        $service = new OnlineUserService($cache, $this->createStub(Token::class));
        $service->markOnline($this->user(1, 'alice'), 'alice-token', 3600);
        $service->markOnline($this->user(2, 'bob'), 'bob-token', 3600);

        $page = $service->getSessionPage(['keyword' => 'ali', 'page' => 1, 'pageSize' => 1]);
        $summary = $service->getSummary(0);

        self::assertCount(1, $page['items']);
        self::assertSame('alice', $page['items'][0]['username']);
        self::assertSame(1, $page['pageInfo']['total']);
        self::assertSame(2, $page['extra']['statistics']['session_count']);
        self::assertSame(2, $page['extra']['statistics']['user_count']);
        self::assertArrayNotHasKey('user_model', $page['items'][0]);
        self::assertArrayNotHasKey('session_id', $summary['users'][0]);
    }

    public function testRevokingOneSessionKeepsTheUsersOtherSessionActive(): void
    {
        $cache = new OnlineUserServiceArrayCache();
        $service = new OnlineUserService($cache, $this->createStub(Token::class));
        $user = $this->user(1, 'alice');
        $service->markOnline($user, 'alice-device-a', 3600);
        $service->markOnline($user, 'alice-device-b', 3600);
        $sessions = $cache->get('platform:online-users');
        $revoked = $sessions[sha1('alice-device-a')]['session_id'];
        $remaining = $sessions[sha1('alice-device-b')]['session_id'];

        $result = $service->revokeSession($revoked);

        self::assertSame(['username' => 'alice', 'nickname' => 'alice'], $result);
        self::assertTrue($service->isTokenRevoked('alice-device-a'));
        self::assertFalse($service->isTokenRevoked('alice-device-b'));
        self::assertSame(1, $service->getSummary(0)['session_count']);
        self::assertSame($remaining, $service->getSessionPage([])['items'][0]['session_id']);
    }

    public function testTouchingOneSessionChecksOnlyItsRevocationMarker(): void
    {
        $cache = new OnlineUserServiceArrayCache();
        $service = new OnlineUserService($cache, $this->createStub(Token::class));
        for ($userId = 1; $userId <= 8; ++$userId) {
            $service->markOnline($this->user($userId, 'user-' . $userId), 'token-' . $userId, 3600);
        }
        $cache->getKeys = [];

        $service->markOnline($this->user(9, 'new-user'), 'new-token', 3600);

        $revocationReads = array_values(array_filter(
            $cache->getKeys,
            static fn (string $key): bool => str_starts_with($key, 'platform:revoked-session:')
        ));
        self::assertSame(['platform:revoked-session:' . sha1('new-token')], $revocationReads);
    }

    public function testMarkOnlineDoesNotRestoreARevokedSession(): void
    {
        $cache = new OnlineUserServiceArrayCache();
        $service = new OnlineUserService($cache, $this->createStub(Token::class));
        $service->markOnline($this->user(1, 'alice'), 'alice-token', 3600);
        $session = $service->getSessionPage([])['items'][0];
        $service->revokeSession($session['session_id']);

        $service->markOnline($this->user(1, 'alice'), 'alice-token', 3600);

        self::assertSame(0, $service->getSessionPage([])['pageInfo']['total']);
    }

    public function testLegacyOnlineEntriesReceiveStableSessionIdsAndCanBeRevoked(): void
    {
        $cache = new OnlineUserServiceArrayCache();
        $rawToken = 'legacy-token';
        $cache->set('platform:online-users', [sha1($rawToken) => [
            'user_id' => 9,
            'username' => 'legacy',
            'nickname' => 'Legacy User',
            'user_model' => 'Platform\Model\PlatformUser',
            'last_active_at' => date('Y-m-d H:i:s'),
            'expires_at' => time() + 3600,
        ]]);
        $service = new OnlineUserService($cache, $this->createStub(Token::class));

        $first = $service->getSessionPage([])['items'][0];
        $second = $service->getSessionPage([])['items'][0];

        self::assertNotSame('', $first['session_id']);
        self::assertSame($first['session_id'], $second['session_id']);
        $service->revokeSession($first['session_id']);
        self::assertTrue($service->isTokenRevoked($rawToken));
    }

    public function testRevokedTokenIsRejectedBeforeUserLookup(): void
    {
        $cache = new OnlineUserServiceArrayCache();
        $onlineUsers = new OnlineUserService($cache, $this->createStub(Token::class));
        $onlineUsers->markOnline($this->user(1, 'alice'), 'alice-token', 3600);
        $session = $onlineUsers->getSessionPage([])['items'][0];
        $onlineUsers->revokeSession($session['session_id']);

        $token = $this->getMockBuilder(Token::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getParserData', 'getHeaderToken'])
            ->getMock();
        $token->expects(self::never())->method('getParserData');
        $auth = new PlatformUserSessionService(
            $token,
            new LoginService($token),
            $onlineUsers,
            new UserListSnapshotService(new UserMapper(), $cache),
        );

        self::assertNull($auth->getUser('alice-token'));
    }

    public function testUnknownSessionCannotBeRevoked(): void
    {
        $service = new OnlineUserService(new OnlineUserServiceArrayCache(), $this->createStub(Token::class));
        $this->expectException(ErrorResponseException::class);

        $service->revokeSession(str_repeat('a', 32));
    }

    public function testMalformedSessionIdCannotBeRevoked(): void
    {
        $service = new OnlineUserService(new OnlineUserServiceArrayCache(), $this->createStub(Token::class));
        $this->expectException(ErrorResponseException::class);

        $service->revokeSession('not-a-session-id');
    }

    public function testFailedRevocationCacheWriteKeepsSessionVisible(): void
    {
        $cache = new OnlineUserServiceArrayCache();
        $service = new OnlineUserService($cache, $this->createStub(Token::class));
        $service->markOnline($this->user(1, 'alice'), 'alice-token', 3600);
        $session = $service->getSessionPage([])['items'][0];
        $cache->failRevocationWrites = true;
        $this->expectException(\RuntimeException::class);

        try {
            $service->revokeSession($session['session_id']);
        } finally {
            self::assertSame(1, $service->getSummary(0)['session_count']);
        }
    }

    private function user(int $id, string $username): UserModelInterface
    {
        $user = $this->createStub(UserModelInterface::class);
        $user->method('getId')->willReturn($id);
        $user->method('getName')->willReturn($username);

        return $user;
    }
}

final class OnlineUserServiceArrayCache implements CacheInterface
{
    /** @var list<string> */
    public array $getKeys = [];

    public bool $failRevocationWrites = false;

    /** @var array<string,mixed> */
    private array $values = [];

    public function get(string $key, mixed $default = null): mixed
    {
        $this->getKeys[] = $key;
        return $this->values[$key] ?? $default;
    }

    public function set(string $key, mixed $value, \DateInterval|int|null $ttl = null): bool
    {
        if ($this->failRevocationWrites && str_starts_with($key, 'platform:revoked-session:')) {
            return false;
        }

        $this->values[$key] = $value;
        return true;
    }

    public function delete(string $key): bool
    {
        unset($this->values[$key]);
        return true;
    }

    public function clear(): bool
    {
        $this->values = [];
        return true;
    }

    public function getMultiple(iterable $keys, mixed $default = null): iterable
    {
        $values = [];
        foreach ($keys as $key) {
            $values[$key] = $this->get((string)$key, $default);
        }

        return $values;
    }

    public function setMultiple(iterable $values, \DateInterval|int|null $ttl = null): bool
    {
        foreach ($values as $key => $value) {
            $this->set((string)$key, $value, $ttl);
        }

        return true;
    }

    public function deleteMultiple(iterable $keys): bool
    {
        foreach ($keys as $key) {
            $this->delete((string)$key);
        }

        return true;
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->values);
    }
}
