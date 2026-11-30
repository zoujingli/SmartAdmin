<template>
  <Page title="客户管理">
    <template #extra>
      <Space wrap class="justify-end">
        <template v-if="activeTab === 'data'">
          <Button
            v-if="canDeleteTenants"
            danger
            :loading="batchAction === 'delete'"
            :disabled="selectedRowKeys.length === 0 || batchBusy || importing"
            @click="handleBatchDelete"
          >
            <span class="icon-[lucide--trash-2]" />
            批量删除
          </Button>
          <Button v-if="canCreateTenants" type="primary" @click="handleAdd"><span class="icon-[lucide--plus]" />新增客户</Button>
          <Button v-if="canCreateTenants" :loading="importing" :disabled="batchBusy || importing" @click="handleImport"><span class="icon-[lucide--upload]" />导入</Button>
          <Button v-if="canExportTenants" :loading="exporting" @click="handleExport"><span class="icon-[lucide--download]" />导出</Button>
        </template>
        <template v-else>
          <Button v-if="canRecoveryTenants" :loading="batchAction === 'recovery'" :disabled="selectedRecycleRowKeys.length === 0 || batchBusy || importing" @click="handleBatchRecovery">批量恢复</Button>
          <Button v-if="canRealDeleteTenants" danger :loading="batchAction === 'real-delete'" :disabled="selectedRecycleRowKeys.length === 0 || batchBusy || importing" @click="handleBatchRealDelete">批量彻底删除</Button>
        </template>
      </Space>
    </template>
    <Card class="crud-page-shell">
      <Tabs v-model:activeKey="activeTab" class="crud-page-tabs">
        <TabPane key="data" tab="数据列表">
          <Card class="mb-5" :body-style="{ padding: '20px 24px' }">
            <Row :gutter="[16, 16]" class="mb-4 crud-search-grid">
              <Col :xs="24" :sm="12" :xl="6">
                <SearchField label="搜索内容"><Input v-model:value="searchForm.keyword" placeholder="请输入客户名称/编码/联系人" allow-clear /></SearchField>
              </Col>
              <Col :xs="24" :sm="12" :xl="6">
                <SearchField label="当前状态">
                  <Select v-model:value="searchForm.status" class="w-full" placeholder="请选择" allow-clear>
                    <SelectOption :value="1">启用</SelectOption>
                    <SelectOption :value="0">禁用</SelectOption>
                  </Select>
                </SearchField>
              </Col>
              <Col class="crud-search-grid__actions" :xs="24" :sm="12" :xl="6">
                <Space wrap>
                  <Button type="primary" :loading="loading" @click="handleSearch"><span class="icon-[lucide--search]" />搜索</Button>
                  <Button :disabled="loading" @click="handleReset"><span class="icon-[lucide--refresh-cw]" />重置</Button>
                </Space>
              </Col>
            </Row>
            <CrudFilterSummary
              :items="activeFilterItems"
              empty-text="当前显示全部客户记录，可按关键字和状态快速筛选。"
            />
          </Card>

          <CrudStatCards v-if="!loadError" class="mb-5" :items="summaryCards" />

          <Card>
            <Alert v-if="loadError" class="mb-4" type="error" show-icon message="客户列表加载失败，请重试。">
              <template #action><Button size="small" :loading="loading" @click="loadTenantList">重试</Button></template>
            </Alert>
            <CrudTableHeader
              title="客户列表"
              description="维护客户基础信息、联系人、套餐、到期时间和启停状态。"
              :count-text="loadError ? '暂不可用' : `${pagination.total} 条记录`"
            />
            <Table
              :columns="columns"
              :data-source="tenantData"
              :loading="loading"
              :locale="buildCrudTableLocale(loadError ? '加载失败' : '暂无客户记录')"
              :pagination="pagination"
              :row-selection="rowSelection"
              :scroll="tableScrollX"
              row-key="id"
              @change="handleTableChange"
            >
              <template #bodyCell="{ column, record }">
                <template v-if="column.key === 'status'">
                  <Switch
                    :checked="record.status === 1"
                    checked-children="启用"
                    un-checked-children="停用"
                    :disabled="!canUpdateTenants || statusSavingIds.has(record.id)"
                    :loading="statusSavingIds.has(record.id)"
                    @change="(checked) => handleStatusChange(record as TenantType, Boolean(checked))"
                  />
                </template>
                <template v-else-if="column.key === 'expired_at'">
                  {{ record.expired_at || '-' }}
                </template>
                <template v-else-if="column.key === 'name'">
                  <div class="flex min-w-0 items-center gap-2">
                    <Tooltip :title="record.name" placement="topLeft">
                      <Button type="link" size="small" class="min-w-0 !px-0" @click="handleView(record as TenantType)">
                        <span class="block truncate">{{ record.name }}</span>
                      </Button>
                    </Tooltip>
                  </div>
                </template>
                <template v-else-if="column.key === 'action'">
                  <CrudTableActions :actions="tenantActions(record as TenantType)" :max-inline="screens.xs ? 3 : 4" />
                </template>
              </template>
            </Table>
          </Card>
        </TabPane>

        <TabPane v-if="canRecoveryTenants || canRealDeleteTenants" key="recycle" tab="回收站">
          <Card>
            <Alert v-if="recycleError" class="mb-4" type="error" show-icon message="客户回收站加载失败，请重试。">
              <template #action><Button size="small" :loading="loadingRecycle" @click="loadRecycleList">重试</Button></template>
            </Alert>
            <CrudTableHeader
              title="已删除客户"
              description="回收站中的客户可恢复到主列表；彻底删除后将不可恢复。"
              count-color="warning"
              :count-text="recycleError ? '暂不可用' : `${recyclePagination.total} 条记录`"
            />
            <Table
              :columns="recycleColumns"
              :data-source="recycleData"
              :loading="loadingRecycle"
              :locale="buildCrudTableLocale(recycleError ? '加载失败' : '回收站为空')"
              :pagination="recyclePagination"
              :row-selection="recycleRowSelection"
              :scroll="recycleTableScrollX"
              row-key="id"
              @change="handleRecycleTableChange"
            >
              <template #bodyCell="{ column, record }">
                <template v-if="column.key === 'status'">
                  <Switch :checked="record.status === 1" checked-children="启用" un-checked-children="停用" disabled />
                </template>
                <template v-else-if="column.key === 'expired_at'">
                  {{ record.expired_at || '-' }}
                </template>
                <template v-else-if="column.key === 'name'">
                  <Tooltip :title="record.name" placement="topLeft">
                    <div class="truncate">{{ record.name }}</div>
                  </Tooltip>
                </template>
                <template v-else-if="column.key === 'action'">
                  <CrudTableActions :actions="tenantRecycleActions(record as TenantType)" />
                </template>
              </template>
            </Table>
          </Card>
        </TabPane>
      </Tabs>
    </Card>

    <FormModal v-model:visible="modalVisible" :data="formData" @success="handleFormSuccess" />

    <AppDrawer
      :open="accessOpen && canOpenAccess"
      :title="`${currentTenant?.name || ''} · ${accessMode === 'users' ? '客户账号' : '域名管理'}`"
      :width-size="accessMode === 'users' ? 'md' : 'lg'"
      :show-footer="false"
      @close="accessOpen = false"
    >
      <!-- 每次打开都创建独立的客户操作上下文，关闭即清除表单、搜索和重置密码目标。 -->
      <AccessPanel
        v-if="accessOpen && canOpenAccess && currentTenant"
        :key="`${currentTenant.id}-${accessMode}`"
        :mode="accessMode"
        :tenant="currentTenant"
      />
    </AppDrawer>

    <Modal
      :open="detailOpen"
      title="客户详情"
      :width="popupWidth.lg"
      ok-text="关闭"
      @cancel="detailOpen = false"
      @ok="detailOpen = false"
    >
      <CrudDetailPanel v-if="currentTenant">
        <CrudDetailHero
          icon="icon-[lucide--building-2]"
          :lines="[
            `联系人：${currentTenant.contact_name || '-'} / ${currentTenant.contact_phone || '-'}`,
            `联系邮箱：${currentTenant.contact_email || '-'}`,
            `到期时间：${currentTenant.expired_at || '未设置'}`,
          ]"
          :tags="[
            { label: currentTenant.code },
            { color: 'processing', label: currentTenant.package_code || '未设置套餐' },
            { color: currentTenant.status === 1 ? 'success' : 'default', label: tenantStatusText(currentTenant.status) },
          ]"
          :title="currentTenant.name"
        />

        <CrudDetailDescriptions>
          <DescriptionsItem label="客户 ID">{{ currentTenant.id }}</DescriptionsItem>
          <DescriptionsItem label="创建时间">{{ currentTenant.created_at || '-' }}</DescriptionsItem>
          <DescriptionsItem label="客户编码">{{ currentTenant.code }}</DescriptionsItem>
          <DescriptionsItem label="状态">{{ tenantStatusText(currentTenant.status) }}</DescriptionsItem>
          <DescriptionsItem label="客户名称">{{ currentTenant.name }}</DescriptionsItem>
          <DescriptionsItem label="套餐编码">{{ currentTenant.package_code || '-' }}</DescriptionsItem>
          <DescriptionsItem label="联系人">{{ currentTenant.contact_name || '-' }}</DescriptionsItem>
          <DescriptionsItem label="联系电话">{{ currentTenant.contact_phone || '-' }}</DescriptionsItem>
          <DescriptionsItem label="联系邮箱" :span="2">{{ currentTenant.contact_email || '-' }}</DescriptionsItem>
          <DescriptionsItem label="到期时间" :span="2">{{ currentTenant.expired_at || '-' }}</DescriptionsItem>
          <DescriptionsItem label="备注" :span="2">{{ currentTenant.remark || '-' }}</DescriptionsItem>
        </CrudDetailDescriptions>
      </CrudDetailPanel>
    </Modal>
  </Page>
