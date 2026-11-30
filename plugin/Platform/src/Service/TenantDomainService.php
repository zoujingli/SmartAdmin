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

use Hyperf\Contract\ConfigInterface;
use Hyperf\DbConnection\Db;
use Library\Constants\DataField;
use Library\Constants\Status;
use Library\CoreService;
use Library\Exception\ErrorResponseException;
use Library\Interfaces\TenantRequestResolverInterface;
use Library\Support\TenantContext;
use Platform\Contract\TenantUiConfigInterface;
use Platform\Mapper\TenantMapper;
use Platform\Model\PlatformTenant;
use Platform\Model\PlatformTenantDomain;
use Psr\Http\Message\ServerRequestInterface;

/**
 * 业务入口客户解析器。
 *
 * 域名、路径和请求头只负责定位客户；定位成功后仍由 JWT 用户身份、RBAC 和数据范围完成安全校验。
 */
final class TenantDomainService extends CoreService implements TenantRequestResolverInterface
{
    public function __construct(
        private ConfigInterface $config,
        private TenantUiConfigInterface $ui,
        private TenantMapper $tenants,
    ) {}

    public function resolveRequest(ServerRequestInterface $request): ?PlatformTenant
    {
        $path = '/' . ltrim($request->getUri()->getPath(), '/');
        $control = preg_match('#^/platform(?:/|$)#', $path) === 1;
        $parsedBody = $request->getParsedBody();
        $query = $request->getQueryParams();
        $requestedTenantId = !$control && is_array($parsedBody) ? (int)($parsedBody['tenant_id'] ?? 0) : 0;
        $pathCode = trim((string)$request->getAttribute('tenant_path_code', ''));
        if ($pathCode === '') {
            $pathCode = $this->pathTenantCode($path);
        }
        $codes = [$request->getHeaderLine('X-Tenant-Code'), $pathCode];
        if (!$control) {
            $codes[] = is_array($parsedBody) ? (string)($parsedBody['tenant_code'] ?? '') : '';
            $codes[] = (string)($query['tenant_code'] ?? $query['tenant'] ?? '');
        }
        // 入口的所有客户提示必须一致，不能通过某个来源优先级掩盖伪造的另一标识。
        $codes = array_values(array_unique(array_filter(array_map(static fn (string $code): string => strtolower(trim($code)), $codes))));
        if (count($codes) > 1) {
            throw new ErrorResponseException('客户入口标识不一致');
        }
        $code = $codes[0] ?? '';

        $host = $this->normalizeDomain($request->getUri()->getHost());
        // 只有可信代理才允许提供原始 Host；未经信任的转发头不参与客户识别。
        $peer = (string)($request->getServerParams()['remote_addr'] ?? '');
        if (in_array($peer, (array)$this->config->get('tenant.trusted_proxies', []), true) && $request->hasHeader('X-Forwarded-Host')) {
            $host = $this->normalizeDomain($request->getHeaderLine('X-Forwarded-Host'));
        }
        $platform = in_array($host, (array)$this->config->get('tenant.platform_hosts', []), true);
        $domainTenant = $host !== '' && !$platform ? $this->findByDomain($host) : null;
        // 客户编码或路径前缀不能把任意 Host 变成业务入口；只有已配置的平台主域名
        // 或已绑定的客户域名才允许继续解析，避免伪造 X-Tenant-Code 跨入口选租户。
        if (!$platform && !$domainTenant) {
            throw new ErrorResponseException('当前域名未绑定有效客户');
        }
        if ($control && (!$platform || $code !== '' || $pathCode !== '')) {
            throw new ErrorResponseException('控制端仅允许通过平台域名访问');
        }
        if ($domainTenant && $code !== '' && !hash_equals((string)$domainTenant->code, $code)) {
            throw new ErrorResponseException('客户域名与客户编码不匹配');
        }

        $tenant = $domainTenant ?: ($code !== '' ? $this->findByCode($code) : null);
        if (!$tenant && $code === '' && $platform && str_starts_with($path, '/file/')) {
            // 公共域名的签名文件可匿名打开，其他文件请求使用登录身份。先核实客户，再进入工作区。
            if (str_starts_with($path, '/file/download-signed/')) {
                $domain = $query['identity_type'] ?? '';
                $fileTenantId = $query['tenant_id'] ?? 0;
            } else {
                $claims = auth_claims();
                $domain = $claims['identity_domain'] ?? '';
                $fileTenantId = $claims['tenant_id'] ?? 0;
            }
            if ($domain === 'system') {
                $tenant = $this->findById((int)filter_var($fileTenantId, FILTER_VALIDATE_INT)) ?? throw new ErrorResponseException('客户不存在');
            }
        }
        if (!$tenant) {
            // 带有客户编码、路径前缀或请求体租户 ID 的请求必须明确失败，
            // 只有公共主域名且没有任何客户提示时才允许继续展示通用登录壳。
            if ($requestedTenantId > 0 || $code !== '' || $pathCode !== '') {
                throw new ErrorResponseException('请求客户与业务入口不一致');
            }
            return null;
        }

        if ($requestedTenantId > 0 && $requestedTenantId !== (int)$tenant->id) {
            throw new ErrorResponseException('请求客户与业务入口不一致');
        }

        $this->assertAvailable($tenant);
        TenantContext::setRequestTenantId((int)$tenant->id);
        TenantContext::set((int)$tenant->id);
        return $tenant;
    }

