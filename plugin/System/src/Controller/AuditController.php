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
use Hyperf\HttpServer\Contract\RequestInterface;
use Library\CoreController;
use Library\Events\Annotation\Auth;
use System\Model\SystemUser;
use System\Service\SystemAuditService;

/**
 * 客户系统审计只读入口。
 *
 * 负责查询当前客户且身份域为 system 的操作日志；不负责平台审计。
 */
#[Controller(prefix: 'system/audit')]
#[Auth(name: '系统审计', userModel: SystemUser::class)]
final class AuditController extends CoreController
{
    public function __construct(private readonly SystemAuditService $audit) {}

    #[GetMapping(path: 'index')]
    #[Auth(name: '系统审计列表', type: Auth::CHECK, code: 'system.audit.index', userModel: SystemUser::class)]
    public function index(RequestInterface $request): array
    {
        $this->success('获取成功', $this->audit->getPageList($request->all()));
    }

    #[GetMapping(path: 'change/index')]
    #[Auth(name: '变更日志列表', type: Auth::CHECK, code: 'system.audit.change.index', userModel: SystemUser::class)]
    public function changes(RequestInterface $request): array
    {
        $this->success('获取成功', $this->audit->getChangePageList($request->all()));
    }

    #[GetMapping(path: 'change/info/{id}')]
    #[Auth(name: '变更日志详情', type: Auth::CHECK, code: 'system.audit.change.index', userModel: SystemUser::class)]
    public function changeInfo(int $id): array
    {
        $this->success('获取成功', $this->audit->getChangeDetails($id));
    }

    #[GetMapping(path: 'info/{id}')]
    #[Auth(name: '系统审计详情', type: Auth::CHECK, code: 'system.audit.index', userModel: SystemUser::class)]
    public function info(int $id): array
    {
        $this->success('获取成功', $this->audit->details($id));
    }
}
