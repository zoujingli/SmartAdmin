<template>
  <Page title="系统文件">
    <template #extra><Space><Button :loading="loading" @click="load">刷新</Button><AdminFileUpload v-if="canUpload" :model-value="null" :allow-select-existing="false" button-text="上传文件" @success="load" /></Space></template>
    <Card class="crud-page-shell">
      <Alert v-if="loadError" class="mb-4" type="error" show-icon message="系统文件加载失败，当前未加载的数据不会作为有效记录展示。">
        <template #action><Button size="small" :loading="loading" @click="load">重试</Button></template>
      </Alert>
      <Card class="mb-5">
        <Row :gutter="[16, 16]" class="crud-search-grid">
          <Col :xs="24" :sm="12" :xl="6">
            <SearchField label="文件名称"><Input v-model:value="keyword" allow-clear placeholder="请输入文件名" @press-enter="search" /></SearchField>
          </Col>
          <Col class="crud-search-grid__actions" :xs="24" :sm="12" :xl="6">
            <Space><Button type="primary" :loading="loading" @click="search">搜索</Button><Button :disabled="loading" @click="reset">重置</Button></Space>
          </Col>
        </Row>
      </Card>
      <TablePanel title="系统文件" description="管理当前客户的上传文件，可下载、修改名称和备注。" :count-text="loadError ? '暂不可用' : pagination.total + ' 条记录'" >
      <Table :columns="columns" :data-source="items" :loading="loading" :locale="buildCrudTableLocale(loadError ? '加载失败' : '暂无系统文件')" :pagination="pagination" :scroll="tableScroll" row-key="id" @change="changePage">
        <template #bodyCell="{ column, record }">
          <template v-if="column.dataIndex === 'created_at'">{{ record.created_at || '—' }}</template>
          <template v-else-if="column.key === 'size'">{{ record.size_info || ((record.size_byte || 0) + ' 字节') }}</template>
          <template v-else-if="column.key === 'action'"><CrudTableActions :actions="actions(record as FileRow)" /></template>
        </template>
      </Table>
      </TablePanel>
    </Card>
    <AppDrawer :open="drawerOpen" title="编辑系统文件" :confirm-loading="saving" width-size="sm" @close="drawerOpen = false" @ok="save">
      <Form ref="formRef" :model="form" layout="vertical" :disabled="saving">
        <FormItem label="原始文件名" name="origin_name" :rules="[{ required: true, whitespace: true, message: '请输入文件名' }]"><Input v-model:value="form.origin_name" :maxlength="255" /></FormItem>
        <FormItem label="备注"><Textarea v-model:value="form.remark" :maxlength="255" :rows="4" /></FormItem>
      </Form>
    </AppDrawer>
  </Page>
</template>

<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { AdminFileUpload, buildCrudTableLocale, Page } from '@vben/common-ui';
import { Alert, Button, Card, Col, Form, FormItem, Input, message, Row, Space, Table, Textarea } from 'ant-design-vue';
import type { FormInstance } from 'ant-design-vue';
import { requestClient } from '#/api/request';
import { useAccess } from '@vben/access';
import { buildTableScrollX, estimateVisibleActionColumnWidth } from '#/utils/table';
const { hasAccessByCodes } = useAccess();
const canUpload = computed(() => hasAccessByCodes(['system.file.upload']));
const canUpdate = computed(() => hasAccessByCodes(['system.file.update']));
const canDelete = computed(() => hasAccessByCodes(['system.file.delete']));
import TablePanel from '#/components/crud-table-panel.vue';
import SearchField from '#/components/crud-search-field.vue';
import CrudTableActions from '#/components/crud-table-actions.vue';
import AppDrawer from '#/components/app-drawer.vue';

type FileRow = { id: number; origin_name?: string; size_byte?: number; size_info?: string; mime_type?: string; driver?: string; created_at?: string; download_url?: string; remark?: string };
const keyword = ref('');
const loading = ref(false);
const loadError = ref(false);
const saving = ref(false);
const drawerOpen = ref(false);
const formRef = ref<FormInstance>();
const items = ref<FileRow[]>([]);
const pagination = reactive({ current: 1, pageSize: 15, total: 0, showSizeChanger: true, showTotal: (total: number) => `共 ${total} 条` });
const form = reactive<{ id: number; origin_name: string; remark: string }>({ id: 0, origin_name: '', remark: '' });
const columns = computed(() => [
  { title: '文件名', dataIndex: 'origin_name', width: 260 },
  { title: '类型', dataIndex: 'mime_type', width: 180 },
  { title: '大小', key: 'size', width: 130 },
  { title: '存储', dataIndex: 'driver', width: 120 },
  { title: '上传时间', dataIndex: 'created_at', width: 180 },
  { title: '操作', key: 'action', fixed: 'right' as const, width: estimateVisibleActionColumnWidth(items.value.length ? items.value.map(actions) : [actions({} as FileRow)]) },
]);

const tableScroll = computed(() => buildTableScrollX(columns.value));

async function load() {
  if (loading.value) return;
  loading.value = true;
  loadError.value = false;
  try {
    const data = await requestClient.get<any>('system/file/index', { params: { page: pagination.current, pageSize: pagination.pageSize, origin_name: keyword.value } });
    items.value = Array.isArray(data?.items) ? data.items : [];
    pagination.total = Number(data?.pageInfo?.total || 0);
  } catch (error) {
    items.value = [];
    pagination.total = 0;
    loadError.value = true;
    console.error('加载系统文件失败:');
  } finally { loading.value = false; }
}
function search() { pagination.current = 1; void load(); }
function reset() { keyword.value = ''; search(); }
function changePage(page: { current?: number; pageSize?: number }) { pagination.current = Number(page.current || 1); pagination.pageSize = Number(page.pageSize || 15); void load(); }
function actions(record: FileRow) {
  return [
    { label: '下载', visible: Boolean(record.download_url), onClick: () => { if (record.download_url) window.open(record.download_url, '_blank', 'noopener,noreferrer'); } },
    { label: '编辑', visible: canUpdate.value, onClick: () => openEdit(record) },
    { label: '删除', visible: canDelete.value, danger: true, confirmTitle: '确认删除此文件？', onClick: async () => { await requestClient.delete('system/file/delete/' + record.id); message.success('删除成功'); await load(); } },
  ];
}
function openEdit(record: FileRow) { Object.assign(form, { id: Number(record.id), origin_name: record.origin_name || '', remark: record.remark || '' }); formRef.value?.clearValidate(); drawerOpen.value = true; }
async function save() {
  if (!form.id || saving.value) return;
  saving.value = true;
  try { await formRef.value?.validate(); await requestClient.put('system/file/update/' + form.id, { origin_name: form.origin_name, remark: form.remark }); message.success('保存成功'); drawerOpen.value = false; await load(); }
  finally { saving.value = false; }
}
onMounted(() => { void load(); });
</script>
