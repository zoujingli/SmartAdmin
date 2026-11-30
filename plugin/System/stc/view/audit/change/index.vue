<template>
  <Page title="变更日志">
    <template #extra>
      <Button :loading="loading" @click="load">刷新</Button>
    </template>

    <div class="crud-page-shell">
      <Card class="mb-5">
        <Row :gutter="[16, 16]" class="crud-search-grid">
          <Col>
            <SearchField label="搜索内容">
              <Input
                v-model:value="searchForm.keyword"
                allow-clear
                placeholder="用户 / 对象 / 记录 / 摘要"
                @press-enter="search"
              />
            </SearchField>
          </Col>
          <Col>
            <SearchField label="变更动作">
              <Select v-model:value="searchForm.event" allow-clear class="w-full" placeholder="全部动作">
                <SelectOption value="created">新增</SelectOption>
                <SelectOption value="updated">更新</SelectOption>
                <SelectOption value="deleted">删除</SelectOption>
                <SelectOption value="force_deleted">彻底删除</SelectOption>
                <SelectOption value="restored">恢复</SelectOption>
              </Select>
            </SearchField>
          </Col>
          <Col class="crud-search-grid__actions">
            <Space>
              <Button type="primary" :loading="loading" @click="search">搜索</Button>
              <Button :disabled="loading" @click="reset">重置</Button>
            </Space>
          </Col>
        </Row>
      </Card>

      <Alert
        v-if="loadError"
        class="mb-4"
        type="error"
        show-icon
        message="变更日志加载失败，当前未加载的数据不会作为有效记录展示。"
      >
        <template #action>
          <Button size="small" :loading="loading" @click="load">重试</Button>
        </template>
      </Alert>

      <TablePanel
        title="业务变更记录"
        description="仅展示当前客户及当前账号数据范围内的记录。"
        :count-text="loadError ? '暂不可用' : `${pagination.total} 条记录`"
      >
        <Table
          :columns="columns"
          :data-source="items"
          :loading="loading"
          :locale="buildCrudTableLocale(loadError ? '加载失败' : '暂无变更日志')"
          :pagination="pagination"
          :scroll="tableScroll"
          row-key="id"
          @change="changePage"
        >
          <template #bodyCell="{ column, record }">
            <template v-if="column.key === 'record'">
              <Tooltip :title="record.record_label || record.record_id || '-'" placement="topLeft">
                <div class="truncate">{{ record.record_label || record.record_id || '-' }}</div>
              </Tooltip>
            </template>
            <template v-else-if="column.key === 'event'">
              <Tag :color="eventColor(record.event)">{{ eventLabel(record.event) }}</Tag>
            </template>
            <template v-else-if="column.key === 'change_remark'">
              <Tooltip :title="record.change_remark || '-'" placement="topLeft">
                <div class="line-clamp-2">{{ record.change_remark || '-' }}</div>
              </Tooltip>
            </template>
            <template v-else-if="column.key === 'action'">
              <CrudTableActions :actions="actions(record as ChangeRow)" />
            </template>
          </template>
        </Table>
      </TablePanel>
    </div>

    <AppDrawer :open="drawerOpen" title="变更日志详情" width-size="lg" :show-footer="false" @close="drawerOpen = false">
      <Spin :spinning="detailLoading">
        <Alert v-if="detailError" class="mb-4" type="error" show-icon message="变更详情加载失败，请重试。">
          <template #action>
            <Button size="small" :loading="detailLoading" @click="detailTarget && view(detailTarget)">重试</Button>
          </template>
        </Alert>
        <template v-else-if="detail">
          <Descriptions bordered :column="1" size="small">
            <DescriptionsItem label="变更编号">{{ detail.change?.id || '-' }}</DescriptionsItem>
            <DescriptionsItem label="操作用户">{{ detail.change?.username || '-' }}</DescriptionsItem>
            <DescriptionsItem label="业务对象">{{ detail.change?.model_name || detail.change?.model || '-' }}</DescriptionsItem>
            <DescriptionsItem label="业务表">{{ detail.change?.table_name || '-' }}</DescriptionsItem>
            <DescriptionsItem label="记录">{{ detail.change?.record_label || detail.change?.record_id || '-' }}</DescriptionsItem>
            <DescriptionsItem label="变更动作">{{ eventLabel(detail.change?.event) }}</DescriptionsItem>
            <DescriptionsItem label="变更摘要">{{ detail.change?.change_remark || '-' }}</DescriptionsItem>
            <DescriptionsItem label="操作时间">{{ detail.change?.created_at || '-' }}</DescriptionsItem>
            <DescriptionsItem label="关联操作">{{ detail.action?.name || '-' }}</DescriptionsItem>
            <DescriptionsItem label="请求路由">{{ detail.action?.router || '-' }}</DescriptionsItem>
            <DescriptionsItem label="响应代码">{{ detail.action?.response_code || '-' }}</DescriptionsItem>
          </Descriptions>
          <Divider class="my-5" />
          <Table
            v-if="fieldRows.length > 0"
            :columns="fieldColumns"
            :data-source="fieldRows"
            :pagination="false"
            :scroll="fieldTableScroll"
            row-key="key"
            size="small"
          />
          <pre v-else class="whitespace-pre-wrap break-all">{{ changePayload }}</pre>
        </template>
      </Spin>
    </AppDrawer>
  </Page>
</template>

