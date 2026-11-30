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

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use Hyperf\DbConnection\Db;
use Library\Exception\ErrorResponseException;
use Library\Service\LoginService;
use Library\Support\WorkspaceConnectionResolver;
use Platform\Model\PlatformTenant;
use Platform\Service\TenantDomainService;
use Psr\SimpleCache\CacheInterface;
use System\Mapper\SystemUserSocialMapper;
use System\Model\SystemSocialConfig;
use System\Model\SystemUser;
use System\Model\SystemUserSocial;
use System\Support\SystemSocialSecret;

/** System 社交 OAuth state、平台适配和会话签发。 */
final class SystemSocialAuthService
{
    private const int STATE_TTL = 300;

    private Client $http;

    public function __construct(
        private readonly SystemSocialConfigService $configs,
        private readonly SystemUserSocialMapper $bindings,
        private readonly SystemAccountService $accounts,
        private readonly LoginService $login,
        private readonly CacheInterface $cache,
        private readonly TenantDomainService $domains,
    ) {
        $this->http = new Client(['timeout' => 15, 'connect_timeout' => 5, 'http_errors' => false]);
    }

    /** @return array<int, array<string, mixed>> */
    public function options(int $tenantId): array
    {
        return array_map(static fn (array $item): array => [
            'provider' => $item['provider'],
            'product_type' => $item['product_type'],
            'name' => $item['name'],
            'label' => $item['name'],
            'icon' => $item['provider'],
        ], $this->configs->listEnabled($tenantId));
    }

    /** @return array<string, mixed> */
    public function authorize(int $tenantId, string $provider, string $product, string $redirect, string $origin = ''): array
    {
        $config = $this->config($tenantId, $provider, $product);
        $redirectPath = $this->redirectPath($redirect);
        $callback = $this->callbackUrl($config, $origin, '/system/auth/social/oauth-callback', false);
        $state = $this->issueState($tenantId, $provider, $product, $redirectPath, 'login', null, $callback);

        return [
            'provider' => $provider, 'product_type' => $product, 'state' => $state,
            'redirect_uri' => $callback, 'authorize_url' => $this->authorizeUrl($config, $callback, $state),
        ];
    }

    /** 为已登录管理员签发第三方绑定授权状态，授权成功后回填指定业务账号。 */
    public function authorizeBinding(int $tenantId, int $userId, string $provider, string $product, string $redirect, string $origin = ''): array
    {
        $user = $this->accounts->getByTenantAndId($tenantId, $userId);
        if (!$user instanceof SystemUser || !$user->isAvailable()) {
            throw new ErrorResponseException('当前业务用户不可用');
        }
        $config = $this->config($tenantId, $provider, $product);
        $redirectPath = $this->redirectPath($redirect);
        $callback = $this->callbackUrl($config, $origin, '/system/auth/social/oauth-callback', false);
        $state = $this->issueState($tenantId, $provider, $product, $redirectPath, 'bind', $userId, $callback);

        return [
            'provider' => $provider,
            'product_type' => $product,
            'purpose' => 'bind',
            'state' => $state,
            'redirect_uri' => $callback,
            'authorize_url' => $this->authorizeUrl($config, $callback, $state),
        ];
    }

    /** @return array<string, mixed> */
    public function login(int $tenantId, string $provider, string $product, string $code, string $state, string $redirect, string $ip): array
    {
        $stateData = $this->consumeState($tenantId, $state);
        if (($stateData['purpose'] ?? 'login') !== 'login') {
            throw new ErrorResponseException('第三方登录状态用途不匹配，请重新发起登录');
        }
        if ($stateData['provider'] !== $provider || $stateData['product_type'] !== $product
            || ($redirect !== '' && $this->redirectPath($redirect) !== $stateData['redirect'])) {
            throw new ErrorResponseException('第三方登录状态不匹配，请重新发起登录');
        }
        $config = $this->config($tenantId, $provider, $product);
        $identity = $this->identity($config, $code, (string)($stateData['callback'] ?? ''));
        $binding = $this->bindings->findIdentity($tenantId, $provider, $product, $identity);
        $user = $binding instanceof SystemUserSocial ? $this->bindings->account($binding) : null;
        if (!$user instanceof SystemUser || !$user->isAvailable()) {
            throw new ErrorResponseException('第三方账号未绑定有效系统用户');
        }
        $user = $this->accounts->ensureSessionVersion($user);
        $token = $this->login->login($user)->toString();
        $this->accounts->updateLastLogin($user, $ip);
        $user->load(['roles']);
        return ['token' => $token, 'user' => $user->toArray(), 'auth_user_model' => SystemUser::class, 'redirect_path' => $stateData['redirect']];
    }