    public function findByCode(string $code): ?PlatformTenant
    {
        $code = trim($code);
        if ($code === '' || !preg_match('/^[a-z0-9][a-z0-9_-]{1,49}$/i', $code)) {
            return null;
        }

        /* @var null|PlatformTenant $tenant */
        return PlatformTenant::query()->where('code', $code)->first();
    }

    public function findById(int $tenantId): ?PlatformTenant
    {
        if ($tenantId <= 0) {
            return null;
        }
        /** @var null|PlatformTenant $tenant */
        $tenant = PlatformTenant::query()->withoutGlobalScope(DataField::TENANT)->find($tenantId);
        if ($tenant) {
            $this->assertAvailable($tenant);
        }
        return $tenant;
    }

    public function findByDomain(string $domain): ?PlatformTenant
    {
        $domain = $this->normalizeDomain($domain);
        if ($domain === '') {
            return null;
        }

        /** @var null|PlatformTenantDomain $binding */
        $binding = PlatformTenantDomain::query()
            ->withoutGlobalScope(DataField::TENANT)
            ->where('domain', $domain)
            ->where('status', Status::ENABLED)
            ->first();
        if (!$binding) {
            return null;
        }

        /** @var null|PlatformTenant $tenant */
        $tenant = PlatformTenant::query()->find((int)$binding->tenant_id);
        if ($tenant) {
            $this->assertAvailable($tenant);
        }
        return $tenant;
    }

    /** @return array{id:int,code:string,name:string,logo_url:string,login_title:string} */
    public function publicProfile(PlatformTenant $tenant): array
    {
        $info = $this->ui->getInfo((int)$tenant->id);
        return [
            'id' => (int)$tenant->id,
            'code' => (string)$tenant->code,
            'name' => (string)$tenant->name,
            'logo_url' => (string)$info['logo_url'],
            'login_title' => (string)$info['login_title'],
        ];
    }

    /** @return array{items:array<int,array{id:int,code:string,name:string,label:string}>,total:int} */
    public function publicOptions(array $params = []): array
    {
        return $this->tenants->getPublicOptions($params);
    }

    /** @return array<int, array<string, mixed>> */
    public function list(int $tenantId): array
    {
        return PlatformTenantDomain::query()
            ->withoutGlobalScope(DataField::TENANT)
            ->where('tenant_id', $tenantId)
            ->orderByDesc('primary_domain')
            ->orderBy('id')
            ->get()
            ->toArray();
    }

    /** @param array<string, mixed> $data */
    public function save(int $tenantId, array $data, int $operatorId): PlatformTenantDomain
    {
        $domain = $this->normalizeDomain((string)($data['domain'] ?? ''));
        if ($domain === '' || in_array($domain, (array)$this->config->get('tenant.platform_hosts', []), true)) {
            throw new ErrorResponseException('域名不能为空或使用平台保留域名');
        }
        return TenantContext::withTenant($tenantId, fn () => Db::connection('platform_control')->transaction(function () use ($tenantId, $data, $operatorId, $domain): PlatformTenantDomain {
            if (!PlatformTenant::query()->whereKey($tenantId)->lockForUpdate()->first()) {
                throw new ErrorResponseException('客户不存在');
            }
            $id = (int)($data['id'] ?? 0);
            /** @var null|PlatformTenantDomain $model */
            $model = PlatformTenantDomain::query()->withoutGlobalScope(DataField::TENANT)->find($id);
            if ($id > 0 && !$model) {
                throw new ErrorResponseException('域名记录不存在');
            }
            if ($model && (int)$model->tenant_id !== $tenantId) {
                throw new ErrorResponseException('域名不属于当前客户');
            }
            $duplicate = PlatformTenantDomain::query()->withoutGlobalScope(DataField::TENANT)
                ->where('domain', $domain)
                ->when($id > 0, static fn ($query) => $query->where('id', '!=', $id))
                ->exists();
            if ($duplicate) {
                throw new ErrorResponseException('域名已绑定其他客户');
            }
            $payload = [
                'tenant_id' => $tenantId,
                'domain' => $domain,
                'type' => in_array((string)($data['type'] ?? 'custom'), ['custom', 'subdomain'], true) ? (string)($data['type'] ?? 'custom') : 'custom',
                'primary_domain' => (int)($data['primary_domain'] ?? 0) === 1 ? 1 : 0,
                'status' => (int)($data['status'] ?? Status::ENABLED) === Status::ENABLED ? Status::ENABLED : Status::DISABLED,
                'remark' => trim((string)($data['remark'] ?? '')),
                'updated_by' => $operatorId,
            ];
            if ($payload['primary_domain'] === 1) {
                PlatformTenantDomain::query()->withoutGlobalScope(DataField::TENANT)->where('tenant_id', $tenantId)->where('id', '!=', $id)->update(['primary_domain' => 0]);
            }
            if ($model) {
                $model->update($payload);
                return $model;
            }
            /** @var PlatformTenantDomain $model */
            $model = PlatformTenantDomain::query()->withoutGlobalScope(DataField::TENANT)->create($payload);
            return $model;
        }));
    }