</template>

<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { useAccess } from '@vben/access';
import {
  CrudDetailDescriptions,
  CrudDetailHero,
  CrudDetailPanel,
  CrudFilterSummary,
  buildCrudTableLocale,
  CrudStatCards,
  CrudTableHeader,
  Page,
} from '@vben/common-ui';
import {
  Alert,
  Button,
  Card,
  Col,
  DescriptionsItem,
  Grid,
  Input,
  message,
  Modal,
  Row,
  Select,
  SelectOption,
  Space,
  Switch,
  Table,
  Tabs,
  TabPane,
  Tooltip,
} from 'ant-design-vue';

import { tenantApiService } from '@plugin/Platform/stc/view/api';
import {
  exportCrudXlsx,
  openCrudImport,
  parseStatus,
  statusText,
} from '#/utils/crud-excel';
import { buildTableScrollX, estimateVisibleActionColumnWidth } from '#/utils/table';
import { popupWidth } from '#/utils/popup';
import AppDrawer from '#/components/app-drawer.vue';
import SearchField from '#/components/crud-search-field.vue';
import CrudTableActions from '#/components/crud-table-actions.vue';

import FormModal from './modules/form.vue';
import AccessPanel, { type TenantAccessMode } from './modules/access-panel.vue';
import type { TenantType } from './types';

