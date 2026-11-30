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
use Library\CoreController;
use Library\Events\Annotation\Auth;
use Library\Support\TenantContext;
use System\Model\SystemUser;
use System\Service\SystemMenuService;

/**
 * 客户清单菜单接口。
 *
 * 负责路由、参数读取和标准响应。不编写查询，也不决定业务状态。
 */
#[Controller(prefix: 'system/menu')]
#[Auth(name: '读取系统清单菜单', userModel: SystemUser::class)]
final class MenuController extends CoreController
{
    public function __construct(
        private readonly SystemMenuService $menus,
    ) {}

    #[GetMapping(path: 'current')]
    #[Auth(name: '获取当前系统清单菜单', type: Auth::LOGIN, userModel: SystemUser::class)]
    public function current(): array
    {
        $this->success('获取成功', $this->menus->current(TenantContext::requireTenantId(), user(SystemUser::class)));
    }
}
