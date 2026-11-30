<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace System\Controller;

use Hyperf\HttpServer\Annotation\Controller;
use Hyperf\HttpServer\Annotation\GetMapping;
use Hyperf\HttpServer\Annotation\PostMapping;
use Hyperf\HttpServer\Annotation\PutMapping;
use Hyperf\HttpServer\Contract\RequestInterface;
use Library\Auth\Token;
use Library\Constants\Status;
use Library\CoreController;
use Library\Events\Annotation\Auth;
use Library\Events\Annotation\Logger;
use Library\Exception\ErrorResponseException;
use Library\Exception\UnauthorizedResponseException;
use Library\Helper\RequestHelper;
use Library\Service\LoginService;
use Library\Support\TenantContext;
use Platform\Service\PasswordCryptoService;
use Platform\Service\TenantDomainService;
use Psr\Http\Message\ResponseInterface as PsrResponseInterface;
use System\Model\SystemUser;
use System\Service\SystemAccountService;
use System\Service\SystemAuthorizationService;
use System\Service\SystemPlatformService;
use System\Service\SystemSocialAuthService;
use System\Service\SystemUiConfigService;

/**
 * 统一业务端认证入口，默认前端认证入口指向此控制器。
 */
#[Controller(prefix: 'system/auth')]
final class AuthController extends CoreController
{
    public function __construct(
        private readonly SystemAccountService $accounts,
        private readonly SystemPlatformService $platform,
        private readonly TenantDomainService $domains,
        private readonly SystemUiConfigService $uiConfig,
        private readonly LoginService $loginService,
        private readonly Token $token,
        private readonly PasswordCryptoService $passwordCrypto,
        private readonly SystemSocialAuthService $socialAuth,
        private readonly SystemAuthorizationService $authorization,
    ) {}

    #[GetMapping(path: 'tenant')]
    public function tenant(): array
    {
        $tenantId = TenantContext::requireTenantId();
        $tenant = $this->domains->findById($tenantId);
        if (!$tenant) {
            throw new ErrorResponseException('业务客户不存在');
        }
        $this->success('获取成功', $this->domains->publicProfile($tenant));
    }

    /**
     * 登录前公开读取可用系统编号；只返回编号和展示名称，不建立租户上下文。
     */
    #[GetMapping(path: 'tenant-options')]
    public function tenantOptions(RequestInterface $request): array
    {
        $this->success('获取成功', $this->domains->publicOptions($request->all()));
    }

    #[GetMapping(path: 'password-crypto')]
    public function passwordCrypto(RequestInterface $request): array
    {
        $this->success('获取成功', $this->passwordCrypto->issueParameters((int)$request->input('count', 1)));
    }

    /**
     * 登录页使用的公共界面元信息无需登录，客户 Logo 与名称仍通过 tenant 接口在客户上下文建立后读取。
     */
    #[GetMapping(path: 'ui-meta')]
    public function uiMeta(): array
    {
        $this->success('获取成功', $this->uiConfig->getUiMeta(TenantContext::has() ? TenantContext::get() : null));
    }

    #[GetMapping(path: 'social-options')]
    public function socialOptions(RequestInterface $request): array
    {
        $tenantId = TenantContext::has() ? TenantContext::get() : 0;
        if ($tenantId <= 0 && trim((string)$request->input('tenant_code', '')) !== '') {
            $tenant = $this->domains->findByCode((string)$request->input('tenant_code'));
            $tenantId = (int)($tenant?->id ?? 0);
        }
        $this->success('获取成功', $tenantId > 0 ? $this->socialAuth->options($tenantId) : []);
    }

    #[GetMapping(path: 'social/authorize')]
    public function socialAuthorize(RequestInterface $request): array
    {
        $this->success('获取成功', $this->socialAuth->authorize(
            TenantContext::requireTenantId(),
            (string)$request->input('provider', ''),
            (string)$request->input('product_type', ''),
            (string)$request->input('redirect', ''),
            $this->requestOrigin($request),
        ));
    }

