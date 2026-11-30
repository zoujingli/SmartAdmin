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
 * @property string $identity_type 归属身份域，platform 平台、system 业务、anonymous 未认证事件
 * @property string $scene 上传场景(image图片,file文件,video视频或业务自定义)；NULL 表示未设置
 * @property string $driver 上传通道(local本地,oss阿里云OSS,qiniu七牛云,cos腾讯云COS,alist AList)；NULL 表示未设置
 * @property string $url 文件地址；NULL 表示未设置
 * @property string $hash 文件哈希；NULL 表示未设置
 * @property string $suffix 文件后缀；NULL 表示未设置
 * @property int $storage_mode 存储方式(1本地,2阿里云OSS,3七牛云,4腾讯云COS,5Alist)；NULL 表示未设置
 * @property string $origin_name 原始文件名；NULL 表示未设置
 * @property string $object_name 存储文件名；NULL 表示未设置
 * @property string $storage_path 存储路径；NULL 表示未设置
 * @property string $mime_type MIME类型；NULL 表示未设置
 * @property int $size_byte 文件大小(字节)；NULL 表示未设置
 * @property string $size_info 文件大小描述；NULL 表示未设置
 * @property string $remark 备注；NULL 表示未设置
 * @property int $created_by 创建者用户 ID，0 表示初始化或系统任务；身份域见 identity_type；NULL 表示未设置
 * @property int $updated_by 最后更新者用户 ID，0 表示初始化或系统任务；身份域见 identity_type；NULL 表示未设置
 * @property Carbon $created_at 创建时间；NULL 表示未设置；应用时区
 * @property Carbon $updated_at 更新时间；NULL 表示未设置；应用时区
 * @property string $deleted_at 删除时间；NULL 表示未设置；应用时区
 * @property int $tenant_id 客户 ID；identity_type=platform/anonymous 时为 0，system 时必须为正数
 */
final class PlatformFile extends CoreModel
{
    use SoftDeletes;

    public const STORAGE_MODE_LOCAL = 1;

    public const STORAGE_MODE_OSS = 2;

    public const STORAGE_MODE_QINIU = 3;

    public const STORAGE_MODE_COS = 4;

    public const STORAGE_MODE_ALIST = 5;

    protected array $fillable = ['id', 'identity_type', 'scene', 'driver', 'url', 'hash', 'suffix', 'storage_mode', 'origin_name', 'object_name', 'storage_path', 'mime_type', 'size_byte', 'size_info', 'remark', 'created_by', 'updated_by', 'created_at', 'updated_at', 'deleted_at', 'tenant_id'];

    protected array $casts = ['id' => 'integer', 'storage_mode' => 'integer', 'size_byte' => 'integer', 'created_by' => 'integer', 'updated_by' => 'integer', 'created_at' => 'datetime', 'updated_at' => 'datetime', 'tenant_id' => 'integer'];

    protected array $logRules = [
        'name' => '系统文件',
        'title' => 'origin_name',
        'fields' => [
            'scene' => '业务场景',
            'driver' => '存储驱动',
            'url' => '文件地址',
            'hash' => '文件哈希',
            'suffix' => '文件后缀',
            'storage_mode' => [
                'name' => '存储方式',
                'values' => [
                    self::STORAGE_MODE_LOCAL => '本地',
                    self::STORAGE_MODE_OSS => '阿里云OSS',
                    self::STORAGE_MODE_QINIU => '七牛云',
                    self::STORAGE_MODE_COS => '腾讯云COS',
                    self::STORAGE_MODE_ALIST => 'Alist',
                ],
            ],
            'origin_name' => '原始文件名',
            'object_name' => '存储文件名',
            'storage_path' => '存储路径',
            'mime_type' => 'MIME类型',
            'size_byte' => ['name' => '文件大小', 'unit' => '字节'],
            'size_info' => '文件大小描述',
            'remark' => '备注',
        ],
    ];
}
