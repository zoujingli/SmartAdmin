<template>
  <Page title="数据管理" description="维护已登记的独立数据库，不影响客户当前使用的数据源。">
    <template #extra><Space><Button :loading="loading" @click="load">刷新</Button><Button v-if="can('bind')" type="primary" @click="openBind()">登记独立库</Button></Space></template>
    <Card>
      <Alert v-if="failed" type="error" show-icon message="独立库列表加载失败，请刷新重试。" />
      <Table row-key="id" size="middle" :columns="columns" :data-source="rows" :loading="loading" :pagination="pagination" :scroll="tableScroll" @change="changePage">
        <template #bodyCell="{ column, record }">
          <template v-if="column.key === 'customer'">{{ record.name }}（{{ record.code }}）</template>
          <template v-else-if="column.key === 'database'">
            <div class="whitespace-nowrap" :title="`${record.alias || '—'} / ${record.database || '—'}`">
              <div>{{ record.alias || '—' }}</div>
              <div class="text-xs text-muted-foreground">{{ record.database || '—' }}</div>
            </div>
          </template>
          <template v-else-if="column.key === 'active'"><CrudToneTag :color="Number(record.active) ? 'processing' : 'default'" :text="Number(record.active) ? '独立库' : '公共库'" /></template>
          <template v-else-if="column.key === 'connection'"><CrudToneTag :color="connectionColors[record.connection_state] || 'default'" :text="connections[record.connection_state] || '未知'" :title="record.checked_at || undefined" /></template>
          <template v-else-if="column.key === 'state'"><CrudToneTag :color="stateColors[record.state] || 'default'" :text="states[record.state] || '未知'" /><CrudToneTag v-if="Number(record.maintenance)" color="warning" text="维护中" /></template>
          <template v-else-if="column.key === 'version'"><span class="whitespace-nowrap" :title="`${record.version || '—'} / ${targetVersion || '—'}`">{{ record.version?.slice(0, 12) || '—' }} / {{ targetVersion.slice(0, 12) || '—' }}</span></template>
          <template v-else-if="column.key === 'task'"><Button v-if="Number(record.last_task) > 0" type="link" :loading="readingTask && selected?.id === record.id" @click="showTask(record as TenantApi.Workspace)">#{{ record.last_task }} {{ statuses[record.task_status] }}</Button><span v-else>—</span></template>
          <template v-else-if="column.key === 'error'"><span class="block max-w-[220px] truncate" :title="record.error || undefined">{{ record.error || '—' }}</span></template>
          <template v-else-if="column.key === 'action'"><CrudTableActions :actions="actions(record as TenantApi.Workspace)" /></template>
        </template>
        <template #emptyText><span>{{ failed ? '列表加载失败' : '暂无已登记的独立数据库' }}</span></template>
      </Table>
    </Card>
    <Modal v-model:open="binding" :title="selected ? '变更独立库连接' : '登记独立库'" :width="680" :confirm-loading="saving" @ok="saveBind">
      <Form layout="vertical">
        <FormItem label="客户主体" required>
          <Select
            v-model:value="tenantId"
            :disabled="!!selected || saving"
            :filter-option="false"
            :loading="tenantOptionsLoading"
            allow-clear
            class="w-full"
            placeholder="请选择客户主体"
            show-search
            @focus="handleTenantOptionsFocus"
            @search="loadTenantOptions"
          >
            <SelectOption v-for="item in tenantOptions" :key="item.id" :value="item.id" :label="item.label">
              <span>{{ item.name }}</span>
              <span class="float-right text-xs text-muted-foreground">{{ item.code }} · ID {{ item.id }}</span>
            </SelectOption>
          </Select>
        </FormItem>
        <Alert v-if="tenantOptionsError" class="mb-4" type="error" show-icon :message="tenantOptionsError">
          <template #action><Button size="small" @click="loadTenantOptions()">重试</Button></template>
        </Alert>
        <WorkspaceConnectionForm
          v-model:connection="bindingConnection"
          :disabled="saving || bindingSettingsLoading"
          :fixed-independent="true"
          mode="independent"
          :password-optional="bindingPasswordOptional"
          :test-result="bindingTestResult"
          :testing="bindingTesting"
          @test="testBindingConnection"
        />
        <Alert v-if="bindingSettingsError" type="error" show-icon :message="bindingSettingsError" />
        <Spin v-if="bindingSettingsLoading" size="small" tip="正在读取数据库配置..." />
      </Form>
    </Modal>
    <Modal :open="!!operation" :title="labels[operation]" :confirm-loading="saving" :ok-button-props="{ danger: dangerous }" @ok="submit" @cancel="!saving && closeOperation()">
      <Descriptions v-if="selected" class="mb-4" :column="1" size="small" bordered>
        <DescriptionsItem label="客户">{{ selected.name }}（{{ selected.code }}）</DescriptionsItem>
        <DescriptionsItem label="目标独立库">{{ selected.database || selected.alias }}</DescriptionsItem>
        <DescriptionsItem label="业务当前使用">{{ Number(selected.active) ? '独立库' : '公共库' }}</DescriptionsItem>
      </Descriptions>
      <Alert v-if="operation === 'reset'" class="mb-4" type="warning" show-icon message="将删除目标独立库的所有表，再从安装包重建。客户账号、角色、业务记录、文件索引和待办任务将被清除。旧文件保留供备份恢复。" />
      <Alert v-if="operation === 'switch'" class="mb-4" type="warning" show-icon message="公共库与独立库是两套独立数据。切换只改变业务路由，不会同步或迁移订单、文件和待办数据，请确认目标库中的数据版本。" />
      <Form layout="vertical">
        <template v-if="['initialize','reset'].includes(operation)"><FormItem label="新客户管理员账号" required><Input v-model:value="username" :maxlength="20" /></FormItem><FormItem label="新客户管理员初始密码" required><InputPassword v-model:value="password" autocomplete="new-password" /></FormItem></template>
        <FormItem v-if="dangerous" label="当前平台管理员的密码" required><InputPassword v-model:value="adminPassword" autocomplete="current-password" /></FormItem>
      </Form>
    </Modal>
    <Modal :open="details" title="维护任务" :footer="null" :width="720" @cancel="!saving && closeDetails()">
      <Alert v-if="differencesInvalid" class="mb-4" type="error" show-icon message="升级差异数据格式异常，请重新检查数据库。" />
      <Descriptions v-if="task" :column="1" bordered>
        <DescriptionsItem label="任务">#{{ task.id }} {{ labels[task.operation] }}</DescriptionsItem>
        <DescriptionsItem label="客户">{{ selected?.name }}（{{ selected?.code }}）</DescriptionsItem>
        <DescriptionsItem label="提交时目标">{{ task.target_alias || '—' }} · {{ task.target_active == null ? '历史数据源未记录' : Number(task.target_active) ? '业务使用独立库' : '业务使用公共库' }}</DescriptionsItem>
        <DescriptionsItem label="提交人">{{ operator(task.operator_id) }}</DescriptionsItem>
        <DescriptionsItem label="状态">{{ statuses[task.status] }}<template v-if="task.step !== task.status"> · {{ steps[task.step] || task.step }}</template></DescriptionsItem>
        <DescriptionsItem label="开始 / 结束">{{ task.started_at || '—' }} / {{ task.finished_at || '—' }}</DescriptionsItem>
        <DescriptionsItem label="备份编号">{{ task.backup || '—' }}</DescriptionsItem>
        <DescriptionsItem v-if="Number(task.confirm_task_id)" label="已确认差异"><Button type="link" :loading="readingTask" @click="selected && showTask(selected, task.confirm_task_id)">任务 #{{ task.confirm_task_id }}</Button></DescriptionsItem>
        <DescriptionsItem v-if="task.error" label="失败原因">{{ task.error }}</DescriptionsItem>
        <DescriptionsItem v-if="task.actions?.length" label="操作记录">
          <div v-for="(entry, index) in task.actions" :key="index" class="mb-1">
            {{ entry.at }} · {{ operator(entry.operator_id) }} · {{ labels[entry.action] || statuses[entry.action] || entry.action }}
            <template v-if="entry.step && entry.step !== entry.action"> · {{ steps[entry.step] || entry.step }}</template>
            <div v-if="entry.backup">备份编号 {{ entry.backup }}</div>
            <div v-if="entry.error">失败原因 {{ entry.error }}</div>
          </div>
        </DescriptionsItem>
        <DescriptionsItem v-if="differences.length" label="破坏性 SQL"><pre class="m-0 whitespace-pre-wrap break-all">{{ differences.join('\n') }}</pre></DescriptionsItem>
      </Descriptions>
      <Space v-if="task && selected" class="mt-4" wrap>
        <Button :loading="readingTask" :disabled="saving" @click="showTask(selected, task.id)">刷新任务</Button>
        <Button v-if="canConfirm" danger type="primary" :loading="saving" :disabled="readingTask" @click="confirmUpgrade">确认执行以上 SQL</Button>
        <Button v-else-if="task.status === 'awaiting_confirmation' && task.id === selected.last_task && can('upgrade')" :loading="saving" :disabled="readingTask" @click="queueUpgrade(selected)">重新预检升级</Button>
        <template v-if="task.status === 'recovery' && selected.last_task === task.id && can('reset')">
          <Button v-if="task.version === targetVersion && task.step !== 'restoring'" danger @click="openOperation(selected, 'resume')">继续初始化</Button>
          <Button @click="openOperation(selected, 'restore')">从原备份恢复</Button>
        </template>
      </Space>
    </Modal>
  </Page>
