import { flushPromises, shallowMount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';
import { Table, Tabs } from 'ant-design-vue';

const mocks = vi.hoisted(() => ({ delete: vi.fn(), get: vi.fn(), post: vi.fn(), put: vi.fn(), codes: [] as string[] }));
vi.mock('#/api/request', () => ({ requestClient: { delete: mocks.delete, get: mocks.get, post: mocks.post, put: mocks.put } }));
vi.mock('#/api/core/password-crypto', () => ({ encryptPasswordFields: vi.fn() }));
vi.mock('@vben/access', () => ({ useAccess: () => ({ hasAccessByCodes: (codes: string[]) => codes.every(code => mocks.codes.includes(code)) }) }));
vi.mock('@vben/common-ui', () => ({
  AppDrawer: { template: '<div />' },
  buildCrudTableLocale: (emptyText: string) => ({ emptyText }),
  CrudTableHeader: { template: '<div />' },
  Page: { template: '<div><slot /><slot name="extra" /></div>' },
}));
import OrganizationPage from '../organization/index.vue';
import UserPage from '../user/index.vue';
import RolePage from '../role/index.vue';

const container = defineComponent({ setup: (_, { slots }) => () => h('div', [slots.default?.(), slots.extra?.()]) });
const options = { global: { renderStubDefaultSlot: true, stubs: { Page: container, TablePanel: container, SearchPanel: container, AppDrawer: defineComponent({ setup: () => () => h('div') }), CrudTableActions: true } } };
beforeEach(() => {
  mocks.delete.mockReset();
  mocks.get.mockReset();
  mocks.post.mockReset();
  mocks.put.mockReset();
  mocks.codes = [];
});

describe('系统管理页面的独立权限和异步状态', () => {
  it('仅有用户列表权限时显示列表，不请求角色和组织选项', async () => {
    mocks.codes = ['system.user.index'];
    mocks.get.mockImplementation(async (url: string) => url.endsWith('/profile') ? { userId: 8 } : { items: [{ userId: 8, username: 'reader' }], pageInfo: { total: 1 } });
    const wrapper = shallowMount(UserPage, options);
    await flushPromises();
    expect(mocks.get.mock.calls.map(call => call[0]).sort()).toEqual(['system/user/index', 'system/user/profile']);
    expect(wrapper.findComponent(Table).props('dataSource')).toEqual([expect.objectContaining({ id: 8, username: 'reader' })]);
    wrapper.unmount();
  });

  it('仅有角色列表权限时不请求权限树', async () => {
    mocks.codes = ['system.role.index'];
    mocks.get.mockResolvedValue({ items: [{ id: 2, name: '只读角色', nodes: [] }], pageInfo: { total: 1 } });
    const wrapper = shallowMount(RolePage, options);
    await flushPromises();
    expect(mocks.get).toHaveBeenCalledTimes(1);
    expect(mocks.get).toHaveBeenCalledWith('system/role/index', expect.anything());
    expect(wrapper.findComponent(Table).props('dataSource')).toHaveLength(1);
    wrapper.unmount();
  });

  it('系统角色授权保存只提交权限编码，不提交菜单树内部 key', async () => {
    mocks.codes = ['system.role.index', 'system.role.create', 'system.role.permission'];
    mocks.get.mockImplementation(async (url: string) => {
      if (url === 'system/role/index') {
        return { items: [], pageInfo: { total: 0 } };
      }
      if (url === 'system/role/nodes') {
        return [{
          node: 'system.user.index',
          name: '系统用户',
          menu_id: 3010,
          menu_name: '系统用户',
          menu_path: [
            { id: 3000, pid: 0, name: '系统管理', type: 'D', sort: 10 },
            { id: 3080, pid: 3000, name: '账号权限', type: 'D', sort: 90 },
            { id: 3010, pid: 3080, name: '系统用户', type: 'M', sort: 90 },
          ],
        }];
      }
      throw new Error(`unexpected request: ${url}`);
    });
    mocks.post.mockRejectedValue(new Error('save stopped after payload capture'));

    const wrapper = shallowMount(RolePage, options);
    await flushPromises();
    const vm = wrapper.vm as any;
    vm.openCreate();
    await flushPromises();

    vm.form.nodes = ['system.user.index', 'group:menu:3000', 'menu:3010'];
    vm.handlePermissionSelection(['group:menu:3000', 'menu:3010']);
    expect(vm.form.nodes).toEqual(['system.user.index']);
    await expect(vm.save()).rejects.toThrow('save stopped after payload capture');

    expect(mocks.post).toHaveBeenCalledWith(
      'system/role/create',
      expect.objectContaining({ nodes: ['system.user.index'] }),
    );
    wrapper.unmount();
  });

  it('节点目录加载成功后过滤未知历史编码并保留筛选范围外的有效授权', async () => {
    mocks.codes = ['system.role.index', 'system.role.create', 'system.role.permission'];
    mocks.get.mockImplementation(async (url: string) => {
      if (url === 'system/role/index') {
        return { items: [], pageInfo: { total: 0 } };
      }
      if (url === 'system/role/nodes') {
        return [
          {
            node: 'system.user.index',
            name: '系统用户',
            menu_id: 3010,
            menu_path: [
              { id: 3000, pid: 0, name: '系统管理', type: 'D', sort: 10 },
              { id: 3010, pid: 3000, name: '系统用户', type: 'M', sort: 90 },
            ],
          },
          {
            node: 'system.role.index',
            name: '系统角色',
            menu_id: 3020,
            menu_path: [
              { id: 3000, pid: 0, name: '系统管理', type: 'D', sort: 10 },
              { id: 3020, pid: 3000, name: '系统角色', type: 'M', sort: 80 },
            ],
          },
        ];
      }
      throw new Error(`unexpected request: ${url}`);
    });

    const wrapper = shallowMount(RolePage, options);
    await flushPromises();
    const vm = wrapper.vm as any;
    vm.openCreate();
    await flushPromises();

    vm.form.nodes = ['system.user.index', 'system.role.index', 'system.stale.permission'];
    expect(vm.selectedPermissionKeys).toEqual(['menu:3010', 'menu:3020']);

    vm.handlePermissionSelection(['menu:3010', 'menu:3020']);
    expect(vm.form.nodes).toEqual(['system.user.index', 'system.role.index']);

    vm.openEdit({
      id: 1,
      code: 'system',
      name: '系统角色',
      nodes: ['system.user.index', 'system.stale.permission'],
    });
    expect(vm.form.nodes).toEqual(['system.user.index']);
    wrapper.unmount();
  });

  it('权限节点加载失败时禁止提交并允许重试，且保存保留原授权', async () => {
    mocks.codes = ['system.role.index', 'system.role.create', 'system.role.permission'];
    let failNodes = true;
    mocks.get.mockImplementation(async (url: string) => {
      if (url === 'system/role/index') {
        return { items: [], pageInfo: { total: 0 } };
      }
      if (url === 'system/role/nodes') {
        if (failNodes) throw new Error('nodes unavailable');
        return [{
          node: 'system.user.index',
          name: '系统用户',
          menu_id: 3010,
          menu_name: '系统用户',
          menu_path: [
            { id: 3000, pid: 0, name: '系统管理', type: 'D', sort: 10 },
            { id: 3080, pid: 3000, name: '账号权限', type: 'D', sort: 90 },
            { id: 3010, pid: 3080, name: '系统用户', type: 'M', sort: 90 },
          ],
        }];
      }
      throw new Error(`unexpected request: ${url}`);
    });
    mocks.post.mockRejectedValue(new Error('save blocked'));

    const wrapper = shallowMount(RolePage, options);
    await flushPromises();
    const vm = wrapper.vm as any;
    vm.openCreate();
    await flushPromises();
    expect(vm.nodesFailed).toBe(true);
    expect(vm.drawerOpen).toBe(true);

    failNodes = false;
    vm.loadNodes();
    await flushPromises();
    expect(vm.nodesFailed).toBe(false);
    expect(vm.nodesLoaded).toBe(true);
    expect(vm.permissionGroups).toEqual([
      expect.objectContaining({
        key: 'group:menu:3000',
        selectable: false,
        children: [
          expect.objectContaining({
            key: 'menu:3080',
            label: '账号权限',
            children: [expect.objectContaining({ key: 'menu:3010', code: 'system.user.index' })],
          }),
        ],
      }),
    ]);

    vm.form.nodes = ['system.hidden.permission'];
    vm.nodesFailed = true;
    await expect(vm.save()).rejects.toThrow('save blocked');
    expect(mocks.post).toHaveBeenCalledWith('system/role/create', expect.not.objectContaining({ nodes: expect.anything() }));
    expect(vm.form.nodes).toEqual(['system.hidden.permission']);
    wrapper.unmount();
  });

  it('权限节点成功返回空数组时保存省略 nodes，避免覆盖原授权', async () => {
    mocks.codes = ['system.role.index', 'system.role.create', 'system.role.permission'];
    mocks.get.mockImplementation(async (url: string) => {
      if (url === 'system/role/index') {
        return { items: [], pageInfo: { total: 0 } };
      }
      if (url === 'system/role/nodes') {
        return [];
      }
      throw new Error(`unexpected request: ${url}`);
    });
    mocks.post.mockRejectedValue(new Error('save blocked'));

    const wrapper = shallowMount(RolePage, options);
    await flushPromises();
    const vm = wrapper.vm as any;
    vm.openCreate();
    await flushPromises();

    expect(vm.nodesLoaded).toBe(true);
    expect(vm.nodes).toEqual([]);
    vm.form.nodes = ['system.hidden.permission'];
    await expect(vm.save()).rejects.toThrow('save blocked');

    expect(mocks.post).toHaveBeenCalledWith('system/role/create', expect.not.objectContaining({ nodes: expect.anything() }));
    expect(vm.form.nodes).toEqual(['system.hidden.permission']);
    wrapper.unmount();
  });

  it('仅有岗位权限时默认打开岗位，不发起部门请求', async () => {
    mocks.codes = ['system.post.index'];
    mocks.get.mockResolvedValue({ items: [], pageInfo: { total: 0 } });
    const wrapper = shallowMount(OrganizationPage, options);
    await flushPromises();
    expect(wrapper.findComponent(Tabs).props('activeKey')).toBe('post');
    expect(mocks.get.mock.calls.map(call => call[0])).toEqual(['system/organization/post/index']);
    wrapper.unmount();
  });

  it('部门请求未完成时切换岗位仍发起请求，分别保留总数', async () => {
    mocks.codes = ['system.dept.index', 'system.post.index'];
    let finishDept!: (value: unknown) => void;
    mocks.get.mockImplementation((url: string) => {
      if (url === 'system/organization/dept/index') return new Promise(resolve => { finishDept = resolve; });
      if (url.endsWith('/options')) return Promise.resolve([]);
      return Promise.resolve({ items: [{ id: 7, name: '岗位' }], pageInfo: { total: 7 } });
    });
    const wrapper = shallowMount(OrganizationPage, options);
    wrapper.findComponent(Tabs).vm.$emit('update:activeKey', 'post');
    await flushPromises();
    expect(mocks.get).toHaveBeenCalledWith('system/organization/post/index', expect.anything());
    finishDept({ items: [{ id: 3, name: '部门' }], pageInfo: { total: 3 } });
    await flushPromises();
    const tables = wrapper.findAllComponents(Table);
    expect(tables.map(table => table.props('pagination'))).toEqual([expect.objectContaining({ total: 3 }), expect.objectContaining({ total: 7 })]);
    expect(tables.map(table => table.props('loading'))).toEqual([false, false]);
    wrapper.unmount();
  });
});
