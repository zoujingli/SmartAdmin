<template>
  <div class="permission-picker">
    <div class="permission-picker__toolbar">
      <Input
        v-model:value="keyword"
        allow-clear
        :disabled="disabled || loading"
        :placeholder="placeholder"
      />
      <RadioGroup
        v-model:value="filterMode"
        :disabled="disabled || loading"
        option-type="button"
        :options="filterOptions"
      />
      <span class="permission-picker__summary">
        已选 {{ selectedCount }} / {{ totalCount }}
        · 当前结果 {{ visibleSelectedCount }} / {{ visibleCount }}
      </span>
      <Space wrap class="permission-picker__actions">
        <Button size="small" :disabled="disabled || loading || displayTree.length === 0" @click="expandAll">
          展开全部
        </Button>
        <Button size="small" :disabled="disabled || loading" @click="collapseAll">收起</Button>
        <Button size="small" :disabled="disabled || loading || visibleCount === 0" @click="selectVisible">
          全选当前
        </Button>
        <Button size="small" :disabled="disabled || loading || visibleSelectedCount === 0" @click="clearVisible">
          清空当前
        </Button>
      </Space>
    </div>

    <div class="permission-picker__tree">
      <Spin v-if="loading" class="permission-picker__loading" tip="正在加载权限节点" />
      <Tree
        v-else-if="displayTree.length > 0"
        :auto-expand-parent="false"
        block-node
        checkable
        :check-strictly="checkStrictly"
        :checked-keys="checkedKeys"
        :disabled="disabled"
        :expanded-keys="expandedKeys"
        :field-names="{ title: 'label', key: 'key', children: 'children' }"
        :height="height"
        :tree-data="displayTree"
        :virtual="true"
        @check="handleCheck"
        @expand="handleExpand"
      >
        <template #title="{ key, dataRef }">
          <div class="permission-picker__node-title">
            <span class="permission-picker__node-label" :title="getNodeLabel(key, dataRef)">
              {{ getNodeLabel(key, dataRef) }}
            </span>
            <span
              v-if="nodeMap.get(String(key))?.code"
              class="permission-picker__node-code"
              :title="String(nodeMap.get(String(key))?.code)"
            >
              {{ nodeMap.get(String(key))?.code }}
            </span>
            <template v-if="nodeMap.get(String(key))?.isGroup">
              <span class="permission-picker__group-count">
                已选 {{ groupSelectedCount(String(key)) }} / {{ groupTotalCount(String(key)) }}
              </span>
            </template>
          </div>
        </template>
      </Tree>
      <Empty v-else :description="emptyDescription" />
    </div>
  </div>
</template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { Button, Empty, Input, RadioGroup, Space, Spin, Tree } from 'ant-design-vue';

export interface PermissionPickerNode {
  children?: PermissionPickerNode[];
  code?: string;
  disableCheckbox?: boolean;
  disabled?: boolean;
  groupKey?: string;
  key: string;
  label: string;
  searchText?: string;
  selectable?: boolean;
}

export interface PermissionPickerGroup {
  children: PermissionPickerNode[];
  key: string;
  label: string;
  selectable?: boolean;
}

interface DisplayNode extends PermissionPickerNode {
  isGroup?: boolean;
  title?: string;
}

const props = withDefaults(defineProps<{
  checkStrictly?: boolean;
  disabled?: boolean;
  emptyText?: string;
  groups: PermissionPickerGroup[];
  height?: number;
  loading?: boolean;
  modelValue: string[];
  placeholder?: string;
}>(), {
  checkStrictly: false,
  disabled: false,
  emptyText: '暂无可配置的权限节点',
  height: 360,
  loading: false,
  placeholder: '筛选权限名称或编码',
});

const emit = defineEmits<{
  (event: 'change', value: string[]): void;
  (event: 'update:modelValue', value: string[]): void;
}>();

type FilterMode = 'all' | 'selected';

const keyword = ref('');
const filterMode = ref<FilterMode>('all');
const expandedKeys = ref<string[]>([]);
const filterOptions = [
  { label: '全部', value: 'all' },
  { label: '仅看已选', value: 'selected' },
];

const groupMap = computed(() => new Map(
  props.groups.map((group) => [String(group.key), group]),
));