const searchForm = reactive({
  keyword: '',
  status: undefined as number | undefined,
});

const modalVisible = ref(false);
const formData = ref<TenantType>();
const activeTab = ref('data');
const loading = ref(false);
const exporting = ref(false);
const importing = ref(false);
const batchAction = ref<'delete' | 'recovery' | 'real-delete' | ''>('');
const batchConfirmOpen = ref(false);
const batchBusy = computed(() => batchConfirmOpen.value || Boolean(batchAction.value));
const loadingRecycle = ref(false);
const loadError = ref(false);
const recycleError = ref(false);
const tenantData = ref<TenantType[]>([]);
const selectedRowKeys = ref<number[]>([]);
const recycleData = ref<TenantType[]>([]);
const selectedRecycleRowKeys = ref<number[]>([]);
const currentTenant = ref<TenantType | null>(null);
const detailOpen = ref(false);
const accessOpen = ref(false);
const accessMode = ref<TenantAccessMode>('users');
const statistics = ref({
  total: 0,
  active: 0,
  inactive: 0,
  today_created: 0,
});
const { hasAccessByCodes } = useAccess();
const canCreateTenants = computed(() => hasAccessByCodes(['platform.tenant.create']));
const canUpdateTenants = computed(() => hasAccessByCodes(['platform.tenant.update']));
const canManageDomains = computed(() => hasAccessByCodes(['platform.tenant.domain']));
const canOpenAccess = computed(() => accessMode.value === 'users' ? canUpdateTenants.value : canManageDomains.value);
const canDeleteTenants = computed(() => hasAccessByCodes(['platform.tenant.delete']));
const canExportTenants = computed(() => hasAccessByCodes(['platform.tenant.export']));
const statusSavingIds = ref<Set<number>>(new Set());
const canRecoveryTenants = computed(() => hasAccessByCodes(['platform.tenant.recovery']));
const canRealDeleteTenants = computed(() => hasAccessByCodes(['platform.tenant.real-delete']));
const summaryCards = computed(() => [
  {
    desc: '当前客户列表中的有效客户数量。',
    icon: 'icon-[lucide--building-2]',
    label: '客户总数',
    value: String(statistics.value.total),
  },
  {
    desc: '当前处于启用状态的客户数量。',
    icon: 'icon-[lucide--badge-check]',
    label: '启用客户',
    value: String(statistics.value.active),
  },
  {
    desc: '当前处于禁用状态的客户数量。',
    icon: 'icon-[lucide--ban]',
    label: '禁用客户',
    value: String(statistics.value.inactive),
  },
  {
    desc: '今天新增写入的客户记录数量。',
    icon: 'icon-[lucide--calendar-plus]',
    label: '今日新增',
    value: String(statistics.value.today_created),
  },
]);
const activeFilterItems = computed(() => {
  const items: Array<{ label: string; value: string }> = [];

  const keyword = searchForm.keyword.trim();
  if (keyword !== '') {
    items.push({ label: '关键字', value: keyword });
  }

  if (typeof searchForm.status === 'number') {
    items.push({ label: '状态', value: tenantStatusText(searchForm.status) });
  }

  return items;
});

