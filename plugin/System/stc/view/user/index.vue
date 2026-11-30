<template>
  <Page title="系统用户管理">
    <template #extra>
      <Space wrap>
        <Button :loading="loading" @click="load">刷新</Button>
        <Button v-if="canCreate" type="primary" @click="openCreate">
          <span class="icon-[lucide--plus]" />新增用户
        </Button>
      </Space>
    </template>

    <Card class="crud-page-shell">
      <Alert v-if="loadError" class="mb-4" type="error" show-icon message="系统用户加载失败，当前未加载的数据不会作为有效记录展示。">
        <template #action><Button size="small" :loading="loading" @click="load">重试</Button></template>
      </Alert>
      <Card class="mb-5">
        <Row :gutter="[16, 16]" class="crud-search-grid">
          <Col :xs="24" :sm="12" :xl="6">
            <SearchField label="搜索内容">
              <Input v-model:value="keyword" allow-clear placeholder="用户名 / 昵称 / 手机号" @press-enter="search" />
            </SearchField>
          </Col>
          <Col :xs="24" :sm="12" :xl="5">
            <SearchField label="当前状态">
              <Select v-model:value="status" allow-clear class="w-full" placeholder="请选择">
                <SelectOption :value="1">启用</SelectOption>
                <SelectOption :value="0">禁用</SelectOption>
              </Select>
            </SearchField>
          </Col>
          <Col class="crud-search-grid__actions" :xs="24" :sm="12" :xl="6">
            <Space>
              <Button type="primary" :loading="loading" @click="search">搜索</Button>
              <Button :disabled="loading" @click="resetSearch">重置</Button>
            </Space>
          </Col>
        </Row>
      </Card>

      <Card>
        <CrudTableHeader
          title="系统用户"
          description="维护当前客户的账号、角色和组织关系。超级管理员由控制端配置。"
          :count-text="loadError ? '暂不可用' : pagination.total + ' 条记录'"
        />
        <Table
          :columns="columns"
          :data-source="items"
          :loading="loading"
          :locale="buildCrudTableLocale(loadError ? '加载失败' : '暂无系统用户')"
          :pagination="pagination"
          :scroll="tableScroll"
          row-key="id"
          @change="handleTableChange"
        >
          <template #bodyCell="{ column, record }">
            <template v-if="column.key === 'roles'">
              <Space wrap>
                <Tag v-for="role in displayRoles(record)" :key="role" color="blue">{{ role }}</Tag>
                <span v-if="!displayRoles(record).length">-</span>
              </Space>
            </template>
            <template v-else-if="column.key === 'status'">
              <Switch
                :checked="Number(record.profile?.status ?? record.status) === 1"
                checked-children="启用"
                un-checked-children="停用"
                :disabled="!canStatus || Boolean(statusLoading) || Number(record.id) === currentUserId"
                :loading="statusLoading === Number(record.id)"
                @change="(checked) => requestStatusChange(record, Boolean(checked))"
              />
            </template>
            <template v-else-if="column.key === 'super'">
              <Tag :color="Number(record.profile?.super ?? record.super) === 1 ? 'gold' : 'default'">
                {{ Number(record.profile?.super ?? record.super) === 1 ? '超级管理员' : '普通用户' }}
              </Tag>
            </template>
            <template v-else-if="column.key === 'action'">
              <CrudTableActions :actions="rowActions(record)" />
            </template>
          </template>
        </Table>
      </Card>
    </Card>

    <AppDrawer
      :open="drawerOpen"
      :title="form.id ? '编辑系统用户' : '新增系统用户'"
      :confirm-loading="saving"
      width-size="md"
      @close="drawerOpen = false"
      @ok="save"
    >
      <Form ref="formRef" :model="form" layout="vertical" :disabled="saving">
        <Row :gutter="[16, 0]">
          <Col :xs="24" :sm="12">
            <FormItem label="用户名" name="username" :rules="[{ required: true, whitespace: true, message: '请输入用户名' }]">
              <Input v-model:value="form.username" :disabled="Boolean(form.id)" :maxlength="80" />
            </FormItem>
          </Col>
          <Col :xs="24" :sm="12">
            <FormItem label="昵称">
              <Input v-model:value="form.nickname" :maxlength="120" />
            </FormItem>
          </Col>
          <Col :xs="24" :sm="12">
            <FormItem :label="form.id ? '新密码（留空保留）' : '登录密码'" name="password" :rules="[{ required: !form.id, message: '请输入登录密码' }, { min: 6, message: '密码至少 6 位' }]">
              <InputPassword v-model:value="form.password" autocomplete="new-password" />
            </FormItem>
          </Col>
          <Col :xs="24" :sm="12">
            <FormItem label="手机号">
              <Input v-model:value="form.phone" :maxlength="30" />
            </FormItem>
          </Col>
          <Col :xs="24" :sm="12">
            <FormItem label="邮箱" name="email" :rules="[{ type: 'email', message: '请输入有效邮箱' }]">
              <Input v-model:value="form.email" :maxlength="120" />
            </FormItem>
          </Col>
          <Col :xs="24" :sm="12">
            <FormItem label="状态">
              <Select v-model:value="form.status" class="w-full">
                <SelectOption :value="1">启用</SelectOption>
                <SelectOption :value="0">禁用</SelectOption>
              </Select>
            </FormItem>
          </Col>
          <Col :span="24">
            <FormItem v-if="form.id" label="第三方账号绑定">
              <Space wrap>
                <Space v-for="binding in form.social_bindings" :key="`${binding.provider}:${binding.product_type}`" :size="4">
                  <Tag color="blue">
                    {{ socialLabel(binding) }} · {{ binding.display_name || binding.provider_user_id || '已绑定' }}
                  </Tag>
                  <Button
                    type="link"
                    danger
                    size="small"
                    :disabled="Boolean(socialBindingKey) || Boolean(socialUnbindingKey)"
                    :loading="socialUnbindingKey === `${binding.provider}:${binding.product_type}`"
                    @click="unbindSocial(binding)"
                  >
                    解绑
                  </Button>
                </Space>
                <Spin v-if="socialBindingsLoading" size="small" />
                <span v-if="!form.social_bindings?.length" class="text-muted-foreground text-sm">暂无绑定账号</span>
              </Space>
              <div class="mt-2 flex flex-wrap items-center gap-2">
                <span class="text-muted-foreground text-xs">绑定第三方账号</span>
                <Spin v-if="socialOptionsLoading" size="small" />
                <Button
                  v-for="item in socialOptions"
                  :key="`${item.provider}:${item.product_type}`"
                  size="small"
                  type="dashed"
                  :disabled="Boolean(socialBindingKey) || Boolean(socialUnbindingKey)"
                  :loading="socialBindingKey === `${item.provider}:${item.product_type}`"
                  @click="bindSocial(item)"
                >
                  {{ item.label }}
                </Button>
                <span v-if="socialOptionsLoaded && !socialOptions.length" class="text-muted-foreground text-xs">暂无已启用的第三方登录平台</span>
              </div>
              <div class="text-muted-foreground mt-1 text-xs">授权完成后返回用户管理页面，重新打开用户编辑即可查看绑定结果。</div>
            </FormItem>
          </Col>
          <Col :span="24">
            <Alert v-if="optionsFailed" class="mb-4" type="warning" show-icon message="组织或角色选项加载失败，本次保存将保留原分配。">
              <template #action><Button size="small" :loading="optionsLoading" @click="loadOptions">重试</Button></template>
            </Alert>
            <FormItem v-if="canReadRole" label="系统角色">
              <Select v-model:value="form.role_ids" :loading="optionsLoading" :disabled="optionsLoading || optionsFailed" mode="multiple" class="w-full" placeholder="请选择角色">
                <SelectOption v-for="role in roleOptions" :key="role.id" :value="role.id">{{ role.name }}</SelectOption>
              </Select>
            </FormItem>
          </Col>
          <Col :xs="24" :sm="12">
            <FormItem v-if="canReadDept" label="所属部门">
              <Select v-model:value="form.dept_ids" :loading="optionsLoading" :disabled="optionsLoading || optionsFailed" mode="multiple" class="w-full" placeholder="请选择部门">
                <SelectOption v-for="dept in deptOptions" :key="dept.id" :value="dept.id">{{ dept.name }}</SelectOption>
              </Select>
            </FormItem>
          </Col>
          <Col :xs="24" :sm="12">
            <FormItem v-if="canReadPost" label="所属岗位">
              <Select v-model:value="form.post_ids" :loading="optionsLoading" :disabled="optionsLoading || optionsFailed" mode="multiple" class="w-full" placeholder="请选择岗位">
                <SelectOption v-for="post in postOptions" :key="post.id" :value="post.id">{{ post.name }}</SelectOption>
              </Select>
            </FormItem>
          </Col>
          <Col :span="24">
            <FormItem label="备注">
              <Textarea v-model:value="form.remark" :rows="3" :maxlength="255" />
            </FormItem>
          </Col>
        </Row>
      </Form>
    </AppDrawer>

    <Modal v-model:open="resetOpen" title="重置系统用户密码" :confirm-loading="resetting" @ok="resetPassword">
      <Form layout="vertical" :disabled="resetting">
        <FormItem label="新密码" required>
          <InputPassword v-model:value="resetValue" autocomplete="new-password" />
        </FormItem>
      </Form>
    </Modal>
  </Page>