const nodeMap = computed(() => {
  const map = new Map<string, DisplayNode>();
  const visit = (nodes: PermissionPickerNode[], groupKey?: string, parentKey?: string) => {
    for (const node of nodes) {
      const normalized: DisplayNode = {
        ...node,
        groupKey: node.groupKey || groupKey,
        title: node.label,
      };
      map.set(String(node.key), normalized);
      visit(node.children ?? [], normalized.groupKey, String(node.key));
      if (parentKey && !map.has(parentKey)) {
        map.set(parentKey, { key: parentKey, label: parentKey, title: parentKey });
      }
    }
  };

  for (const group of props.groups) {
    const groupNode: DisplayNode = {
      children: group.children,
      disableCheckbox: group.children.length === 0,
      groupKey: group.key,
      isGroup: true,
      key: group.key,
      label: group.label,
      selectable: true,
      title: group.label,
    };
    map.set(group.key, groupNode);
    visit(group.children, group.key);
  }

  return map;
});

const selectedSet = computed(() => new Set((props.modelValue ?? []).map(String)));

function getNodeLabel(
  key: string | number | undefined,
  dataRef?: { code?: unknown; label?: unknown; title?: unknown },
) {
  const normalizedKey = String(key ?? '');
  const node = nodeMap.value.get(normalizedKey);
  const candidates = [dataRef?.label, node?.label, dataRef?.title, node?.title, dataRef?.code, node?.code, normalizedKey];
  return candidates.map((value) => String(value ?? '').trim()).find(Boolean) ?? '';
}

// 系统角色的分组 key 只负责界面上的整组勾选，平台真实菜单分组才可以进入保存集合。
function isPersistedSelectable(node: PermissionPickerNode) {
  const group = groupMap.value.get(String(node.key));
  if (group) return group.selectable !== false;
  return node.selectable !== false && node.disableCheckbox !== true && !node.disabled;
}

function isSelectable(node: PermissionPickerNode) {
  const group = groupMap.value.get(String(node.key));
  if (group) return group.children.length > 0 && getSelectableKeys(node).length > 0;
  return isPersistedSelectable(node)
    || (!node.disabled && getSelectableKeys(node).length > 0);
}

function getDescendantNodes(node: PermissionPickerNode): PermissionPickerNode[] {
  return (node.children ?? []).flatMap((child) => [child, ...getDescendantNodes(child)]);
}

function getSelectableKeys(node: PermissionPickerNode): string[] {
  return [node, ...getDescendantNodes(node)]
    .filter(isPersistedSelectable)
    .map((item) => String(item.key));
}

/**
 * 只收集当前展示分支的可选节点。
 *
 * 筛选后的树可能只保留某个匹配分支。批量操作必须基于这棵展示树，
 * 不能通过 nodeMap 回到完整树后把筛选范围外的授权一起改掉。
 */
function getDisplayedSelectableKeys(node: PermissionPickerNode): string[] {
  const keys: string[] = [];
  const visit = (item: PermissionPickerNode) => {
    if (isPersistedSelectable(item)) keys.push(String(item.key));
    (item.children ?? []).forEach(visit);
  };
  visit(node);
  return keys;
}

function findDisplayedNode(key: string): PermissionPickerNode | undefined {
  const visit = (nodes: PermissionPickerNode[]): PermissionPickerNode | undefined => {
    for (const node of nodes) {
      if (String(node.key) === key) return node;
      const child = visit(node.children ?? []);
      if (child) return child;
    }
    return undefined;
  };

  return visit(displayTree.value);
}

function getAncestors(key: string): DisplayNode[] {
  const ancestors: DisplayNode[] = [];
  const visit = (nodes: PermissionPickerNode[], parents: DisplayNode[] = []) => {
    for (const node of nodes) {
      const current = nodeMap.value.get(String(node.key));
      if (!current) continue;
      if (String(node.key) === key) {
        ancestors.push(...parents);
        return;
      }
      visit(node.children ?? [], [...parents, current]);
    }
  };

  for (const group of props.groups) {
    if (group.key === key) return [];
    visit(group.children, [nodeMap.value.get(group.key)!]);
  }

  return ancestors.filter(Boolean);
}

function matchesNode(node: PermissionPickerNode, search: string): boolean {
  const text = `${node.label} ${node.code ?? ''} ${node.searchText ?? ''}`.toLowerCase();
  return text.includes(search);
}

function filterNodes(nodes: PermissionPickerNode[], search: string): PermissionPickerNode[] {
  // 筛选只构造展示树，modelValue 始终保存完整授权集合，避免搜索后误清除不可见节点。
  return nodes.flatMap((node) => {
    const children = node.children ?? [];
    const nodeSelected = selectedSet.value.has(String(node.key));
    const nodeMatches = search === '' || matchesNode(node, search);
    if (filterMode.value === 'selected') {
      const selectedChildren = filterNodes(children, search);
      if ((!nodeSelected || !nodeMatches) && selectedChildren.length === 0) return [];
      return [{ ...node, children: selectedChildren }];
    }

    if (nodeMatches) {
      return [{ ...node, children }];
    }

    const filteredChildren = filterNodes(children, search);
    return filteredChildren.length > 0 ? [{ ...node, children: filteredChildren }] : [];
  });
}

