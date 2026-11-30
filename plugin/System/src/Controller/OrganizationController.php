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
use System\Service\SystemOrganizationService;

/**
 * 业务端部门和岗位管理。
 */
#[Controller(prefix: 'system/organization')]
#[Auth(name: '系统组织管理', userModel: SystemUser::class)]
final class OrganizationController extends CoreController
{
    public function __construct(private readonly SystemOrganizationService $organization) {}

    #[GetMapping(path: 'dept/index')]
    #[Auth(name: '系统部门列表', type: Auth::CHECK, code: 'system.dept.index', userModel: SystemUser::class)]
    public function deptIndex(RequestInterface $request): array
    {
        $this->success('获取成功', $this->organization->listDepts($request->all()));
    }

    #[GetMapping(path: 'dept/options')]
    #[Auth(name: '系统部门选项', type: Auth::CHECK, code: 'system.dept.index', userModel: SystemUser::class)]
    public function deptOptions(): array
    {
        $this->success('获取成功', $this->organization->deptOptions());
    }

    #[PostMapping(path: 'dept')]
    #[Auth(name: '新增系统部门', type: Auth::CHECK, code: 'system.dept.create', userModel: SystemUser::class)]
    #[Logger(name: '新增系统部门')]
    public function createDept(RequestInterface $request): array
    {
        $this->success('创建成功', $this->organization->saveDept(0, $request->all(), (int)(user(SystemUser::class)?->id ?? 0)));
    }

    #[PutMapping(path: 'dept/{id}')]
    #[Auth(name: '编辑系统部门', type: Auth::CHECK, code: 'system.dept.update', userModel: SystemUser::class)]
    #[Logger(name: '编辑系统部门')]
    public function updateDept(int $id, RequestInterface $request): array
    {
        $this->success('更新成功', $this->organization->saveDept($id, $request->all(), (int)(user(SystemUser::class)?->id ?? 0)));
    }

    #[DeleteMapping(path: 'dept/{id}')]
    #[Auth(name: '删除系统部门', type: Auth::CHECK, code: 'system.dept.delete', userModel: SystemUser::class)]
    #[Logger(name: '删除系统部门')]
    public function deleteDept(int $id): array
    {
        $this->success('删除成功', $this->organization->deleteDept($id));
    }

    #[GetMapping(path: 'post/index')]
    #[Auth(name: '系统岗位列表', type: Auth::CHECK, code: 'system.post.index', userModel: SystemUser::class)]
    public function postIndex(RequestInterface $request): array
    {
        $this->success('获取成功', $this->organization->listPosts($request->all()));
    }

    #[GetMapping(path: 'post/options')]
    #[Auth(name: '系统岗位选项', type: Auth::CHECK, code: 'system.post.index', userModel: SystemUser::class)]
    public function postOptions(): array
    {
        $this->success('获取成功', $this->organization->postOptions());
    }

    #[PostMapping(path: 'post')]
    #[Auth(name: '新增系统岗位', type: Auth::CHECK, code: 'system.post.create', userModel: SystemUser::class)]
    #[Logger(name: '新增系统岗位')]
    public function createPost(RequestInterface $request): array
    {
        $this->success('创建成功', $this->organization->savePost(0, $request->all(), (int)(user(SystemUser::class)?->id ?? 0)));
    }

    #[PutMapping(path: 'post/{id}')]
    #[Auth(name: '编辑系统岗位', type: Auth::CHECK, code: 'system.post.update', userModel: SystemUser::class)]
    #[Logger(name: '编辑系统岗位')]
    public function updatePost(int $id, RequestInterface $request): array
    {
        $this->success('更新成功', $this->organization->savePost($id, $request->all(), (int)(user(SystemUser::class)?->id ?? 0)));
    }

    #[DeleteMapping(path: 'post/{id}')]
    #[Auth(name: '删除系统岗位', type: Auth::CHECK, code: 'system.post.delete', userModel: SystemUser::class)]
    #[Logger(name: '删除系统岗位')]
    public function deletePost(int $id): array
    {
        $this->success('删除成功', $this->organization->deletePost($id));
    }
}
