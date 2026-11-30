<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace Platform\Controller;

use Hyperf\HttpServer\Annotation\Controller;
use Hyperf\HttpServer\Annotation\DeleteMapping;
use Hyperf\HttpServer\Annotation\GetMapping;
use Hyperf\HttpServer\Annotation\PostMapping;
use Hyperf\HttpServer\Annotation\PutMapping;
use Hyperf\HttpServer\Contract\RequestInterface;
use Library\CoreController;
use Library\Events\Annotation\Auth;
use Library\Events\Annotation\Logger;
use Library\Exception\NotAllowResponseException;
use Platform\Contract\BusinessUserManagementInterface;
use Platform\Model\PlatformUser;
use Platform\Service\PasswordCryptoService;
use Platform\Service\TenantDomainService;
use Platform\Service\TenantService;

/**
 * 平台客户接口。
 *
 * 负责路由、参数读取和标准响应。不编写查询，也不决定业务状态。
 */
#[Auth(name: '租户管理')]
#[Controller(prefix: 'platform/tenant')]
final class TenantController extends CoreController
{
    public function __construct(
        protected TenantService $service,
        protected TenantDomainService $domains,
        protected PasswordCryptoService $passwordCrypto,
        protected BusinessUserManagementInterface $businessUsers,
    ) {}

    #[GetMapping(path: 'index')]
    #[Auth(name: '租户列表', type: Auth::CHECK, menu: true, code: 'platform.tenant.index')]
    public function index(RequestInterface $request): array
    {
        $this->success('获取成功', $this->service->getPageList($request->all()));
    }

    #[GetMapping(path: 'recycle')]
    #[Auth(name: '租户回收站', type: Auth::CHECK, menu: false, code: 'platform.tenant.index')]
    public function recycle(RequestInterface $request): array
    {
        $this->success('获取成功', $this->service->getRecycleList($request->all()));
    }

    #[GetMapping(path: 'info/{id}')]
    #[Auth(name: '租户详情', type: Auth::CHECK, menu: false, code: 'platform.tenant.index')]
    public function info(int $id): array
    {
        $this->respondFound($this->service->read($id));
    }

    #[PostMapping(path: 'create')]
    #[Auth(name: '新增租户', type: Auth::CHECK, menu: false, code: 'platform.tenant.create')]
    #[Logger(name: '新增租户', excludeFields: ['system_password', 'workspace_connection'])]
    public function create(RequestInterface $request): array
    {
        $data = $this->passwordCrypto->decryptFields($request->all(), [
            'system_password' => PasswordCryptoService::PURPOSE_USER_CREATE_PASSWORD,
        ]);
        $data = $this->decryptWorkspaceConnection($data);

        if ((array_key_exists('database_mode', $data) || array_key_exists('workspace_connection', $data))
            && !user(PlatformUser::class)?->hasPermission('platform.workspace.bind')) {
            throw new NotAllowResponseException('缺少独立库登记权限');
        }
        $this->success('创建成功', $this->service->create($data));
    }

    #[PutMapping(path: 'update/{id}')]
    #[Auth(name: '编辑租户', type: Auth::CHECK, menu: false, code: 'platform.tenant.update')]
    #[Logger(name: '编辑租户', excludeFields: ['workspace_connection'])]
    public function update(int $id, RequestInterface $request): array
    {
        $data = $this->decryptWorkspaceConnection($request->all());
        if ((array_key_exists('database_mode', $data) || array_key_exists('workspace_connection', $data))
            && !user(PlatformUser::class)?->hasPermission('platform.workspace.bind')) {
            throw new NotAllowResponseException('缺少独立库登记权限');
        }
        if (!$this->service->update($id, $data)) {
            $this->error('更新失败');
        }

        $this->success('更新成功', $this->service->read($id));
    }

    #[DeleteMapping(path: 'delete/{ids}')]
    #[Auth(name: '删除租户', type: Auth::CHECK, menu: false, code: 'platform.tenant.delete')]
    #[Logger(name: '删除租户')]
    public function delete(string $ids): array
    {
        $this->deleteByIds($ids, fn (array $idArray) => $this->service->delete($idArray));
    }

    #[DeleteMapping(path: 'real-delete/{ids}')]
    #[Auth(name: '彻底删除租户', type: Auth::CHECK, menu: false, code: 'platform.tenant.real-delete')]
    #[Logger(name: '彻底删除租户')]
    public function realDelete(string $ids): array
    {
        $this->deleteByIds($ids, fn (array $idArray) => $this->service->delreal($idArray), '删除成功');
    }

    #[PutMapping(path: 'recovery/{ids}')]
    #[Auth(name: '恢复租户', type: Auth::CHECK, menu: false, code: 'platform.tenant.recovery')]
    #[Logger(name: '恢复租户')]
    public function recovery(string $ids): array
    {
        $idArray = $this->idsOrFail($ids);
        $this->success('恢复成功', $this->service->recovery($idArray));
    }

    #[PutMapping(path: 'status/{id}')]
    #[Auth(name: '更新租户状态', type: Auth::CHECK, menu: false, code: 'platform.tenant.update')]
    #[Logger(name: '更新租户状态')]
    public function changeStatus(int $id, RequestInterface $request): array
    {
        $status = $request->input('status', 1);
        $this->success('更新成功', $this->service->changeStatus($id, $status));
    }

    #[GetMapping(path: 'statistics')]
    #[Auth(name: '租户统计', type: Auth::CHECK, menu: false, code: 'platform.tenant.index')]
    public function statistics(RequestInterface $request): array
    {
        $this->success('获取成功', $this->service->getStatistics($request->all()));
    }

