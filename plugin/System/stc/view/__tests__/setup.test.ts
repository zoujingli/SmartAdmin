import { describe, expect, it, vi } from 'vitest';

vi.mock('../components/impersonation-banner.vue', () => ({ default: {} }));
vi.mock('#/plugins/global-overlay-provider', () => ({ configureGlobalOverlay: vi.fn() }));
vi.mock('#/plugins/menu-provider', () => ({ configureAuthEntryMenuProvider: vi.fn() }));
vi.mock('#/api/request', () => ({ requestClient: { get: vi.fn() } }));

import { toMenuTree } from '../setup';

describe('系统清单菜单树排序', () => {
  it('按 plugin.json 的 sort 倒序构建目录和菜单层级', () => {
    const tree = toMenuTree([
      { id: 20, pid: 0, name: '低优先级', route: '/low', sort: 5, type: 'M' },
      { id: 10, pid: 0, name: '系统管理', route: '/system', sort: 10, type: 'D' },
      { id: 12, pid: 10, name: '用户', route: '/system/user', sort: 80, type: 'M' },
      { id: 11, pid: 10, name: '概览', route: '/system/overview', sort: 100, type: 'M' },
      { id: 13, pid: 10, name: '同序菜单', route: '/system/other', sort: 100, type: 'M' },
    ]);

    expect(tree.map((item) => item.id)).toEqual([10, 20]);
    expect(tree[0]?.children?.map((item: any) => item.id)).toEqual([11, 13, 12]);
    expect(tree[0]?.children?.map((item: any) => item.meta.order)).toEqual([-100, -100, -80]);
  });

  it('忽略按钮节点，同时保留可见页面的目录链', () => {
    const tree = toMenuTree([
      { id: 10, pid: 0, name: '系统管理', route: '/system', sort: 10, type: 'D' },
      { id: 11, pid: 10, name: '用户', route: '/system/user', sort: 20, type: 'M' },
      { id: 12, pid: 11, name: '新增用户', code: 'system.user.create', sort: 10, type: 'B' },
    ]);

    expect(tree).toHaveLength(1);
    expect(tree[0]?.children?.map((item: any) => item.id)).toEqual([11]);
    expect(tree[0]?.children?.[0]?.children).toBeUndefined();
  });
});
