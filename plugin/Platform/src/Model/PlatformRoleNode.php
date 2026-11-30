<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace Platform\Model;

use Carbon\Carbon;
use Hyperf\Database\Model\Relations\BelongsTo;
use Library\CoreModel;

/**
 * @property int $id 主键ID
 * @property int $role_id 角色ID
 * @property int $node_id 节点ID
 * @property Carbon $created_at 创建时间；NULL 表示未设置；应用时区
 * @property Carbon $updated_at 更新时间；NULL 表示未设置；应用时区
 * @property null|PlatformRole $role
 * @property null|PlatformNode $node
 */
final class PlatformRoleNode extends CoreModel
{
    /** 平台身份和授权关系只从治理库读取。 */
    protected ?string $connection = 'platform_control';

    protected ?string $table = 'platform_role_node';

    protected array $fillable = ['id', 'role_id', 'node_id', 'created_at', 'updated_at'];

    protected array $casts = ['id' => 'integer', 'role_id' => 'integer', 'node_id' => 'integer', 'created_at' => 'datetime', 'updated_at' => 'datetime'];

    /**
     * 关联角色。
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(PlatformRole::class, 'role_id', 'id');
    }

    /**
     * 关联权限节点。
     */
    public function node(): BelongsTo
    {
        return $this->belongsTo(PlatformNode::class, 'node_id', 'id');
    }
}
