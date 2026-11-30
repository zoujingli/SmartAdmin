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
use Library\CoreService;
use Library\Exception\ErrorResponseException;
use Library\Support\TenantContext;
use Platform\Contract\TenantUiConfigInterface;
use Platform\Model\PlatformFile;
use Platform\Model\PlatformTenant;
use Platform\Model\PlatformTenantUiConfig;
use Platform\Service\FileService;
use Platform\Support\PlatformAppMeta;
use Platform\Support\UiPreferences;
use System\Support\SystemAppMeta;

/**
 * 客户业务端展示配置服务。
 *
 * 客户配置与平台配置分表保存，业务登录前只返回品牌、版权和默认 UI 样式，
 * 不暴露联系人、套餐、域名、内部配置或权限数据。
 */
final class SystemUiConfigService extends CoreService implements TenantUiConfigInterface
{
    public function __construct(private readonly SystemSocialConfigService $socialConfigs, private readonly FileService $files) {}

    /**
     * @return array<string, mixed>
     */
    public function getInfo(int $tenantId): array
    {
        $tenant = $this->tenant($tenantId);
        $model = $this->model($tenantId);
        $data = $this->normalize(array_merge(SystemAppMeta::defaults((string)$tenant->name), $model?->toArray() ?? []), true);
        // 文件签名随时间及工作区代际变化，每次按客户所属文件签发，已删除的 Logo 回退为空。
        if ($data['logo_file_id'] > 0) {
            $file = PlatformFile::query()->withoutGlobalScope('tenant_id')->where('identity_type', 'system')
                ->where('tenant_id', $tenantId)->find($data['logo_file_id']);
            $data['logo_file_id'] = $file ? (int)$file->id : 0;
            $data['logo_url'] = $file ? $this->files->formatFileRecord($file->toArray())['download_url'] : '';
        }
        $data['social_configs'] = $this->socialConfigs->listForManage($tenantId);
        return $data;
    }

