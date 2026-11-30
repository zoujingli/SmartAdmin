import { afterEach, describe, expect, it, vi } from 'vitest';
import { initializeBrowserIdentity, authTokenStorageKey, clientIdentityKey, currentTenantCode, entryFromPath, storedAuthToken, tenantCodeFromPath } from '../client-identity';

initializeBrowserIdentity([
  { entry: 'system', default: true, loginPath: '/system/login', routePrefixes: ['/system', '/project'] },
  { entry: 'platform', loginPath: '/platform/login', routePrefixes: ['/platform', '/dashboard'] },
]);

function browser(pathname: string, hash: string, uid: number) {
  const storage = new Map<string, string>();
  vi.stubGlobal('window', { location: { host: 'localhost:9502', pathname, hash }, sessionStorage: { getItem: (key: string) => storage.get(key) || null } });
  const entry = entryFromPath(hash.replace('#', ''));
  storage.set(authTokenStorageKey(entry), `header.${btoa(JSON.stringify({ uid }))}.signature`);
  return storage;
}

afterEach(() => vi.unstubAllGlobals());

describe('客户入口与身份缓存隔离', () => {
  it('路径客户不受其他标签页存储影响', () => {
    browser('/t/first/', '#/system/dashboard', 1);
    const first = clientIdentityKey();
    browser('/t/second/', '#/project/portal', 1);
    expect(currentTenantCode()).toBe('second');
    expect(clientIdentityKey()).not.toBe(first);
    expect(storedAuthToken('platform')).toBeNull();
  });
  it('相同数字用户 ID 的双端与不同业务用户使用不同缓存空间', () => {
    browser('/t/first/', '#/system/dashboard', 1);
    const business = clientIdentityKey();
    browser('/platform', '#/platform/user', 1);
    expect(clientIdentityKey()).not.toBe(business);
    browser('/t/first/', '#/system/dashboard', 2);
    expect(clientIdentityKey()).not.toBe(business);
  });
  it('根域名不沿用历史客户，路径大小写标准化', () => {
    browser('/', '#/system/login', 0);
    expect(currentTenantCode()).toBe('');
    expect(tenantCodeFromPath('/t/Acme/dashboard')).toBe('acme');
    expect(entryFromPath('/project/task')).toBe('system');
    expect(entryFromPath('/platform')).toBe('platform');
  });
});
