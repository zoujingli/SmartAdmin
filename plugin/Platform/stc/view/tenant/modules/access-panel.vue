<template>
  <Alert v-if="loadError" class="mb-4" type="error" show-icon :message="mode === 'domains' ? '域名加载失败' : '客户账号加载失败'">
    <template #action><Button size="small" :loading="loading" @click="load">重试</Button></template>
  </Alert>
  <template v-else-if="mode === 'domains'">
    <Card class="mb-4" size="small" title="绑定客户域名">
      <p class="text-muted-foreground mb-3 text-xs">
        绑定后，用户访问此域名会自动进入当前客户。请先将 DNS 解析到系统并配置 HTTPS；这里只填写域名本身，不要带协议、路径或参数。
      </p>
      <Row :gutter="[12, 0]">
        <Col :xs="24" :sm="10"><FormItem label="域名"><Input v-model:value="domainForm.domain" placeholder="例如 customer.example.com" /></FormItem></Col>
        <Col :xs="12" :sm="5"><Select v-model:value="domainForm.type" class="w-full"><SelectOption value="custom">客户独立域名</SelectOption><SelectOption value="subdomain">平台子域名</SelectOption></Select></Col>
        <Col :xs="12" :sm="5"><Switch v-model:checked="domainForm.primary_domain" checked-children="主入口" un-checked-children="备用" /></Col>
        <Col :xs="24" :sm="4"><Space><Button type="primary" :disabled="loading" :loading="domainSaving" @click="saveDomain">{{ domainForm.id ? '保存修改' : '绑定域名' }}</Button><Button v-if="domainForm.id" :disabled="domainSaving" @click="resetDomainForm">取消</Button></Space></Col>
      </Row>
    </Card>
    <Table :columns="domainColumns" :data-source="domains" :loading="loading" :locale="{ emptyText: '暂未绑定客户域名' }" :pagination="false" :scroll="domainTableScroll" row-key="id">
      <template #bodyCell="{ column, record }">
        <template v-if="column.key === 'type'">{{ record.type === 'subdomain' ? '子域名' : '自定义域名' }}</template>
        <template v-else-if="column.key === 'primary_domain'"><Tag :color="record.primary_domain ? 'green' : 'default'">{{ record.primary_domain ? '主入口' : '备用入口' }}</Tag></template>
        <template v-else-if="column.key === 'status'"><Tag :color="record.status ? 'green' : 'default'">{{ record.status ? '启用' : '禁用' }}</Tag></template>
        <template v-else-if="column.key === 'action'"><CrudTableActions :actions="domainActions(asDomain(record))" /></template>
      </template>
    </Table>
  </template>
  <template v-else>
    <Row :gutter="[16, 16]" class="crud-search-grid mb-4">
      <Col :xs="24" :sm="12"><SearchField label="账号搜索"><Input v-model:value="keyword" allow-clear placeholder="用户名 / 昵称 / 手机号" @press-enter="searchUsers" /></SearchField></Col>
      <Col class="crud-search-grid__actions">
        <Space wrap>
          <Button :loading="loading" @click="searchUsers">搜索</Button>
          <Button v-if="canGovern" type="primary" @click="openCreateUser">新增账号</Button>
        </Space>
      </Col>
    </Row>
    <Table :columns="userColumns" :data-source="users" :loading="loading" :locale="{ emptyText: '暂无客户账号' }" :pagination="pagination" :scroll="userTableScroll" row-key="id" @change="changeUserPage">
      <template #bodyCell="{ column, record }">
        <template v-if="column.key === 'account'">
          <div class="min-w-0">
            <div class="truncate font-medium">{{ record.username }}</div>
            <div v-if="record.nickname" class="truncate text-xs text-muted-foreground">{{ record.nickname }}</div>
          </div>
        </template>
        <template v-else-if="column.key === 'status'"><Tag :color="record.deleted || Number(record.status) !== 1 ? 'default' : 'green'">{{ record.deleted ? '已删除' : Number(record.status) === 1 ? '启用' : '禁用' }}</Tag></template>
        <template v-else-if="column.key === 'super'"><Tag :color="Number(record.super) === 1 ? 'gold' : 'default'">{{ Number(record.super) === 1 ? '超级管理员' : '普通用户' }}</Tag></template>
        <template v-else-if="column.key === 'action'"><CrudTableActions :actions="userActions(asBusinessUser(record))" :max-inline="2" /></template>
      </template>
    </Table>
    <Modal v-model:open="resetOpen" title="重置业务账号密码" :confirm-loading="resetting" @ok="resetPassword">
      <Alert class="mb-4" message="重置后该账号已有业务会话立即失效，需要使用新密码重新登录。" show-icon type="warning" />
      <Form layout="vertical" :disabled="resetting">
        <FormItem label="新密码" required>
          <InputPassword v-model:value="resetValue" autocomplete="new-password" placeholder="至少 6 位" />
        </FormItem>
      </Form>
    </Modal>
    <Modal v-model:open="createOpen" title="新增客户账号" :confirm-loading="creating" ok-text="创建账号" @ok="createUser">
      <Alert class="mb-4" message="可创建多个超级管理员，至少保留一个启用的超级管理员即可。" show-icon type="info" />
      <Form layout="vertical" :disabled="creating">
        <Row :gutter="[16, 0]">
          <Col :xs="24" :sm="12">
            <FormItem label="用户名" required>
              <Input v-model:value="createForm.username" :maxlength="80" placeholder="请输入登录用户名" />
            </FormItem>
          </Col>
          <Col :xs="24" :sm="12">
            <FormItem label="昵称">
              <Input v-model:value="createForm.nickname" :maxlength="120" placeholder="可选" />
            </FormItem>
          </Col>
          <Col :xs="24" :sm="12">
            <FormItem label="初始密码" required>
              <InputPassword v-model:value="createForm.password" autocomplete="new-password" placeholder="至少 6 位" />
            </FormItem>
          </Col>
          <Col :xs="24" :sm="12">
            <FormItem label="手机号">
              <Input v-model:value="createForm.phone" :maxlength="30" placeholder="可选" />
            </FormItem>
          </Col>
          <Col :span="24">
            <FormItem label="邮箱">
              <Input v-model:value="createForm.email" :maxlength="120" placeholder="可选" />
            </FormItem>
          </Col>
          <Col :span="24">
            <Checkbox v-model:checked="createForm.super">设为超级管理员</Checkbox>
          </Col>
        </Row>
      </Form>
    </Modal>
  </template>
