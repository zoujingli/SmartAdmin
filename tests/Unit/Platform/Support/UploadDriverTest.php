<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace Tests\Unit\Platform\Support;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Platform\Support\Storage\CosStorage;
use Platform\Support\Storage\OssStorage;
use Platform\Support\Storage\QiniuStorage;
use Platform\Support\UploadDriver;

/**
 * @internal
 */
#[CoversClass(UploadDriver::class)]
final class UploadDriverTest extends TestCase
{
    public function testNormalizeRuntimeConfigFallsBackToLocalWhenOssIsIncomplete(): void
    {
        $config = UploadDriver::defaultConfig();
        $config['active_mode'] = UploadDriver::DRIVER_OSS;
        $config['drivers']['oss']['enabled'] = true;
        $config['drivers']['oss']['region'] = 'cn-hangzhou';
        $config['drivers']['oss']['endpoint'] = 'oss-cn-hangzhou.aliyuncs.com';
        $config['drivers']['oss']['bucket'] = 'demo-bucket';
        $config['drivers']['oss']['domain'] = 'demo-bucket.oss-cn-hangzhou.aliyuncs.com';

        $normalized = UploadDriver::normalizeRuntimeConfig($config);

        $this->assertSame(UploadDriver::DRIVER_LOCAL, $normalized['active_mode']);
        $this->assertFalse($normalized['drivers']['oss']['enabled']);
        $this->assertTrue($normalized['drivers']['local']['enabled']);
    }

    public function testNormalizeRuntimeConfigKeepsConfiguredOssActive(): void
    {
        $config = UploadDriver::defaultConfig();
        $config['active_mode'] = UploadDriver::DRIVER_OSS;
        $config['drivers']['oss']['enabled'] = true;
        $config['drivers']['oss']['region'] = 'cn-hangzhou';
        $config['drivers']['oss']['endpoint'] = 'oss-cn-hangzhou.aliyuncs.com';
        $config['drivers']['oss']['bucket'] = 'demo-bucket';
        $config['drivers']['oss']['domain'] = 'demo-bucket.oss-cn-hangzhou.aliyuncs.com';
        $config['drivers']['oss']['access_id_encrypted'] = 'encoded-access-id';
        $config['drivers']['oss']['access_secret_encrypted'] = 'encoded-access-secret';

        $normalized = UploadDriver::normalizeRuntimeConfig($config);

        $this->assertSame(UploadDriver::DRIVER_OSS, $normalized['active_mode']);
        $this->assertTrue($normalized['drivers']['oss']['enabled']);
    }

    public function testExpandedCloudRegionListsAreAvailable(): void
    {
        $this->assertSame('oss-cn-hangzhou.aliyuncs.com', OssStorage::suggestedEndpoint('cn-hangzhou'));
        $this->assertContains('cn-east-2', array_column(QiniuStorage::region(), 'value'));
        $this->assertContains('eu-frankfurt', array_column(CosStorage::region(), 'value'));
    }

    public function testNormalizeAllowExtsRemovesSpacesAndDuplicates(): void
    {
        $this->assertSame('png,jpg,rar', UploadDriver::normalizeAllowExts(' png, JPG ,rar,png '));
    }

    #[DataProvider('configuredDocumentProvider')]
    public function testConfiguredDocumentsAreNotRejectedByFileCategory(string $suffix, string $mimeType): void
    {
        // 复现后台已经配置后缀、上传预检却被固定 file 分类名单拒绝的真实路径。
        $common = ['allow_exts' => 'txt,' . $suffix];
        $this->assertContains($suffix, UploadDriver::allowedExtensions($common));
        $category = UploadDriver::resolveCategory('file', $mimeType, $suffix);
        $this->assertTrue(UploadDriver::isCategoryExtensionAllowed($category, $suffix));
        $this->assertNotContains($suffix, UploadDriver::allowedExtensions(['allow_exts' => 'txt']));
    }

    public static function configuredDocumentProvider(): array
    {
        return [
            'HTML' => ['html', 'text/html'],
            'Markdown' => ['md', 'text/markdown'],
            'Markdown 长后缀' => ['markdown', 'text/plain'],
            '自定义业务附件' => ['drawio', 'application/xml'],
            '演示文稿' => ['pptx', 'application/vnd.openxmlformats-officedocument.presentationml.presentation'],
        ];
    }

    #[DataProvider('unsafeExtensionProvider')]
    public function testUnsafeExtensionsCannotBeEnabledByConfiguration(string $suffix): void
    {
        $this->assertSame(['txt'], UploadDriver::allowedExtensions(['allow_exts' => 'txt,' . $suffix]));
        $this->assertFalse(UploadDriver::isCategoryExtensionAllowed('file', $suffix));
    }

    public static function unsafeExtensionProvider(): array
    {
        return array_map(static fn (string $suffix): array => [$suffix], [
            'php', 'PHP8', 'phtml', 'phar', 'asp', 'aspx', 'jsp', 'cgi', 'sh', 'ps1',
            'bat', 'cmd', 'exe', 'dll', 'msi', 'js', 'mjs', 'vbs', 'hta', 'htaccess',
            'php.jpg', '../html', "html\0php",
        ]);
    }

    public function testImageAndVideoFieldsStillRejectDocumentExtensions(): void
    {
        $this->assertTrue(UploadDriver::isCategoryExtensionAllowed('image', 'png'));
        $this->assertTrue(UploadDriver::isCategoryExtensionAllowed('video', 'mp4'));
        $this->assertFalse(UploadDriver::isCategoryExtensionAllowed('image', 'html'));
        $this->assertFalse(UploadDriver::isCategoryExtensionAllowed('video', 'md'));
    }

    public function testActiveDocumentsAreStoredAsBinaryAttachments(): void
    {
        $this->assertSame('application/octet-stream', UploadDriver::storageMimeType('html', 'text/html'));
        $this->assertSame('application/octet-stream', UploadDriver::storageMimeType('md', 'text/html'));
        $this->assertSame('application/octet-stream', UploadDriver::storageMimeType('drawio', 'image/svg+xml'));
        $this->assertSame('application/octet-stream', UploadDriver::storageMimeType('custom', 'application/octet-stream'));
        $this->assertTrue(UploadDriver::requiresAttachment('custom'));
        $this->assertSame('text/markdown', UploadDriver::storageMimeType('md', 'text/markdown'));
        $this->assertSame('image/png', UploadDriver::storageMimeType('png', 'image/png'));
    }

    public function testNormalizeRuntimeConfigKeepsConfiguredAlistActive(): void
    {
        $config = UploadDriver::defaultConfig();
        $config['active_mode'] = UploadDriver::DRIVER_ALIST;
        $config['drivers']['alist']['enabled'] = true;
        $config['drivers']['alist']['endpoint'] = 'alist.example.com';
        $config['drivers']['alist']['root'] = '/upload';
        $config['drivers']['alist']['username'] = 'admin';
        $config['drivers']['alist']['password_encrypted'] = 'encoded-password';

        $normalized = UploadDriver::normalizeRuntimeConfig($config);

        $this->assertSame(UploadDriver::DRIVER_ALIST, $normalized['active_mode']);
        $this->assertTrue($normalized['drivers']['alist']['enabled']);
        $this->assertFalse(UploadDriver::supportsDirectUpload(UploadDriver::DRIVER_ALIST));
    }
}
