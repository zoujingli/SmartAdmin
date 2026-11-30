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
use Hyperf\HttpServer\Annotation\PutMapping;
use Hyperf\HttpServer\Contract\RequestInterface;
use Library\CoreController;
use Library\Events\Annotation\Auth;
use Library\Events\Annotation\Logger;
use Library\Support\TenantContext;
use System\Model\SystemUser;
use System\Service\SystemUiConfigService;

/**
 * 客户业务端展示与默认 UI 样式配置。
 */
#[Controller(prefix: 'system/setting')]
#[Auth(name: '系统端展示配置', userModel: SystemUser::class)]
final class SettingController extends CoreController
{
    public function __construct(private readonly SystemUiConfigService $settings) {}

    #[GetMapping(path: 'info')]
    #[Auth(name: '读取系统端展示配置', type: Auth::CHECK, code: 'system.setting.index', userModel: SystemUser::class)]
    public function info(): array
    {
        $this->success('获取成功', $this->settings->getInfo(TenantContext::requireTenantId()));
    }

    #[PutMapping(path: 'info')]
    #[Auth(name: '保存系统端展示配置', type: Auth::CHECK, code: 'system.setting.save', userModel: SystemUser::class)]
    #[Logger(name: '保存系统端展示配置')]
    public function update(RequestInterface $request): array
    {
        $this->success('保存成功', $this->settings->updateInfo(
            TenantContext::requireTenantId(),
            $request->all(),
            (int)(user(SystemUser::class)?->id ?? 0)
        ));
    }

    #[PutMapping(path: 'reset')]
    #[Auth(name: '恢复系统端默认展示配置', type: Auth::CHECK, code: 'system.setting.save', userModel: SystemUser::class)]
    #[Logger(name: '恢复系统端默认展示配置')]
    public function reset(): array
    {
        $this->success('已恢复业务默认配置', $this->settings->resetInfo(
            TenantContext::requireTenantId(),
            (int)(user(SystemUser::class)?->id ?? 0)
        ));
    }
}
