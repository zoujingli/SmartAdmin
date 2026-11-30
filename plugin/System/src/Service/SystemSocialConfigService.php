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
use Library\CoreService;
use Library\Exception\ErrorResponseException;
use Library\Support\TenantContext;
use System\Mapper\SystemSocialConfigMapper;
use System\Model\SystemSocialConfig;
use System\Support\SystemSocialSecret;

/** System 第三方登录配置编排与安全回显。 */
final class SystemSocialConfigService extends CoreService
{
    private const array PRODUCTS = [
        'dingtalk' => ['web'],
        'wechat' => ['open_platform', 'official_account'],
        'qq' => ['web'],
    ];

    public function __construct(private readonly SystemSocialConfigMapper $mapper) {}

    /** @return array<int, array<string, mixed>> */
    public function listForManage(int $tenantId): array
    {
        $existing = [];
        foreach ($this->mapper->listByTenant($tenantId) as $config) {
            $existing[$config->provider . ':' . $config->product_type] = $this->safe($config);
        }
        $rows = [];
        foreach (self::PRODUCTS as $provider => $products) {
            foreach ($products as $product) {
                $rows[] = $existing[$provider . ':' . $product] ?? $this->defaults($provider, $product);
            }
        }
        return $rows;
    }

    /** @return array<int, array<string, mixed>> */
    public function listEnabled(int $tenantId): array
    {
        $items = [];
        foreach ($this->mapper->listByTenant($tenantId) as $config) {
            // 管理回显会掩码密钥，公开入口必须基于原始密文解密结果判断是否可用。
            if (!$this->isReady($config)) {
                continue;
            }
            $items[] = $this->safe($config);
        }
        return $items;
    }

    /** @param array<int, mixed> $configs */
    public function saveMany(int $tenantId, array $configs, int $operatorId): array
    {
        $allowed = [];
        foreach ($configs as $raw) {
            if (!is_array($raw)) {
                continue;
            }
            $provider = trim((string)($raw['provider'] ?? ''));
            $product = trim((string)($raw['product_type'] ?? ''));
            if (!isset(self::PRODUCTS[$provider]) || !in_array($product, self::PRODUCTS[$provider], true)) {
                throw new ErrorResponseException('第三方登录平台配置无效');
            }
            $allowed[$provider . ':' . $product] = $raw;
        }
        TenantContext::withTenant($tenantId, fn () => Db::transaction(function () use ($tenantId, $allowed, $operatorId): void {
            foreach ($allowed as $raw) {
                $provider = trim((string)$raw['provider']);
                $product = trim((string)$raw['product_type']);
                $config = $this->mapper->byTenant($tenantId, $provider, $product);
                $exists = $config?->getAttributes() ?? [];
                $payload = $this->normalize($raw, $exists);
                $payload['tenant_id'] = $tenantId;
                $payload['updated_by'] = $operatorId;
                if ($config instanceof SystemSocialConfig) {
                    $config->update($payload);
                } else {
                    $payload['created_by'] = $operatorId;
                    SystemSocialConfig::query()->create($payload);
                }
            }
        }));
        return $this->listForManage($tenantId);
    }

    public function findEnabled(int $tenantId, string $provider, string $product): ?SystemSocialConfig
    {
        $config = $this->mapper->byTenant($tenantId, $provider, $product);
        return $config instanceof SystemSocialConfig && $this->isReady($config)
            ? $config : null;
    }

    private function isReady(SystemSocialConfig $config): bool
    {
        return (int)$config->status === Status::ENABLED
            && trim((string)$config->getRawOriginal('client_id')) !== ''
            && SystemSocialSecret::decrypt((string)$config->getRawOriginal('client_secret')) !== ''
            && ((string)$config->provider !== 'dingtalk' || trim((string)$config->corp_id) !== '');
    }

    /** @return array<string, mixed> */
    private function normalize(array $raw, array $exists): array
    {
        $provider = trim((string)($raw['provider'] ?? $exists['provider'] ?? ''));
        $product = trim((string)($raw['product_type'] ?? $exists['product_type'] ?? ''));
        $secret = $raw['client_secret'] ?? null;
        $payload = [
            'provider' => $provider,
            'product_type' => $product,
            'name' => trim((string)($raw['name'] ?? $exists['name'] ?? ($provider . '登录'))),
            'status' => (int)($raw['status'] ?? $exists['status'] ?? 0) === Status::ENABLED ? Status::ENABLED : Status::DISABLED,
            'client_id' => trim((string)($raw['client_id'] ?? $exists['client_id'] ?? '')),
            'corp_id' => trim((string)($raw['corp_id'] ?? $exists['corp_id'] ?? '')),
            'scope' => trim((string)($raw['scope'] ?? $exists['scope'] ?? '')),
            'base_url' => rtrim(trim((string)($raw['base_url'] ?? $exists['base_url'] ?? '')), '/'),
            'extra' => is_array($raw['extra'] ?? null) ? $raw['extra'] : $this->decodeExtra($exists['extra'] ?? []),
        ];
        if ($secret !== null && !($exists !== [] && (trim((string)$secret) === '' || SystemSocialSecret::isMask($secret)))) {
            $payload['client_secret'] = SystemSocialSecret::encrypt((string)$secret);
        } elseif ($exists !== []) {
            $payload['client_secret'] = (string)($exists['client_secret'] ?? '');
        } else {
            $payload['client_secret'] = '';
        }
        if ($payload['base_url'] !== '') {
            $parts = parse_url($payload['base_url']);
            if (!is_array($parts) || !in_array(strtolower((string)($parts['scheme'] ?? '')), ['http', 'https'], true)
                || trim((string)($parts['host'] ?? '')) === '' || isset($parts['user'], $parts['pass'], $parts['query'], $parts['fragment'])) {
                throw new ErrorResponseException('业务入口地址必须是有效的 http(s) 地址，不能包含凭据、查询参数或片段');
            }
        }
        if ($payload['status'] === Status::ENABLED && ($payload['client_id'] === '' || SystemSocialSecret::decrypt($payload['client_secret']) === '')) {
            throw new ErrorResponseException($provider . ' 登录配置缺少 Client ID 或 Client Secret');
        }
        if ($payload['status'] === Status::ENABLED && $provider === 'dingtalk' && trim((string)$payload['corp_id']) === '') {
            throw new ErrorResponseException('钉钉登录配置缺少 CorpId');
        }
        return $payload;
    }

    /** @return array<string, mixed> */
    private function safe(SystemSocialConfig $config): array
    {
        $data = $config->toArray();
        $data['client_id'] = (string)$config->getRawOriginal('client_id');
        $data['client_secret'] = SystemSocialSecret::mask((string)$config->getRawOriginal('client_secret'));
        return $data;
    }

    /** @return array<string, mixed> */
    private function defaults(string $provider, string $product): array
    {
        return [
            'id' => 0, 'provider' => $provider, 'product_type' => $product,
            'name' => $this->label($provider, $product), 'status' => 0,
            'client_id' => '', 'client_secret' => '', 'corp_id' => '',
            'scope' => '', 'base_url' => '', 'extra' => [],
        ];
    }

    private function label(string $provider, string $product): string
    {
        return match ($provider . ':' . $product) {
            'dingtalk:web' => '钉钉登录',
            'wechat:open_platform' => '微信开放平台登录',
            'wechat:official_account' => '微信公众号登录',
            'qq:web' => 'QQ 登录',
            default => '第三方登录',
        };
    }

    private function decodeExtra(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }
        $decoded = json_decode((string)$value, true);
        return is_array($decoded) ? $decoded : [];
    }
}
