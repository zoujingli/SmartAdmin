<template>
  <Page title="组织架构">
    <template #extra>
      <Button v-if="hasAccessByCodes([`system.${activeTab}.create`])" type="primary" @click="openEditor(activeTab)">
        <span class="icon-[lucide--plus]" />新增{{ activeTab === 'dept' ? '部门' : '岗位' }}
      </Button>
    </template>
    <Card class="crud-page-shell">
      <Tabs v-model:activeKey="activeTab">
      <TabPane v-for="tab in availableTabs" :key="tab.key" :tab="tab.title">
        <SearchPanel class="mb-4" :loading="states[tab.key].loading" :show-summary="false" @search="search(tab.key)" @reset="resetSearch(tab.key)">
          <Col><SearchField label="搜索内容"><Input v-model:value="states[tab.key].keyword" allow-clear :placeholder="`${tab.title.slice(0, 2)}编码 / 名称`" @press-enter="search(tab.key)" /></SearchField></Col>
        </SearchPanel>
        <TablePanel :title="tab.title" :count-text="states[tab.key].failed ? '暂不可用' : `共 ${states[tab.key].pagination.total} 条记录`">
          <template #header-extra><Button :loading="states[tab.key].loading" @click="load(tab.key)">刷新</Button></template>
          <Alert v-if="states[tab.key].failed" class="mb-4" type="error" show-icon message="加载失败，请刷新重试。">
            <template #action>
              <Button size="small" :loading="states[tab.key].loading" @click="load(tab.key)">重试</Button>
            </template>
          </Alert>
          <Table :columns="columns(tab.key)" :scroll="buildTableScrollX(columns(tab.key), { minWidth: 800 })" :data-source="states[tab.key].items" :loading="states[tab.key].loading" :locale="buildCrudTableLocale(states[tab.key].failed ? '加载失败' : '暂无记录')" :pagination="states[tab.key].pagination" row-key="id" @change="page => changePage(tab.key, page)">
            <template #bodyCell="{ column, record }">
              <template v-if="column.key === 'parent'">{{ Number(record.pid) > 0 ? (deptOptions.find(item => Number(item.id) === Number(record.pid))?.name || '不可访问的部门') : '顶级部门' }}</template>
              <template v-else-if="column.key === 'status'"><Tag :color="Number(record.status) === 1 ? 'success' : 'default'">{{ Number(record.status) === 1 ? '启用' : '禁用' }}</Tag></template>
              <template v-else-if="column.key === 'action'"><CrudTableActions :actions="actions(tab.key, record as Organization)" /></template>
            </template>
          </Table>
        </TablePanel>
      </TabPane>
      </Tabs>
    </Card>
    <AppDrawer :open="drawerOpen" :title="`${form.id ? '编辑' : '新增'}${editingType === 'dept' ? '部门' : '岗位'}`" :confirm-loading="saving" width-size="sm" @close="drawerOpen = false" @ok="save">
      <Form ref="formRef" :model="form" layout="vertical" :disabled="saving">
        <FormItem label="编码" name="code" :rules="[{ required: true, whitespace: true, message: '请输入编码' }]"><Input v-model:value="form.code" :disabled="Boolean(form.id)" :maxlength="80" /></FormItem>
        <FormItem label="名称" name="name" :rules="[{ required: true, whitespace: true, message: '请输入名称' }]"><Input v-model:value="form.name" :maxlength="100" /></FormItem>
        <FormItem v-if="editingType === 'dept'" label="上级部门"><Select v-model:value="form.pid" class="w-full" show-search option-filter-prop="label" :options="parentOptions" /></FormItem>
        <FormItem label="排序"><InputNumber v-model:value="form.sort" class="w-full" :min="0" :precision="0" /></FormItem>
        <FormItem label="状态"><Select v-model:value="form.status" class="w-full"><SelectOption :value="1">启用</SelectOption><SelectOption :value="0">禁用</SelectOption></Select></FormItem>
        <FormItem v-if="editingType === 'post'" label="备注"><Textarea v-model:value="form.remark" :rows="3" :maxlength="255" /></FormItem>
      </Form>
    </AppDrawer>
  </Page>
</template>

<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useAccess } from '@vben/access';
import { buildCrudTableLocale, Page } from '@vben/common-ui';
import { Alert, Button, Card, Col, Form, FormItem, Input, InputNumber, message, Select, SelectOption, Table, Tabs, TabPane, Tag, Textarea } from 'ant-design-vue';
import type { FormInstance } from 'ant-design-vue';
import { requestClient } from '#/api/request';
import { buildTableScrollX, estimateVisibleActionColumnWidth } from '#/utils/table';
import SearchField from '#/components/crud-search-field.vue';
import SearchPanel from '#/components/crud-search-panel.vue';
import TablePanel from '#/components/crud-table-panel.vue';
import AppDrawer from '#/components/app-drawer.vue';
import CrudTableActions from '#/components/crud-table-actions.vue';