</template>

<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { useAccess } from '@vben/access';
import { buildCrudTableLocale, CrudTableHeader, Page } from '@vben/common-ui';
import { Alert, Button, Card, Col, Form, FormItem, Input, InputPassword, message, Modal, Row, Select, SelectOption, Space, Spin, Switch, Table, Tag, Textarea } from 'ant-design-vue';
import type { FormInstance } from 'ant-design-vue';
import { requestClient } from '#/api/request';
import { coreAuthApiService } from '#/api';
import { buildTableScrollX, estimateVisibleActionColumnWidth } from '#/utils/table';
import { encryptPasswordFields } from '#/api/core/password-crypto';
import CrudTableActions from '#/components/crud-table-actions.vue';
import SearchField from '#/components/crud-search-field.vue';
import AppDrawer from '#/components/app-drawer.vue';

defineOptions({ name: 'SystemUser' });

const { hasAccessByCodes } = useAccess();
const canCreate = computed(() => hasAccessByCodes(['system.user.create']));
const canUpdate = computed(() => hasAccessByCodes(['system.user.update']));
const canStatus = computed(() => hasAccessByCodes(['system.user.status']));
const canDelete = computed(() => hasAccessByCodes(['system.user.delete']));
const currentUserId = ref(0);
const formRef = ref<FormInstance>();
const canReadRole = computed(() => hasAccessByCodes(['system.role.index']));
const canReadDept = computed(() => hasAccessByCodes(['system.dept.index']));
const canReadPost = computed(() => hasAccessByCodes(['system.post.index']));
const optionsLoading = ref(false);
const optionsFailed = ref(false);
const socialBindingsLoading = ref(false);
const socialOptionsLoading = ref(false);
const socialOptionsLoaded = ref(false);
const socialOptions = ref<Array<{ provider: string; product_type: string; label: string }>>([]);
const socialBindingKey = ref('');
const socialUnbindingKey = ref('');
let socialBindingsRequestId = 0;
const keyword = ref('');
const status = ref<number>();
const loading = ref(false);
const loadError = ref(false);
const saving = ref(false);
const statusLoading = ref(0);
const resetting = ref(false);
const resetOpen = ref(false);
const resetValue = ref('');
const resetTarget = ref<any>();
const drawerOpen = ref(false);
const items = ref<any[]>([]);
const roleOptions = ref<any[]>([]);
const deptOptions = ref<any[]>([]);
const postOptions = ref<any[]>([]);
const pagination = reactive({ current: 1, pageSize: 15, total: 0, showSizeChanger: true, showTotal: (total: number) => `共 ${total} 条` });
const form = reactive<any>({ id: 0, username: '', nickname: '', password: '', phone: '', email: '', status: 1, role_ids: [], dept_ids: [], post_ids: [], social_bindings: [], remark: '' });
const columns = computed(() => [
  { title: '用户名', dataIndex: 'username', key: 'username', width: 160 },
  { title: '昵称', dataIndex: 'realName', key: 'realName', width: 160 },
  { title: '角色', key: 'roles', width: 240 },
  { title: '身份', key: 'super', width: 130 },
  { title: '状态', key: 'status', width: 90 },
  { title: '最后登录', dataIndex: 'login_time', key: 'login_time', width: 180 },
  { title: '操作', key: 'action', fixed: 'right' as const, width: estimateVisibleActionColumnWidth(items.value.length ? items.value.map(rowActions) : [rowActions({} as any)]) },
]);

