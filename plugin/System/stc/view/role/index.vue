<template>
  <Page title="系统角色管理">
    <template #extra>
      <Space wrap>
        <Button :loading="loading" @click="load">刷新</Button>
        <Button v-if="canCreate" type="primary" @click="openCreate"><span class="icon-[lucide--plus]" />新增角色</Button>
      </Space>
    </template>
    <Card class="crud-page-shell">
      <Alert v-if="loadError" class="mb-4" type="error" show-icon message="系统角色加载失败，当前未加载的数据不会作为有效记录展示。">
        <template #action><Button size="small" :loading="loading" @click="load">重试</Button></template>
      </Alert>
      <Card class="mb-5">
        <Row :gutter="[16, 16]" class="crud-search-grid">
          <Col :xs="24" :sm="12" :xl="6"><SearchField label="名称搜索"><Input v-model:value="keyword" allow-clear @press-enter="search" /></SearchField></Col>
          <Col :xs="24" :sm="12" :xl="5"><SearchField label="当前状态"><Select v-model:value="status" allow-clear class="w-full"><SelectOption :value="1">启用</SelectOption><SelectOption :value="0">禁用</SelectOption></Select></SearchField></Col>
          <Col class="crud-search-grid__actions" :xs="24" :sm="12" :xl="6"><Space><Button type="primary" :loading="loading" @click="search">搜索</Button><Button :disabled="loading" @click="resetSearch">重置</Button></Space></Col>
        </Row>
      </Card>
      <Card>
        <CrudTableHeader title="系统角色" description="角色只绑定插件清单声明的稳定权限节点，菜单展示由 plugin.json 决定。" :count-text="loadError ? '暂不可用' : pagination.total + ' 条记录'" />
        <Table :columns="columns" :data-source="items" :loading="loading" :locale="buildCrudTableLocale(loadError ? '加载失败' : '暂无系统角色')" :pagination="pagination" :scroll="tableScroll" row-key="id" @change="handleTableChange">
          <template #bodyCell="{ column, record }">
            <template v-if="column.key === 'scope'">{{ scopeText[Number(record.scope)] || '-' }}</template>
            <template v-else-if="column.key === 'status'"><Tag :color="Number(record.status) === 1 ? 'green' : 'default'">{{ Number(record.status) === 1 ? '启用' : '禁用' }}</Tag></template>
            <template v-else-if="column.key === 'nodes'"><Space wrap><Tag v-for="(node, index) in (record.nodeNames || record.nodes || []).slice(0, 4)" :key="record.nodes?.[index] || node" color="blue">{{ node }}</Tag><span v-if="(record.nodes || []).length > 4"> +{{ record.nodes.length - 4 }}</span><span v-if="!(record.nodes || []).length">—</span></Space></template>
            <template v-else-if="column.key === 'action'"><CrudTableActions :actions="rowActions(record)" /></template>
          </template>
        </Table>
      </Card>
    </Card>
    <AppDrawer :open="drawerOpen" :title="form.id ? '编辑系统角色' : '新增系统角色'" :confirm-loading="saving" :ok-disabled="nodesUnavailable" width-size="md" @close="drawerOpen = false" @ok="save">
      <Form ref="formRef" :model="form" layout="vertical" :disabled="saving">
        <Row :gutter="[16, 0]">
          <Col :xs="24" :sm="12"><FormItem label="角色编码" name="code" :rules="[{ required: true, whitespace: true, message: '请输入角色编码' }]"><Input v-model:value="form.code" :disabled="Boolean(form.id)" :maxlength="80" /></FormItem></Col>
          <Col :xs="24" :sm="12"><FormItem label="角色名称" name="name" :rules="[{ required: true, whitespace: true, message: '请输入角色名称' }]"><Input v-model:value="form.name" :maxlength="100" /></FormItem></Col>
          <Col :xs="24" :sm="8"><FormItem label="数据范围"><Select v-model:value="form.scope" class="w-full"><SelectOption :value="1">全部数据</SelectOption><SelectOption :value="2">本部门</SelectOption><SelectOption :value="3">部门及下级</SelectOption><SelectOption :value="4">仅本人</SelectOption></Select></FormItem></Col>
          <Col :xs="24" :sm="8"><FormItem label="排序"><InputNumber v-model:value="form.sort" class="w-full" :min="0" /></FormItem></Col>
          <Col :xs="24" :sm="8"><FormItem label="状态"><Select v-model:value="form.status" class="w-full"><SelectOption :value="1">启用</SelectOption><SelectOption :value="0">禁用</SelectOption></Select></FormItem></Col>
          <Col :span="24"><FormItem v-if="canPermission" label="角色授权">
            <Alert v-if="nodesFailed" class="mb-3" type="warning" show-icon message="权限节点加载失败，加载成功前不能提交权限变更。">
              <template #action><Button size="small" @click="loadNodes">重试</Button></template>
            </Alert>
            <Alert
              v-else-if="nodesLoaded && nodes.length === 0"
              class="mb-3"
              type="warning"
              show-icon
              message="暂无可配置的权限节点，加载成功前不能提交权限变更。"
            />
            <PermissionPicker
              v-if="drawerOpen && !nodesFailed && (nodesLoading || nodes.length > 0)"
              :model-value="selectedPermissionKeys"
              :check-strictly="false"
              :disabled="saving"
              :groups="permissionGroups"
              :loading="nodesLoading"
              @update:model-value="handlePermissionSelection"
            />
          </FormItem></Col>
          <Col :span="24"><FormItem label="备注"><Textarea v-model:value="form.remark" :rows="3" :maxlength="255" /></FormItem></Col>
        </Row>
      </Form>
    </AppDrawer>
  </Page>