function hasSelectedDescendant(node: PermissionPickerNode): boolean {
  return (node.children ?? []).some((child) => selectedSet.value.has(String(child.key)) || hasSelectedDescendant(child));
}

const normalizedSearch = computed(() => keyword.value.trim().toLowerCase());
const displayTree = computed<DisplayNode[]>(() => {
  return props.groups.flatMap((group) => {
    const children = filterNodes(group.children, normalizedSearch.value);
    const groupSelected = selectedSet.value.has(group.key);
    const groupMatches = normalizedSearch.value === '' || matchesNode(group, normalizedSearch.value);
    const groupSelectedMode = filterMode.value === 'selected'
      && ((groupSelected && groupMatches) || children.length > 0);
    if (filterMode.value === 'selected' && !groupSelectedMode) return [];
    if (filterMode.value !== 'selected' && !groupMatches && children.length === 0) return [];

    const groupNode: DisplayNode = {
      children,
      disableCheckbox: groupTotalCount(group.key) === 0,
      groupKey: group.key,
      isGroup: true,
      key: group.key,
      label: group.label,
      selectable: true,
      title: group.label,
    };
    return [groupNode];
  });
});

const allSelectableKeys = computed(() => props.groups.flatMap((group) => getSelectableKeys(group)));
const visibleSelectableKeys = computed(() =>
  displayTree.value.flatMap((group) => getDisplayedSelectableKeys(group)),
);
const totalCount = computed(() => new Set(allSelectableKeys.value).size);
const visibleCount = computed(() => new Set(visibleSelectableKeys.value).size);
const selectedCount = computed(() => allSelectableKeys.value.filter((key) => selectedSet.value.has(key)).length);
const visibleSelectedCount = computed(() =>
  visibleSelectableKeys.value.filter((key) => selectedSet.value.has(key)).length,
);
const emptyDescription = computed(() =>
  normalizedSearch.value || filterMode.value === 'selected' ? '当前筛选无匹配权限节点' : props.emptyText,
);

const checkedKeys = computed(() => {
  const checked = [
    ...visibleSelectableKeys.value.filter((key) => selectedSet.value.has(key)),
    ...collectFullySelectedContainerKeys(displayTree.value),
  ];
  if (!props.checkStrictly) return checked;

  return {
    checked,
    halfChecked: displayTree.value.flatMap((node) => getHalfCheckedKeys(node)),
  };
});

function collectFullySelectedContainerKeys(nodes: PermissionPickerNode[]): string[] {
  return nodes.flatMap((node) => {
    const completeNode = nodeMap.value.get(String(node.key)) ?? node;
    const descendants = getSelectableKeys(completeNode);
    const current = (completeNode.children?.length ?? 0) > 0
      && descendants.length > 0
      && descendants.every((key) => selectedSet.value.has(key))
      ? [String(node.key)]
      : [];
    return [...current, ...collectFullySelectedContainerKeys(node.children ?? [])];
  });
}

function getHalfCheckedKeys(node: PermissionPickerNode): string[] {
  const completeNode = nodeMap.value.get(String(node.key)) ?? node;
  const selectableKeys = getSelectableKeys(completeNode);
  const selectedCount = selectableKeys.filter((key) => selectedSet.value.has(key)).length;
  const current = (completeNode.children?.length ?? 0) > 0
    && selectableKeys.length > 0
    && selectedCount > 0
    && selectedCount < selectableKeys.length
    ? [String(node.key)]
    : [];
  return [...current, ...(node.children ?? []).flatMap((child) => getHalfCheckedKeys(child))];
}

function emitSelection(next: Iterable<string>) {
  // 已存在但当前目录未返回的历史节点需要继续保留，分组 key 永远不会提交给业务表单。
  const valid = new Set(allSelectableKeys.value);
  const knownTreeKeys = new Set(nodeMap.value.keys());
  const value = Array.from(new Set(
    Array.from(next)
      .map(String)
      .filter((key) => valid.has(key)
        || (selectedSet.value.has(key) && !knownTreeKeys.has(key) && !key.startsWith('group:'))),
  ));
  emit('update:modelValue', value);
  emit('change', value);
}

