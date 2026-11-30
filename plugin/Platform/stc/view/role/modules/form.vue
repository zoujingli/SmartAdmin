<template>
  <AppDrawer
    :confirm-loading="saving"
    :open="visible"
    :title="title"
    :width="drawerWidth"
    :ok-disabled="permissionsUnavailable"
    ok-text="确定"
    @close="handleCancel"
    @ok="handleOk"
  >
    <Form ref="formRef" :disabled="saving" :model="formData" :rules="formRules" layout="vertical">
      <Row :gutter="[16, 0]">
        <Col :sm="12" :span="24">
          <FormItem label="角色名称" name="name">
            <Input v-model:value="formData.name" placeholder="请输入角色名称" />
          </FormItem>
        </Col>

        <Col :sm="6" :span="24">
          <FormItem label="排序" name="sort">
            <InputNumber v-model:value="formData.sort" class="w-full" :min="0" :precision="0" placeholder="请输入排序" />
          </FormItem>
        </Col>
        <Col :sm="6" :span="24">
          <FormItem label="状态" name="status">
            <RadioGroup v-model:value="formData.status" :options="statusOptions" option-type="button" />
          </FormItem>
        </Col>

        <Col v-if="canAssignPermissions" :span="24">
          <FormItem label="角色授权" name="menuIds">
            <FormItemRest>
              <Alert
                v-if="permissionsError"
                class="mb-3"
                type="error"
                show-icon
                message="权限节点加载失败，加载成功前不能保存授权变更。"
              >
                <template #action><Button size="small" @click="emit('retry-permissions')">重试</Button></template>
              </Alert>
              <PermissionPicker
                v-if="props.visible && !permissionsError"
                :disabled="saving"
                :groups="permissionPickerGroups"
                :loading="permissionsLoading"
                :model-value="selectedPermissionKeys"
                @update:model-value="handlePermissionSelection"
              />
              <div v-if="formData.allPermissions" class="mt-2 text-xs text-foreground/60">
                当前角色使用全量授权标记，保持全选后会继续保存为 <code>*</code> 通配权限。
              </div>
            </FormItemRest>
          </FormItem>
        </Col>

        <Col :span="24">
          <FormItem label="备注" name="remark">
            <Input.TextArea v-model:value="formData.remark" :rows="3" :maxlength="200" show-count placeholder="请输入备注" />
          </FormItem>
        </Col>
      </Row>
    </Form>
  </AppDrawer>
</template>

<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import { Alert, Button, Col, Form, FormItem, FormItemRest, Input, InputNumber, message, RadioGroup, Row } from 'ant-design-vue';
import { useAccessStore } from '@vben/stores';

import AppDrawer from '#/components/app-drawer.vue';
import PermissionPicker, { type PermissionPickerGroup, type PermissionPickerNode } from '#/components/permission-picker.vue';
import { roleApiService } from '@plugin/Platform/stc/view/api';

import {
  mapPermissionMenuIdsToCodes,
  normalizePermissionMenuIds,
  type PermissionTreeNode,
} from '../permission-tree';
import type { RoleFormData, RoleType } from '../types';
import { popupWidth } from '#/utils/popup';
interface Props {
  canAssignPermissions?: boolean;
  visible: boolean;
  data?: RoleType;
  menuTreeOptions: any[];
  permissionsLoading?: boolean;
  permissionsError?: boolean;
}

interface Emits {
  (e: 'update:visible', visible: boolean): void;
  (e: 'success'): void;
  (e: 'retry-permissions'): void;
}

const props = defineProps<Props>();
const emit = defineEmits<Emits>();
const accessStore = useAccessStore();
const formRef = ref();
const saving = ref(false);
const formData = reactive<RoleFormData>({
  id: 0,
  name: '',
  status: 1,
  sort: 0,
  remark: '',
  menuIds: [],
  allPermissions: false,
});

const statusOptions = [
  { label: '启用', value: 1 },
  { label: '禁用', value: 0 },
];

const title = computed(() => (formData.id ? '编辑角色' : '新增角色'));
const drawerWidth = computed(() => (props.canAssignPermissions ? popupWidth.lg : popupWidth.md));
const permissionGroups = computed<PermissionTreeNode[]>(() => props.menuTreeOptions ?? []);
const permissionsUnavailable = computed(() => Boolean(
  props.canAssignPermissions
  && (props.permissionsLoading || props.permissionsError || permissionGroups.value.length === 0),
));

const formRules: any = {
  name: [
    { required: true, message: '请输入角色名称', trigger: 'blur' },
    { min: 2, max: 20, message: '角色名称长度为 2-20 个字符', trigger: 'blur' },
  ],
  status: [{ required: true, message: '请选择状态', trigger: 'change' }],
  sort: [{ required: true, message: '请输入排序', trigger: 'blur' }],
};

watch(
  () => props.visible,
  (visible) => {
    if (!visible) return;

    if (props.data) {
      Object.assign(formData, {
        ...props.data,
        menuIds: [...(props.data.menuIds ?? [])],
        allPermissions: Boolean(props.data.allPermissions),
      });
    } else {
      resetForm();
    }

  },
);