</template>

<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { useAccess } from '@vben/access';
import { buildCrudTableLocale, CrudTableHeader, Page } from '@vben/common-ui';
import { Alert, Button, Card, Col, Form, FormItem, Input, InputNumber, message, Row, Select, SelectOption, Space, Table, Tag, Textarea } from 'ant-design-vue';
import type { FormInstance } from 'ant-design-vue';
import { requestClient } from '#/api/request';
import { buildTableScrollX, estimateVisibleActionColumnWidth } from '#/utils/table';
import CrudTableActions from '#/components/crud-table-actions.vue';
import SearchField from '#/components/crud-search-field.vue';
import AppDrawer from '#/components/app-drawer.vue';
import PermissionPicker, {
  type PermissionPickerGroup,
  type PermissionPickerNode,
} from '#/components/permission-picker.vue';

defineOptions({ name: 'SystemRole' });

const { hasAccessByCodes } = useAccess();
const canCreate = computed(() => hasAccessByCodes(['system.role.create']));
const canUpdate = computed(() => hasAccessByCodes(['system.role.update']));
const formRef = ref<FormInstance>();
const nodesLoading = ref(false);
const nodesFailed = ref(false);
const nodesLoaded = ref(false);
const canPermission = computed(() => hasAccessByCodes(['system.role.permission']));
const nodesUnavailable = computed(() => canPermission.value && (
  nodesLoading.value
  || nodesFailed.value
  || !nodesLoaded.value
  || nodes.value.length === 0
));
const canDelete = computed(() => hasAccessByCodes(['system.role.delete']));
const keyword = ref('');
const status = ref<number>();
const loading = ref(false);
const loadError = ref(false);
const saving = ref(false);
const drawerOpen = ref(false);
const items = ref<any[]>([]);
const nodes = ref<any[]>([]);

interface MenuPathItem {
  code?: string;
  id?: number | string;
  name?: string;
  pid?: number | string;
  sort?: number | string;
  type?: string;
}

interface MenuTreeNode extends PermissionPickerNode {
  childrenByKey?: Map<string, MenuTreeNode>;
  sort?: number;
}

function normalizeMenuPath(node: any): MenuPathItem[] {
  if (!Array.isArray(node?.menu_path)) return [];
  return node.menu_path
    .filter((item: any) => item && typeof item === 'object')
    .map((item: any) => ({
      code: String(item.code || '').trim(),
      id: item.id,
      name: String(item.name || item.code || '').trim(),
      pid: item.pid,
      sort: Number(item.sort || 0),
      type: String(item.type || '').trim(),
    }))
    .filter((item: MenuPathItem) => item.name || item.code || item.id);
}

function menuPathKey(item: MenuPathItem, index: number): string {
  const id = Number(item.id);
  return Number.isInteger(id) && id > 0
    ? `menu:${id}`
    : `menu:${item.code || item.name || index}`;
}