    /** 使用管理员授权码回填指定业务用户的第三方绑定。 */
    public function bind(int $tenantId, int $userId, string $provider, string $product, string $code, string $state, string $redirect): array
    {
        $stateData = $this->consumeState($tenantId, $state);
        if (($stateData['purpose'] ?? '') !== 'bind'
            || (int)($stateData['user_id'] ?? 0) !== $userId
            || $stateData['provider'] !== $provider
            || $stateData['product_type'] !== $product
            || ($redirect !== '' && $this->redirectPath($redirect) !== $stateData['redirect'])) {
            throw new ErrorResponseException('第三方绑定状态不匹配，请重新发起授权');
        }
        $config = $this->config($tenantId, $provider, $product);
        $identity = $this->identity($config, $code, (string)($stateData['callback'] ?? ''));
        $this->saveIdentityBinding($tenantId, $userId, $identity);
        return [
            'bindings' => $this->userBindings($tenantId, $userId),
            'redirect_path' => $stateData['redirect'],
        ];
    }

    /**
     * 将服务端 OAuth 回调转发到前端 Hash 路由。
     *
     * 服务商回调地址不能依赖 URL fragment，所以先回到后端路由，再由后端把授权参数
     * 带回前端。state 只读取不消费，真正的一次性校验仍由登录或绑定接口完成。
     *
     * @param array<string, mixed> $params
     */
    public function callbackRedirect(int $tenantId, string $state, array $params, string $origin = ''): string
    {
        $stateData = $this->peekState($tenantId, $state);
        $config = $this->config($tenantId, (string)$stateData['provider'], (string)$stateData['product_type']);
        // 登录和绑定共用一个前端回调页，由 purpose 字段决定后续调用的业务接口。
        $target = $this->callbackUrl($config, $origin, '/system/social/callback', true);
        $query = [
            'provider' => (string)$stateData['provider'],
            'product_type' => (string)$stateData['product_type'],
            'purpose' => (string)($stateData['purpose'] ?? 'login'),
            'redirect' => (string)($stateData['redirect'] ?? ''),
            'code' => trim((string)($params['code'] ?? '')),
            'state' => trim($state),
        ];
        if (isset($stateData['user_id'])) {
            $query['user_id'] = (string)$stateData['user_id'];
        }
        foreach (['error', 'error_description'] as $key) {
            if (trim((string)($params[$key] ?? '')) !== '') {
                $query[$key] = trim((string)$params[$key]);
            }
        }
        return $target . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    /** @return array<string, mixed> */
    public function userBindings(int $tenantId, int $userId): array
    {
        return array_map(static fn (SystemUserSocial $item): array => [
            'id' => (int)$item->id, 'provider' => (string)$item->provider,
            'product_type' => (string)$item->product_type, 'provider_user_id' => (string)$item->provider_user_id,
            'openid' => (string)$item->openid, 'unionid' => (string)$item->unionid,
            'display_name' => (string)$item->display_name, 'avatar' => (string)$item->avatar,
        ], $this->bindings->byUser($tenantId, $userId));
    }

    public function removeUserBinding(int $tenantId, int $userId, string $provider, string $product): void
    {
        SystemUserSocial::query()->withoutGlobalScope('tenant_id')
            ->where('tenant_id', $tenantId)->where('user_id', $userId)
            ->where('provider', $provider)->where('product_type', $product)->delete();
    }

    /** @return array{provider:string,product_type:string,provider_user_id:string,openid:string,unionid:string} */
    private function identity(SystemSocialConfig $config, string $code, string $callback = ''): array
    {
        if (trim($code) === '') {
            throw new ErrorResponseException('第三方授权码不能为空');
        }
        $clientId = (string)$config->getRawOriginal('client_id');
        $secret = SystemSocialSecret::decrypt((string)$config->getRawOriginal('client_secret'));
        $product = (string)$config->product_type;
        $provider = (string)$config->provider;
        if ($provider === 'dingtalk') {
            $token = $this->json('POST', 'https://api.dingtalk.com/v1.0/oauth2/userAccessToken', ['clientId' => $clientId, 'clientSecret' => $secret, 'code' => $code, 'grantType' => 'authorization_code']);
            $me = $this->json('GET', 'https://api.dingtalk.com/v1.0/contact/users/me', [], ['x-acs-dingtalk-access-token' => (string)($token['accessToken'] ?? '')]);
            return ['provider' => $provider, 'product_type' => $product, 'provider_user_id' => (string)($me['userId'] ?? $me['userid'] ?? ''), 'openid' => '', 'unionid' => (string)($me['unionId'] ?? $me['unionid'] ?? '')];
        }
        if ($provider === 'qq') {
            $token = $this->qqToken($clientId, $secret, $code, $callback !== '' ? $callback : $this->callbackUrl($config));
            $accessToken = (string)($token['access_token'] ?? '');
            $open = $this->qqOpenId($accessToken);
            $openid = (string)($open['openid'] ?? '');
            if ($openid === '') {
                throw new ErrorResponseException('QQ 未返回有效用户身份');
            }
            return ['provider' => $provider, 'product_type' => $product, 'provider_user_id' => $openid, 'openid' => $openid, 'unionid' => ''];
        }
        $tokenUrl = 'https://api.weixin.qq.com/sns/oauth2/access_token';
        $token = $this->json('GET', $tokenUrl, [], [], ['appid' => $clientId, 'secret' => $secret, 'code' => $code, 'grant_type' => 'authorization_code']);
        $openid = (string)($token['openid'] ?? '');
        if ($openid === '') {
            throw new ErrorResponseException('微信未返回有效用户身份');
        }
        return ['provider' => $provider, 'product_type' => $product, 'provider_user_id' => $openid, 'openid' => $openid, 'unionid' => (string)($token['unionid'] ?? '')];
    }

    private function config(int $tenantId, string $provider, string $product): SystemSocialConfig
    {
        $config = $this->configs->findEnabled($tenantId, $provider, $product);
        if (!$config instanceof SystemSocialConfig) {
            throw new ErrorResponseException('第三方登录未配置或已禁用');
        }
        return $config;
    }

    private function callbackUrl(
        SystemSocialConfig $config,
        string $origin = '',
        string $route = '/system/social/callback',
        bool $hashRoute = true,
    ): string {
        $base = trim((string)$config->base_url);
        if ($base === '') {
            if (trim($origin) === '') {
                throw new ErrorResponseException('未配置第三方登录业务入口地址');
            }
            $base = trim($origin);
        }
        return $this->domains->businessEntryUrl((int)$config->tenant_id, $base, $route, $hashRoute);
    }

    private function authorizeUrl(SystemSocialConfig $config, string $callback, string $state): string
    {
        $provider = (string)$config->provider;
        $product = (string)$config->product_type;
        $client = (string)$config->getRawOriginal('client_id');
        $query = ['client_id' => $config->getRawOriginal('client_id'), 'redirect_uri' => $callback, 'response_type' => 'code', 'state' => $state];
        if ($provider === 'dingtalk') {
            $corpId = trim((string)$config->corp_id);
            if ($corpId !== '') {
                $query['corpid'] = $corpId;
            }
            return 'https://login.dingtalk.com/oauth2/auth?' . http_build_query($query + ['scope' => 'openid corpid'], '', '&', PHP_QUERY_RFC3986);
        }
        if ($provider === 'qq') {
            return 'https://graph.qq.com/oauth2.0/authorize?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }
        $scope = trim((string)$config->scope) ?: ($product === 'official_account' ? 'snsapi_userinfo' : 'snsapi_login');
        if ($product === 'official_account') {
            return 'https://open.weixin.qq.com/connect/oauth2/authorize?' . http_build_query($query + ['appid' => $client, 'scope' => $scope], '', '&', PHP_QUERY_RFC3986) . '#wechat_redirect';
        }
        return 'https://open.weixin.qq.com/connect/qrconnect?' . http_build_query($query + ['appid' => $client, 'scope' => $scope], '', '&', PHP_QUERY_RFC3986) . '#wechat_redirect';
    }

    private function issueState(int $tenantId, string $provider, string $product, string $redirect, string $purpose, ?int $userId = null, string $callback = ''): string
    {
        $state = bin2hex(random_bytes(24));
        $payload = [
            'tenant_id' => $tenantId, 'provider' => $provider, 'product_type' => $product,
            'redirect' => $redirect, 'purpose' => $purpose, 'issued_at' => time(),
            'expires_at' => time() + self::STATE_TTL,
        ];
        if ($userId !== null) {
            $payload['user_id'] = $userId;
        }
        if ($callback !== '') {
            $payload['callback'] = $callback;
        }
        $this->cache->set($this->stateKey($tenantId, $state), $payload, self::STATE_TTL);
        return $state;
    }

    /** @param array<string, string> $identity */
    private function saveIdentityBinding(int $tenantId, int $userId, array $identity): void
    {
        $provider = trim((string)($identity['provider'] ?? ''));
        $product = trim((string)($identity['product_type'] ?? ''));
        $providerId = trim((string)($identity['provider_user_id'] ?? ''));
        $openid = trim((string)($identity['openid'] ?? ''));
        $unionid = trim((string)($identity['unionid'] ?? ''));
        if ($provider === '' || $product === '' || ($providerId === '' && $openid === '' && $unionid === '')) {
            throw new ErrorResponseException('第三方平台未返回有效用户标识');
        }
        $duplicate = SystemUserSocial::query()->withoutGlobalScope('tenant_id')
            ->where('tenant_id', $tenantId)->where('provider', $provider)->where('product_type', $product)
            ->where(function ($query) use ($providerId, $openid, $unionid): void {
                foreach (array_filter([$providerId, $openid, $unionid]) as $value) {
                    $query->orWhere('provider_user_id', $value)->orWhere('openid', $value)->orWhere('unionid', $value);
                }
            })->where('user_id', '!=', $userId)->exists();
        if ($duplicate) {
            throw new ErrorResponseException('该第三方身份已绑定其他用户');
        }
        $providerId = $providerId !== '' ? $providerId : ($openid !== '' ? $openid : $unionid);
        SystemUserSocial::query()->updateOrCreate(
            ['tenant_id' => $tenantId, 'user_id' => $userId, 'provider' => $provider, 'product_type' => $product],
            ['provider_user_id' => $providerId, 'openid' => $openid, 'unionid' => $unionid,
                'display_name' => trim((string)($identity['display_name'] ?? '')),
                'avatar' => trim((string)($identity['avatar'] ?? '')), 'extra' => [], ]
        );
    }

    /** @return array<string, mixed> */
    private function consumeState(int $tenantId, string $state): array
    {
        $state = trim($state);
        if ($state === '') {
            throw new ErrorResponseException('第三方登录状态不能为空');
        }

        // 先锁定客户再消费缓存票据，避免并发回调同时读取到同一份一次性 state。
        return Db::transaction(function () use ($tenantId, $state): array {
            PlatformTenant::query()->whereKey($tenantId)->lockForUpdate()->first();
            $key = $this->stateKey($tenantId, $state);
            $data = $this->cache->get($key);
            $this->cache->delete($key);
            if (!is_array($data) || (int)($data['expires_at'] ?? 0) < time()) {
                throw new ErrorResponseException('第三方登录状态已失效，请重新发起登录');
            }
            return $data;
        });
    }

    /** @return array<string, mixed> */
    private function peekState(int $tenantId, string $state): array
    {
        $state = trim($state);
        if ($state === '') {
            throw new ErrorResponseException('第三方登录状态不能为空');
        }
        $data = $this->cache->get($this->stateKey($tenantId, $state));
        if (!is_array($data) || (int)($data['expires_at'] ?? 0) < time()) {
            throw new ErrorResponseException('第三方登录状态已失效，请重新发起登录');
        }
        return $data;
    }

    private function stateKey(int $tenantId, string $state): string
    {
        return 'system:social:oauth_state:' . $tenantId . ':' . hash('sha256', WorkspaceConnectionResolver::generation() . $state);
    }

    private function redirectPath(string $redirect): string
    {
        $redirect = trim(rawurldecode($redirect));
        return str_starts_with($redirect, '/system/') && !str_starts_with($redirect, '//') ? $redirect : '/system/recovery';
    }

    /** @param array<string, mixed> $query */
    private function json(string $method, string $url, array $body = [], array $headers = [], array $query = []): array
    {
        try {
            $options = ['headers' => $headers];
            if ($body !== []) {
                $options['json'] = $body;
            }
            if ($query !== []) {
                $options['query'] = $query;
            }
            $response = $this->http->request($method, $url, $options);
        } catch (GuzzleException $e) {
            throw new ErrorResponseException('第三方平台接口请求失败：' . $e->getMessage());
        }
        $payload = json_decode((string)$response->getBody(), true);
        if (!is_array($payload)) {
            throw new ErrorResponseException('第三方平台响应格式错误');
        }
        if ($response->getStatusCode() >= 400 || isset($payload['errcode']) && (int)$payload['errcode'] !== 0) {
            throw new ErrorResponseException((string)($payload['errmsg'] ?? $payload['message'] ?? '第三方平台授权失败'));
        }
        return $payload;
    }

    /** QQ OAuth token 接口返回 query string，不能按 JSON 解析。 */
    private function qqToken(string $clientId, string $secret, string $code, string $redirect): array
    {
        try {
            $response = $this->http->request('GET', 'https://graph.qq.com/oauth2.0/token', [
                'query' => [
                    'grant_type' => 'authorization_code', 'client_id' => $clientId,
                    'client_secret' => $secret, 'code' => $code, 'redirect_uri' => $redirect,
                ],
            ]);
        } catch (GuzzleException $e) {
            throw new ErrorResponseException('QQ 接口请求失败：' . $e->getMessage());
        }
        $data = [];
        parse_str((string)$response->getBody(), $data);
        if ($response->getStatusCode() >= 400 || trim((string)($data['access_token'] ?? '')) === '') {
            throw new ErrorResponseException((string)($data['error_description'] ?? $data['error'] ?? 'QQ 授权失败'));
        }
        return $data;
    }

    /** QQ openid 接口返回 callback(JSON)，提取其中的 JSON 对象。 */
    private function qqOpenId(string $accessToken): array
    {
        if ($accessToken === '') {
            throw new ErrorResponseException('QQ 授权令牌为空');
        }
        try {
            $response = $this->http->request('GET', 'https://graph.qq.com/oauth2.0/me', [
                'query' => ['access_token' => $accessToken],
            ]);
        } catch (GuzzleException $e) {
            throw new ErrorResponseException('QQ 用户接口请求失败：' . $e->getMessage());
        }
        $body = trim((string)$response->getBody());
        if (preg_match('/\{.*\}/s', $body, $matches) !== 1) {
            throw new ErrorResponseException('QQ 用户接口响应格式错误');
        }
        $data = json_decode($matches[0], true);
        if (!is_array($data) || trim((string)($data['openid'] ?? '')) === '') {
            throw new ErrorResponseException('QQ 用户标识获取失败');
        }
        return $data;
    }
}
