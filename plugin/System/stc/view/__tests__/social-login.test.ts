import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it } from 'vitest';

const viewRoot = resolve(__dirname, '..');
const loginPage = readFileSync(resolve(viewRoot, 'login/index.vue'), 'utf8');
const callbackPage = readFileSync(resolve(viewRoot, 'login/social-callback.vue'), 'utf8');
const routes = readFileSync(resolve(viewRoot, 'routes.ts'), 'utf8');
const authServicePath = resolve(viewRoot, '../../src/Service/SystemSocialAuthService.php');
const configServicePath = resolve(viewRoot, '../../src/Service/SystemSocialConfigService.php');

function source(path: string): string {
  try { return readFileSync(path, 'utf8'); } catch { return ''; }
}

function parseOptions(items: unknown[]) {
  return items
    .map((item: any) => ({
      provider: String(item?.provider || '').trim(),
      product_type: String(item?.product_type || '').trim(),
      label: String(item?.label || item?.name || '').trim(),
      icon: String(item?.icon || item?.provider || '').trim(),
    }))
    .filter((item) => item.provider && item.product_type && item.label);
}

describe('System 第三方登录契约', () => {
  it('只展示服务端返回的有效 provider，空配置不会渲染入口', () => {
    expect(parseOptions([
      { provider: 'dingtalk', product_type: 'web', label: '钉钉' },
      { provider: 'wechat', product_type: 'open_platform', label: '微信' },
      { provider: '', product_type: 'qq', label: 'QQ' },
      { provider: 'qq', product_type: 'web', label: '' },
    ])).toEqual([
      { provider: 'dingtalk', product_type: 'web', label: '钉钉', icon: 'dingtalk' },
      { provider: 'wechat', product_type: 'open_platform', label: '微信', icon: 'wechat' },
    ]);
    expect(loginPage).toContain('socialOptionsVisible');
    expect(loginPage).toContain(':show-third-party-login="socialOptionsVisible"');
  });

  it('客户切换后清理旧平台并按新客户重新读取', () => {
    expect(loginPage).toContain('socialOptions.value = []');
    expect(loginPage).toContain('loadSocialOptions(tenantCode.value)');
    expect(loginPage).toContain('getSocialOptions');
    expect(loginPage).toContain('tenant_code');
  });

  it('社交登录成功后回到业务首页或原始目标，不把回调页作为目标', () => {
    expect(loginPage).toContain("redirect !== '/system/social/callback'");
    expect(loginPage).toContain(": '/system/recovery'");
    expect(callbackPage).toContain("requestedRedirect === '/system/social/callback'");
  });

  it('第三方回调页面要求完整授权参数并调用统一会话登录', () => {
    expect(callbackPage).toContain("queryValue('provider')");
    expect(callbackPage).toContain("queryValue('product_type')");
    expect(callbackPage).toContain("queryValue('code')");
    expect(callbackPage).toContain("queryValue('state')");
    expect(callbackPage).toContain('authStore.socialLogin');
    expect(callbackPage).toContain("queryValue('purpose')");
    expect(callbackPage).toContain('socialBind');
    expect(routes).toContain("path: '/system/social/callback'");
  });

  it('后端配置和授权服务必须保留密钥掩码并绑定租户状态', () => {
    const configService = source(configServicePath);
    const authService = source(authServicePath);
    expect(configService).toContain('SystemSocialSecret::mask');
    expect(configService).toContain('SystemSocialSecret::encrypt');
    expect(configService).toContain('SystemSocialSecret::isMask');
    expect(authService).toContain('consumeState');
    expect(authService).toContain('callbackRedirect');
    expect(authService).toContain('tenant_id');
    expect(authService).toContain('provider_user_id');
  });

  it('微信产品类型和 QQ 响应格式使用对应授权适配', () => {
    const authService = source(authServicePath);
    expect(authService).toContain("product === 'official_account'");
    expect(authService).toContain('connect/oauth2/authorize');
    expect(authService).toContain('connect/qrconnect');
    expect(authService).toContain('qqToken');
    expect(authService).toContain('qqOpenId');
  });
});