    #[GetMapping(path: 'social/bind-authorize')]
    #[Auth(name: '发起用户第三方绑定', type: Auth::LOGIN, menu: false, userModel: SystemUser::class)]
    public function socialBindAuthorize(RequestInterface $request): array
    {
        $operator = $this->currentUser();
        $targetId = (int)$request->input('user_id', $operator->getId());
        $user = $this->accounts->getByTenantAndId(TenantContext::requireTenantId(), $targetId);
        if (!$user instanceof SystemUser) {
            throw new ErrorResponseException('业务用户不存在');
        }
        $this->authorization->assertManageUser($user, $operator);
        $this->success('获取成功', $this->socialAuth->authorizeBinding(
            TenantContext::requireTenantId(),
            $user->getId(),
            (string)$request->input('provider', ''),
            (string)$request->input('product_type', ''),
            (string)$request->input('redirect', '/system/recovery'),
            $this->requestOrigin($request),
        ));
    }

    #[PostMapping(path: 'social/login')]
    #[Logger(name: '系统第三方登录', excludeFields: ['code', 'state'])]
    public function socialLogin(RequestInterface $request): array
    {
        $this->success('登录成功', $this->socialAuth->login(
            TenantContext::requireTenantId(),
            (string)$request->input('provider', ''),
            (string)$request->input('product_type', ''),
            (string)$request->input('code', ''),
            (string)$request->input('state', ''),
            (string)$request->input('redirect', ''),
            RequestHelper::getClientIp($request),
        ));
    }

    #[PostMapping(path: 'social/bind')]
    #[Auth(name: '完成用户第三方绑定', type: Auth::LOGIN, menu: false, userModel: SystemUser::class)]
    #[Logger(name: '完成用户第三方绑定', excludeFields: ['code', 'state'])]
    public function socialBind(RequestInterface $request): array
    {
        $operator = $this->currentUser();
        $targetId = (int)$request->input('user_id', $operator->getId());
        $target = $this->accounts->getByTenantAndId(TenantContext::requireTenantId(), $targetId);
        if (!$target instanceof SystemUser) {
            throw new ErrorResponseException('业务用户不存在');
        }
        $this->authorization->assertManageUser($target, $operator);
        $this->success('绑定成功', $this->socialAuth->bind(
            TenantContext::requireTenantId(),
            $target->getId(),
            (string)$request->input('provider', ''),
            (string)$request->input('product_type', ''),
            (string)$request->input('code', ''),
            (string)$request->input('state', ''),
            (string)$request->input('redirect', ''),
        ));
    }

    #[GetMapping(path: 'social/oauth-callback')]
    public function socialOAuthCallback(RequestInterface $request): PsrResponseInterface
    {
        return $this->response->redirect($this->socialAuth->callbackRedirect(
            TenantContext::requireTenantId(),
            (string)$request->input('state', ''),
            $request->all(),
            $this->requestOrigin($request),
        ));
    }

    #[PostMapping(path: 'login')]
    #[Logger(name: '系统用户登录', excludeFields: ['password'])]
    public function login(RequestInterface $request): array
    {
        $tenantId = TenantContext::requireTenantId();
        $username = trim((string)$request->input('username', ''));
        if ($username === '' || !array_key_exists('password', $request->all())) {
            throw new ErrorResponseException('用户名和密码不能为空');
        }
        $password = $this->passwordCrypto->decryptPassword(
            $request->input('password'),
            PasswordCryptoService::PURPOSE_SYSTEM_LOGIN_PASSWORD,
            'password'
        );
        if ($password === '') {
            throw new ErrorResponseException('用户名和密码不能为空');
        }
        /** @var null|SystemUser $user */
        $user = $this->accounts->getByLoginName($tenantId, $username);
        if (!$user || !$user->passVerify($password)) {
            throw new ErrorResponseException('用户名或密码错误');
        }
        if (!Status::isEnabled((int)$user->status)) {
            throw new ErrorResponseException('业务用户已被禁用');
        }
        $user = $this->accounts->ensureSessionVersion($user);
        $token = $this->loginService->login($user)->toString();
        $this->accounts->updateLastLogin($user, RequestHelper::getClientIp($request));
        $user->load(['roles']);
        $this->success('登录成功', [
            'token' => $token,
            'user' => $user->toArray(),
            'auth_user_model' => SystemUser::class,
        ]);
    }