    #[GetMapping(path: 'options')]
    #[Auth(name: '租户选项', type: Auth::CHECK, menu: false, code: 'platform.tenant.index')]
    public function options(RequestInterface $request): array
    {
        $this->success('获取成功', $this->service->getOptions($request->all()));
    }

    #[GetMapping(path: '{id}/domains')]
    #[Auth(name: '客户域名列表', type: Auth::CHECK, menu: false, code: 'platform.tenant.domain')]
    public function domains(int $id): array
    {
        $this->success('获取成功', $this->domains->list($id));
    }

    #[PostMapping(path: '{id}/domains')]
    #[Auth(name: '保存客户域名', type: Auth::CHECK, menu: false, code: 'platform.tenant.domain')]
    #[Logger(name: '保存客户业务入口域名')]
    public function saveDomain(int $id, RequestInterface $request): array
    {
        $this->success('保存成功', $this->domains->save($id, $request->all(), (int)(user()?->id ?? 0)));
    }

    #[DeleteMapping(path: 'domains/{domainId}')]
    #[Auth(name: '删除客户域名', type: Auth::CHECK, menu: false, code: 'platform.tenant.domain')]
    #[Logger(name: '删除客户业务入口域名')]
    public function deleteDomain(int $domainId): array
    {
        $this->success('删除成功', $this->domains->deleteById($domainId));
    }

    #[GetMapping(path: '{id}/business-users')]
    #[Auth(name: '客户业务用户列表', type: Auth::CHECK, menu: false, code: 'platform.tenant.index')]
    public function businessUsers(int $id, RequestInterface $request): array
    {
        $this->success('获取成功', $this->businessUsers->users($id, $request->all()));
    }

    #[PostMapping(path: '{id}/business-users')]
    #[Auth(name: '创建客户业务用户', type: Auth::CHECK, menu: false, code: 'platform.tenant.update')]
    #[Logger(name: '创建客户业务用户', excludeFields: ['password'])]
    public function createBusinessUser(int $id, RequestInterface $request): array
    {
        $data = $this->passwordCrypto->decryptFields($request->all(), [
            'password' => PasswordCryptoService::PURPOSE_SYSTEM_USER_CREATE_PASSWORD,
        ]);
        $this->success('创建成功', $this->businessUsers->createUser($id, $data, $this->platformUserId()));
    }

    #[PutMapping(path: '{id}/business-users/{userId}/super')]
    #[Auth(name: '授予业务超级管理员', type: Auth::CHECK, menu: false, code: 'platform.tenant.update')]
    #[Logger(name: '授予业务超级管理员')]
    public function grantBusinessSuper(int $id, int $userId): array
    {
        $this->success('授予成功', $this->businessUsers->grantSuperAdmin($id, $userId, $this->platformUserId()));
    }

    #[DeleteMapping(path: '{id}/business-users/{userId}/super')]
    #[Auth(name: '撤销业务超级管理员', type: Auth::CHECK, menu: false, code: 'platform.tenant.update')]
    #[Logger(name: '撤销业务超级管理员')]
    public function revokeBusinessSuper(int $id, int $userId): array
    {
        $this->success('撤销成功', $this->businessUsers->revokeSuperAdmin($id, $userId, $this->platformUserId()));
    }

    #[PutMapping(path: '{id}/business-users/{userId}/restore')]
    #[Auth(name: '恢复业务用户', type: Auth::CHECK, menu: false, code: 'platform.tenant.update')]
    #[Logger(name: '恢复业务用户')]
    public function restoreBusinessUser(int $id, int $userId): array
    {
        $this->success('恢复成功', $this->businessUsers->restore($id, $userId, $this->platformUserId()));
    }

    #[PutMapping(path: '{id}/business-users/{userId}/password')]
    #[Auth(name: '重置业务用户密码', type: Auth::CHECK, menu: false, code: 'platform.tenant.update')]
    #[Logger(name: '重置业务用户密码', excludeFields: ['password'])]
    public function resetBusinessUserPassword(int $id, int $userId, RequestInterface $request): array
    {
        $data = $this->passwordCrypto->decryptFields($request->all(), [
            'password' => PasswordCryptoService::PURPOSE_SYSTEM_USER_RESET_PASSWORD,
        ]);
        $this->success('密码已重置', $this->businessUsers->resetPassword(
            $id,
            $userId,
            (string)($data['password'] ?? ''),
            $this->platformUserId(),
        ));
    }

    #[PostMapping(path: '{id}/business-users/{userId}/impersonate')]
    #[Auth(name: '代登录业务用户', type: Auth::CHECK, menu: false, code: 'platform.tenant.update')]
    #[Logger(name: '发放业务用户代登录凭据')]
    public function impersonateBusinessUser(int $id, int $userId): array
    {
        $this->success('凭据已签发', $this->businessUsers->issueHandoff($id, $userId, $this->platformUserId()));
    }

    private function platformUserId(): int
    {
        return (int)(user(PlatformUser::class)?->id ?? 0);
    }

    /**
     * 解密嵌套的独立数据库密码。空密码表示编辑时沿用公共库中已保存的密文。
     *
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    private function decryptWorkspaceConnection(array $data): array
    {
        $connection = $data['workspace_connection'] ?? null;
        if (!is_array($connection) || !array_key_exists('password', $connection)) {
            return $data;
        }

        $connection['password'] = $this->passwordCrypto->decryptPassword(
            $connection['password'],
            PasswordCryptoService::PURPOSE_WORKSPACE_CONNECTION_PASSWORD,
            'workspace_connection.password',
        );
        $data['workspace_connection'] = $connection;
        return $data;
    }
}
