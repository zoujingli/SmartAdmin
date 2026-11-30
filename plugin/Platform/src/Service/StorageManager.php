<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace Platform\Service;

use Library\Exception\ErrorResponseException;
use Platform\Contract\StorageInterface;
use Platform\Support\Storage\AlistStorage;
use Platform\Support\Storage\CosStorage;
use Platform\Support\Storage\LocalStorage;
use Platform\Support\Storage\OssStorage;
use Platform\Support\Storage\QiniuStorage;
use Platform\Support\UploadDriver;

/**
 * 存储驱动选择。
 *
 * 按配置取出当前存储实现。不保存文件记录。
 */
final class StorageManager
{
    /**
     * @param UploadConfigService $config 上传配置服务
     */
    public function __construct(
        private UploadConfigService $config,
    ) {}

    /**
     * 获取指定驱动的存储实例。
     */
    public function driver(?string $driver = null): StorageInterface
    {
        $driver ??= $this->config->getActiveUploadMode();
        return $this->makeDriver($driver, $this->config->getCommonConfig());
    }

    /**
     * 生成下载链接（下载场景强制使用完整 URL 输出）。
     */
    public function downloadUrl(string $driver, string $name, ?string $attname = null): string
    {
        $common = $this->config->getCommonConfig();
        if (($common['link_type'] ?? null) === UploadDriver::LINK_TYPE_STORAGE_PATH) {
            $common['link_type'] = UploadDriver::LINK_TYPE_FULL_URL;
        }

        return $this->makeDriver($driver, $common)->url($name, false, $attname);
    }

    /**
     * @param array<string, mixed> $common
     */
    private function makeDriver(string $driver, array $common): StorageInterface
    {
        return match ($driver) {
            UploadDriver::DRIVER_LOCAL => new LocalStorage(array_merge(
                $this->config->getDriverConfig($driver),
                ['root' => $this->config->getLocalStorageRoot()]
            ), $common),
            UploadDriver::DRIVER_OSS => new OssStorage($this->config->getDriverConfig($driver, true), $common),
            UploadDriver::DRIVER_QINIU => new QiniuStorage($this->config->getDriverConfig($driver, true), $common),
            UploadDriver::DRIVER_COS => new CosStorage($this->config->getDriverConfig($driver, true), $common),
            UploadDriver::DRIVER_ALIST => new AlistStorage($this->config->getDriverConfig($driver, true), $common),
            default => throw new ErrorResponseException(sprintf('不支持的上传通道 %s', $driver)),
        };
    }
}