</template>

<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import { Alert, Button, Card, Checkbox, Col, Form, FormItem, Input, InputPassword, message, Modal, Row, Select, SelectOption, Space, Switch, Table, Tag } from 'ant-design-vue';
import { useAccess } from '@vben/access';
import CrudTableActions from '#/components/crud-table-actions.vue';
import SearchField from '#/components/crud-search-field.vue';
import { buildTableScrollX, estimateVisibleActionColumnWidth } from '#/utils/table';
import { tenantApiService, type TenantApi } from '@plugin/Platform/stc/view/api';

export type TenantAccessMode = 'domains' | 'users';
const props = defineProps<{ mode: TenantAccessMode; tenant: { id: number; name: string; code: string } }>();
const { hasAccessByCodes } = useAccess();
const canDomain = computed(() => hasAccessByCodes(['platform.tenant.domain']));
const canGovern = computed(() => hasAccessByCodes(['platform.tenant.update']));
// 抽屉关闭时实例即销毁，延迟返回的请求和确认回调只对原实例有效。
let active = true;
let latestRequest = 0;
onBeforeUnmount(() => { active = false; });
const keyword = ref('');
const pagination = reactive({ current: 1, pageSize: 15, total: 0, showSizeChanger: true });
const loading = ref(false);
const loadError = ref(false);
const domainSaving = ref(false);
const resetOpen = ref(false);
const resetting = ref(false);
const resetValue = ref('');
const resetTarget = ref<TenantApi.BusinessUser | null>(null);
const createOpen = ref(false);
const creating = ref(false);
const createForm = reactive({
  username: '',
  nickname: '',
  password: '',
  phone: '',
  email: '',
  super: false,
});
const domains = ref<TenantApi.TenantDomain[]>([]);
const users = ref<TenantApi.BusinessUser[]>([]);
const domainForm = reactive<{ id: number; domain: string; type: 'custom' | 'subdomain'; primary_domain: boolean; status: number }>({ id: 0, domain: '', type: 'custom', primary_domain: false, status: 1 });
const domainColumns = computed(() => [
  { title: '域名', dataIndex: 'domain', key: 'domain' },
  { title: '类型', key: 'type', width: 110 },
  { title: '入口', key: 'primary_domain', width: 100 },
  { title: '状态', key: 'status', width: 90 },
  { title: '操作', key: 'action', width: estimateVisibleActionColumnWidth(domains.value.map(domainActions)), fixed: 'right' as const },
]);
const userColumns = computed(() => [
  { title: '账号', key: 'account', width: 180 },
  { title: '身份', key: 'super', width: 108 },
  { title: '状态', key: 'status', width: 84 },
  { title: '操作', key: 'action', width: estimateVisibleActionColumnWidth(users.value.map(userActions), { maxInline: 2, maxWidth: 220 }), fixed: 'right' as const },
]);
const domainTableScroll = computed(() => buildTableScrollX(domainColumns.value, { minWidth: 760 }));
const userTableScroll = computed(() => buildTableScrollX(userColumns.value, { minWidth: 600 }));

