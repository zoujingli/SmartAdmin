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
use Hyperf\Database\Model\SoftDeletes;
use Library\CoreModel;

/**
 * @property int $id 主键ID
 * @property string $name 配置名称；NULL 表示未设置
 * @property string $remark 备注；NULL 表示未设置
 * @property int $created_by 创建者用户 ID，0 表示初始化或系统任务；关联 platform_user.id；NULL 表示未设置
 * @property int $updated_by 最后更新者用户 ID，0 表示初始化或系统任务；关联 platform_user.id；NULL 表示未设置
 * @property Carbon $created_at 创建时间；NULL 表示未设置；应用时区
 * @property Carbon $updated_at 更新时间；NULL 表示未设置；应用时区
 * @property string $deleted_at 删除时间；NULL 表示未设置；应用时区
 * @property array $value 配置内容；NULL 表示未设置
 */
final class PlatformData extends CoreModel
{
    use SoftDeletes;

    protected array $fillable = ['id', 'name', 'value', 'remark', 'created_by', 'updated_by', 'created_at', 'updated_at', 'deleted_at'];

    protected array $logRules = [
        'name' => '系统配置',
        'title' => 'name',
        'ignore' => ['value'],
        'fields' => [
            'name' => '配置名称',
            'remark' => '备注',
        ],
    ];

    /**
     * 获取数据时转为数组.
     */
    public function getValueAttribute(string $value): array
    {
        return $this->_toArray($value);
    }

    /**
     * 保存数据时转为JSON.
     */
    public function setValueAttribute(mixed $value): void
    {
        $this->_toJson($value, 'value');
    }
}
