<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace Platform\Contract;

/**
 * 平台控制端调用的客户业务账号治理合同。
 *
 * 业务账号的存储、登录态和权限规则由 System 实现，Platform 只编排平台路由。
 */
interface BusinessUserManagementInterface
{
    /** @return array{items:list<array<string,mixed>>,pageInfo:array<string,int>} */
    public function users(int $tenantId, array $params = []): array;

    /** @return array<string,mixed> */
    public function createUser(int $tenantId, array $data, int $operatorId): array;

    /** @return array<string,mixed> */
    public function grantSuperAdmin(int $tenantId, int $userId, int $operatorId): array;

    /** @return array<string,mixed> */
    public function revokeSuperAdmin(int $tenantId, int $userId, int $operatorId): array;

    /** @return array<string,mixed> */
    public function restore(int $tenantId, int $userId, int $operatorId): array;

    /** @return array<string,mixed> */
    public function resetPassword(int $tenantId, int $userId, string $password, int $operatorId): array;

    /** @return array{credential:string,expires_at:string,ttl:int,target:array<string,mixed>} */
    public function issueHandoff(int $tenantId, int $userId, int $platformUserId): array;
}
