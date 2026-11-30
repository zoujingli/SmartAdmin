import { flushPromises, shallowMount } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';

const mocks = vi.hoisted(() => ({
  delete: vi.fn(),
  get: vi.fn(),
  post: vi.fn(),
  put: vi.fn(),
  codes: [] as string[],
}));

vi.mock('#/api/request', () => ({
  requestClient: {
    delete: mocks.delete,
    get: mocks.get,
    post: mocks.post,
    put: mocks.put,
  },
}));

vi.mock('@vben/access', () => ({
  useAccess: () => ({
    hasAccessByCodes: (codes: string[]) => codes.every((code) => mocks.codes.includes(code)),
  }),
}));

vi.mock('vue-router', () => ({
  useRoute: () => ({ path: '/platform/test', query: {} }),
  useRouter: () => ({ push: vi.fn() }),
}));

vi.mock('ant-design-vue', async () => {
  const actual = await vi.importActual<typeof import('ant-design-vue')>('ant-design-vue');
  return {
    ...actual,
    message: { error: vi.fn(), success: vi.fn(), warning: vi.fn(), info: vi.fn() },
  };
});

vi.mock('@vben/common-ui', () => ({
  AppDrawer: { template: '<div><slot /><slot name="extra" /></div>' },
  CrudDetailDescriptions: { template: '<div><slot /></div>' },
  CrudDetailHero: { template: '<div><slot /></div>' },
  CrudDetailLink: { template: '<div><slot /></div>' },
  CrudDetailPanel: { template: '<div><slot /></div>' },
  CrudDetailTagList: { template: '<div><slot /></div>' },
  CrudFilterSummary: { template: '<div><slot /></div>' },
  CrudStatCards: { template: '<div><slot /></div>' },
  CrudStatusTag: { template: '<div><slot /></div>' },
  CrudTableHeader: { template: '<div><slot /></div>' },
  CrudTagList: { template: '<div><slot /></div>' },
  CrudToneTag: { template: '<div><slot /></div>' },
  Page: { template: '<div><slot /><slot name="extra" /></div>' },
  buildCrudTableLocale: (emptyText: string) => ({ emptyText }),
}));

vi.mock('#/components/crud-search-field.vue', () => ({ default: { template: '<div><slot /></div>' } }));
vi.mock('#/components/crud-table-actions.vue', () => ({ default: { template: '<div><slot /></div>' } }));
vi.mock('#/components/app-drawer.vue', () => ({ default: { template: '<div><slot /></div>' } }));
vi.mock('#/components/crud-detail-panel.vue', () => ({ default: { template: '<div><slot /></div>' } }));
vi.mock('#/components/crud-detail-hero.vue', () => ({ default: { template: '<div><slot /></div>' } }));
vi.mock('#/components/crud-detail-descriptions.vue', () => ({ default: { template: '<div><slot /></div>' } }));
vi.mock('#/components/crud-detail-tag-list.vue', () => ({ default: { template: '<div><slot /></div>' } }));
vi.mock('#/components/crud-tone-tag.vue', () => ({ default: { template: '<div><slot /></div>' } }));
vi.mock('#/components/crud-status-tag.vue', () => ({ default: { template: '<div><slot /></div>' } }));
vi.mock('#/components/crud-tag-list.vue', () => ({ default: { template: '<div><slot /></div>' } }));
vi.mock('#/components/crud-table-header.vue', () => ({ default: { template: '<div><slot /></div>' } }));
vi.mock('#/components/crud-filter-summary.vue', () => ({ default: { template: '<div><slot /></div>' } }));

vi.mock('#/utils/crud-excel', () => ({
  exportCrudXlsx: vi.fn(),
  flattenTreeRows: (rows: unknown[]) => rows,
  openCrudImport: vi.fn(),
  parseNumber: (value: unknown, fallback = 0) => Number(value) || fallback,
  parseStatus: (value: unknown, fallback = 1) => Number(value) || fallback,
  statusText: (value: unknown) => String(value),
}));

vi.mock('#/utils/popup', () => ({ popupWidth: { lg: 800, xl: 1000 } }));
vi.mock('#/utils/table', () => ({
  buildTableScrollX: () => { x: 1200; },
  estimateVisibleActionColumnWidth: () => 180,
}));

import DictPage from '../dict/index.vue';
import RolePage from '../role/index.vue';
import TenantPage from '../tenant/index.vue';
import UserPage from '../user/index.vue';

const mountOptions = {
  global: {
    renderStubDefaultSlot: true,
    stubs: {
      AppDrawer: { template: '<div><slot /><slot name="extra" /></div>' },
      CrudTableActions: { template: '<div><slot /></div>' },
      FormModal: { template: '<div><slot /></div>' },
      Tabs: { template: '<div><slot /></div>' },
      TabPane: { template: '<div><slot /></div>' },
    },
  },
};

function responseFor(url: string) {
  if (url.includes('/statistics')) {
    return { total: 0, active: 0, inactive: 0, today_created: 0 };
  }
  if (url.includes('/options')) return [];
  return { items: [], pageInfo: { total: 0 }, extra: { statistics: {} } };
}

async function mountWithFirstFailure(component: any, failedUrl: string) {
  let failed = true;
  mocks.get.mockImplementation(async (url: string) => {
    if (url === failedUrl && failed) {
      failed = false;
      throw new Error(`failed: ${url}`);
    }
    return responseFor(url);
  });
  const wrapper = shallowMount(component, mountOptions);
  await flushPromises();
  return wrapper;
}

beforeEach(() => {
  mocks.delete.mockReset();
  mocks.get.mockReset();
  mocks.post.mockReset();
  mocks.put.mockReset();
  mocks.codes = [];
});

describe('平台管理页面失败重试', () => {
  it.each([
    ['字典', DictPage, 'platform/dict/index', 'loadError', 'loadDictList', ['platform.dict.recovery', 'platform.dict.real-delete']],
    ['客户', TenantPage, 'platform/tenant/index', 'loadError', 'loadTenantList', ['platform.tenant.recovery', 'platform.tenant.real-delete']],
    ['用户', UserPage, 'platform/user/index', 'loadError', 'loadUserList', ['platform.user.recovery', 'platform.user.real-delete']],
    ['角色', RolePage, 'platform/role/index', 'loadError', 'loadRoleList', ['platform.role.recovery', 'platform.role.real-delete']],
  ] as const)('%s列表失败后可通过重试恢复状态', async (_name, component, failedUrl, errorKey, retryMethod, extraCodes) => {
    const baseCode = failedUrl.replace('platform/', 'platform.').replace('/index', '.index').replace('/tree', '.index');
    mocks.codes = [baseCode, ...extraCodes];
    const wrapper = await mountWithFirstFailure(component, failedUrl);
    const vm = wrapper.vm as any;

    expect(vm[errorKey]).toBe(true);
    await vm[retryMethod]();
    await flushPromises();

    expect(vm[errorKey]).toBe(false);
    wrapper.unmount();
  });
});
