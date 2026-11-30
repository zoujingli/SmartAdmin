<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace Platform\Support\Scheduler\Task;

use Library\Events\Processor\AuthProcessor;
use Platform\Annotation\ScheduledTask;
use Platform\Contract\ScheduledTaskHandlerInterface;
use Platform\Service\AuthCacheService;
use Platform\Service\OnlineUserService;
use Platform\Service\UserService;
use Platform\Support\Scheduler\ScheduledTaskContext;
use Psr\SimpleCache\CacheInterface;

#[ScheduledTask(
    code: 'platform.cache.clear',
    name: '清理系统缓存',
    description: '清理权限、用户快照、在线索引和通用缓存。',
    group: 'platform',
    timeout: 600
)]
/**
 * 平台缓存清理任务。
 *
 * 清理运行缓存。不删除业务记录。
 */
final class PlatformCacheClearTask implements ScheduledTaskHandlerInterface
{
    public function __construct(
        private readonly CacheInterface $cache,
        private readonly AuthCacheService $authCache,
        private readonly UserService $users,
        private readonly OnlineUserService $onlineUsers,
    ) {}

    public function handle(ScheduledTaskContext $context): array
    {
        $deep = (bool)($context->params['deep'] ?? false);
        $this->authCache->bumpGlobalVersion();
        $this->users->clearAllUserListSnapshots();
        $this->onlineUsers->clearAll();
        AuthProcessor::clearCache();
        $cacheCleared = $deep ? $this->cache->clear() : null;

        return [
            'deep' => $deep,
            'cache_cleared' => $cacheCleared,
            'items' => [
                'permission_global_version',
                'user_list_snapshot_global_version',
                'online_user_index',
                'auth_annotation_runtime_cache',
            ],
        ];
    }
}
