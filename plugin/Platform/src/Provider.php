<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace Platform;

use Hyperf\Database\ConnectionResolverInterface;
use Library\Interfaces\NodeNameResolverInterface;
use Library\Interfaces\OperateLogWriterInterface;
use Library\Interfaces\ReleaseBootstrapInterface;
use Library\Interfaces\TenantRequestResolverInterface;
use Library\Interfaces\TenantWorkspaceInterface;
use Library\Support\WorkspaceConnectionResolver;
use Platform\Contract\ScheduledTaskExecutorInterface;
use Platform\Listener\PlatformProcessRegisterListener;
use Platform\Service\LogsActionService;
use Platform\Service\ManifestMenuService;
use Platform\Service\PlatformBootstrapService;
use Platform\Service\ScheduledTaskExecutor;
use Platform\Service\TenantDomainService;

/**
 * 平台管理插件装配。
 *
 * 负责注解扫描和平台运行期依赖。不注册菜单，也不处理客户业务。
 */
final class Provider
{
    /**
     * 注册 Platform 插件配置。
     *
     * 包含依赖绑定、公共能力元信息与注解扫描路径；菜单和模块目录统一由 plugin.json 声明。
     *
     * @return array<string, mixed>
     */
    public function __invoke(): array
    {
        return [
            'listeners' => [
                PlatformProcessRegisterListener::class,
            ],
            'dependencies' => [
                ConnectionResolverInterface::class => WorkspaceConnectionResolver::class,
                TenantWorkspaceInterface::class => Service\WorkspaceService::class,
                NodeNameResolverInterface::class => ManifestMenuService::class,
                OperateLogWriterInterface::class => LogsActionService::class,
                TenantRequestResolverInterface::class => TenantDomainService::class,
                ReleaseBootstrapInterface::class => PlatformBootstrapService::class,
                ScheduledTaskExecutorInterface::class => ScheduledTaskExecutor::class,
            ],
            'smart' => [
                'workspace_release' => Service\WorkspaceTaskService::class,
                'common_capabilities' => [
                    'auth' => ['name' => '认证鉴权', 'description' => 'JWT 登录、登录态校验、超级管理员短路控制。'],
                    'permission' => ['name' => '权限节点', 'description' => '@Auth 注解、platform_node 注册表与角色节点授权统一收口。'],
                    'menu' => ['name' => '菜单路由', 'description' => '各插件 plugin.json 清单、权限节点与运行路由树保持同一口径。'],
                    'scope' => ['name' => '数据范围', 'description' => '通过 ScopeProcessor 统一注入客户用户和部门的数据访问范围。'],
                    'cache' => ['name' => '缓存切换', 'description' => '统一基于 Hyperf Cache，默认 file，可在 redis、memory 等驱动间切换；生产推荐 redis。'],
                    'audit' => ['name' => '审计日志', 'description' => '通过 Logger 注解记录登录、查询和关键写操作。'],
                    'bootstrap' => ['name' => '重构基线', 'description' => '清单鉴权节点、角色绑定和管理员初始化由脚本统一处理。'],
                ],
            ],
            'annotations' => [
                'scan' => [
                    'paths' => [__DIR__],
                ],
            ],
        ];
    }
}
