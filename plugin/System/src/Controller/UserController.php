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
use Hyperf\HttpServer\Annotation\DeleteMapping;
use Hyperf\HttpServer\Annotation\GetMapping;
use Hyperf\HttpServer\Annotation\PostMapping;
use Hyperf\HttpServer\Annotation\PutMapping;
use Hyperf\HttpServer\Contract\RequestInterface;
use Library\CoreController;
use Library\Events\Annotation\Auth;
use Library\Events\Annotation\Logger;
use Library\Exception\ErrorResponseException;
use Library\Support\TenantContext;
use Platform\Service\PasswordCryptoService;
use System\Model\SystemUser;
use System\Service\SystemAccountService;
use System\Service\SystemAuthorizationService;
use System\Service\SystemSocialAuthService;

/**
 * 客户用户接口。
 *
 * 负责路由、参数读取和标准响应。不编写查询，也不决定业务状态。
 */
#[Controller(prefix: 'system/user')]
#[Auth(name: '系统用户管理', userModel: SystemUser::class)]
final class UserController extends CoreController
{
    public function __construct(
        private readonly SystemAccountService $accounts,
        private readonly PasswordCryptoService $passwordCrypto,
        private readonly SystemAuthorizationService $authorization,
        private readonly SystemSocialAuthService $socialAuth,
    ) {}

    #[GetMapping(path: 'profile')]
    #[Auth(name: '系统用户资料', type: Auth::LOGIN, userModel: SystemUser::class)]
    public function profile(): array
    {
        $this->success('获取成功', $this->accounts->profile($this->currentUser()));
    }

    #[GetMapping(path: 'index')]
    #[Auth(name: '系统用户列表', type: Auth::CHECK, code: 'system.user.index', userModel: SystemUser::class)]
    public function index(RequestInterface $request): array
    {
        $this->success('获取成功', $this->accounts->list($request->all()));
    }

    #[PostMapping(path: 'create')]
    #[Auth(name: '新增系统用户', type: Auth::CHECK, code: 'system.user.create', userModel: SystemUser::class)]
    #[Logger(name: '新增系统用户', excludeFields: ['password'])]
    public function create(RequestInterface $request): array
    {
        $data = $this->passwordCrypto->decryptFields($request->all(), [
            'password' => PasswordCryptoService::PURPOSE_SYSTEM_USER_CREATE_PASSWORD,
        ]);
        unset($data['social_bindings']);
        $this->success('创建成功', $this->accounts->create($data, $this->currentUser()));
    }

    #[PutMapping(path: 'update/{id}')]
    #[Auth(name: '编辑系统用户', type: Auth::CHECK, code: 'system.user.update', userModel: SystemUser::class)]
    #[Logger(name: '编辑系统用户', excludeFields: ['password'])]
    public function update(int $id, RequestInterface $request): array
    {
        $data = $this->passwordCrypto->decryptFields($request->all(), [
            'password' => PasswordCryptoService::PURPOSE_SYSTEM_USER_UPDATE_PASSWORD,
        ]);
        unset($data['social_bindings']);
        $this->success('更新成功', $this->accounts->updateUser($id, $data, $this->currentUser()));
    }

    #[GetMapping(path: '{id}/social-bindings')]
    #[Auth(name: '读取用户第三方绑定', type: Auth::CHECK, code: 'system.user.update', userModel: SystemUser::class)]
    public function socialBindings(int $id): array
    {
        $this->managedUser($id);
        $this->success('获取成功', $this->socialAuth->userBindings(TenantContext::requireTenantId(), $id));
    }

    #[DeleteMapping(path: '{id}/social-bindings/{provider}/{product}')]
    #[Auth(name: '解绑用户第三方账号', type: Auth::CHECK, code: 'system.user.update', userModel: SystemUser::class)]
    #[Logger(name: '解绑用户第三方账号')]
    public function removeSocialBinding(int $id, string $provider, string $product): array
    {
        $this->managedUser($id);
        $this->socialAuth->removeUserBinding(TenantContext::requireTenantId(), $id, $provider, $product);
        $this->success('解绑成功', []);
    }

    #[PutMapping(path: 'reset-password/{id}')]
    #[Auth(name: '重置系统用户密码', type: Auth::CHECK, code: 'system.user.update', userModel: SystemUser::class)]
    #[Logger(name: '重置系统用户密码', excludeFields: ['password'])]
    public function resetPassword(int $id, RequestInterface $request): array
    {
        $body = $this->passwordCrypto->decryptFields($request->all(), [
            'password' => PasswordCryptoService::PURPOSE_SYSTEM_USER_RESET_PASSWORD,
        ]);
        $this->accounts->resetPassword($id, (string)($body['password'] ?? ''), $this->currentUser());
        $this->success('密码已重置', []);
    }

    #[PutMapping(path: 'status/{id}')]
    #[Auth(name: '更新系统用户状态', type: Auth::CHECK, code: 'system.user.status', userModel: SystemUser::class)]
    #[Logger(name: '更新系统用户状态')]
    public function status(int $id, RequestInterface $request): array
    {
        $this->success('更新成功', $this->accounts->changeStatus($id, (int)$request->input('status', 1)));
    }

    #[DeleteMapping(path: '{id}')]
    #[Auth(name: '删除系统用户', type: Auth::CHECK, code: 'system.user.delete', userModel: SystemUser::class)]
    #[Logger(name: '删除系统用户')]
    public function delete(int $id): array
    {
        $this->success('删除成功', $this->accounts->delete($id));
    }

    private function currentUser(): SystemUser
    {
        /* @var SystemUser $user */
        return user(SystemUser::class);
    }

    private function managedUser(int $id): SystemUser
    {
        $target = $this->accounts->getByTenantAndId(TenantContext::requireTenantId(), $id);
        if (!$target instanceof SystemUser) {
            throw new ErrorResponseException('业务用户不存在');
        }
        $this->authorization->assertManageUser($target, $this->currentUser());
        return $target;
    }
}
