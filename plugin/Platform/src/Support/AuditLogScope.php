<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace Platform\Support;

use Hyperf\Database\Model\Builder;
use Library\Constants\DataField;
use Library\Constants\System;
use Platform\Model\PlatformUser;

/**
 * 操作审计日志范围。
 *
 * 操作日志 action 与变更日志 change 必须保持同一可见性：平台超级管理员查看完整审计链，
 * 普通平台账号沿用平台控制面权限；业务审计由 System 身份和客户数据范围单独约束。
 */
final class AuditLogScope
{
    public static function apply(Builder $query, bool $isScope): Builder
    {
        if (!$isScope || self::isPlatformSuperUser()) {
            return $query->withoutGlobalScope(DataField::TENANT);
        }

        return $query;
    }

    public static function isPlatformSuperUser(): bool
    {
        try {
            $user = user(PlatformUser::class);
        } catch (\Throwable) {
            return false;
        }

        return $user instanceof PlatformUser
            && $user->isSuper()
            && (int)$user->getId() === System::getSuperId();
    }
}