const screens = Grid.useBreakpoint();
const actionColumnWidth = computed(() => estimateVisibleActionColumnWidth(tenantActions({} as TenantType), {
  maxInline: screens.value.xs ? 3 : 4,
  maxWidth: screens.value.xs ? 220 : 340,
}));
const recycleActionColumnWidth = computed(() => estimateVisibleActionColumnWidth([tenantRecycleActions({} as TenantType)], { maxWidth: 180 }));
const columns = computed(() => [
  // 窄屏将操作放在客户名称下方，首列即可核对客户和办理业务。
  { title: '客户名称', dataIndex: 'name', key: 'name', width: 180 },
  { title: 'ID', dataIndex: 'id', key: 'id', width: 80 },
  { title: '客户编码', dataIndex: 'code', key: 'code', width: 140 },
  { title: '联系人', dataIndex: 'contact_name', key: 'contact_name', width: 120 },
  { title: '联系电话', dataIndex: 'contact_phone', key: 'contact_phone', width: 140 },
  { title: '套餐编码', dataIndex: 'package_code', key: 'package_code', width: 120 },
  { title: '到期时间', dataIndex: 'expired_at', key: 'expired_at', width: 180 },
  { title: '状态', dataIndex: 'status', key: 'status', width: 100 },
  { title: '创建时间', dataIndex: 'created_at', key: 'created_at', width: 180 },
  ...(canUpdateTenants.value || canManageDomains.value || canDeleteTenants.value
    ? [{ title: '操作', key: 'action', width: actionColumnWidth.value, fixed: 'right' as const }]
    : []),
]);

