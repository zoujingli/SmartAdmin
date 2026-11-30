<template>
  <Page title="操作日志">
    <template #extra><Button :loading="loading" @click="load">刷新</Button></template>
    <Card class="crud-page-shell">
      <Alert v-if="loadError" class="mb-4" type="error" show-icon message="系统审计记录加载失败，当前未加载的数据不会作为有效记录展示。">
        <template #action><Button size="small" :loading="loading" @click="load">重试</Button></template>
      </Alert>
      <Card class="mb-5">
        <Row :gutter="[16, 16]" class="crud-search-grid">
          <Col :xs="24" :sm="12" :xl="8"><SearchField label="搜索内容"><Input v-model:value="keyword" allow-clear placeholder="用户 / 操作 / 路由" @press-enter="search" /></SearchField></Col>
          <Col class="crud-search-grid__actions" :xs="24" :sm="12" :xl="6"><Space><Button type="primary" :loading="loading" @click="search">搜索</Button><Button :disabled="loading" @click="reset">重置</Button></Space></Col>
        </Row>
      </Card>
      <TablePanel title="操作记录" description="查看操作结果及关联的数据变更。" :count-text="loadError ? '暂不可用' : pagination.total + ' 条记录'" >
      <Table :columns="columns" :data-source="items" :loading="loading" :locale="buildCrudTableLocale(loadError ? '加载失败' : '暂无系统审计记录')" :pagination="pagination" :scroll="tableScroll" row-key="id" @change="changePage">
        <template #bodyCell="{ column, record }">
          <template v-if="column.dataIndex === 'created_at'">{{ record.created_at || '—' }}</template>
          <template v-else-if="column.dataIndex === 'response_code'"><Tag :color="Number(record.response_code) === 200 ? 'success' : 'error'">{{ record.response_code || '—' }}</Tag></template>
          <template v-else-if="column.key === 'action'"><CrudTableActions :actions="actions(record as AuditRow)" /></template>
        </template>
      </Table>
      </TablePanel>
    </Card>
    <AppDrawer :open="drawerOpen" title="审计详情" width-size="lg" :show-footer="false" @close="drawerOpen = false">
      <Spin :spinning="detailLoading">
        <Alert v-if="detailError" class="mb-4" type="error" show-icon message="审计详情加载失败，请重试。">
          <template #action><Button size="small" @click="detailTarget && view(detailTarget)">重试</Button></template>
        </Alert>
        <template v-else-if="detail">
          <Descriptions bordered :column="1" size="small">
            <DescriptionsItem v-if="detail.log?.operator_id" label="实际平台操作者">平台账号 #{{ detail.log.operator_id }}</DescriptionsItem>
            <DescriptionsItem label="操作用户">{{ detail.log?.username || '-' }}</DescriptionsItem>
            <DescriptionsItem label="操作名称">{{ detail.log?.name || '-' }}</DescriptionsItem>
            <DescriptionsItem label="请求路由">{{ detail.log?.router || '-' }}</DescriptionsItem>
            <DescriptionsItem label="响应代码">{{ detail.log?.response_code || '-' }}</DescriptionsItem>
            <DescriptionsItem label="操作时间">{{ detail.log?.created_at || '-' }}</DescriptionsItem>
            <DescriptionsItem label="变更摘要">{{ detail.log?.remark || '-' }}</DescriptionsItem>
          </Descriptions>
          <Divider class="my-5" />
          <List bordered size="small" :data-source="detail.changes || []">
            <template #renderItem="{ item }"><ListItem>{{ item.change_remark || ((item.model_name || item.model || '-') + ' · ' + (item.event || '-')) }}</ListItem></template>
          </List>
        </template>
      </Spin>
    </AppDrawer>
  </Page>
</template>

<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { buildCrudTableLocale, Page } from '@vben/common-ui';
import { Alert, Button, Card, Col, Descriptions, DescriptionsItem, Divider, Input, List, ListItem, Row, Space, Spin, Table, Tag } from 'ant-design-vue';
import { requestClient } from '#/api/request';
import CrudTableActions from '#/components/crud-table-actions.vue';
import { buildTableScrollX, estimateVisibleActionColumnWidth } from '#/utils/table';
import TablePanel from '#/components/crud-table-panel.vue';
import SearchField from '#/components/crud-search-field.vue';
import AppDrawer from '#/components/app-drawer.vue';

type AuditRow = { id: number; operator_id?: number; operator_type?: string; created_by?: number; username?: string; name?: string; router?: string; response_code?: string; created_at?: string; remark?: string };
type AuditDetail = { log?: AuditRow; changes?: Array<{ model_name?: string; model?: string; event?: string; change_remark?: string }> };
const keyword = ref('');
const loading = ref(false);
const loadError = ref(false);
const drawerOpen = ref(false);
const items = ref<AuditRow[]>([]);
const detail = ref<AuditDetail | null>(null);
const detailTarget = ref<AuditRow | null>(null);
const detailLoading = ref(false);
const detailError = ref(false);
const pagination = reactive({ current: 1, pageSize: 20, total: 0, showSizeChanger: true, showTotal: (total: number) => `共 ${total} 条` });
const columns = [
  { title: '操作用户', dataIndex: 'username', width: 150 },
  { title: '操作名称', dataIndex: 'name', width: 220 },
  { title: '请求路由', dataIndex: 'router', width: 300, ellipsis: true },
  { title: '响应', dataIndex: 'response_code', width: 90 },
  { title: '时间', dataIndex: 'created_at', width: 180 },
  { title: '操作', key: 'action', fixed: 'right' as const, width: estimateVisibleActionColumnWidth([[{ label: '查看' }]]) },
];
const tableScroll = computed(() => buildTableScrollX(columns));

async function load() {
  if (loading.value) return;
  loading.value = true;
  loadError.value = false;
  try { const data = await requestClient.get<any>('system/audit/index', { params: { page: pagination.current, pageSize: pagination.pageSize, keyword: keyword.value } }); items.value = data?.items || []; pagination.total = Number(data?.pageInfo?.total || 0); }
  catch (error) { items.value = []; pagination.total = 0; loadError.value = true; console.error('加载系统审计记录失败:'); }
  finally { loading.value = false; }
}
function search() { pagination.current = 1; void load(); }
function reset() { keyword.value = ''; search(); }
function changePage(page: { current?: number; pageSize?: number }) { pagination.current = Number(page.current || 1); pagination.pageSize = Number(page.pageSize || 20); void load(); }
function actions(record: AuditRow) { return [{ label: '查看', onClick: () => view(record) }]; }
async function view(record: AuditRow) {
  if (detailLoading.value) return;
  detailTarget.value = record;
  detail.value = null;
  detailError.value = false;
  drawerOpen.value = true;
  detailLoading.value = true;
  try { detail.value = await requestClient.get<AuditDetail>('system/audit/info/' + record.id); }
  catch { detailError.value = true; }
  finally { detailLoading.value = false; }
}
onMounted(() => { void load(); });
</script>
