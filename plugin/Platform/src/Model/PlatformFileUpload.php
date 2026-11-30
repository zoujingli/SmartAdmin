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
use Library\CoreModel;

/**
 * @property int $id 主键ID
 * @property string $identity_type 归属身份域，platform 平台、system 业务、anonymous 未认证事件
 * @property string $session_id 上传会话编号
 * @property string $scene 上传场景(image图片,file文件,video视频或业务自定义)
 * @property string $driver 上传通道(local本地,oss阿里云OSS,qiniu七牛云,cos腾讯云COS,alist AList)
 * @property string $transport 上传方式(relay-single服务端单文件,relay-chunk服务端分片,direct-single客户端直传,direct-multipart客户端分片直传)
 * @property string $status 会话状态(initialized初始化,uploading上传中,aborted已中止)
 * @property string $origin_name 原始文件名
 * @property string $suffix 文件后缀；NULL 表示未设置
 * @property string $mime_type MIME 类型；NULL 表示未设置
 * @property int $size_byte 文件大小(字节)
 * @property string $hash 文件哈希；NULL 表示未设置
 * @property string $object_name 对象文件名
 * @property string $storage_path 对象路径
 * @property string $upload_id OSS Multipart Upload ID；NULL 表示未设置
 * @property int $part_size 分片大小(字节)
 * @property int $part_count 分片数量
 * @property string $parts 分片状态 JSON；NULL 表示未设置
 * @property string $complete_token 完成令牌
 * @property int $file_id 完成后的文件ID；NULL 表示未设置
 * @property string $expired_at 过期时间；NULL 表示未设置；应用时区
 * @property string $completed_at 完成时间；NULL 表示未设置；应用时区
 * @property string $aborted_at 中止时间；NULL 表示未设置；应用时区
 * @property int $created_by 创建者用户 ID，0 表示初始化或系统任务；身份域见 identity_type；NULL 表示未设置
 * @property int $updated_by 最后更新者用户 ID，0 表示初始化或系统任务；身份域见 identity_type；NULL 表示未设置
 * @property Carbon $created_at 创建时间；NULL 表示未设置；应用时区
 * @property Carbon $updated_at 更新时间；NULL 表示未设置；应用时区
 * @property int $tenant_id 客户 ID；identity_type=platform/anonymous 时为 0，system 时必须为正数
 */
final class PlatformFileUpload extends CoreModel
{
    protected array $fillable = ['id', 'identity_type', 'session_id', 'scene', 'driver', 'transport', 'status', 'origin_name', 'suffix', 'mime_type', 'size_byte', 'hash', 'object_name', 'storage_path', 'upload_id', 'part_size', 'part_count', 'parts', 'complete_token', 'file_id', 'expired_at', 'completed_at', 'aborted_at', 'created_by', 'updated_by', 'created_at', 'updated_at', 'tenant_id'];

    protected array $casts = ['id' => 'integer', 'size_byte' => 'integer', 'part_size' => 'integer', 'part_count' => 'integer', 'file_id' => 'integer', 'created_by' => 'integer', 'updated_by' => 'integer', 'created_at' => 'datetime', 'updated_at' => 'datetime', 'tenant_id' => 'integer'];
}