</template>

<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { useAccess } from '@vben/access';
import { CrudToneTag, Page } from '@vben/common-ui';
import { Alert, Button, Card, Descriptions, DescriptionsItem, Form, FormItem, InputPassword, message, Modal, Select, SelectOption, Space, Spin, Table } from 'ant-design-vue';
import CrudTableActions from '#/components/crud-table-actions.vue';
import { buildTableScrollX, estimateVisibleActionColumnWidth } from '#/utils/table';
import { tenantApiService as api, type TenantApi } from '@plugin/Platform/stc/view/api';
import WorkspaceConnectionForm from './modules/workspace-connection-form.vue';

const { hasAccessByCodes } = useAccess();
const can = (key: string) => hasAccessByCodes([`platform.workspace.${key}`]);
const labels: Record<string, string> = { check: '检查数据库', initialize: '首次初始化', upgrade: '升级结构', confirm: '确认升级差异', reset: '重新初始化数据', resume: '继续初始化', restore: '从原备份恢复', switch: '切换业务数据源', release: '随发布升级' };
const statuses: Record<string, string> = { queued: '排队中', running: '执行中', done: '已完成', failed: '失败', recovery: '待恢复', awaiting_confirmation: '待确认' };
const states: Record<string, string> = { unchecked: '待检查', empty: '未初始化', ready: '已就绪', outdated: '待升级', error: '异常' };
const connections: Record<string, string> = { unknown: '未检查', offline: '连接失败', invalid: '目标不符', online: '可连接' };
const stateColors: Record<string, string> = { unchecked: 'default', empty: 'warning', ready: 'success', outdated: 'warning', error: 'error' };
const connectionColors: Record<string, string> = { unknown: 'default', offline: 'error', invalid: 'error', online: 'success' };
const steps: Record<string, string> = { queued: '等待领取', schema: '同步结构', backup: '备份全库', resetting: '删除目标库所有表', rebuilding: '从安装包重建', initializing: '初始化工作区', verifying: '复检', restoring: '恢复备份', done: '完成' };
const columns = computed(() => [
  { title: '客户', key: 'customer', width: 190 },
  { title: '数据库别名 / 数据库名', key: 'database', width: 220 },
  { title: '业务数据源', key: 'active', width: 110 },
  { title: '连接状态', key: 'connection', width: 120 },
  { title: '结构状态', key: 'state', width: 150 },
  { title: '当前 / 目标版本', key: 'version', width: 180 },
  { title: '最近任务', key: 'task', width: 150 },
  { title: '失败原因', key: 'error', dataIndex: 'error', width: 240 },
  { title: '操作', key: 'action', fixed: 'right' as const, width: estimateVisibleActionColumnWidth(rows.value.map(actions), { maxWidth: 350 }) },
]);
const tableScroll = computed(() => buildTableScrollX(columns.value, { minWidth: 1420 }));
const pagination = reactive({ current: 1, pageSize: 20, total: 0 });
const rows = ref<TenantApi.Workspace[]>([]);
const selected = ref<TenantApi.Workspace>();
const targetVersion = ref('');
const loading = ref(false), failed = ref(false), saving = ref(false), binding = ref(false), details = ref(false);
const operation = ref(''), username = ref(''), password = ref(''), adminPassword = ref('');
const tenantId = ref<number>();
const tenantOptions = ref<TenantApi.TenantOption[]>([]);
const tenantOptionsLoading = ref(false);
const tenantOptionsError = ref('');
let tenantOptionsRequest = 0;
const bindingConnection = ref<TenantApi.WorkspaceConnectionInput>({ host: '', port: 3306, database: '', username: '', password: '' });
const bindingSettingsLoading = ref(false);
const bindingSettingsError = ref('');
const bindingHasSavedPassword = ref(false);
const bindingTesting = ref(false);
const bindingTestResult = ref('');
const bindingSavedConnectionKey = ref('');
const bindingPasswordOptional = computed(() => bindingHasSavedPassword.value
  && connectionKey(bindingConnection.value) === bindingSavedConnectionKey.value);