const recycleColumns = computed(() => [
  { title: 'ID', dataIndex: 'id', key: 'id', width: 80 },
  { title: '客户编码', dataIndex: 'code', key: 'code', width: 140 },
  { title: '客户名称', dataIndex: 'name', key: 'name', width: 180 },
  { title: '联系人', dataIndex: 'contact_name', key: 'contact_name', width: 120 },
  { title: '联系电话', dataIndex: 'contact_phone', key: 'contact_phone', width: 140 },
  { title: '套餐编码', dataIndex: 'package_code', key: 'package_code', width: 120 },
  { title: '到期时间', dataIndex: 'expired_at', key: 'expired_at', width: 180 },
  { title: '状态', dataIndex: 'status', key: 'status', width: 100 },
  { title: '删除时间', dataIndex: 'deleted_at', key: 'deleted_at', width: 180 },
  { title: '操作', key: 'action', width: recycleActionColumnWidth.value },
]);

const tableScrollX = computed(() => buildTableScrollX(columns.value, { selectionWidth: 60 }));
const recycleTableScrollX = computed(() => buildTableScrollX(recycleColumns.value, {
  selectionWidth: 60,
}));

function tenantActions(record: TenantType) {
  return [
    { label: '编辑', visible: canUpdateTenants.value, onClick: () => handleEdit(record) },
    { label: '客户账号', visible: canUpdateTenants.value, onClick: () => handleAccess(record, 'users') },
    { label: '域名管理', visible: canManageDomains.value, onClick: () => handleAccess(record, 'domains') },
    { label: '删除', visible: canDeleteTenants.value, danger: true, onClick: () => handleDelete(record) },
  ];
}

function tenantRecycleActions(record: TenantType) {

  return [
    { label: '恢复', visible: canRecoveryTenants.value, onClick: () => handleRecovery(record) },
    { label: '彻底删除', visible: canRealDeleteTenants.value, danger: true, onClick: () => handleRealDelete(record) },
  ];
}

const exportColumns = [
  { key: 'id', title: 'ID', width: 80 },
  { key: 'code', title: '客户编码', width: 140 },
  { key: 'name', title: '客户名称', width: 180 },
  { key: 'contact_name', title: '联系人', width: 120 },
  { key: 'contact_phone', title: '联系电话', width: 140 },
  { key: 'contact_email', title: '联系邮箱', width: 180 },
  { key: 'package_code', title: '套餐编码', width: 120 },
  { key: 'expired_at', title: '到期时间', width: 160 },
  { key: 'status', title: '状态', width: 90, formatter: (record: TenantType) => statusText(record.status) },
  { key: 'created_at', title: '创建时间', width: 180 },
];

const importColumns = [
  { key: 'code', title: '客户编码', required: true, example: 'tenant_demo', rule: '客户编码需唯一，建议使用英文、数字或下划线。' },
  { key: 'name', title: '客户名称', required: true, example: '演示客户', rule: '客户显示名称。' },
  { key: 'contact_name', title: '联系人', required: true, example: '李四', rule: '客户联系人姓名。' },
  { key: 'contact_phone', title: '联系电话', example: '13800000003', rule: '可选，填写联系人手机号。' },
  { key: 'contact_email', title: '联系邮箱', example: 'tenant@example.com', rule: '可选，填写联系人邮箱。' },
  { key: 'package_code', title: '套餐编码', example: 'basic', rule: '留空默认 basic；需与平台套餐编码保持一致。' },
  { key: 'expired_at', title: '到期时间', example: '2026-12-31 23:59:59', rule: '可选，建议使用 YYYY-MM-DD HH:mm:ss。' },
  { key: 'status', title: '状态', example: '启用', parser: (value: any) => parseStatus(value, 1), rule: '支持 启用/禁用 或 1/0，留空默认启用。' },
  { key: 'system_username', title: '管理员用户名', required: true, example: 'system_demo', rule: '新建客户必须同步创建管理员账号，用户名在当前客户内唯一。' },
  { key: 'system_password', title: '管理员初始密码', required: true, rule: '至少 6 位，请为每个客户设置独立密码，导入后提示管理员尽快修改。' },
  { key: 'system_nickname', title: '管理员昵称', example: '客户管理员', rule: '可选，留空默认客户管理员。' },
  { key: 'remark', title: '备注', example: '导入样例', rule: '可选，最多填写业务备注。' },
];

