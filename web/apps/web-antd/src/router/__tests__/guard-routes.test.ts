import type { RouteLocationNormalized } from 'vue-router';

import { describe, expect, it } from 'vitest';

import {
  isProjectFlowProgressDemoRoute,
  routeReentry,
  shouldRebuildAccessRoutes,
} from '../guard-routes';

function route(value: {
  ignoreAccess?: boolean;
  matchedNames?: string[];
  name?: string;
  path: string;
}) {
  return {
    matched: (value.matchedNames || []).map((name) => ({ name })),
    meta: { ignoreAccess: value.ignoreAccess },
    name: value.name,
    path: value.path,
  } as Pick<RouteLocationNormalized, 'matched' | 'meta' | 'name' | 'path'>;
}

describe('shouldRebuildAccessRoutes', () => {
  const coreRouteNames = ['Login', 'Root'];

  it.each([
    '/platform/demo-a/dashboard',
    '/platform/demo-b/sync-log',
    '/platform/demo-c/portal',
    '/platform/demo-d/account',
  ])('rebuilds backend plugin fallback routes declared by plugin.json: %s', (path) => {
    const backendPrefixes = [
      '/platform/demo-a',
      '/platform/demo-b',
      '/platform/demo-c',
      '/platform/demo-d',
    ];
    const result = shouldRebuildAccessRoutes(route({
      name: 'FallbackNotFound',
      path,
    }), {
      coreRouteNames,
      isEntryPath: (value) => value.startsWith('/platform'),
      // 后台插件入口来自 plugin.json apps，首跳可能早于后端菜单动态路由生成。
      isKnownAccessPath: (value) => backendPrefixes.some((prefix) => value === prefix || value.startsWith(`${prefix}/`)),
    });

    expect(result).toBe(true);
  });

  it.each([
    '/demo-a/dashboard',
    '/demo-b/sync-log',
    '/project/portal',
  ])('rebuilds secondary auth-entry fallback routes declared by plugins: %s', (path) => {
    const authEntryPrefixes = ['/demo-a', '/demo-b', '/project'];
    const result = shouldRebuildAccessRoutes(route({
      name: 'FallbackNotFound',
      path,
    }), {
      coreRouteNames,
      isEntryPath: (value) => authEntryPrefixes.some((prefix) => value === prefix || value.startsWith(`${prefix}/`)),
      isKnownAccessPath: (value) => authEntryPrefixes.some((prefix) => value === prefix || value.startsWith(`${prefix}/`)),
    });

    expect(result).toBe(true);
  });

  it('rebuilds routes when fallback is found in matched records', () => {
    const result = shouldRebuildAccessRoutes(route({
      matchedNames: ['Root', 'FallbackNotFound'],
      name: 'Root',
      path: '/system/demo-b/region',
    }), {
      coreRouteNames: [],
      isEntryPath: (path) => path.startsWith('/system/demo-b'),
      isKnownAccessPath: (path) => path === '/system/demo-b/region',
    });

    expect(result).toBe(true);
  });

  it('does not rebuild core or ignored routes', () => {
    expect(shouldRebuildAccessRoutes(route({
      name: 'Login',
      path: '/demo/login',
    }), {
      coreRouteNames,
      isEntryPath: () => true,
      isKnownAccessPath: () => true,
    })).toBe(false);

    expect(shouldRebuildAccessRoutes(route({
      ignoreAccess: true,
      name: 'FallbackNotFound',
      path: '/system/demo-b/region',
    }), {
      coreRouteNames,
      isEntryPath: () => true,
      isKnownAccessPath: () => true,
    })).toBe(false);
  });

  it('does not rebuild true unknown paths outside the current entry', () => {
    const result = shouldRebuildAccessRoutes(route({
      name: 'FallbackNotFound',
      path: '/unknown/not-exists',
    }), {
      coreRouteNames,
      isEntryPath: (path) => path.startsWith('/system/'),
      isKnownAccessPath: () => false,
    });

    expect(result).toBe(false);
  });

  it('does not rebuild deprecated paths that only match an auth-entry prefix', () => {
    const result = shouldRebuildAccessRoutes(route({
      name: 'FallbackNotFound',
      path: '/system/demo/deprecated',
    }), {
      coreRouteNames,
      isEntryPath: (path) => path.startsWith('/system/demo'),
      isKnownAccessPath: (path) => path === '/system/demo/workspace',
    });

    expect(result).toBe(false);
  });

  it('re-enters fallback paths without carrying stale matched or meta snapshots', () => {
    const result = routeReentry({
      hash: '#section',
      path: '/system/demo-b/region',
      query: { tab: 'data' },
    });

    expect(result).toEqual({
      hash: '#section',
      path: '/system/demo-b/region',
      query: { tab: 'data' },
      replace: true,
    });
    expect(result).not.toHaveProperty('matched');
    expect(result).not.toHaveProperty('meta');
  });

});

describe('isProjectFlowProgressDemoRoute', () => {
  it('allows only the dev demo query for project flow progress', () => {
    expect(isProjectFlowProgressDemoRoute({
      path: '/project/flow-progress',
      query: { flow_progress_demo: '1' },
    } as Pick<RouteLocationNormalized, 'path' | 'query'>, true)).toBe(true);

    expect(isProjectFlowProgressDemoRoute({
      path: '/project/flow-progress/',
      query: { flow_progress_demo: ['1'] },
    } as Pick<RouteLocationNormalized, 'path' | 'query'>, true)).toBe(true);

    expect(isProjectFlowProgressDemoRoute({
      fullPath: '/project/flow-progress?flow_progress_demo=1',
      path: '/project/flow-progress',
      query: {},
    } as Pick<RouteLocationNormalized, 'fullPath' | 'path' | 'query'>, true)).toBe(true);

    expect(isProjectFlowProgressDemoRoute({
      fullPath: '/project/gantt?flow_progress_demo=1',
      path: '/project/gantt',
      query: {},
    } as Pick<RouteLocationNormalized, 'fullPath' | 'path' | 'query'>, true)).toBe(true);
  });

  it('does not allow production, missing query or other project pages', () => {
    const routeValue = {
      path: '/project/flow-progress',
      query: { flow_progress_demo: '1' },
    } as Pick<RouteLocationNormalized, 'path' | 'query'>;

    expect(isProjectFlowProgressDemoRoute(routeValue, false)).toBe(false);
    expect(isProjectFlowProgressDemoRoute({
      path: '/project/flow-progress',
      query: {},
    } as Pick<RouteLocationNormalized, 'path' | 'query'>, true)).toBe(false);
    expect(isProjectFlowProgressDemoRoute({
      path: '/project/task',
      query: { flow_progress_demo: '1' },
    } as Pick<RouteLocationNormalized, 'path' | 'query'>, true)).toBe(false);
  });
});