    /**
     * 认证入口使用的公开数据；不返回配置表原始结构。
     *
     * @return array<string, mixed>
     */
    public function getUiMeta(?int $tenantId): array
    {
        $info = $tenantId !== null && $tenantId > 0 ? $this->getInfo($tenantId) : SystemAppMeta::defaults();
        return [
            'app_name' => $info['app_name'],
            'app_version' => PlatformAppMeta::DEFAULT_APP_VERSION,
            'app_description' => $info['app_description'],
            'login_title' => $info['login_title'],
            'login_description' => $info['login_description'],
            'logo_url' => $info['logo_url'],
            'logo_file_id' => $info['logo_file_id'],
            'copyright' => [
                'enable' => $info['copyright_enable'],
                'companyName' => $info['company_name'],
                'companySiteLink' => $info['company_site_link'],
                'date' => $info['copyright_date'],
                'icp' => $info['icp'],
                'icpLink' => $info['icp_link'],
            ],
            'ui_preferences' => $info['ui_preferences'],
            'tenant' => $tenantId !== null && $tenantId > 0 ? [
                'id' => $tenantId,
                'code' => (string)$this->tenant($tenantId)->code,
                'name' => (string)$this->tenant($tenantId)->name,
            ] : null,
            // 登录前只公开平台标识与展示名称，不返回 Client ID、密钥掩码或业务入口地址。
            'social_options' => $tenantId !== null && $tenantId > 0
                ? array_map(static fn (array $item): array => [
                    'provider' => (string)$item['provider'],
                    'product_type' => (string)$item['product_type'],
                    'name' => (string)$item['name'],
                ], $this->socialConfigs->listEnabled($tenantId))
                : [],
        ];
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function updateInfo(int $tenantId, array $params, int $operatorId): array
    {
        $tenant = $this->tenant($tenantId);
        $current = $this->getInfo($tenantId);
        $payload = $this->normalize(array_merge($current, $params), false);
        // 客户登录展示必须始终有可读标题；空值表示恢复客户名称，而不是保存空白登录页。
        $payload['app_name'] = $payload['app_name'] !== '' ? $payload['app_name'] : (string)$tenant->name;
        $payload['login_title'] = $payload['login_title'] !== '' ? $payload['login_title'] : (string)$tenant->name;

        if ($payload['logo_file_id'] > 0 && !PlatformFile::query()->withoutGlobalScope('tenant_id')
            ->where('identity_type', 'system')->where('tenant_id', $tenantId)->whereKey($payload['logo_file_id'])->exists()) {
            throw new ErrorResponseException('Logo 文件不属于当前客户');
        }
        if ($payload['logo_file_id'] > 0) {
            // 文件 ID 是上传 Logo 的持久引用；仅自定义外链保存在 logo_url 字段。
            $payload['logo_url'] = '';
        }
        TenantContext::withTenant($tenantId, fn () => Db::transaction(function () use ($tenantId, $operatorId, $payload, $params): void {
            PlatformTenant::query()->whereKey($tenantId)->lockForUpdate()->first();
            PlatformTenantUiConfig::query()->updateOrCreate(['tenant_id' => $tenantId], $payload + ['updated_by' => $operatorId]);
            // 品牌配置与第三方登录配置必须同事务提交，避免一端成功、一端失败造成设置页回显不一致。
            if (array_key_exists('social_configs', $params) && is_array($params['social_configs'])) {
                $this->socialConfigs->saveMany($tenantId, $params['social_configs'], $operatorId);
            }
        }));

        return $this->getInfo($tenantId);
    }

    /**
     * 恢复完整业务默认值，并保留独立配置记录。
     */
    public function resetInfo(int $tenantId, int $operatorId): array
    {
        return $this->updateInfo($tenantId, SystemAppMeta::defaults((string)$this->tenant($tenantId)->name), $operatorId);
    }

    /** 开通时保存完整配置；幂等初始化不覆盖客户已保存的任何字段。 */
    public function initialize(int $tenantId): void
    {
        $defaults = SystemAppMeta::defaults((string)$this->tenant($tenantId)->name);
        TenantContext::withTenant($tenantId, fn () => PlatformTenantUiConfig::query()->firstOrCreate(['tenant_id' => $tenantId], $defaults));
    }

    /**
     * @param array<string, mixed> $source
     * @return array<string, mixed>
     */
    private function normalize(array $source, bool $withDefaults): array
    {
        $defaults = SystemAppMeta::defaults();
        $value = $withDefaults ? array_merge($defaults, $source) : array_intersect_key($source, $defaults);

        return [
            'app_name' => $this->text($value['app_name'] ?? '', 80),
            'app_description' => $this->text($value['app_description'] ?? '', 255),
            'login_title' => $this->text($value['login_title'] ?? '', 120),
            'login_description' => $this->text($value['login_description'] ?? '', 255),
            'logo_url' => $this->text($value['logo_url'] ?? '', 500),
            'logo_file_id' => max(0, (int)($value['logo_file_id'] ?? 0)),
            'copyright_enable' => filter_var($value['copyright_enable'] ?? true, FILTER_VALIDATE_BOOL),
            'company_name' => $this->text($value['company_name'] ?? '', 120),
            'company_site_link' => $this->text($value['company_site_link'] ?? '', 500),
            'copyright_date' => $this->text($value['copyright_date'] ?? '', 20),
            'icp' => $this->text($value['icp'] ?? '', 120),
            'icp_link' => $this->text($value['icp_link'] ?? '', 500),
            'ui_preferences' => UiPreferences::normalize($value['ui_preferences'] ?? []),
        ];
    }

    private function text(mixed $value, int $limit): string
    {
        $text = trim((string)$value);
        return function_exists('mb_substr') ? mb_substr($text, 0, $limit) : substr($text, 0, $limit);
    }

    private function tenant(int $tenantId): PlatformTenant
    {
        if ($tenantId <= 0) {
            throw new ErrorResponseException('客户租户无效');
        }
        /** @var null|PlatformTenant $tenant */
        $tenant = PlatformTenant::query()->withoutGlobalScope('tenant_id')->find($tenantId);
        if (!$tenant) {
            throw new ErrorResponseException('客户不存在');
        }
        return $tenant;
    }

    private function model(int $tenantId): ?PlatformTenantUiConfig
    {
        /* @var null|PlatformTenantUiConfig $model */
        return PlatformTenantUiConfig::query()->withoutGlobalScope('tenant_id')->where('tenant_id', $tenantId)->first();
    }
}