function asDomain(record: unknown): TenantApi.TenantDomain { return record as TenantApi.TenantDomain; }
function asBusinessUser(record: unknown): TenantApi.BusinessUser { return record as TenantApi.BusinessUser; }

function resetCreateForm() {
  Object.assign(createForm, { username: '', nickname: '', password: '', phone: '', email: '', super: false });
}

function openCreateUser() {
  resetCreateForm();
  createOpen.value = true;
}

onMounted(load);

async function load() {
  if (!active) return;
  const request = ++latestRequest;
  loading.value = true;
  loadError.value = false;
  try {
    if (props.mode === 'domains') {
      const rows = await tenantApiService.getDomains(props.tenant.id);
      if (active && request === latestRequest) domains.value = rows || [];
    } else {
      const page = await tenantApiService.getBusinessUsers(props.tenant.id, {
        page: pagination.current, pageSize: pagination.pageSize, keyword: keyword.value,
      });
      // 搜索和翻页可能交叠，只采纳最近一次查询。
      if (!active || request !== latestRequest) return;
      users.value = page?.items || [];
      pagination.total = Number(page?.pageInfo?.total || 0);
    }
  } catch {
    if (active && request === latestRequest) loadError.value = true;
  } finally {
    if (active && request === latestRequest) loading.value = false;
  }
}

async function saveDomain() {
  if (!active || !domainForm.domain.trim() || domainSaving.value) return;
  domainSaving.value = true;
  try {
    await tenantApiService.saveDomain(props.tenant.id, { id: domainForm.id || undefined, domain: domainForm.domain, type: domainForm.type, primary_domain: domainForm.primary_domain ? 1 : 0, status: domainForm.status });
    if (!active) return;
    resetDomainForm();
    message.success('域名已保存');
    await load();
  } finally {
    domainSaving.value = false;
  }
}

function resetDomainForm() {
  Object.assign(domainForm, { id: 0, domain: '', type: 'custom', primary_domain: false, status: 1 });
}

function editDomain(record: TenantApi.TenantDomain) {
  Object.assign(domainForm, { id: record.id, domain: record.domain, type: record.type, primary_domain: Number(record.primary_domain) === 1, status: Number(record.status) === 1 ? 1 : 0 });
}

function openDomain(record: TenantApi.TenantDomain) {
  const target = new URL(window.location.href);
  target.host = `${record.domain}${target.port ? `:${target.port}` : ''}`;
  target.pathname = '/';
  target.search = '';
  target.hash = '#/system/login';
  window.open(target.toString(), '_blank', 'noopener,noreferrer');
}

async function toggleDomain(record: TenantApi.TenantDomain) {
  if (!active || domainSaving.value) return;
  domainSaving.value = true;
  const nextStatus = Number(record.status) === 1 ? 0 : 1;
  try {
    await tenantApiService.saveDomain(props.tenant.id, { id: record.id, domain: record.domain, type: record.type, primary_domain: record.primary_domain, status: nextStatus });
    if (!active) return;
    message.success(nextStatus === 1 ? '域名已启用' : '域名已停用');
    await load();
  } finally {
    domainSaving.value = false;
  }
}