const tableScroll = computed(() => buildTableScrollX(columns.value));

function pageParams() {
  const params: Record<string, any> = { page: pagination.current, pageSize: pagination.pageSize };
  if (keyword.value) params.keyword = keyword.value;
  if (status.value !== undefined) params.status = status.value;
  return params;
}

async function load() {
  if (loading.value) return;
  loading.value = true;
  loadError.value = false;
  try {
    const data = await requestClient.get<any>('system/user/index', { params: pageParams() });
    // 资料接口使用 userId，表格行操作统一映射为数字主键，避免状态、改密和删除丢失目标。
    items.value = (data?.items || []).map((item: any) => ({
      ...item,
      id: Number(item.userId),
      login_time: item.profile?.login_time,
    }));
    pagination.total = Number(data?.pageInfo?.total || 0);
  } catch (error) {
    items.value = [];
    pagination.total = 0;
    loadError.value = true;
    console.error('加载系统用户失败:');
  } finally {
    loading.value = false;
  }
}

async function loadOptions() {
  if (optionsLoading.value) return;
  optionsLoading.value = true;
  optionsFailed.value = false;
  try {
    // 选项失败不阻塞列表；未获读取权限的关系在提交时省略，保留现有分配。
    const [roles, depts, posts] = await Promise.all([
      canReadRole.value ? requestClient.get<any>('system/role/index', { params: { page: 1, pageSize: 100 } }) : null,
      canReadDept.value ? requestClient.get<any[]>('system/organization/dept/options') : null,
      canReadPost.value ? requestClient.get<any[]>('system/organization/post/options') : null,
    ]);
    roleOptions.value = roles?.items || [];
    deptOptions.value = depts || [];
    postOptions.value = posts || [];
  } catch { optionsFailed.value = true; }
  finally { optionsLoading.value = false; }
}

