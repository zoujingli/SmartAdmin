import { flushPromises, shallowMount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const mocks = vi.hoisted(() => ({
  get: vi.fn(),
  post: vi.fn(),
  codes: [] as string[],
}));

vi.mock('#/api/request', () => ({
  requestClient: {
    get: mocks.get,
    post: mocks.post,
  },
}));

vi.mock('@vben/access', () => ({
  useAccess: () => ({
    hasAccessByCodes: (codes: string[]) => codes.every((code) => mocks.codes.includes(code)),
  }),
}));

vi.mock('@vben/common-ui', () => ({
  CrudToneTag: { template: '<span><slot /></span>' },
  Page: { template: '<div><slot /><slot name="extra" /></div>' },
}));

vi.mock('#/components/crud-table-actions.vue', () => ({ default: { template: '<div><slot /></div>' } }));
vi.mock('../tenant/modules/workspace-connection-form.vue', () => ({ default: { template: '<div />' } }));
vi.mock('#/utils/table', () => ({
  buildTableScrollX: () => ({ x: 1200 }),
  estimateVisibleActionColumnWidth: () => 180,
}));

import WorkspacePage from '../tenant/workspace.vue';

const mountOptions = {
  global: {
    renderStubDefaultSlot: true,
    stubs: {
      WorkspaceConnectionForm: { template: '<div />' },
    },
  },
};

beforeEach(() => {
  mocks.get.mockReset();
  mocks.post.mockReset();
  mocks.codes = ['platform.workspace.index', 'platform.workspace.upgrade'];
  mocks.get.mockResolvedValue({ items: [], total: 0, target_version: 'v3' });
});

describe('客户独立库数据管理', () => {
  it('脏差异数据不会阻塞页面，并禁止确认升级', async () => {
    const wrapper = shallowMount(WorkspacePage, mountOptions);
    await flushPromises();

    const vm = wrapper.vm as any;
    vm.selected = {
      id: 11,
      tenant_id: 8,
      name: '客户 A',
      code: 'customer-a',
      alias: '客户 A 独立库',
      database: 'customer_a',
      active: 0,
      connection_state: 'online',
      maintenance: 0,
      revision: 2,
      state: 'outdated',
      version: 'v2',
      last_task: 31,
      error: '',
    };
    vm.task = {
      id: 31,
      source_id: 11,
      tenant_id: 8,
      revision: 2,
      operation: 'upgrade',
      operator_id: 5,
      target_alias: '客户 A 独立库',
      target_active: 0,
      confirm_task_id: 0,
      step: 'schema',
      status: 'awaiting_confirmation',
      username: '',
      error: '',
      version: 'v3',
      backup: '',
      differences: '{invalid',
      actions: [],
    };
    await wrapper.vm.$nextTick();

    expect(vm.differences).toEqual([]);
    expect(vm.differencesInvalid).toBe(true);
    expect(vm.canConfirm).toBe(false);
    expect(vm.columns.find((column: { key?: string }) => column.key === 'database')).toMatchObject({
      title: '数据库别名 / 数据库名',
    });

    vm.task.differences = 42;
    await wrapper.vm.$nextTick();
    expect(vm.differences).toEqual([]);
    expect(vm.differencesInvalid).toBe(true);
    wrapper.unmount();
  });
});