const task = ref<TenantApi.MaintenanceTask>();
const readingTask = ref(false);
const parsedDifferences = computed(() => {
  const rawValue = task.value?.differences;
  if (rawValue != null && typeof rawValue !== 'string') return { items: [] as string[], invalid: true };
  const raw = rawValue?.trim();
  if (!raw) return { items: [] as string[], invalid: false };

  try {
    const value: unknown = JSON.parse(raw);
    if (!Array.isArray(value)) return { items: [] as string[], invalid: true };
    const items = value.filter((item): item is string => typeof item === 'string');
    return { items, invalid: items.length !== value.length };
  } catch {
    return { items: [] as string[], invalid: true };
  }
});
const differences = computed(() => parsedDifferences.value.items);
const differencesInvalid = computed(() => parsedDifferences.value.invalid);
// 只有详情中展示的同一份差异可以确认。历史任务仍可查看。
const canConfirm = computed(() => task.value?.status === 'awaiting_confirmation' && can('upgrade') && !differencesInvalid.value && differences.value.length > 0
  && task.value.id === selected.value?.last_task && task.value.revision === selected.value.revision && task.value.version === targetVersion.value);
const dangerous = computed(() => ['reset','resume','restore'].includes(operation.value));
let request = 0;
async function load() {
  if (loading.value) return;
  const current = ++request;
  loading.value = true;
  try {
    const data = await api.workspaces(pagination.current, pagination.pageSize);
    if (current === request) { rows.value = data.items; pagination.total = data.total; targetVersion.value = data.target_version; failed.value = false; }
  } catch { if (current === request) failed.value = true; }
  finally { if (current === request) loading.value = false; }
}
function changePage(p: { current?: number; pageSize?: number }) { Object.assign(pagination, { current: p.current || 1, pageSize: p.pageSize || 20 }); void load(); }
function actions(row: TenantApi.Workspace) {
  if (['queued', 'running', 'recovery'].includes(row.task_status || '')) return [];
  const restoreService = row.state === 'ready' && Number(row.maintenance) === 1;
  const available = ['check', ...(['empty', 'error'].includes(row.state) && !row.version ? ['initialize'] : []), ...(['outdated', 'error'].includes(row.state) || restoreService ? ['upgrade'] : []), ...(['ready','outdated'].includes(row.state) ? ['reset'] : [])];
  const entries = available.filter(can).map(key => {
    if (key === 'upgrade') {
      if (row.task_status === 'awaiting_confirmation') return { key, label: '查看升级差异', danger: false, onClick: () => showTask(row) };
      return { key, label: restoreService ? '复检并恢复服务' : '升级结构', danger: false, onClick: () => queueUpgrade(row) };
    }
    return { key, label: labels[key]!, danger: key === 'reset', onClick: () => openOperation(row, key) };
  });
  if (can('bind') && !Number(row.maintenance)) {
    if (Number(row.active) || row.state === 'ready') entries.push({ key: 'switch', label: Number(row.active) ? '切回公共库' : '启用独立库', danger: false, onClick: () => openOperation(row, 'switch') });
    if (!Number(row.active)) entries.push({ key: 'bind', label: '变更绑定', danger: false, onClick: () => openBind(row) });
  }
  return entries;
}
function resetBindingConnection() {
  bindingConnection.value = { host: '', port: 3306, database: '', username: '', password: '' };
  bindingSettingsError.value = '';
  bindingHasSavedPassword.value = false;
  bindingSavedConnectionKey.value = '';
  bindingTestResult.value = '';
}

