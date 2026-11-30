import { afterEach, describe, expect, it, vi } from 'vitest';

import {
  clearStoredTenantId,
  mergeTenantSelectionOption,
  normalizeTenantSelectionHost,
  readStoredTenantId,
  resolveInitialTenantSelection,
  tenantSelectionStorageKey,
  writeStoredTenantId,
  type TenantSelectionOption,
} from '../login/tenant-selection';

const options: TenantSelectionOption[] = [
  { id: 1, code: 'demo', name: '演示系统', label: '演示系统（demo）' },
  { id: 2, code: 'acme', name: 'Acme', label: 'Acme（acme）' },
];

afterEach(() => vi.unstubAllGlobals());

describe('System 登录客户主体选择缓存', () => {
  it('按缓存优先，缓存失效时不自动切换，只有无缓存单项才默认选择', () => {
    expect(resolveInitialTenantSelection(options, 2)?.code).toBe('acme');
    expect(resolveInitialTenantSelection(options.slice(0, 1), 99)).toBeNull();
    expect(resolveInitialTenantSelection(options.slice(0, 1), null)?.code).toBe('demo');
    expect(resolveInitialTenantSelection(options, null)).toBeNull();
  });

  it('按 host 规范化并使用 SHA-256 哈希键，不直接暴露域名', async () => {
    vi.stubGlobal('crypto', { subtle: { digest: vi.fn(async () => new Uint8Array(32).buffer) } });

    expect(normalizeTenantSelectionHost(' Example.COM... ')).toBe('example.com');
    const key = await tenantSelectionStorageKey('Example.COM.');
    expect(key).toBe(`smart-system-tenant-id:${'00'.repeat(32)}`);
    expect(key).not.toContain('example.com');
  });

  it('选择后写入 ID，清空后删除当前 host 的缓存', async () => {
    const values = new Map<string, string>();
    vi.stubGlobal('window', {
      location: { host: 'system.example.com' },
      localStorage: {
        getItem: (key: string) => values.get(key) || null,
        setItem: (key: string, value: string) => values.set(key, value),
        removeItem: (key: string) => values.delete(key),
      },
    });
    vi.stubGlobal('crypto', { subtle: { digest: vi.fn(async () => new Uint8Array(32).buffer) } });

    await writeStoredTenantId(7);
    expect(await readStoredTenantId()).toBe(7);
    await clearStoredTenantId();
    expect(await readStoredTenantId()).toBeNull();
  });

  it('搜索结果不覆盖已选项', () => {
    expect(mergeTenantSelectionOption([options[1]!], options[0]!)).toEqual([options[0], options[1]]);
    expect(mergeTenantSelectionOption(options, options[0]!)).toEqual(options);
  });
});