const resetForm = () => {
  Object.assign(formData, {
    id: 0,
    name: '',
    status: 1,
    sort: 0,
    remark: '',
    menuIds: [],
    allPermissions: false,
  });
};

const getAllMenuIds = (): number[] => {
  const ids: number[] = [];
  const visit = (nodes: PermissionTreeNode[]) => {
    for (const node of nodes) {
      const id = Number(node.id);
      // 通配授权只统计 plugin.json 中声明了实际权限编码的页面和按钮节点。
      if (Number.isInteger(id) && id > 0 && String(node.code ?? '').trim() !== '') {
        ids.push(id);
      }
      if (Array.isArray(node.children) && node.children.length > 0) {
        visit(node.children);
      }
    }
  };
  visit(permissionGroups.value);
  return Array.from(new Set(ids));
};

const allMenuIds = computed(() => getAllMenuIds());
const normalizedSelectedMenuIds = computed(() => normalizePermissionMenuIds(formData.menuIds ?? [], permissionGroups.value));
const selectedPermissionKeys = computed(() => normalizedSelectedMenuIds.value.map(String));

const permissionPickerGroups = computed<PermissionPickerGroup[]>(() => {
  // 选择器内部使用字符串 key 适配 Ant Tree，提交前映射回 plugin.json 声明的权限编码。
  const mapNode = (node: PermissionTreeNode): PermissionPickerNode => {
    const id = Number(node.id);
    const code = String(node.code ?? '').trim();
    // 没有权限编码的目录只承载层级和批量操作，不能进入授权统计或保存集合。
    const selectable = Number.isInteger(id) && id > 0 && code !== '';
    const children = Array.isArray(node.children) ? node.children.map(mapNode) : [];
    return {
      children,
      code,
      // 目录自身不进入保存集合，但保留勾选能力用于批量选择全部后代节点。
      disableCheckbox: !selectable && children.length === 0,
      key: String(node.id ?? ''),
      label: String(node.name ?? node.code ?? ''),
      selectable,
    };
  };

  return permissionGroups.value.map((group) => ({
    children: group.selectable
      ? [mapNode(group)]
      : (Array.isArray(group.children) ? group.children.map(mapNode) : []),
    // 顶层页面同时作为授权节点时，外层分组必须使用独立 key，避免和页面节点 key 冲突。
    key: group.selectable ? `group:${String(group.id ?? '')}` : String(group.id ?? ''),
    label: String(group.name ?? group.code ?? ''),
    // 外层节点只承载分组展示和批量操作，实际页面节点由 children 中的 mapNode 保存。
    selectable: false,
  }));
});

const applyMenuIds = (ids: Iterable<number | string>) => {
  formData.menuIds = normalizePermissionMenuIds(ids, permissionGroups.value);
};

const handlePermissionSelection = (keys: string[]) => {
  applyMenuIds(keys.map((key) => Number(key)));
};

const mapMenuIdsToNodes = (menuIds: number[]): string[] => {
  return mapPermissionMenuIdsToCodes(menuIds, permissionGroups.value);
};

const handleOk = async () => {
  if (saving.value) return;
  if (permissionsUnavailable.value) {
    message.warning('权限节点加载完成前不能保存授权变更');
    return;
  }

  try {
    saving.value = true;
    await formRef.value?.validate();

    const menuIds = normalizedSelectedMenuIds.value;
    // 超级管理员把当前清单完整选中时继续使用平台约定的 `*` 通配授权；
    // 普通管理员即使选中了当前可见节点，也不能借此扩大到未来新增节点。
    const keepWildcard =
      (Boolean(formData.allPermissions) || accessStore.accessCodes.includes('*'))
      && allMenuIds.value.length > 0
      && allMenuIds.value.every((id) => menuIds.includes(id));

    const permissionNodes = keepWildcard ? ['*'] : mapMenuIdsToNodes(menuIds);
    const submitData: any = {
      name: formData.name,
      status: formData.status,
      sort: formData.sort,
      remark: formData.remark,
    };

    let roleId = Number(formData.id || 0);
    if (formData.id) {
      await roleApiService.updateRole(formData.id, submitData);
    } else {
      const created = await roleApiService.createRole(submitData);
      roleId = Number((created as any)?.id || 0);
    }

    if (props.canAssignPermissions) {
      if (!roleId) {
        throw new Error('角色保存成功，但缺少角色 ID，无法分配权限');
      }
      await roleApiService.assignRoleNodes(roleId, permissionNodes);
    }

    message.success(formData.id ? '更新成功' : '创建成功');
    emit('success');
    emit('update:visible', false);
  } catch (error: any) {
    message.error(`保存失败: ${error?.message || '未知错误'}`);
  } finally {
    saving.value = false;
  }
};

const handleCancel = () => {
  emit('update:visible', false);
};
</script>

<style scoped>
</style>