function searchUsers() { pagination.current = 1; void load(); }
function changeUserPage(page: { current?: number; pageSize?: number }) { pagination.current = page.current || 1; pagination.pageSize = page.pageSize || 15; void load(); }
async function createUser() {
  if (creating.value) return;
  const username = createForm.username.trim();
  const password = createForm.password;
  if (!username) {
    message.warning('请输入用户名');
    return;
  }
  if (password.length < 6) {
    message.warning('密码至少 6 位');
    return;
  }
  creating.value = true;
  try {
    await tenantApiService.createBusinessUser(props.tenant.id, {
      username,
      nickname: createForm.nickname.trim(),
      password,
      phone: createForm.phone.trim(),
      email: createForm.email.trim(),
      super: createForm.super ? 1 : 0,
    });
    createOpen.value = false;
    message.success('客户账号创建成功');
    pagination.current = 1;
    await load();
  } finally {
    creating.value = false;
  }
}
function domainActions(record: TenantApi.TenantDomain) {
  const enabled = Number(record.status) === 1;
  return [
    { label: '打开入口', visible: canDomain.value && enabled, tooltip: '在新窗口打开客户登录页', onClick: () => openDomain(record) },
    { label: '编辑', visible: canDomain.value, onClick: () => editDomain(record) },
    { label: enabled ? '停用' : '启用', visible: canDomain.value, danger: enabled, confirmTitle: enabled ? '确认停用域名' : undefined, confirmContent: enabled ? `停用 ${record.domain} 后，用户将无法通过该域名进入当前客户。` : undefined, onClick: () => toggleDomain(record) },
    { label: '删除', visible: canDomain.value, danger: true, confirmTitle: '确认删除域名', confirmContent: `删除 ${record.domain} 后，该域名将无法继续定位客户。`, onClick: () => runAndReload(() => tenantApiService.deleteDomain(record.id), '域名已删除') },
  ];
}
// 操作权限与控制端接口一致；危险操作末置，异步锁和确认统一交给公共操作列。
function userActions(record: TenantApi.BusinessUser) {
  return [
    { label: '恢复', visible: canGovern.value && Boolean(record.deleted), onClick: () => runAndReload(() => tenantApiService.restoreBusinessUser(props.tenant.id, record.id), '业务用户已恢复') },
    { label: '授予超级管理员', visible: canGovern.value && !record.deleted && Number(record.super) !== 1, onClick: () => runAndReload(() => tenantApiService.grantBusinessSuper(props.tenant.id, record.id), '已授予业务超级管理员') },
    { label: '重置密码', visible: canGovern.value && !record.deleted, onClick: () => openResetPassword(record) },
    {
      label: '模拟登录',
      visible: canGovern.value && !record.deleted && Number(record.status) === 1,
      confirmTitle: '确认模拟登录',
      confirmContent: `将以“${record.nickname || record.username}”的身份进入“${props.tenant.name}”系统。进入后的操作会按该账号记录，并保留平台操作人审计信息，会话最长 30 分钟。`,
      confirmOkText: '进入系统',
      onClick: () => impersonate(record),
    },
    { label: '撤销超级管理员', visible: canGovern.value && !record.deleted && Number(record.super) === 1, danger: true, confirmTitle: '确认撤销超级管理员', confirmContent: '平台会保护客户最后一个有效业务超级管理员。', onClick: () => runAndReload(() => tenantApiService.revokeBusinessSuper(props.tenant.id, record.id), '已撤销业务超级管理员') },
  ];
}
function openResetPassword(record: TenantApi.BusinessUser) {
  resetTarget.value = record;
  resetValue.value = '';
  resetOpen.value = true;
}
async function resetPassword() {
  if (!active || !resetTarget.value || resetting.value) return;
  if (resetValue.value.length < 6) {
    message.warning('密码长度至少 6 位');
    return;
  }
  resetting.value = true;
  try {
    await tenantApiService.resetBusinessUserPassword(props.tenant.id, resetTarget.value.id, resetValue.value);
    if (!active) return;
    message.success('密码已重置，旧会话已失效');
    resetOpen.value = false;
  } finally {
    resetting.value = false;
  }
}
async function impersonate(record: TenantApi.BusinessUser) {
  if (!active) return;
  // 在用户确认时预开窗口，避免等待接口后浏览器丢失点击授权。
  const opened = window.open('about:blank', '_blank');
  if (!opened) {
    message.warning('浏览器阻止了新窗口，请允许弹窗后重试');
    return;
  }
  opened.opener = null;
  try {
    const result = await tenantApiService.impersonateBusinessUser(props.tenant.id, record.id);
    if (!active || opened.closed) {
      opened.close();
      return;
    }
    const target = new URL(window.location.href);
    target.pathname = `/t/${encodeURIComponent(String(props.tenant.code))}/`;
    target.search = '';
    // 代登录必须进入 System 认证入口；Platform 登录页不会消费业务交接凭据。
    target.hash = `#/system/login?credential=${encodeURIComponent(result.credential)}`;
    opened.location.replace(target.toString());
    message.success('已打开模拟登录窗口，凭据 60 秒内有效且只能使用一次');
  } catch (error) {
    opened.close();
    throw error;
  }
}
async function runAndReload(action: () => Promise<unknown>, success: string) {
  if (!active) return;
  await action();
  if (!active) return;
  message.success(success);
  await load();
}
</script>
