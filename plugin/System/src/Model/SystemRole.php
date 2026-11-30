<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace System\Model;

use Carbon\Carbon;
use Hyperf\Database\Model\Collection;
use Hyperf\Database\Model\Relations\BelongsToMany;
use Hyperf\Database\Model\SoftDeletes;
use Library\Constants\DataScope;
use Library\Constants\Status;
use Library\CoreModel;
use Library\Exception\ErrorResponseException;
use Platform\Model\PlatformNode;
use System\Support\SystemPermissionCatalog;

/**
 * @property int $id 主键ID
 * @property int $tenant_id 所属业务客户 ID，关联 system_tenant.id，必须为正数
 * @property string $code 角色编码
 * @property string $name 角色名称
 * @property int $scope 数据范围(1全部,2本部门,3部门及下级,4仅本人)
 * @property int $sort 排序权重
 * @property int $status 状态(1启用,0禁用)
 * @property string $remark 备注；NULL 表示未设置
 * @property int $created_by 创建者用户 ID，0 表示初始化或系统任务；关联 system_user.id
 * @property int $updated_by 最后更新者用户 ID，0 表示初始化或系统任务；关联 system_user.id
 * @property Carbon $created_at 创建时间；NULL 表示未设置；应用时区
 * @property Carbon $updated_at 更新时间；NULL 表示未设置；应用时区
 * @property string $deleted_at 软删除时间；NULL 表示未设置；应用时区
 * @property string $scope_text
 * @property string $status_text
 * @property null|Collection|SystemUser[] $users
 * @property null|Collection|PlatformNode[] $nodes
 */
final class SystemRole extends CoreModel
{
    use SoftDeletes;

    protected ?string $table = 'system_role';

    protected array $fillable = ['id', 'tenant_id', 'code', 'name', 'scope', 'sort', 'status', 'remark', 'created_by', 'updated_by', 'created_at', 'updated_at', 'deleted_at'];

    protected array $casts = ['id' => 'integer', 'tenant_id' => 'integer', 'scope' => 'integer', 'sort' => 'integer', 'status' => 'integer', 'created_by' => 'integer', 'updated_by' => 'integer', 'created_at' => 'datetime', 'updated_at' => 'datetime'];

    /** @return BelongsToMany<SystemUser> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(SystemUser::class, 'system_user_role', 'role_id', 'user_id')
            ->withPivot('tenant_id')
            ->wherePivot('tenant_id', (int)$this->tenant_id);
    }

    /** @return BelongsToMany<PlatformNode> */
    public function nodes(): BelongsToMany
    {
        return $this->belongsToMany(PlatformNode::class, 'system_role_node', 'role_id', 'node_id')
            ->withPivot('tenant_id')
            ->wherePivot('tenant_id', (int)$this->tenant_id);
    }

    /** @return array<int, string> */
    public function getPermissionNodes(): array
    {
        // 角色授权关系带有客户条件，批量预加载时关系实例无法安全绑定每个角色的 tenant_id；
        // 这里始终按当前角色单独查询，避免预加载集合错误为空而在编辑表单中误清授权。
        $nodes = $this->nodes()->where('platform_node.status', Status::ENABLED)->get();

        $permissions = $nodes
            ->filter(static fn (PlatformNode $node): bool => Status::isEnabled((int)$node->status))
            ->pluck('node')
            ->map(static fn (mixed $node): string => (string)$node)
            ->filter(static fn (string $node): bool => SystemPermissionCatalog::has($node))
            ->values()
            ->toArray();

        // 历史角色可能只保存了按钮节点，读取时补齐当前清单中的页面祖先，保证运行菜单和鉴权入口完整。
        return SystemPermissionCatalog::withAncestors($permissions);
    }

    /** @param array<int, string> $nodes */
    public function assignPermissionNodes(array $nodes): void
    {
        $nodes = array_values(array_unique(array_filter(array_map(
            static fn (mixed $node): string => trim((string)$node),
            $nodes,
        ))));
        $nodes = SystemPermissionCatalog::withAncestors($nodes);
        if ($nodes === []) {
            $this->nodes()->sync([]);
            return;
        }

        $valid = array_fill_keys(SystemPermissionCatalog::nodeCodes(), true);
        $missing = array_values(array_filter($nodes, static fn (string $node): bool => !isset($valid[$node])));
        if ($missing !== []) {
            throw new ErrorResponseException('存在未注册或未关联菜单的业务权限节点：' . implode('、', $missing));
        }
        $rows = PlatformNode::query()->whereIn('node', $nodes)->where('status', Status::ENABLED)->get(['id', 'node'])->keyBy('node');
        $missing = array_values(array_filter($nodes, static fn (string $node): bool => !$rows->has($node)));
        if ($missing !== []) {
            throw new \RuntimeException('存在未注册或已停用的业务权限节点：' . implode('、', $missing));
        }

        $pivot = [];
        foreach ($nodes as $node) {
            $pivot[(int)$rows->get($node)->id] = ['tenant_id' => (int)$this->tenant_id];
        }
        $this->nodes()->sync($pivot);
    }

    public function getScopeTextAttribute(): string
    {
        return DataScope::getText((int)$this->scope);
    }

    public function getStatusTextAttribute(): string
    {
        return Status::getText((int)$this->status);
    }
}