const pagination = reactive({
  current: 1,
  pageSize: 10,
  total: 0,
  showSizeChanger: true,
  showQuickJumper: true,
  showTotal: (total: number) => `共 ${total} 条记录`,
});

const recyclePagination = reactive({
  current: 1,
  pageSize: 10,
  total: 0,
  showSizeChanger: true,
  showQuickJumper: true,
  showTotal: (total: number) => `共 ${total} 条记录`,
});

const rowSelection = computed(() => {
  if (!canDeleteTenants.value) {
    return undefined;
  }

  return {
    selectedRowKeys: selectedRowKeys.value,
    onChange: (keys: (number | string)[]) => {
      selectedRowKeys.value = keys.map((key) => Number(key));
    },
  };
});

const recycleRowSelection = computed(() => {
  if (!canRecoveryTenants.value && !canRealDeleteTenants.value) {
    return undefined;
  }

  return {
    selectedRowKeys: selectedRecycleRowKeys.value,
    onChange: (keys: (number | string)[]) => {
      selectedRecycleRowKeys.value = keys.map((key) => Number(key));
    },
  };
});

const loadTenantList = async () => {
  if (loading.value) return;
  try {
    loading.value = true;
    const [response, statisticsResp] = await Promise.all([
      tenantApiService.getTenantList({
        page: pagination.current,
        pageSize: pagination.pageSize,
        keyword: searchForm.keyword,
        status: searchForm.status,
      }),
      tenantApiService.getStatistics({
        keyword: searchForm.keyword,
        status: searchForm.status,
      }),
    ]);

    tenantData.value = (response?.items || []) as TenantType[];
    pagination.total = response?.pageInfo?.total || response?.total || 0;
    statistics.value = statisticsResp || statistics.value;
    loadError.value = false;
  } catch (error) {
    tenantData.value = [];
    pagination.total = 0;
    statistics.value = { total: 0, active: 0, inactive: 0, today_created: 0 };
    loadError.value = true;
    console.error('加载客户列表失败:');
    message.error('获取客户列表失败');
  } finally {
    loading.value = false;
  }
};

const loadRecycleList = async () => {
  if (!canRecoveryTenants.value && !canRealDeleteTenants.value) {
    recycleData.value = [];
    recyclePagination.total = 0;
    return;
  }

  if (loadingRecycle.value) return;

  try {
    loadingRecycle.value = true;
    const response = await tenantApiService.getRecycleList({
      page: recyclePagination.current,
      pageSize: recyclePagination.pageSize,
      keyword: searchForm.keyword,
      status: searchForm.status,
    });

    recycleData.value = (response?.items || []) as TenantType[];
    recyclePagination.total = response?.pageInfo?.total || response?.total || 0;
    recycleError.value = false;
  } catch (error) {
    recycleError.value = true;
    console.error('加载客户回收站失败:');
    message.error('获取客户回收站失败');
  } finally {
    loadingRecycle.value = false;
  }
};

const handleSearch = () => {
  pagination.current = 1;
  recyclePagination.current = 1;
  Promise.all([loadTenantList(), loadRecycleList()]);
};

const handleReset = () => {
  searchForm.keyword = '';
  searchForm.status = undefined;
  pagination.current = 1;
  recyclePagination.current = 1;
  Promise.all([loadTenantList(), loadRecycleList()]);
};

