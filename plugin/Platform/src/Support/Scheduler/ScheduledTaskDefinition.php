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
use Library\Interfaces\RbacUserInterface;
use Library\Support\BackgroundIdentity;
use Platform\Annotation\ScheduledTask;
use Platform\Model\PlatformUser;

/**
 * 注解任务定义快照。
 */
final readonly class ScheduledTaskDefinition
{
    public function __construct(
        public string $code,
        public string $name,
        public string $description,
        public string $group,
        public string $ownerPlugin,
        public int $timeout,
        public string $handler,
        public string $userModel = PlatformUser::class,
        public string $permission = 'platform.scheduler.task.run',
        public bool $local = false,
    ) {}

    public static function fromAnnotation(string $handler, ScheduledTask $annotation): self
    {
        return new self(
            code: $annotation->code,
            name: $annotation->name,
            description: $annotation->description,
            group: $annotation->group,
            ownerPlugin: $annotation->ownerPlugin,
            timeout: max(1, $annotation->timeout),
            handler: $handler,
            userModel: $annotation->userModel,
            permission: $annotation->permission,
            local: $annotation->local,
        );
    }

    /** 身份模型及运行权限来自源码注册表，禁止由计划参数指定执行账号或平台旁路。 */
    public function captureIdentity(): array
    {
        $user = user($this->userModel);
        if (!$user instanceof RbacUserInterface || !$user->isAvailable() || !$user->hasPermission($this->permission)
            || $user->identityDomain() !== ($this->ownerPlugin === 'platform' ? 'platform' : 'system')) {
            throw new ErrorResponseException('当前账号无权配置或执行此任务');
        }
        return BackgroundIdentity::capture($user) + ['identity_type' => $user->identityDomain()];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'code' => $this->code,
            'name' => $this->name,
            'description' => $this->description,
            'group' => $this->group,
            'owner_plugin' => $this->ownerPlugin,
            'timeout' => $this->timeout,
        ];
    }
}
