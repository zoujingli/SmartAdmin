export interface TenantSelectionOption {
  code: string;
  id: number;
  label: string;
  name: string;
}

const STORAGE_PREFIX = 'smart-system-tenant-id:';

export function normalizeTenantSelectionHost(host: string): string {
  return String(host || '').trim().toLowerCase().replace(/\.+$/, '');
}

export async function tenantSelectionStorageKey(host?: string): Promise<string | null> {
  const normalizedHost = normalizeTenantSelectionHost(
    host ?? (typeof window === 'undefined' ? '' : window.location.host),
  );
  if (!normalizedHost || typeof crypto === 'undefined' || !crypto.subtle) return null;

  try {
    const digest = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(normalizedHost));
    const hash = Array.from(new Uint8Array(digest), (byte) => byte.toString(16).padStart(2, '0')).join('');
    return `${STORAGE_PREFIX}${hash}`;
  } catch {
    return null;
  }
}

export async function readStoredTenantId(host?: string): Promise<number | null> {
  const key = await tenantSelectionStorageKey(host);
  if (!key || typeof window === 'undefined') return null;

  try {
    const value = Number.parseInt(window.localStorage.getItem(key) || '', 10);
    return Number.isSafeInteger(value) && value > 0 ? value : null;
  } catch {
    return null;
  }
}

export async function writeStoredTenantId(id: number, host?: string): Promise<void> {
  const key = await tenantSelectionStorageKey(host);
  if (!key || !Number.isSafeInteger(id) || id <= 0 || typeof window === 'undefined') return;

  try {
    window.localStorage.setItem(key, String(id));
  } catch {
    // 本地缓存不可用时不阻断登录。
  }
}

export async function clearStoredTenantId(host?: string): Promise<void> {
  const key = await tenantSelectionStorageKey(host);
  if (!key || typeof window === 'undefined') return;

  try {
    window.localStorage.removeItem(key);
  } catch {
    // 本地缓存不可用时不阻断登录。
  }
}

export function normalizeTenantSelectionOption(item: any): TenantSelectionOption | null {
  const id = Number(item?.id || 0);
  const code = String(item?.code || '').trim().toLowerCase();
  if (!Number.isSafeInteger(id) || id <= 0 || code === '') return null;

  const name = String(item?.name || '').trim();
  return { id, code, name, label: String(item?.label || `${name}（${code}）`) };
}

export function mergeTenantSelectionOption(options: TenantSelectionOption[], selected?: TenantSelectionOption | null): TenantSelectionOption[] {
  if (!selected || options.some((item) => item.id === selected.id)) return options;
  return [selected, ...options];
}

export function resolveInitialTenantSelection(options: TenantSelectionOption[], cachedId: number | null): TenantSelectionOption | null {
  if (cachedId !== null) return options.find((item) => item.id === cachedId) || null;
  return options.length === 1 ? options[0] || null : null;
}