const handleTableChange = (pag: any) => {
  pagination.current = pag.current;
  pagination.pageSize = pag.pageSize;
  loadTenantList();
};

const handleRecycleTableChange = (pag: any) => {
  recyclePagination.current = pag.current;
  recyclePagination.pageSize = pag.pageSize;
  loadRecycleList();
};

const handleAdd = () => {
  formData.value = undefined;
  modalVisible.value = true;
};

const handleEdit = (record: TenantType) => {
  formData.value = record;
  modalVisible.value = true;
};

const handleView = (record: TenantType) => {
  currentTenant.value = record;
  detailOpen.value = true;
};

const handleAccess = (record: TenantType, mode: TenantAccessMode) => {
  currentTenant.value = record;
  accessMode.value = mode;
  accessOpen.value = true;
};

const handleStatusChange = async (record: TenantType, checked: boolean) => {
  if (statusSavingIds.value.has(record.id)) return;
  statusSavingIds.value = new Set(statusSavingIds.value).add(record.id);
  try {
    await tenantApiService.updateTenantStatus(record.id, checked ? 1 : 0);
    message.success('状态更新成功');
    await loadTenantList();
  } catch (error) {
    console.error('更新客户状态失败:');
    message.error('状态更新失败');
  } finally {
    const next = new Set(statusSavingIds.value);
    next.delete(record.id);
    statusSavingIds.value = next;
  }
};

const handleDelete = (record: TenantType) => {
  Modal.confirm({
    title: '删除客户',
    content: `将“${record.name}”移入回收站？删除后可在回收站恢复。`,
    okText: '移入回收站',
    okType: 'danger',
    cancelText: '取消',
    onOk: async () => {
      await tenantApiService.deleteTenant(record.id);
      message.success('删除成功');
      await Promise.all([loadTenantList(), loadRecycleList()]);
    },
  });
};

const handleBatchDelete = () => {
  if (batchBusy.value || importing.value) return;
  const ids = [...selectedRowKeys.value];
  if (ids.length === 0) {
    message.warning('请选择要删除的客户');
    return;
  }

  const selectedTenants = tenantData.value.filter((tenant) => ids.includes(tenant.id));
  const tenantNames = selectedTenants.map((tenant) => tenant.name).join('、');

  // 确认框显示期间锁定入口，提交使用打开弹窗时选中的记录。
  batchConfirmOpen.value = true;
  Modal.confirm({
    afterClose: () => { batchConfirmOpen.value = false; },
    title: '确认批量删除',
    content: `确定要删除选中的 ${ids.length} 个客户吗？\n\n客户列表：${tenantNames}`,
    okType: 'danger',
    onOk: async () => {
      if (batchAction.value) return;
      batchAction.value = 'delete';
      try {
        await tenantApiService.batchDeleteTenants(ids);
        message.success(`成功删除 ${ids.length} 个客户`);
        selectedRowKeys.value = [];
        await Promise.all([loadTenantList(), loadRecycleList()]);
      } finally {
        batchAction.value = '';
      }
    },
  });
};

const handleRecovery = (record: TenantType) => {
  Modal.confirm({
    title: '确认恢复',
    content: `确定要恢复客户 "${record.name}" 吗？`,
    onOk: async () => {
      await tenantApiService.recoveryTenants([record.id]);
      message.success('恢复成功');
      await Promise.all([loadTenantList(), loadRecycleList()]);
    },
  });
};

const handleRealDelete = (record: TenantType) => {
  Modal.confirm({
    title: '确认彻底删除',
    content: `确定要彻底删除客户 "${record.name}" 吗？此操作不可恢复。`,
    okType: 'danger',
    onOk: async () => {
      await tenantApiService.realDeleteTenants([record.id]);
      message.success('彻底删除成功');
      await loadRecycleList();
    },
  });
};