async function loadProfile() {
  try {
    const profile = await requestClient.get<any>('system/user/profile');
    currentUserId.value = Number(profile?.userId || profile?.profile?.id || 0);
  } catch {
    currentUserId.value = 0;
  }
}

function search() {
  pagination.current = 1;
  void load();
}

function resetSearch() {
  keyword.value = '';
  status.value = undefined;
  search();
}

function handleTableChange(page: any) {
  pagination.current = Number(page.current || 1);
  pagination.pageSize = Number(page.pageSize || 15);
  void load();
}

function resetForm() {
  Object.assign(form, { id: 0, username: '', nickname: '', password: '', phone: '', email: '', status: 1, role_ids: [], dept_ids: [], post_ids: [], social_bindings: [], remark: '' });
}

function openCreate() {
  resetForm();
  socialOptions.value = [];
  socialOptionsLoaded.value = false;
  void loadOptions();
  formRef.value?.clearValidate();
  drawerOpen.value = true;
}

function openEdit(record: any) {
  void loadOptions();
  formRef.value?.clearValidate();
  const profile = record.profile || record;
  Object.assign(form, {
    id: Number(profile.id || record.id),
    username: profile.username || record.username || '',
    nickname: profile.nickname || record.realName || '',
    password: '',
    phone: profile.phone || '',
    email: profile.email || '',
    status: Number(profile.status ?? record.status ?? 1),
    role_ids: (profile.roles || []).map((role: any) => Number(role.id)).filter((id: number) => id > 0),
    dept_ids: (record.departments || []).map((dept: any) => Number(dept.id)).filter((id: number) => id > 0),
    post_ids: (record.posts || []).map((post: any) => Number(post.id)).filter((id: number) => id > 0),
    social_bindings: profile.social_bindings || record.social_bindings || [],
    remark: profile.remark || '',
  });
  drawerOpen.value = true;
  void Promise.all([loadSocialBindings(form.id), loadSocialOptions()]);
}