<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { buildCrudTableLocale, Page } from '@vben/common-ui';
import {
  Alert,
  Button,
  Card,
  Col,
  Descriptions,
  DescriptionsItem,
  Divider,
  Input,
  Row,
  Select,
  SelectOption,
  Space,
  Spin,
  Table,
  Tag,
  Tooltip,
} from 'ant-design-vue';
import { requestClient } from '#/api/request';
import AppDrawer from '#/components/app-drawer.vue';
import CrudTableActions from '#/components/crud-table-actions.vue';
import SearchField from '#/components/crud-search-field.vue';
import TablePanel from '#/components/crud-table-panel.vue';
import { buildTableScrollX, estimateVisibleActionColumnWidth } from '#/utils/table';

type ChangeValue = { field?: string; label?: string; old?: unknown; new?: unknown; old_text?: string; new_text?: string };
type ChangeRow = {
  id: number;
  action_id?: number;
  username?: string;
  model?: string;
  model_name?: string;
  table_name?: string;
  record_id?: string | number;
  record_label?: string;
  event?: string;
  change_values?: ChangeValue[] | string;
  change_remark?: string;
  created_at?: string;
};
type ActionRow = { name?: string; router?: string; response_code?: string };
type ChangeDetail = { change?: ChangeRow; action?: ActionRow | null };

const searchForm = reactive({ keyword: '', event: undefined as string | undefined });
const loading = ref(false);
const loadError = ref(false);
const items = ref<ChangeRow[]>([]);
const drawerOpen = ref(false);
const detailLoading = ref(false);
const detailError = ref(false);
const detailTarget = ref<ChangeRow | null>(null);
const detail = ref<ChangeDetail | null>(null);
const pagination = reactive({
  current: 1,
  pageSize: 20,
  total: 0,
  showSizeChanger: true,
  showTotal: (total: number) => `共 ${total} 条记录`,
});
const columns = [
  { title: '操作用户', dataIndex: 'username', width: 140 },
  { title: '业务对象', dataIndex: 'model_name', width: 160 },
  { title: '记录', key: 'record', width: 190 },
  { title: '动作', key: 'event', width: 110 },
  { title: '变更摘要', key: 'change_remark', width: 400 },
  { title: '时间', dataIndex: 'created_at', width: 180 },
  { title: '操作', key: 'action', fixed: 'right' as const, width: estimateVisibleActionColumnWidth([[{ label: '查看' }]]) },
];
const fieldColumns = [
  { title: '字段', dataIndex: 'field', width: 160 },
  { title: '原值', dataIndex: 'old_text', width: 240 },
  { title: '新值', dataIndex: 'new_text', width: 240 },
];
const tableScroll = computed(() => buildTableScrollX(columns, { minWidth: 1180 }));
const fieldTableScroll = buildTableScrollX(fieldColumns, { minWidth: 640 });
const fieldRows = computed(() => parseChangeValues(detail.value?.change?.change_values).map((value, index) => ({
  key: `${value.field || 'field'}-${index}`,
  field: `${value.label || value.field || '字段'}(${value.field || '-'})`,
  old_text: value.old_text ?? stringifyValue(value.old),
  new_text: value.new_text ?? stringifyValue(value.new),
})));
const changePayload = computed(() => safeJson(detail.value?.change?.change_values));

function actions(record: ChangeRow) {
  return [{ label: '查看', onClick: () => view(record) }];
}

async function load() {
  if (loading.value) return;
  loading.value = true;
  loadError.value = false;
  try {
    const data = await requestClient.get<any>('system/audit/change/index', {
      params: {
        page: pagination.current,
        pageSize: pagination.pageSize,
        keyword: searchForm.keyword,
        event: searchForm.event,
      },
    });
    items.value = data?.items || [];
    pagination.total = Number(data?.pageInfo?.total || 0);
  } catch {
    items.value = [];
    pagination.total = 0;
    loadError.value = true;
  } finally {
    loading.value = false;
  }
}

function search() {
  pagination.current = 1;
  void load();
}

function reset() {
  searchForm.keyword = '';
  searchForm.event = undefined;
  search();
}

function changePage(page: { current?: number; pageSize?: number }) {
  pagination.current = Number(page.current || 1);
  pagination.pageSize = Number(page.pageSize || 20);
  void load();
}

async function view(record: ChangeRow) {
  if (detailLoading.value) return;
  detailTarget.value = record;
  detail.value = null;
  detailError.value = false;
  drawerOpen.value = true;
  detailLoading.value = true;
  try {
    detail.value = await requestClient.get<ChangeDetail>(`system/audit/change/info/${record.id}`);
  } catch {
    detailError.value = true;
  } finally {
    detailLoading.value = false;
  }
}

function parseChangeValues(value?: ChangeRow['change_values']): ChangeValue[] {
  if (Array.isArray(value)) return value;
  if (!value) return [];
  try {
    const parsed = JSON.parse(value);
    return Array.isArray(parsed) ? parsed as ChangeValue[] : [];
  } catch {
    return [];
  }
}

function safeJson(value: unknown): string {
  if (!value) return '-';
  try {
    return JSON.stringify(typeof value === 'string' ? JSON.parse(value) : value, null, 2);
  } catch {
    return String(value);
  }
}

function stringifyValue(value: unknown): string {
  if (value === undefined || value === null || value === '') return '-';
  return typeof value === 'object' ? safeJson(value) : String(value);
}

function eventLabel(event?: string): string {
  const labels: Record<string, string> = {
    created: '新增',
    updated: '更新',
    deleted: '删除',
    force_deleted: '彻底删除',
    restored: '恢复',
  };
  return labels[event || ''] || event || '-';
}

function eventColor(event?: string): string {
  const colors: Record<string, string> = {
    created: 'success',
    updated: 'processing',
    deleted: 'warning',
    force_deleted: 'error',
    restored: 'green',
  };
  return colors[event || ''] || 'default';
}

onMounted(() => { void load(); });
</script>