    /**
     * 消费平台发放的一次性交接凭据；该接口不接受业务 Token，消费成功后只签发固定30分钟业务会话。
     */
    #[PostMapping(path: 'impersonate')]
    #[Logger(name: '平台代登录系统账号', excludeFields: ['credential'])]
    public function impersonate(RequestInterface $request): array
    {
        $requestedTenant = TenantContext::has() ? TenantContext::get() : null;
        $this->success('代登录成功', $this->platform->consumeHandoff((string)$request->input('credential', ''), $requestedTenant));
    }

    #[PostMapping(path: 'refresh')]
    #[Auth(name: '刷新系统登录令牌', type: Auth::LOGIN, userModel: SystemUser::class)]
    public function refresh(): array
    {
        $this->currentUser();
        if ((int)(auth_claims()['system_impersonated'] ?? 0) === 1) {
            throw new ErrorResponseException('代登录会话不可续期，请重新代登录');
        }
        $token = $this->token->refresh();
        $this->success('刷新成功', ['token' => is_string($token) ? $token : $token->toString()]);
    }

    #[PutMapping(path: 'password')]
    #[Auth(name: '修改系统登录密码', type: Auth::LOGIN, userModel: SystemUser::class)]
    #[Logger(name: '修改系统登录密码', excludeFields: ['old_password', 'new_password'])]
    public function changePassword(RequestInterface $request): array
    {
        $body = $this->passwordCrypto->decryptFields($request->all(), [
            'old_password' => PasswordCryptoService::PURPOSE_SYSTEM_CHANGE_OLD_PASSWORD,
            'new_password' => PasswordCryptoService::PURPOSE_SYSTEM_CHANGE_NEW_PASSWORD,
        ]);
        $old = (string)($body['old_password'] ?? '');
        $new = (string)($body['new_password'] ?? '');
        $user = $this->currentUser();
        $this->accounts->changeOwnPassword($user, $old, $new);
        $this->token->logout();
        $this->success('密码修改成功，请重新登录', []);
    }

    #[PostMapping(path: 'profile')]
    #[Auth(name: '获取系统用户资料', type: Auth::LOGIN, userModel: SystemUser::class)]
    public function profile(): array
    {
        $this->success('获取成功', $this->accounts->profile($this->currentUser()));
    }

    #[PutMapping(path: 'profile')]
    #[Auth(name: '更新系统个人资料', type: Auth::LOGIN, userModel: SystemUser::class)]
    #[Logger(name: '更新系统个人资料')]
    public function updateProfile(RequestInterface $request): array
    {
        $this->success('保存成功', $this->accounts->updateProfile($this->currentUser(), $request->all()));
    }

    #[PutMapping(path: 'preferences')]
    #[Auth(name: '更新系统个人偏好', type: Auth::LOGIN, userModel: SystemUser::class)]
    #[Logger(name: '更新系统个人偏好')]
    public function updatePreferences(RequestInterface $request): array
    {
        $this->success('保存成功', $this->accounts->updatePreferences($this->currentUser(), $request->input('ui_preferences', [])));
    }

    #[GetMapping(path: 'codes')]
    #[Auth(name: '获取系统用户权限码', type: Auth::LOGIN, userModel: SystemUser::class)]
    public function codes(): array
    {
        $this->success('获取成功', $this->currentUser()->getPermissions());
    }

    #[PostMapping(path: 'logout')]
    #[Auth(name: '系统用户退出登录', type: Auth::LOGIN, userModel: SystemUser::class)]
    public function logout(): array
    {
        $user = $this->currentUser();
        $this->platform->revokeHandoff($user, auth_claims());
        $this->token->logout();
        $this->success('退出成功', []);
    }

    private function currentUser(): SystemUser
    {
        $user = user(SystemUser::class);
        if (!$user instanceof SystemUser) {
            throw new UnauthorizedResponseException('未登录');
        }
        return $user;
    }

    private function requestOrigin(RequestInterface $request): string
    {
        $uri = $request->getUri();
        if ($uri->getScheme() === '' || $uri->getHost() === '') {
            return '';
        }
        return $uri->getScheme() . '://' . $uri->getHost() . ($uri->getPort() > 0 ? ':' . $uri->getPort() : '');
    }
}
