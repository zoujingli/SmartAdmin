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
 * @property string $remark 备注；NULL 表示未设置
 * @property int $created_by 创建者用户 ID，0 表示初始化或系统任务；关联 platform_user.id；NULL 表示未设置
 * @property int $updated_by 最后更新者用户 ID，0 表示初始化或系统任务；关联 platform_user.id；NULL 表示未设置
 * @property Carbon $created_at 创建时间；NULL 表示未设置；应用时区
 * @property Carbon $updated_at 更新时间；NULL 表示未设置；应用时区
 * @property string $deleted_at 删除时间；NULL 表示未设置；应用时区
 * @property array $value 上传通道配置；NULL 表示未设置
 */
final class PlatformUploadConfig extends CoreModel
{
    use SoftDeletes;

    // 治理与平台身份始终使用公共库。
    protected ?string $connection = 'platform_control';

    protected ?string $table = 'platform_upload_config';

    protected array $fillable = ['id', 'value', 'remark', 'created_by', 'updated_by', 'created_at', 'updated_at', 'deleted_at'];

    protected array $casts = ['id' => 'integer', 'created_by' => 'integer', 'updated_by' => 'integer', 'created_at' => 'datetime', 'updated_at' => 'datetime'];

    protected array $logRules = [
        'name' => '上传通道配置',
        'title' => 'remark',
        'ignore' => ['value'],
        'fields' => [
            'remark' => '备注',
        ],
    ];

    /**
     * 获取数据时转为数组。
     */
    public function getValueAttribute(string $value): array
    {
        return $this->_toArray($value);
    }

    /**
     * 保存数据时转为 JSON。
     */
    public function setValueAttribute(mixed $value): void
    {
        $this->_toJson($value, 'value');
    }
}
