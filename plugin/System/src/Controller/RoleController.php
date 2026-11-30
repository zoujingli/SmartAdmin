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
use System\Model\SystemUser;
use System\Service\SystemRoleService;

/**
 * 客户角色接口。
 *
 * 负责路由、参数读取和标准响应。不编写查询，也不决定业务状态。
 */
#[Controller(prefix: 'system/role')]
#[Auth(name: '系统角色管理', userModel: SystemUser::class)]
final class RoleController extends CoreController
{
    public function __construct(private readonly SystemRoleService $roles) {}

    #[GetMapping(path: 'index')]
    #[Auth(name: '系统角色列表', type: Auth::CHECK, code: 'system.role.index', userModel: SystemUser::class)]
    public function index(RequestInterface $request): array
    {
        $this->success('获取成功', $this->roles->list($request->all()));
    }

    #[GetMapping(path: 'nodes')]
    #[Auth(name: '系统权限节点', type: Auth::CHECK, code: 'system.role.permission', userModel: SystemUser::class)]
    public function nodes(): array
    {
        $this->success('获取成功', $this->roles->nodes());
    }

    #[PostMapping(path: 'create')]
    #[Auth(name: '新增系统角色', type: Auth::CHECK, code: 'system.role.create', userModel: SystemUser::class)]
    #[Logger(name: '新增系统角色')]
    public function create(RequestInterface $request): array
    {
        $this->success('创建成功', $this->roles->create($request->all()));
    }

    #[PutMapping(path: 'update/{id}')]
    #[Auth(name: '编辑系统角色', type: Auth::CHECK, code: 'system.role.update', userModel: SystemUser::class)]
    #[Logger(name: '编辑系统角色')]
    public function update(int $id, RequestInterface $request): array
    {
        $this->success('更新成功', $this->roles->update($id, $request->all()));
    }

    #[DeleteMapping(path: '{id}')]
    #[Auth(name: '删除系统角色', type: Auth::CHECK, code: 'system.role.delete', userModel: SystemUser::class)]
    #[Logger(name: '删除系统角色')]
    public function delete(int $id): array
    {
        $this->success('删除成功', $this->roles->delete($id));
    }
}