const handleBatchRecovery = () => {
  if (batchBusy.value || importing.value) return;
  const ids = [...selectedRecycleRowKeys.value];
  if (ids.length === 0) {
    message.warning('请选择要恢复的客户');
    return;
  }

  // 确认框显示期间锁定入口，提交使用打开弹窗时选中的记录。
  batchConfirmOpen.value = true;
  Modal.confirm({
    afterClose: () => { batchConfirmOpen.value = false; },
    title: '确认批量恢复',
    content: `确定要恢复选中的 ${ids.length} 个客户吗？`,
    onOk: async () => {
      if (batchAction.value) return;
      batchAction.value = 'recovery';
      try {
        await tenantApiService.recoveryTenants(ids);
        message.success(`成功恢复 ${ids.length} 个客户`);
        selectedRecycleRowKeys.value = [];
        await Promise.all([loadTenantList(), loadRecycleList()]);
      } finally {
        batchAction.value = '';
      }
    },
  });
};

const handleBatchRealDelete = () => {
  if (batchBusy.value || importing.value) return;
  const ids = [...selectedRecycleRowKeys.value];
  if (ids.length === 0) {
    message.warning('请选择要彻底删除的客户');
    return;
  }

  // 确认框显示期间锁定入口，提交使用打开弹窗时选中的记录。
  batchConfirmOpen.value = true;
  Modal.confirm({
    afterClose: () => { batchConfirmOpen.value = false; },
    title: '确认批量彻底删除',
    content: `确定要彻底删除选中的 ${ids.length} 个客户吗？此操作不可恢复。`,
    okType: 'danger',
    onOk: async () => {
      if (batchAction.value) return;
      batchAction.value = 'real-delete';
      try {
        await tenantApiService.realDeleteTenants(ids);
        message.success(`成功彻底删除 ${ids.length} 个客户`);
        selectedRecycleRowKeys.value = [];
        await loadRecycleList();
      } finally {
        batchAction.value = '';
      }
    },
  });
};

const handleExport = async () => {
  if (exporting.value) return;
  exporting.value = true;
  try {
    await exportCrudXlsx<TenantType>({
    columns: exportColumns,
    fetchPage: (page, pageSize) => tenantApiService.getTenantList({
      keyword: searchForm.keyword,
      page,
      pageSize,
      status: searchForm.status,
    }),
    filename: `tenants-${new Date().toISOString().slice(0, 10)}.xlsx`,
    sheetName: '客户管理',
    });
  } finally {
    exporting.value = false;
  }
};

const handleImport = async () => {
  if (importing.value || batchBusy.value) return;
  importing.value = true;
  try {
    await openCrudImport<Record<string, any>>({
      afterDone: loadTenantList,
      columns: importColumns,
      moduleName: '客户',
      rules: [
        '客户编码需满足后端唯一性校验，重复行会在结果中标记失败。',
        '套餐编码留空时默认使用 basic。',
        '导入会同步创建客户管理员，不同客户允许使用相同用户名。',
      ],
      submit: async (payload) => {
        await tenantApiService.createTenant({
          system_nickname: String(payload.system_nickname || '客户管理员'),
          system_password: String(payload.system_password || ''),
          system_username: String(payload.system_username || ''),
          code: String(payload.code || ''),
          contact_email: String(payload.contact_email || ''),
          contact_name: String(payload.contact_name || ''),
          contact_phone: String(payload.contact_phone || ''),
          expired_at: String(payload.expired_at || '') || undefined,
          name: String(payload.name || ''),
          package_code: String(payload.package_code || 'basic'),
          remark: String(payload.remark || ''),
          status: parseStatus(payload.status, 1),
        });
      },
    });
  } finally {
    importing.value = false;
  }
};

const handleFormSuccess = () => {
  modalVisible.value = false;
  Promise.all([loadTenantList(), loadRecycleList()]);
};

function tenantStatusText(status: number) {
  return status === 1 ? '启用' : '禁用';
}

onMounted(() => {
  Promise.all([loadTenantList(), loadRecycleList()]);
});
</script>