// 客户选项按关键字远程搜索，序号防止旧响应覆盖新选择；编辑既有绑定时始终保留当前客户。
async function loadTenantOptions(keyword = '') {
  const current = ++tenantOptionsRequest;
  tenantOptionsLoading.value = true;
  tenantOptionsError.value = '';
  try {
    const options = await api.getWorkspaceTenantOptions({ keyword: keyword.trim(), limit: 100 });
    if (current !== tenantOptionsRequest) return;
    const selectedRow = selected.value;
    const selectedOption = selectedRow
      ? { id: selectedRow.tenant_id, code: selectedRow.code, name: selectedRow.name, label: `${selectedRow.name}（${selectedRow.code}）` }
      : undefined;
    tenantOptions.value = selectedOption && !options.some((item) => item.id === selectedOption.id)
      ? [selectedOption, ...options]
      : options;
  } catch {
    if (current === tenantOptionsRequest) {
      tenantOptionsError.value = '客户列表加载失败，请重试。';
    }
  } finally {
    if (current === tenantOptionsRequest) tenantOptionsLoading.value = false;
  }
}

function handleTenantOptionsFocus() {
  if (tenantOptions.value.length === 0 && !tenantOptionsLoading.value) void loadTenantOptions();
}

function connectionKey(connection: TenantApi.WorkspaceConnectionInput): string {
  return [connection.host.trim(), Number(connection.port), connection.database.trim(), connection.username.trim()].join('|');
}
async function openBind(row?: TenantApi.Workspace) {
  closeDetails();
  selected.value = row;
  tenantId.value = row?.tenant_id;
  tenantOptions.value = row ? [{ id: row.tenant_id, code: row.code, name: row.name, label: `${row.name}（${row.code}）` }] : [];
  tenantOptionsError.value = '';
  resetBindingConnection();
  binding.value = true;
  void loadTenantOptions();
  if (!row?.tenant_id) return;

  bindingSettingsLoading.value = true;
  try {
    const settings = await api.getWorkspaceSettings(row.tenant_id);
    bindingHasSavedPassword.value = Boolean(settings.workspace_connection);
    bindingConnection.value = settings.workspace_connection
      ? { ...settings.workspace_connection, password: '' }
      : bindingConnection.value;
    bindingSavedConnectionKey.value = settings.workspace_connection ? connectionKey(settings.workspace_connection) : '';
  } catch {
    bindingSettingsError.value = '数据库配置读取失败，请刷新后重试。';
  } finally {
    bindingSettingsLoading.value = false;
  }
}
async function testBindingConnection() {
  if (bindingTesting.value || !tenantId.value) {
    if (!tenantId.value) message.error('请先选择客户主体');
    return;
  }
  const connection = bindingConnection.value;
  const passwordOptional = bindingHasSavedPassword.value && connectionKey(connection) === bindingSavedConnectionKey.value;
  if (!connection.host.trim() || !connection.database.trim() || !connection.username.trim() || !Number(connection.port) || (!connection.password && !passwordOptional)) {
    message.error('请完整填写独立数据库连接信息');
    return;
  }
  bindingTesting.value = true;
  bindingTestResult.value = '';
  try {
    const result = await api.testWorkspaceConnection(tenantId.value, connection);
    bindingTestResult.value = result.message || '连接测试成功';
    message.success(bindingTestResult.value);
  } finally {
    bindingTesting.value = false;
  }
}
async function saveBind() {
  const connection = bindingConnection.value;
  const passwordOptional = bindingHasSavedPassword.value && connectionKey(connection) === bindingSavedConnectionKey.value;
  if (!tenantId.value || !connection.host.trim() || !connection.database.trim() || !connection.username.trim() || !Number(connection.port) || (!connection.password && !passwordOptional) || saving.value) {
    message.error('请先选择客户主体，并完整填写独立数据库连接信息');
    return;
  }
  saving.value = true;
  try {
    await api.bindWorkspace(tenantId.value, connection, selected.value?.revision || 0);
    binding.value = false;
    await load();
  } finally {
    saving.value = false;
  }
}
function closeOperation() { operation.value = ''; password.value = ''; adminPassword.value = ''; username.value = ''; }
function operator(id: number) { return Number(id) === 0 ? '发布命令' : `平台管理员 #${id}`; }
function closeDetails() { ++detailRequest; details.value = false; readingTask.value = false; task.value = undefined; }
function openOperation(row: TenantApi.Workspace, key: string) { closeOperation(); closeDetails(); selected.value = row; operation.value = key; }
let detailRequest = 0;
async function showTask(row: TenantApi.Workspace, id = row.last_task) {
  const current = ++detailRequest;
  selected.value = row;
  readingTask.value = true;
  try {
    const result = await api.maintenanceTask(row.id, id);
    if (current === detailRequest) { task.value = result; details.value = true; }
  } finally { if (current === detailRequest) readingTask.value = false; }
}
async function queueUpgrade(row: TenantApi.Workspace, confirmId?: number) {
  if (saving.value) return;
  saving.value = true;
  try {
    const result = await api.runWorkspace(row, 'upgrade', confirmId ? { confirm_task_id: confirmId } : {});
    message.success(`已提交任务 #${result.task_id}`);
  } finally {
    closeDetails();
    await load();
    saving.value = false;
  }
}
async function confirmUpgrade() {
  if (!canConfirm.value || !task.value || !selected.value || saving.value) return;
  await queueUpgrade(selected.value, task.value.id);
}
async function submit() {
  const row = selected.value, op = operation.value;
  if (!row || saving.value) return;
  const provision = ['initialize','reset'].includes(op);
  if (provision && (!username.value.trim() || password.value.length < 6)) { message.error('请填写新管理员账号和至少六位的初始密码'); return; }
  if (dangerous.value && !adminPassword.value) { message.error('请输入当前平台管理员密码'); return; }
  saving.value = true;
  try {
    if (op === 'switch') await api.switchWorkspace(row);
    else {
      const result = await api.runWorkspace(row, op, { ...(provision ? { username: username.value.trim(), password: password.value } : {}), ...(dangerous.value ? { admin_password: adminPassword.value } : {}), ...(['resume','restore'].includes(op) ? { task_id: row.last_task } : {}) });
      message.success(`已提交任务 #${result.task_id}`);
    }
    closeOperation(); await load();
  } catch {
    // 错误提示由统一请求层展示。切库或改绑后关闭原授权，展示新目标并由操作员重新填写。
    await load();
    const latest = !failed.value && rows.value.find(item => item.id === row.id);
    if (!latest || latest.revision !== row.revision) {
      closeOperation();
      if (latest) {
        Modal.info({ title: '请按最新数据源重新选择操作', content: `${latest.name}（${latest.code}） · 目标独立库 ${latest.database || latest.alias} · 业务当前使用${Number(latest.active) ? '独立库' : '公共库'}` });
      }
    }
  } finally { saving.value = false; }
}
onMounted(load);
</script>
