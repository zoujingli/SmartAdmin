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
use Hyperf\HttpServer\Annotation\GetMapping;
use Hyperf\HttpServer\Annotation\PostMapping;
use Hyperf\HttpServer\Contract\RequestInterface;
use Library\CoreController;
use Library\Events\Annotation\Auth;
use Library\Events\Annotation\Logger;
use Platform\Service\OnlineUserService;

/** 平台在线会话管理接口。 */
#[Controller(prefix: 'platform/session')]
final class SessionController extends CoreController
{
    public function __construct(
        protected OnlineUserService $service
    ) {}

    /** 获取平台账号的在线会话分页。 */
    #[GetMapping(path: 'list')]
    #[Auth(name: '在线会话列表', type: Auth::CHECK, menu: true, code: 'platform.session.index')]
    public function index(RequestInterface $request): array
    {
        $this->success('获取成功', $this->service->getSessionPage($request->all()));
    }

    /** 撤销指定平台会话，并将目标账号写入操作日志响应摘要。 */
    #[PostMapping(path: 'revoke')]
    #[Auth(name: '撤销在线会话', type: Auth::CHECK, code: 'platform.session.revoke')]
    #[Logger(name: '撤销在线会话', code: 'platform.session.revoke', excludeFields: ['session_id'])]
    public function revoke(RequestInterface $request): array
    {
        $sessionId = trim((string)$request->input('session_id', ''));
        $this->success('在线会话已撤销', $this->service->revokeSession($sessionId));
    }
}
