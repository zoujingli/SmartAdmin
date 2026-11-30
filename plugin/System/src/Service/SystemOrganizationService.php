<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace System\Service;

use Hyperf\DbConnection\Db;
use Library\Constants\Status;
use Library\CoreMapper;
use Library\Exception\ErrorResponseException;
use Library\Support\TenantContext;
use System\Mapper\SystemDeptMapper;
use System\Mapper\SystemPostMapper;
use System\Model\SystemDept;

/** 客户内组织管理；查询范围、事务和层级约束覆盖列表、选项及所有写入口。 */
final class SystemOrganizationService
{
    public function __construct(private SystemDeptMapper $depts, private SystemPostMapper $posts, private SystemAuthorizationService $authorization) {}

    public function listDepts(array $params = []): array
    {
        return $this->depts->getPageList($params);
    }

    public function deptOptions(): array
    {
        return $this->depts->getDataList(['status' => Status::ENABLED])['items'];
    }

    public function listPosts(array $params = []): array
    {
        return $this->posts->getPageList($params);
    }

    public function postOptions(): array
    {
        return $this->posts->getDataList(['status' => Status::ENABLED])['items'];
    }

    public function saveDept(int $id, array $data, int $operatorId): array
    {
        return $this->saveOrganization($this->depts, $id, $data);
    }

    public function savePost(int $id, array $data, int $operatorId): array
    {
        return $this->saveOrganization($this->posts, $id, $data);
    }

    public function deleteDept(int $id): bool
    {
        return $this->deleteOrganization($this->depts, $id, 'system_user_dept', 'dept_id');
    }

    public function deletePost(int $id): bool
    {
        return $this->deleteOrganization($this->posts, $id, 'system_user_post', 'post_id');
    }

    private function saveOrganization(CoreMapper $mapper, int $id, array $data): array
    {
        $operator = $this->authorization->operator();
        return Db::transaction(function () use ($mapper, $id, $data, $operator): array {
            $this->authorization->lockTenant();
            if (isset($data['tenant_id']) && (int)$data['tenant_id'] !== $operator->tenantId()) {
                throw new ErrorResponseException('请求客户与业务身份不一致');
            }
            $model = $id > 0 ? $mapper->read($id) : null;
            if ($id > 0 && !$model) {
                throw new ErrorResponseException('组织记录不存在或无权限操作');
            }
            $payload = _vali([
                'code.required' => '组织编码不能为空', 'code.max:80' => '组织编码最多 80 位',
                'name.required' => '组织名称不能为空', 'name.max:100' => '组织名称最多 100 位',
                'sort.integer' => '排序必须为整数', 'sort.default' => 0,
                'status.in:0,1' => '状态值错误', 'status.default' => Status::ENABLED,
                'pid.integer' => '上级部门必须为整数', 'pid.min:0' => '上级部门无效', 'pid.default' => 0,
                'remark.max:255' => '备注最多 255 位',
            ], $data);
            $class = $mapper->getModel()::class;
            if ($class::query()->where('code', $payload['code'])->where('id', '!=', $id)->exists()) {
                throw new ErrorResponseException('组织编码已存在');
            }
            if ($mapper instanceof SystemDeptMapper) {
                $seen = [$id];
                $parentId = (int)$payload['pid'];
                while ($parentId > 0) {
                    if (in_array($parentId, $seen, true)) {
                        throw new ErrorResponseException('部门上级不能指向自身或下级部门');
                    }
                    $seen[] = $parentId;
                    $parent = $this->depts->read($parentId);
                    if (!$parent) {
                        throw new ErrorResponseException('上级部门不存在或无权限访问');
                    }
                    $parentId = (int)$parent->pid;
                }
            } else {
                unset($payload['pid']);
            }
            $payload['updated_by'] = $operator->getId();
            if ($model) {
                $model->update($payload);
            } else {
                $payload['tenant_id'] = $operator->tenantId();
                $payload['created_by'] = $operator->getId();
                $model = $class::query()->create($payload);
            }
            return $model->fresh()->toArray();
        });
    }

    private function deleteOrganization(CoreMapper $mapper, int $id, string $relationTable, string $relationField): bool
    {
        return Db::transaction(function () use ($mapper, $id, $relationTable, $relationField): bool {
            $this->authorization->lockTenant();
            $model = $mapper->read($id);
            if (!$model) {
                throw new ErrorResponseException('组织记录不存在或无权限操作');
            }
            if ($mapper instanceof SystemDeptMapper && SystemDept::query()->where('pid', $id)->exists()) {
                throw new ErrorResponseException('请先处理下级部门');
            }
            if (Db::table($relationTable)->where('tenant_id', TenantContext::requireTenantId())->where($relationField, $id)->exists()) {
                throw new ErrorResponseException('组织仍有关联用户');
            }
            return (bool)$model->delete();
        });
    }
}