function toggleNode(key: string, checked: boolean) {
  const node = findDisplayedNode(key) ?? nodeMap.value.get(key);
  if (!node || !isSelectable(node)) return;

  const next = new Set(selectedSet.value);
  const affected = getDisplayedSelectableKeys(node);
  if (checked) {
    affected.forEach((item) => next.add(item));
    if (!props.checkStrictly) {
      // 平台菜单需要可见路径，选中下级时自动补齐可勾选的父级节点。
      getAncestors(key).filter(isSelectable).forEach((ancestor) => next.add(String(ancestor.key)));
    }
  } else {
    affected.forEach((item) => next.delete(item));
  }
  emitSelection(next);
}

function handleCheck(_: unknown, info?: { checked?: boolean; node?: { key?: string | number } }) {
  const key = String(info?.node?.key ?? '');
  if (!key) return;
  toggleNode(key, Boolean(info?.checked));
}

function collectTreeKeys(nodes: PermissionPickerNode[]): string[] {
  return nodes.flatMap((node) => [
    ...(node.children?.length ? [String(node.key)] : []),
    ...collectTreeKeys(node.children ?? []),
  ]);
}

function handleExpand(keys: Array<string | number>) {
  expandedKeys.value = keys.map(String);
}

function expandAll() {
  expandedKeys.value = collectTreeKeys(displayTree.value);
}

function collapseAll() {
  expandedKeys.value = [];
}

function selectVisible() {
  const next = new Set(selectedSet.value);
  visibleSelectableKeys.value.forEach((key) => next.add(key));
  if (!props.checkStrictly) {
    visibleSelectableKeys.value.forEach((key) => {
      getAncestors(key).filter(isSelectable).forEach((ancestor) => next.add(String(ancestor.key)));
    });
  }
  emitSelection(next);
}

function clearVisible() {
  const next = new Set(selectedSet.value);
  visibleSelectableKeys.value.forEach((key) => next.delete(key));
  emitSelection(next);
}

function groupSelectedCount(key: string) {
  const node = nodeMap.value.get(key);
  if (!node) return 0;
  return getSelectableKeys(node).filter((item) => selectedSet.value.has(item)).length;
}

function groupTotalCount(key: string) {
  const node = nodeMap.value.get(key);
  return node ? getSelectableKeys(node).length : 0;
}

watch(
  [displayTree, normalizedSearch, filterMode],
  ([tree, search, mode]) => {
    if (search || mode === 'selected') {
      expandedKeys.value = collectTreeKeys(tree);
      return;
    }

    const current = new Set(expandedKeys.value);
    const kept = tree
      .map((node) => String(node.key))
      .filter((key) => current.has(key))
      .slice(0, 1);
    const selectedGroup = tree.find((node) =>
      selectedSet.value.has(String(node.key)) || hasSelectedDescendant(node),
    );
    const defaultKey = selectedGroup?.key ?? tree[0]?.key;
    expandedKeys.value = kept.length > 0 ? kept : (defaultKey ? [String(defaultKey)] : []);
  },
  { immediate: true },
);
</script>

<style scoped>
.permission-picker {
  width: 100%;
}

.permission-picker__toolbar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  margin-bottom: 8px;
}

.permission-picker__toolbar > .ant-input {
  flex: 1 1 220px;
  min-width: 180px;
}

.permission-picker__summary {
  color: var(--ant-colorTextSecondary, hsl(var(--muted-foreground)));
  font-size: 12px;
  white-space: nowrap;
}

.permission-picker__actions {
  margin-left: auto;
}

.permission-picker__tree {
  min-height: 120px;
  overflow: hidden;
  border: 1px solid var(--ant-colorBorderSecondary, hsl(var(--border)));
  border-radius: 8px;
  background: var(--ant-colorBgContainer, hsl(var(--background)));
}

.permission-picker__loading {
  display: flex;
  min-height: 120px;
  align-items: center;
  justify-content: center;
}

.permission-picker__node-title {
  display: flex;
  min-width: 0;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
}

.permission-picker__node-label {
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.permission-picker__node-code {
  min-width: 0;
  overflow: hidden;
  color: var(--ant-colorTextQuaternary, hsl(var(--muted-foreground)));
  font-family: var(--ant-font-family-code, ui-monospace, monospace);
  font-size: 11px;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.permission-picker__group-count {
  flex: 0 0 auto;
  color: var(--ant-colorTextSecondary, hsl(var(--muted-foreground)));
  font-size: 12px;
}

@media (max-width: 640px) {
  .permission-picker__actions {
    width: 100%;
    margin-left: 0;
  }

  .permission-picker__summary {
    width: 100%;
  }
}
</style>