    public function delete(int $id, int $tenantId): bool
    {
        $model = PlatformTenantDomain::query()->withoutGlobalScope(DataField::TENANT)->where('tenant_id', $tenantId)->find($id);
        return $model ? (bool)$model->delete() : false;
    }

    public function deleteById(int $id): bool
    {
        $model = PlatformTenantDomain::query()->withoutGlobalScope(DataField::TENANT)->find($id);
        return $model ? (bool)$model->delete() : false;
    }

    public function normalizeDomain(string $domain): string
    {
        $domain = rtrim(trim(strtolower($domain)), '.');
        if ($domain === '') {
            return '';
        }
        if (!str_contains($domain, '://')) {
            $domain = 'http://' . $domain;
        }
        $parsed = parse_url($domain);
        $host = rtrim(strtolower(trim((string)($parsed['host'] ?? ''))), '.');
        if (isset($parsed['user']) || isset($parsed['pass']) || isset($parsed['query']) || isset($parsed['fragment'])
            || !in_array($parsed['path'] ?? '', ['', '/'], true)) {
            throw new ErrorResponseException('域名不得包含路径、凭据或查询参数');
        }
        if ($host === '' || strlen($host) > 255 || !preg_match('/^[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?$/i', $host)) {
            throw new ErrorResponseException('域名格式无效');
        }
        return $host;
    }

    /** 受控业务外链始终携带客户路径；域名绑定与路径客户须一致，OAuth 回调使用真实路径。 */
    public function businessEntryUrl(int $tenantId, string $baseUrl, string $route, bool $hashRoute = true): string
    {
        $tenant = $this->findById($tenantId);
        $parts = parse_url(trim($baseUrl));
        if (!$tenant || !is_array($parts) || !in_array($parts['scheme'] ?? '', ['https', 'http'], true)
            || empty($parts['host']) || (isset($parts['user']) || isset($parts['pass'])) || isset($parts['query']) || isset($parts['fragment'])) {
            throw new ErrorResponseException('业务入口地址无效');
        }
        $host = $this->normalizeDomain($parts['host']);
        if (!in_array($host, (array)$this->config->get('tenant.platform_hosts', []), true)
            && (int)($this->findByDomain($host)?->id ?? 0) !== $tenantId) {
            throw new ErrorResponseException('业务入口域名未绑定当前客户');
        }
        $prefix = '/t/' . rawurlencode((string)$tenant->code);
        if (!in_array(rtrim($parts['path'] ?? '', '/'), ['', $prefix], true)
            || !str_starts_with($route, '/') || str_starts_with($route, '//')) {
            throw new ErrorResponseException('业务入口路径与客户不一致');
        }
        $origin = $parts['scheme'] . '://' . $host . (isset($parts['port']) ? ':' . $parts['port'] : '');
        return $origin . $prefix . ($hashRoute ? '/#' : '') . $route;
    }

    public function assertAvailable(PlatformTenant $tenant): void
    {
        if ((int)$tenant->id <= 0 || !Status::isEnabled((int)$tenant->status)) {
            throw new ErrorResponseException('客户已被禁用');
        }
        $expiredAt = trim((string)($tenant->expired_at ?? ''));
        if ($expiredAt !== '' && strtotime($expiredAt) !== false && strtotime($expiredAt) < time()) {
            throw new ErrorResponseException('客户已过期');
        }
    }

    private function pathTenantCode(string $path): string
    {
        if (preg_match('#^/t/([^/]+)(?:/|$)#', $path, $matches) !== 1) {
            return '';
        }
        return trim((string)$matches[1]);
    }
}
