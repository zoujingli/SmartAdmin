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
use Hyperf\HttpServer\Annotation\PutMapping;
use Hyperf\HttpServer\Contract\RequestInterface;
use Library\CoreController;
use Library\Events\Annotation\Auth;
use Library\Events\Annotation\Logger;
use Platform\Service\SettingService;

/**
 * 平台设置接口。
 *
 * 负责路由、参数读取和标准响应。不编写查询，也不决定业务状态。
 */
#[Auth(name: '系统参数管理')]
#[Controller(prefix: 'platform/setting')]
final class SettingController extends CoreController
{
    /**
     * @param SettingService $service 系统参数服务
     */
    public function __construct(
        protected SettingService $service
    ) {}

    /**
     * 获取系统参数。
     */
    #[GetMapping(path: 'info')]
    #[Auth(name: '系统参数', type: Auth::CHECK, menu: true, code: 'platform.setting.index')]
    public function info(): array
    {
        $this->success('获取成功', $this->service->getInfo());
    }

    /**
     * 更新系统参数。
     */
    #[PutMapping(path: 'info')]
    #[Auth(name: '保存系统参数', type: Auth::CHECK, menu: false, code: 'platform.setting.save')]
    #[Logger(name: '保存系统参数')]
    public function update(RequestInterface $request): array
    {
        $this->success('保存成功', $this->service->updateInfo($request->all()));
    }

    /** 只重置控制端展示配置，不读取或修改客户配置。 */
    #[PutMapping(path: 'reset')]
    #[Auth(name: '恢复控制端默认配置', type: Auth::CHECK, menu: false, code: 'platform.setting.save')]
    #[Logger(name: '恢复控制端默认配置')]
    public function reset(): array
    {
        $this->success('已恢复控制端默认配置', $this->service->resetInfo());
    }
}