function buildPermissionGroups(rows: any[]): PermissionPickerGroup[] {
  const roots = new Map<string, MenuTreeNode>();
  const rootOrder: string[] = [];

  for (const row of rows) {
    const code = String(row?.node || '').trim();
    const path = normalizeMenuPath(row);
    if (!code || path.length === 0) continue;

    let siblingMap = roots;
    let current: MenuTreeNode | undefined;
    path.forEach((item, index) => {
      const key = menuPathKey(item, index);
      current = siblingMap.get(key);
      if (!current) {
        current = {
          children: [],
          childrenByKey: new Map(),
          code: '',
          disableCheckbox: false,
          key,
          label: item.name || item.code || key,
          searchText: item.name || item.code || '',
          selectable: false,
          sort: Number(item.sort || 0),
        };
        siblingMap.set(key, current);
        if (index === 0) rootOrder.push(key);
      }
      current.searchText = [
        current.searchText,
        path.slice(0, index + 1).map((part) => part.name || part.code || '').join(' / '),
      ].filter(Boolean).join(' ');

      const isPermissionNode = index === path.length - 1
        || Number(item.id) === Number(row.menu_id)
        || (item.code !== '' && item.code === code);
      if (isPermissionNode) {
        current.code = code;
        current.label = String(row.name || item.name || code).trim();
        current.selectable = true;
        current.disableCheckbox = false;
        current.searchText = [
          current.searchText,
          path.map((part) => part.name || part.code || '').join(' / '),
          row.name,
          code,
        ].filter(Boolean).join(' ');
      }

      if (index < path.length - 1) {
        siblingMap = current.childrenByKey ?? new Map<string, MenuTreeNode>();
        current.childrenByKey = siblingMap;
      }
    });
  }

  const finalize = (node: MenuTreeNode): PermissionPickerNode => {
    const children = [...(node.childrenByKey?.values() ?? [])]
      .sort((left, right) => (right.sort ?? 0) - (left.sort ?? 0) || left.label.localeCompare(right.label))
      .map(finalize);
    return {
      children,
      code: node.selectable ? node.code : undefined,
      disableCheckbox: children.length === 0 && !node.selectable,
      key: node.key,
      label: node.label,
      searchText: node.searchText,
      selectable: node.selectable,
    };
  };

  rootOrder.sort((leftKey, rightKey) => {
    const left = roots.get(leftKey);
    const right = roots.get(rightKey);
    return (Number(right?.sort || 0) - Number(left?.sort || 0))
      || String(left?.label || '').localeCompare(String(right?.label || ''));
  });

  return rootOrder
    .map((rootKey) => roots.get(rootKey))
    .filter((root): root is MenuTreeNode => Boolean(root))
    .map((root) => {
      const children = root.selectable
        ? [finalize(root)]
        : [...(root.childrenByKey?.values() ?? [])]
          .sort((left, right) => (right.sort ?? 0) - (left.sort ?? 0) || left.label.localeCompare(right.label))
          .map(finalize);
      return {
        children,
        key: `group:${root.key}`,
        label: root.label,
        selectable: false,
      };
    });
}

const permissionGroups = computed<PermissionPickerGroup[]>(() => {
  return buildPermissionGroups(nodes.value);
});
const permissionCodeToKey = computed(() => {
  const map = new Map<string, string>();
  const visit = (items: PermissionPickerNode[]) => {
    for (const item of items) {
      const code = String(item.code || '').trim();
      if (code && item.selectable !== false) {
        map.set(code, String(item.key));
      }
      visit(item.children || []);
    }
  };
  permissionGroups.value.forEach((group) => visit(group.children));
  return map;
});
const permissionKeyToCode = computed(() => {
  const map = new Map<string, string>();
  permissionCodeToKey.value.forEach((key, code) => map.set(key, code));
  return map;
});
const selectedPermissionKeys = computed(() => {
  const knownKeys = permissionCodeToKey.value;
  return (form.nodes || []).map((node: unknown) => {
    const code = String(node || '').trim();
    return knownKeys.get(code) || '';
  }).filter(Boolean);
});
const pagination = reactive({ current: 1, pageSize: 15, total: 0, showSizeChanger: true, showTotal: (total: number) => `共 ${total} 条` });
const form = reactive<any>({ id: 0, code: '', name: '', scope: 4, sort: 0, status: 1, nodes: [], remark: '' });
const columns = computed(() => [
  { title: '编码', dataIndex: 'code', width: 180 },
  { title: '名称', dataIndex: 'name', width: 180 },
  { title: '数据范围', key: 'scope', width: 110 },
  { title: '角色授权', key: 'nodes', width: 360 },
  { title: '状态', key: 'status', width: 90 },
  { title: '操作', key: 'action', fixed: 'right' as const, width: estimateVisibleActionColumnWidth(items.value.length ? items.value.map(rowActions) : [rowActions({} as any)]) },
]);
const scopeText: Record<number, string> = { 1: '全部数据', 2: '本部门', 3: '部门及下级', 4: '仅本人' };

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
    const data = await requestClient.get<any>('system/role/index', { params: pageParams() });
    items.value = data?.items || [];
    pagination.total = Number(data?.pageInfo?.total || 0);
  } catch (error) {
    items.value = [];
    pagination.total = 0;
    loadError.value = true;
    console.error('加载系统角色失败:');
  } finally { loading.value = false; }
}

