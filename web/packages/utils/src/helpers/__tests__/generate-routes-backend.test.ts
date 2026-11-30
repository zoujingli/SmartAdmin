import { describe, expect, it, vi } from 'vitest';

import { generateRoutesByBackend } from '../generate-routes-backend';

function findRoute(rows: any[], path: string): any {
  for (const row of rows) {
    if (row.path === path) {
      return row;
    }

    const matched = findRoute(row.children || [], path);
    if (matched) {
      return matched;
    }
  }

  return undefined;
}

describe('generateRoutesByBackend', () => {
  it('uses the root layout only once for nested menu directories', async () => {
    const layout = vi.fn();
    const page = vi.fn();
    const routes = await generateRoutesByBackend({
      fetchMenuListAsync: async () => [{
        name: 'business', path: '/business', component: 'BasicLayout', meta: { typeCode: 'D' },
        children: [{
          name: 'group', path: '/business/group', component: 'BasicLayout', meta: { typeCode: 'D' },
          children: [{ name: 'page', path: '/business/page', component: '/demo.vue', meta: { typeCode: 'M' } }],
        }],
      }],
      layoutMap: { BasicLayout: layout },
      pageMap: { '/demo.vue': page },
    } as any);
    expect(findRoute(routes, '/business')?.component).toBeUndefined();
    expect(findRoute(routes, '/business/group')?.component).toBeUndefined();
    expect(findRoute(routes, '/business/page')?.component).toBe(page);
  });

  it('resolves plugin page aliases without falling back to not found', async () => {
    const dashboardComponent = vi.fn();
    const notFoundComponent = vi.fn();

    const routes = await generateRoutesByBackend({
      fetchMenuListAsync: async () => [
        {
          name: 'demo_dashboard',
          path: '/demo/dashboard',
          component: '@plugin/Demo/views/dashboard/index.vue',
          meta: { title: '插件看板' },
        },
      ],
      pageMap: {
        '../views/_core/fallback/not-found.vue': notFoundComponent,
        '@plugin/Demo/views/dashboard/index.vue': dashboardComponent,
      },
    } as any);

    expect(findRoute(routes, '/demo/dashboard')?.component).toBe(dashboardComponent);
    expect(findRoute(routes, '/demo/dashboard')?.component).not.toBe(notFoundComponent);
  });
});
