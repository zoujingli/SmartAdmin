interface ClientAuthEntry {
  default?: boolean;
  entry: string;
  loginPath: string;
  routePrefixes?: string[];
}

let entries: ClientAuthEntry[] = [];

/** 在偏好与 Store 初始化前装配插件入口；壳层不维护第二份登录地址。 */
export function initializeBrowserIdentity(configs: ClientAuthEntry[]): void {
  entries = configs;
  normalizeBrowserEntry();
  bootIdentityKey = clientIdentityKey();
}

function defaultEntry(): ClientAuthEntry {
  const entry = entries.find((item) => item.default) || entries[0];
  if (!entry) throw new Error('未注册认证入口');
  return entry;
}

/** 客户由访问入口确定；标签页之间不共享可变客户状态。JWT 内容只用于缓存命名，授权始终由服务端判断。 */
export function tenantCodeFromPath(path: string): string {
  const match = path.match(/^\/t\/([^/]+)(?:\/|$)/i);
  if (!match?.[1]) return '';
  try { return decodeURIComponent(match[1]).trim().toLowerCase(); }
  catch { return match[1]; }
}

export function currentTenantCode(): string {
  return typeof window === 'undefined' ? '' : tenantCodeFromPath(window.location.pathname);
}

/** 服务器直达路径统一转换为公共壳的 hash 路由，保留客户路径与 OAuth 查询参数。 */
export function normalizeBrowserEntry(): void {
  if (typeof window === 'undefined') return;
  const url = new URL(window.location.href);
  const code = tenantCodeFromPath(url.pathname);
  const prefix = code ? `/t/${encodeURIComponent(code)}/` : '/';
  const path = code ? url.pathname.replace(/^\/t\/[^/]+\/?/i, '/') : url.pathname;
  if (url.hash) {
    if (url.pathname !== prefix) { url.pathname = prefix; window.history.replaceState(null, '', url.href); }
    return;
  }
  const entry = entries.find((item) => path === `/${item.entry}`);
  url.hash = `${entry?.loginPath || (path === '/' ? defaultEntry().loginPath : path)}${url.search}`;
  url.pathname = prefix;
  url.search = '';
  window.history.replaceState(null, '', url.href);
}

export function entryFromPath(path: string): string {
  return entries.find((entry) => entry.routePrefixes?.some((prefix) => path === prefix || path.startsWith(`${prefix}/`)))?.entry || defaultEntry().entry;
}

export function currentEntry(): string {
  if (typeof window === 'undefined') return defaultEntry().entry;
  return entryFromPath(window.location.hash.replace(/^#/, '') || window.location.pathname);
}

export function clientContextKey(entry: string = currentEntry()): string {
  const host = typeof window === 'undefined' ? 'server' : window.location.host;
  return `${host}:${entry}:${entry === 'platform' ? 'platform' : currentTenantCode() || 'domain'}`;
}

export function authTokenStorageKey(entry: string): string {
  return `smart-auth-token:${clientContextKey(entry)}`;
}

export function storedAuthToken(entry: string = currentEntry()): null | string {
  return typeof window === 'undefined' ? null : window.sessionStorage.getItem(authTokenStorageKey(entry));
}

export function tokenIdentity(token: null | string): string {
  try {
    const encoded = token?.split('.')[1];
    if (!encoded) return 'guest';
    const claims = JSON.parse(atob(encoded.replace(/-/g, '+').replace(/_/g, '/')));
    const uid = Number(claims.uid);
    return Number.isSafeInteger(uid) && uid > 0 ? `u${uid}:h${Number(claims.handoff_id) || 0}` : 'guest';
  } catch { return 'guest'; }
}

export function clientIdentityKey(entry: string = currentEntry()): string {
  return `${clientContextKey(entry)}:${tokenIdentity(storedAuthToken(entry))}`;
}

/** 登录/退出、跨端切换重新装载壳，Pinia、偏好、标签页均使用新身份的独立命名空间。 */
export let bootIdentityKey = '';

export function reloadForChangedIdentity(path: string, entry: string = currentEntry()): boolean {
  if (typeof window === 'undefined' || bootIdentityKey === clientIdentityKey(entry)) return false;
  const target = new URL(window.location.href);
  target.hash = path;
  // 仅修改 hash 不会重新装载页面；先替换历史，再显式重载以重建身份命名空间。
  window.history.replaceState(null, '', target.href);
  window.location.reload();
  return true;
}
