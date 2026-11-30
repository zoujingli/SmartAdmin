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
use Hyperf\HttpServer\Annotation\PutMapping;
use Hyperf\HttpServer\Contract\RequestInterface;
use Library\CoreController;
use Library\Events\Annotation\Auth;
use Library\Events\Annotation\Logger;
use Library\Support\TenantContext;
use Platform\Service\FileService;
use Psr\Http\Message\ResponseInterface as PsrResponseInterface;
use System\Model\SystemUser;

/**
 * 业务端文件入口。
 *
 * 文件仍由 System 存储底座统一保存，接口只允许读取当前客户的文件，
 * 不把平台上传配置和其它客户的文件管理能力暴露给业务账号。
 */
#[Controller(prefix: 'system/file')]
#[Auth(name: '系统文件管理', userModel: SystemUser::class)]
final class FileController extends CoreController
{
    public function __construct(
        private readonly FileService $files,
    ) {}

    #[GetMapping(path: 'index')]
    #[Auth(name: '系统文件列表', type: Auth::CHECK, code: 'system.file.index', userModel: SystemUser::class)]
    public function index(RequestInterface $request): array
    {
        $this->success('获取成功', $this->files->getFileList($request->all()));
    }

    #[GetMapping(path: 'info/{id}')]
    #[Auth(name: '系统文件详情', type: Auth::CHECK, code: 'system.file.index', userModel: SystemUser::class)]
    public function info(int $id): array
    {
        $this->success('获取成功', $this->files->getFileDetail($id));
    }

    #[PutMapping(path: 'update/{id}')]
    #[Auth(name: '编辑系统文件', type: Auth::CHECK, code: 'system.file.update', userModel: SystemUser::class)]
    #[Logger(name: '编辑系统文件')]
    public function update(int $id, RequestInterface $request): array
    {
        $this->success('更新成功', $this->files->updateFile($id, $request->all()));
    }

    #[GetMapping(path: 'download/{id}')]
    #[Auth(name: '下载系统文件', type: Auth::CHECK, code: 'system.file.index', userModel: SystemUser::class)]
    public function download(int $id, RequestInterface $request): PsrResponseInterface
    {
        $target = $this->files->getDownloadTarget($id, (string)$request->input('attname', ''));
        if ($target['type'] === 'local') {
            return $this->response->download($target['path'], $target['name']);
        }
        return $this->response->redirect($target['url']);
    }

    #[DeleteMapping(path: 'delete/{ids}')]
    #[Auth(name: '删除系统文件', type: Auth::CHECK, code: 'system.file.delete', userModel: SystemUser::class)]
    #[Logger(name: '删除系统文件')]
    public function delete(string $ids): array
    {
        $this->deleteByIds($ids, fn (array $idArray) => $this->files->delete($idArray));
    }

    #[GetMapping(path: 'upload/runtime')]
    #[Auth(name: '系统文件上传配置', type: Auth::LOGIN, userModel: SystemUser::class)]
    public function uploadRuntime(): array
    {
        $this->success('获取成功', ['entry' => 'file/upload', 'tenant_id' => TenantContext::requireTenantId()]);
    }
}
