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
use Hyperf\HttpServer\Annotation\PutMapping;
use Hyperf\HttpServer\Contract\RequestInterface;
use Library\CoreController;
use Library\Events\Annotation\Auth;
use Library\Events\Annotation\Logger;
use Platform\Service\OverviewService;

/**
 * 平台概览接口。
 *
 * 负责路由、参数读取和标准响应。不编写查询，也不决定业务状态。
 */
#[Auth(name: '平台概览管理')]
#[Controller(prefix: 'platform/overview')]
final class OverviewController extends CoreController
{
    /**
     * @param OverviewService $service 平台概览服务
     */
    public function __construct(
        protected OverviewService $service
    ) {}

    /**
     * 获取平台统计概览数据。
     */
    #[GetMapping(path: 'index')]
    #[Auth(name: '平台概览统计', type: Auth::CHECK, menu: true, code: 'platform.overview.index')]
    public function index(): array
    {
        $this->success('获取成功', $this->service->getStatistics());
    }

    /**
     * 获取系统运行信息。
     */
    #[GetMapping(path: 'info')]
    #[Auth(name: '系统信息', type: Auth::CHECK, menu: false, code: 'platform.overview.index')]
    public function info(): array
    {
        $this->success('获取成功', $this->service->getPlatformInfo());
    }

    /**
     * 获取系统配置快照。
     */
    #[GetMapping(path: 'config')]
    #[Auth(name: '系统配置', type: Auth::CHECK, menu: false, code: 'platform.overview.index')]
    public function config(): array
    {
        $this->success('获取成功', $this->service->getConfig());
    }

    /**
     * 获取系统模块能力信息。
     */
    #[GetMapping(path: 'capabilities')]
    #[Auth(name: '系统模块能力概览', type: Auth::CHECK, menu: false, code: 'platform.overview.index')]
    public function capabilities(): array
    {
        $this->success('获取成功', $this->service->getCapabilities());
    }

    /**
     * 获取工作台待办数据。
     */
    #[GetMapping(path: 'todos')]
    #[Auth(name: '工作台待办', type: Auth::CHECK, menu: false, code: 'platform.overview.index')]
    public function todos(): array
    {
        $this->success('获取成功', $this->service->getWorkbenchTodos());
    }

    /**
     * 获取界面 UI 元数据。
     */
    #[GetMapping(path: 'ui-meta')]
    #[Auth(name: '系统界面元信息', type: Auth::LOGIN)]
    public function uiMeta(): array
    {
        // 此入口供控制端配置保存后重新读取，业务端使用自己的 /system/auth/ui-meta。
        $this->success('获取成功', $this->service->getUiMeta());
    }

    /**
     * 清理系统业务缓存。
     */
    #[PostMapping(path: 'clear-cache')]
    #[Auth(name: '清理业务缓存', type: Auth::LOGIN, menu: false)]
    #[Logger(name: '清理业务缓存')]
    public function clearCache(): array
    {
        $this->success('清理成功', $this->service->clearCache());
    }

    /**
     * 更新系统配置。
     */
    #[PutMapping(path: 'config')]
    #[Auth(name: '更新系统配置', type: Auth::CHECK, menu: false, code: 'platform.overview.save')]
    #[Logger(name: '更新系统配置')]
    public function updateConfig(RequestInterface $request): array
    {
        $this->success('更新成功', $this->service->updateConfig($request->all()));
    }
}