async function loadNodes() {
  if (!canPermission.value || nodesLoading.value || nodesLoaded.value) return;
  nodesLoading.value = true;
  nodesFailed.value = false;
  try {
    nodes.value = await requestClient.get<any[]>('system/role/nodes') || [];
    nodesLoaded.value = true;
    // 节点目录加载成功后，编辑表单只保留当前 plugin.json 清单中的有效编码。
    // 旧缓存或历史角色中的未知编码不能继续回流到保存请求，否则会被后端拒绝。
    const knownCodes = new Set(permissionCodeToKey.value.keys());
    form.nodes = (form.nodes || [])
      .map((node: unknown) => String(node || '').trim())
      .filter((node: string) => knownCodes.has(node));
  }
  catch { nodesFailed.value = true; }
  finally { nodesLoading.value = false; }
}

function search() { pagination.current = 1; void load(); }
function resetSearch() { keyword.value = ''; status.value = undefined; search(); }
function handleTableChange(page: any) { pagination.current = Number(page.current || 1); pagination.pageSize = Number(page.pageSize || 15); void load(); }
function resetForm() { Object.assign(form, { id: 0, code: '', name: '', scope: 4, sort: 0, status: 1, nodes: [], remark: '' }); }
function openCreate() { formRef.value?.clearValidate(); resetForm(); void loadNodes(); drawerOpen.value = true; }
function openEdit(record: any) {
  formRef.value?.clearValidate();
  Object.assign(form, { id: Number(record.id), code: record.code || '', name: record.name || '', scope: Number(record.scope || 4), sort: Number(record.sort || 0), status: Number(record.status ?? 1), nodes: [...(record.nodes || [])], remark: record.remark || '' });
  if (nodesLoaded.value) {
    const knownCodes = new Set(permissionCodeToKey.value.keys());
    form.nodes = form.nodes
      .map((node: unknown) => String(node || '').trim())
      .filter((node: string) => knownCodes.has(node));
  }
  void loadNodes();
  drawerOpen.value = true;
}
function handlePermissionSelection(keys: string[]) {
  const existing = new Set(
    (form.nodes || [])
      .map((node: unknown) => String(node || '').trim())
      .filter((node: string) => permissionCodeToKey.value.has(node)),
  );
  const codes = keys
    .map((key) => {
      const normalized = String(key).trim();
      if (permissionKeyToCode.value.has(normalized)) {
        return permissionKeyToCode.value.get(normalized) || '';
      }
      // 兼容筛选范围外的有效权限编码，同时阻断菜单树内部 key 和未知历史编码回流。
      return existing.has(normalized) ? normalized : '';
    })
    .filter(Boolean);
  form.nodes = Array.from(new Set(codes));
}
function rowActions(record: any) { return [{ label: '编辑', visible: canUpdate.value, onClick: () => openEdit(record) }, { label: '删除', visible: canDelete.value, danger: true, confirmTitle: '确认删除该系统角色？', onClick: () => deleteRole(record.id) }]; }
async function save() {
  if (saving.value) return;
  saving.value = true;
  try {
    await formRef.value?.validate();
    const payload: Record<string, any> = { ...form, nodes: form.nodes || [] };
    // 节点接口未成功返回可配置集合时省略 nodes，避免编辑角色被空数组覆盖。
    if (!canPermission.value || nodesUnavailable.value) delete payload.nodes;
    if (form.id) await requestClient.put('system/role/update/' + form.id, payload);
    else await requestClient.post('system/role/create', payload);
    message.success('保存成功'); drawerOpen.value = false; await load();
  } finally { saving.value = false; }
}
async function deleteRole(id: number) { await requestClient.delete('system/role/' + id); message.success('删除成功'); await load(); }
onMounted(() => { void load(); });
</script>