async function loadSocialBindings(userId: number) {
  if (userId <= 0) return;
  const requestId = ++socialBindingsRequestId;
  socialBindingsLoading.value = true;
  try {
    const bindings = await requestClient.get<any[]>(`system/user/${userId}/social-bindings`);
    if (requestId === socialBindingsRequestId && Number(form.id) === userId) {
      form.social_bindings = bindings;
    }
  } catch {
    // 绑定读取失败时保留当前状态，避免资料保存覆盖服务端绑定关系。
  } finally {
    if (requestId === socialBindingsRequestId) socialBindingsLoading.value = false;
  }
}

async function loadSocialOptions() {
  if (socialOptionsLoading.value) return;
  socialOptionsLoading.value = true;
  socialOptionsLoaded.value = false;
  try {
    const items = await coreAuthApiService.getSocialOptions();
    socialOptions.value = (Array.isArray(items) ? items : [])
      .map((item: any) => ({
        provider: String(item?.provider || '').trim(),
        product_type: String(item?.product_type || '').trim(),
        label: String(item?.label || item?.name || item?.provider || '').trim(),
      }))
      .filter((item) => item.provider && item.product_type && item.label);
  } catch {
    socialOptions.value = [];
  } finally {
    socialOptionsLoaded.value = true;
    socialOptionsLoading.value = false;
  }
}

function socialLabel(binding: any): string {
  const key = `${binding?.provider || ''}:${binding?.product_type || ''}`;
  return socialOptions.value.find((item) => `${item.provider}:${item.product_type}` === key)?.label
    || binding?.label
    || String(binding?.provider || '第三方账号');
}

async function bindSocial(item: { provider: string; product_type: string }) {
  if (!form.id || socialBindingKey.value || socialUnbindingKey.value) return;
  const key = `${item.provider}:${item.product_type}`;
  socialBindingKey.value = key;
  try {
    const result = await coreAuthApiService.getSocialBindAuthorize(item.provider, item.product_type, '/system/user', Number(form.id));
    if (!result?.authorize_url) throw new Error('授权地址不可用');
    window.location.assign(result.authorize_url);
  } catch (cause: any) {
    message.error(cause?.message || '第三方账号授权失败，请稍后重试');
  } finally {
    socialBindingKey.value = '';
  }
}

function unbindSocial(binding: { provider: string; product_type: string; display_name?: string }) {
  if (!form.id || socialBindingKey.value || socialUnbindingKey.value) return;
  const key = `${binding.provider}:${binding.product_type}`;
  Modal.confirm({
    title: '确认解绑第三方账号？',
    content: `解绑后，该用户将无法使用${socialLabel(binding)}登录。`,
    okText: '确认解绑',
    okType: 'danger',
    cancelText: '取消',
    onOk: async () => {
      socialUnbindingKey.value = key;
      try {
        await requestClient.delete(`system/user/${form.id}/social-bindings/${encodeURIComponent(binding.provider)}/${encodeURIComponent(binding.product_type)}`);
        form.social_bindings = (form.social_bindings || []).filter((item: any) => `${item.provider}:${item.product_type}` !== key);
        message.success('第三方账号已解绑');
        await load();
      } finally {
        socialUnbindingKey.value = '';
      }
    },
  });
}

