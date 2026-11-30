<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace Platform\Support\Scheduler;

use Library\Exception\ErrorResponseException;
use Platform\Annotation\ScheduledTaskOwner;
use Platform\Contract\ScheduledTaskOwnerResolverInterface;

#[ScheduledTaskOwner(
    ownerPlugin: 'platform',
    ownerType: 'platform',
    name: '系统任务',
    description: 'Platform 内置任务固定归属。'
)]
/**
 * 平台调度任务归属。
 *
 * 解析平台内置任务的所有者。不执行任务本身。
 */
final class PlatformScheduledTaskOwnerResolver implements ScheduledTaskOwnerResolverInterface
{
    public function type(): ScheduledTaskOwnerType
    {
        return new ScheduledTaskOwnerType('platform', 'platform', '系统任务', 'Platform 内置任务固定归属。');
    }

    public function options(array $params = []): array
    {
        return [
            'items' => [
                $this->resolve(0)->toArray(),
            ],
            'pageInfo' => [
                'total' => 1,
                'totalPage' => 1,
                'currentPage' => 1,
            ],
        ];
    }

    public function resolve(int $ownerId, array $payload = []): ScheduledTaskOwnerOption
    {
        if ($ownerId !== 0) {
            throw new ErrorResponseException('系统任务归属资源无效');
        }

        return new ScheduledTaskOwnerOption('platform', 'platform', 0, '系统任务');
    }
}
