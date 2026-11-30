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
use Hyperf\HttpServer\Contract\RequestInterface;
use Library\CoreController;
use Library\Events\Annotation\Auth;
use Platform\Service\ScheduledTaskLogService;

/**
 * 平台调度日志接口。
 *
 * 负责路由、参数读取和标准响应。不编写查询，也不决定业务状态。
 */
#[Auth(name: '定时任务日志')]
#[Controller(prefix: 'platform/scheduler/log')]
final class ScheduledTaskLogController extends CoreController
{
    public function __construct(
        protected ScheduledTaskLogService $service,
    ) {}

    #[GetMapping(path: 'index')]
    #[Auth(name: '定时任务日志列表', type: Auth::CHECK, menu: false, code: 'platform.scheduler.log.index')]
    public function index(RequestInterface $request): array
    {
        $this->success('获取成功', $this->service->getPageList($request->all()));
    }

    #[GetMapping(path: 'info/{id}')]
    #[Auth(name: '定时任务日志详情', type: Auth::CHECK, menu: false, code: 'platform.scheduler.log.index')]
    public function info(int $id): array
    {
        $this->respondFound($this->service->read($id));
    }
}
