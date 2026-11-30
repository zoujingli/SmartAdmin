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
use Library\CoreController;
use Library\Events\Annotation\Auth;
use Platform\Service\PlatformRuntimeMonitorService;

/**
 * 平台运行监控接口。
 *
 * 负责路由、参数读取和标准响应。不编写查询，也不决定业务状态。
 */
#[Auth(name: '平台服务监控')]
#[Controller(prefix: 'platform/monitor')]
final class RuntimeMonitorController extends CoreController
{
    public function __construct(private readonly PlatformRuntimeMonitorService $service) {}

    #[GetMapping(path: 'index')]
    #[Auth(name: '读取平台服务监控', type: Auth::CHECK, menu: true, code: 'platform.monitor.index')]
    public function index(): array
    {
        $this->success('获取成功', $this->service->index());
    }

    #[GetMapping(path: 'about')]
    #[Auth(name: '读取平台系统信息', type: Auth::CHECK, menu: false, code: 'platform.monitor.index')]
    public function about(): array
    {
        $this->success('获取成功', $this->service->about());
    }
}