async function save() {
  if (saving.value) return;
  saving.value = true;
  try {
    await formRef.value?.validate();
    const payload: Record<string, any> = { ...form, role_ids: form.role_ids || [] };
    delete payload.social_bindings;
    if (!canReadRole.value || optionsFailed.value || optionsLoading.value) delete payload.role_ids;
    if (!canReadDept.value || optionsFailed.value || optionsLoading.value) delete payload.dept_ids;
    if (!canReadPost.value || optionsFailed.value || optionsLoading.value) delete payload.post_ids;
    if (form.id) {
      const encrypted = await encryptPasswordFields(payload, { password: 'system.user.update.password' }, { parametersUrl: '/system/auth/password-crypto' });
      await requestClient.put('system/user/update/' + form.id, encrypted);
    } else {
      const encrypted = await encryptPasswordFields(payload, { password: 'system.user.create.password' }, { parametersUrl: '/system/auth/password-crypto' });
      await requestClient.post('system/user/create', encrypted);
    }
    message.success('保存成功');
    drawerOpen.value = false;
    await load();
  } finally {
    saving.value = false;
  }
}

function displayRoles(record: any): string[] {
  return (record.profile?.roles || record.roles || []).map((role: any) => typeof role === 'string' ? role : String(role?.name || role?.code || '')).filter(Boolean);
}

function rowActions(record: any) {
  return [
    { label: '编辑', visible: canUpdate.value, onClick: () => openEdit(record) },
    { label: '重置密码', visible: canUpdate.value, onClick: () => { resetTarget.value = record; resetValue.value = ''; resetOpen.value = true; } },
    { label: '删除', visible: canDelete.value, danger: true, confirmTitle: '确认删除该系统用户？', onClick: () => deleteUser(record.id) },
  ];
}

async function changeStatus(record: any, enabled: boolean) {
  if (statusLoading.value) return;
  statusLoading.value = Number(record.id);
  try {
    await requestClient.put('system/user/status/' + record.id, { status: enabled ? 1 : 0 });
    message.success('状态已更新');
    await load();
  } finally {
    statusLoading.value = 0;
  }
}

function requestStatusChange(record: any, enabled: boolean) {
  if (enabled || Number(record.profile?.status ?? record.status) !== 1) {
    void changeStatus(record, enabled);
    return;
  }
  Modal.confirm({
    title: '确认禁用该系统用户？',
    content: `禁用后，${record.username || '该用户'}将无法继续登录当前客户，已有会话也会失效。`,
    okText: '确认禁用',
    okType: 'danger',
    cancelText: '取消',
    onOk: () => changeStatus(record, false),
  });
}

async function deleteUser(id: number) {
  await requestClient.delete('system/user/' + id);
  message.success('删除成功');
  await load();
}

async function resetPassword() {
  if (resetting.value) return;
  if (resetValue.value.length < 6 || !resetTarget.value) {
    message.warning('密码长度至少 6 位');
    return;
  }
  resetting.value = true;
  try {
    const payload = await encryptPasswordFields({ password: resetValue.value }, { password: 'system.user.reset_password.password' }, { parametersUrl: '/system/auth/password-crypto' });
    await requestClient.put('system/user/reset-password/' + resetTarget.value.id, payload);
    message.success('密码已重置');
    resetOpen.value = false;
  } finally {
    resetting.value = false;
  }
}

onMounted(() => { void Promise.all([load(), loadProfile()]); });
</script>
