<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace Platform\Service;

use Hyperf\Context\Context;
use Lcobucci\JWT\Token as JwtToken;
use Library\Auth\Token;
use Library\Exception\ErrorResponseException;
use Library\Interfaces\UserModelInterface;
use Library\Service\LoginService;
use Platform\Model\PlatformUser;

/** 平台会话使用公共认证链，额外维护平台在线状态；不创建业务客户身份。 */
final class PlatformUserSessionService
{
    public function __construct(
        private Token $token,
        private LoginService $authService,
        private OnlineUserService $onlineUsers,
        private UserListSnapshotService $listSnapshots,
    ) {}

    public function getUser(?string $token = null, ?string $userModel = null): ?UserModelInterface
    {
        if ($userModel !== null && $userModel !== PlatformUser::class) {
            return null;
        }
        $rawToken = $token ?? $this->token->getHeaderToken();
        // 撤销标记必须先于用户解析和在线状态刷新检查，避免旧 Token 被重新登记。
        if ($this->onlineUsers->isTokenRevoked($rawToken)) {
            return null;
        }
        $user = $this->authService->getUser($token, PlatformUser::class);
        if ($user instanceof PlatformUser) {
            $this->onlineUsers->touchCurrent($user, $rawToken);
        }
        return $user;
    }

    public function login(UserModelInterface $user): JwtToken
    {
        if (!$user instanceof PlatformUser) {
            throw new ErrorResponseException('仅支持平台用户登录');
        }
        $token = $this->authService->login($user);
        $this->onlineUsers->markOnline($user, $token->toString(), $this->token->getTTL(PlatformUser::class));
        $this->listSnapshots->warmDefaultUserListSnapshotAsync($user->getId());
        return $token;
    }

    public function logout(): bool
    {
        $rawToken = $this->token->getHeaderToken();
        $result = $this->authService->logout();
        $this->onlineUsers->markOffline($rawToken);
        return $result;
    }

    public function isLogin(): bool
    {
        return $this->getUser() !== null;
    }

    public function checkAuth(string $node, string $userModel = PlatformUser::class): bool
    {
        return $this->getUser(null, $userModel)?->hasPermission($node) ?? false;
    }

    public function markUserOffline(int $userId): void
    {
        $this->onlineUsers->markUserOffline($userId);
    }

    public function forgetUserContext(int $userId): void
    {
        Context::destroy("user_with_relations_{$userId}_0");
        Context::destroy("user_with_relations_{$userId}_1");
        $this->authService->forgetUserContext(PlatformUser::class, $userId);
    }
}