defineOptions({ name: 'SystemOrganization' });
type OrganizationType = 'dept' | 'post';
interface Organization { id: number; pid?: number; code: string; name: string; sort: number; status: number; remark?: string; }
const { hasAccessByCodes } = useAccess();
const availableTabs = computed(() => ([{ key: 'dept', title: '部门管理' }, { key: 'post', title: '岗位管理' }] as const).filter(tab => hasAccessByCodes([`system.${tab.key}.index`])));
const activeTab = ref<OrganizationType>(availableTabs.value[0]?.key || 'dept');
// 部门和岗位分别保存请求、分页和失败状态；快速切换不丢请求，也不串用总数。
const states = reactive({ dept: newListState(), post: newListState() });
const saving = ref(false);
const drawerOpen = ref(false);
const formRef = ref<FormInstance>();
const editingType = ref<OrganizationType>('dept');
const deptOptions = ref<Organization[]>([]);
const form = reactive<Organization>({ id: 0, pid: 0, code: '', name: '', sort: 0, status: 1, remark: '' });
const parentOptions = computed(() => {
  const excluded = new Set(form.id ? [Number(form.id)] : []);
  // 不提供自身及下级为父级；后端仍是层级与客户归属的最终校验入口。
  let changed = true;
  while (changed) {
    changed = false;
    for (const item of deptOptions.value) {
      if (excluded.has(Number(item.pid)) && !excluded.has(Number(item.id))) { excluded.add(Number(item.id)); changed = true; }
    }
  }
  return [{ value: 0, label: '顶级部门' }, ...deptOptions.value.filter(item => !excluded.has(Number(item.id))).map(item => ({ value: Number(item.id), label: item.name }))];
});
function newListState() {
  return { loading: false, failed: false, loaded: false, keyword: '', items: [] as Organization[], pagination: { current: 1, pageSize: 15, total: 0, showSizeChanger: true, showTotal: (total: number) => `共 ${total} 条记录` } };
}
function columns(type: OrganizationType) {
  return [{ title: '编码', dataIndex: 'code', width: 180 }, { title: '名称', dataIndex: 'name', width: 180 }, type === 'dept' ? { title: '上级部门', key: 'parent', width: 180 } : { title: '排序', dataIndex: 'sort', width: 90 }, { title: '状态', key: 'status', width: 90 }, { title: '操作', key: 'action', width: estimateVisibleActionColumnWidth([actions(type)]), fixed: 'right' as const }];
}
async function load(type: OrganizationType) {
  const state = states[type];
  if (state.loading || !hasAccessByCodes([`system.${type}.index`])) return;
  state.loading = true;
  state.failed = false;
  try {
    const data = await requestClient.get<any>(`system/organization/${type}/index`, { params: { page: state.pagination.current, pageSize: state.pagination.pageSize, keyword: state.keyword } });
    state.items = data?.items || [];
    state.pagination.total = Number(data?.pageInfo?.total || 0);
    if (type === 'dept') deptOptions.value = await requestClient.get<Organization[]>('system/organization/dept/options');
    state.loaded = true;
  } catch {
    state.items = [];
    state.pagination.total = 0;
    state.failed = true;
  }
  finally { state.loading = false; }
}
function search(type: OrganizationType) { if (states[type].loading) return; states[type].pagination.current = 1; void load(type); }
function resetSearch(type: OrganizationType) { states[type].keyword = ''; search(type); }
function changePage(type: OrganizationType, page: { current?: number; pageSize?: number }) {
  if (states[type].loading) return;
  Object.assign(states[type].pagination, { current: Number(page.current || 1), pageSize: Number(page.pageSize || 15) });
  void load(type);
}
function openEditor(type: OrganizationType, item?: Organization) {
  editingType.value = type;
  Object.assign(form, { id: Number(item?.id || 0), pid: Number(item?.pid || 0), code: item?.code || '', name: item?.name || '', sort: Number(item?.sort || 0), status: Number(item?.status ?? 1), remark: item?.remark || '' });
  formRef.value?.clearValidate();
  drawerOpen.value = true;
}
function actions(type: OrganizationType, item?: Organization) {
  return [{ label: '编辑', visible: hasAccessByCodes([`system.${type}.update`]), onClick: () => openEditor(type, item) }, { label: '删除', visible: hasAccessByCodes([`system.${type}.delete`]), danger: true, confirmTitle: `确认删除该${type === 'dept' ? '部门' : '岗位'}？`, onClick: async () => { if (!item) return; await requestClient.delete(`system/organization/${type}/${item.id}`); message.success('删除成功'); await load(type); } }];
}
watch(availableTabs, (tabs) => {
  if (!tabs.some((tab) => tab.key === activeTab.value)) {
    activeTab.value = tabs[0]?.key || 'dept';
  }
}, { immediate: true });
async function save() {
  if (saving.value) return;
  saving.value = true;
  const type = editingType.value;
  try {
    await formRef.value?.validate();
    const path = `system/organization/${type}`;
    if (form.id) await requestClient.put(`${path}/${form.id}`, { ...form });
    else await requestClient.post(path, { ...form });
    drawerOpen.value = false;
    message.success('保存成功');
    await load(type);
  } finally { saving.value = false; }
}
watch(activeTab, type => { if (!states[type].loaded) void load(type); });
onMounted(() => { void load(activeTab.value); });
</script>
