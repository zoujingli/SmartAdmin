import { describe, expect, it } from 'vitest';

import { resolveFallbackHomePath } from '../fallback-home';

const backendHomes = [
  { routePrefix: '/system/example', homePath: '/system/example/config' },
  { routePrefix: '/system/inventory', homePath: '/system/inventory/dashboard' },
  { routePrefix: '/system/work', homePath: '/system/work/portal' },
  { routePrefix: '/integration/client', homePath: '/integration/client/account' },
];

const authEntries = [
  { entry: 'work', routePrefixes: ['/work'], homePath: '/work/portal' },
  { entry: 'portal', routePrefixes: ['/portal'], homePath: '/portal/portal' },
  { entry: 'inventory', routePrefixes: ['/inventory'], homePath: '/inventory/self' },
  { entry: 'default', routePrefixes: ['/system', '/dashboard'], homePath: '/dashboard' },
];

function resolve(path: string, extraBackendHomes = backendHomes) {
  return resolveFallbackHomePath(path, {
    authEntries,
    backendHomes: extraBackendHomes,
    defaultHomePath: '/dashboard',
  });
}

describe('resolveFallbackHomePath', () => {
  it('routes Example backend fallback pages to Example plugin home', () => {
    expect(resolve('/system/example/not-exists')).toBe('/system/example/config');
  });

  it('routes Inventory backend fallback pages to Inventory plugin home', () => {
    expect(resolve('/system/inventory/not-exists')).toBe('/system/inventory/dashboard');
  });

  it('routes Work backend fallback pages to Work plugin home', () => {
    expect(resolve('/system/work/not-exists')).toBe('/system/work/portal');
  });

  it('routes backend plugin pages outside the default backend prefix to their plugin home', () => {
    expect(resolve('/integration/client/not-exists')).toBe('/integration/client/account');
  });

  it('routes Work frontend fallback pages to Work frontend home', () => {
    expect(resolve('/work/not-exists')).toBe('/work/portal');
  });

  it('falls back to platform default home when no plugin context matches', () => {
    expect(resolve('/unknown/not-exists')).toBe('/dashboard');
  });

  it('uses longest matched prefix and avoids similar-prefix false positives', () => {
    expect(resolve('/system/work/report/not-exists', [
      ...backendHomes,
      { routePrefix: '/system/work/report', homePath: '/system/work/report' },
    ])).toBe('/system/work/report');
    expect(resolve('/system/examplex/not-exists')).toBe('/dashboard');
  });

  it('normalizes route query, hash and trailing slash before matching', () => {
    expect(resolve('/system/example/not-exists?from=test#hash')).toBe('/system/example/config');
    expect(resolve('/work/not-exists/')).toBe('/work/portal');
  });
});
