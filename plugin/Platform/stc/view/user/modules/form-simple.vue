<script lang="ts" setup>
import type { UserType } from '../types';

import { computed, nextTick, reactive, ref } from 'vue';

import { useAccess } from '@vben/access';
import { Button, Col, Form, FormItem, Input, InputPassword, message, RadioGroup, Row, Select, Textarea } from 'ant-design-vue';

import { userApiService } from '@plugin/Platform/stc/view/api';
import AppDrawer from '#/components/app-drawer.vue';

const emit = defineEmits(['success']);

const formRef = ref();
const saving = ref(false);
const visible = ref(false);
const createInitialFormData = (): UserType => ({
  id: 0,
  username: '',
  nickname: '',
  email: '',
  phone: '',
  roleIds: [],
  status: 1,
  remark: '',
  password: '',
});

const normalizeFormData = (data?: Partial<UserType>): UserType => ({
  ...createInitialFormData(),
  ...data,
  roleIds: (data?.roleIds || []).map((id: any) => Number(id)),
  password: data?.password || '',
});

const formData = reactive<UserType>(createInitialFormData());
const formSnapshot = ref<UserType>(createInitialFormData());

const roleOptions = ref<any[]>([]);
const optionsLoaded = ref(false);
const { hasAccessByCodes } = useAccess();
const canAccessRoleOptions = computed(() => hasAccessByCodes(['platform.role.index']));
const getTitle = computed(() => (formData.id ? '编辑用户' : '新增用户'));
const resetFormData = (data?: Partial<UserType>) => {
  const nextData = normalizeFormData(data);

  // reactive 对象不能整体替换，重置前先移除上一次编辑记录带入的展示字段，避免跨记录残留。
  Object.keys(formData).forEach((key) => {
    if (!(key in nextData)) {
      delete (formData as any)[key];
    }
  });

  Object.assign(formData, nextData);
};

const syncFormSnapshot = () => {
  formSnapshot.value = normalizeFormData(formData);
};

const loadRelationOptions = async () => {
  const data = await userApiService.getRelationOptions({});
  const roles = canAccessRoleOptions.value ? data?.roles : [];

  roleOptions.value = (roles || []).map((role: any) => ({ label: role.name, value: Number(role.id) }));
};

const loadOptions = async () => {
  await loadRelationOptions();
  optionsLoaded.value = true;
};

const buildSubmitData = (values: any) => {
  const payload: any = {
    username: values.username,
    nickname: values.nickname,
    email: values.email,
    phone: values.phone,
    status: values.status,
    remark: values.remark || '',
  };

  if (canAccessRoleOptions.value) {
    payload.role_ids = (values.roleIds || []).map((id: number | string) => Number(id));
  }

  if (!formData.id && values.password) {
    payload.password = values.password;
  }

  if (formData.id) {
    payload.id = formData.id;
  }

  return payload;
};

const handleSubmit = async () => {
  if (saving.value) return;
  saving.value = true;
  try {
    await formRef.value?.validate();
    const values = formRef.value?.getFieldsValue();
    const submitData = buildSubmitData(values);

    if (formData.id) {
      await userApiService.updateUser(formData.id, submitData);
      message.success('更新成功');
    } else {
      await userApiService.createUser(submitData);
      message.success('创建成功');
    }

    visible.value = false;
    emit('success');
  } catch (error) {
    if ((error as any)?.errorFields) {
      return;
    }

    message.error(`保存失败: ${(error as any)?.message || '未知错误'}`);
  } finally {
    saving.value = false;
  }
};

const handleCancel = () => {
  visible.value = false;
};

const handleReset = async () => {
  resetFormData(formSnapshot.value);
  await loadRelationOptions();
  await nextTick();
  formRef.value?.clearValidate?.();
};

const open = async (data?: UserType) => {
  // 抽屉复用同一个表单实例，先写入稳定的响应式模型，再清理上一次校验结果。
  if (data) {
    resetFormData({
      ...data,
      password: '',
    });
  } else {
    resetFormData();
  }

  syncFormSnapshot();

  if (!optionsLoaded.value) {
    await loadOptions();

  }

  visible.value = true;
  await nextTick();
  formRef.value?.clearValidate?.();
};

defineExpose({ open });

</script>

<template>
  <AppDrawer
    :confirm-loading="saving"
    :open="visible"
    :title="getTitle" width-size="md"
    ok-text="确定"
    @close="handleCancel"
    @ok="handleSubmit"
  >
    <Form ref="formRef" :disabled="saving" :model="formData" layout="vertical">
      <Row :gutter="[16, 0]">
        <Col :sm="12" :span="24">
          <FormItem label="用户名" name="username" :rules="[{ required: true, message: '请输入用户名' }]">
            <Input v-model:value="formData.username" placeholder="请输入用户名" />
          </FormItem>
        </Col>

        <Col :sm="12" :span="24">
          <FormItem label="昵称" name="nickname" :rules="[{ required: true, message: '请输入昵称' }]">
            <Input v-model:value="formData.nickname" placeholder="请输入昵称" />
          </FormItem>
        </Col>

        <Col :sm="12" :span="24">
          <FormItem
            label="邮箱"
            name="email"
            :rules="[
              { required: true, message: '请输入邮箱' },
              { type: 'email', message: '请输入正确的邮箱格式' },
            ]"
          >
            <Input v-model:value="formData.email" placeholder="请输入邮箱" />
          </FormItem>
        </Col>

        <Col :sm="12" :span="24">
          <FormItem label="手机号" name="phone" :rules="[{ required: true, message: '请输入手机号' }]">
            <Input v-model:value="formData.phone" placeholder="请输入手机号" />
          </FormItem>
        </Col>

        <Col v-if="canAccessRoleOptions" :sm="12" :span="24">
          <FormItem label="角色" name="roleIds">
            <Select v-model:value="formData.roleIds" class="w-full" mode="multiple" placeholder="请选择角色" :options="roleOptions" />
          </FormItem>
        </Col>

        <Col :sm="12" :span="24">
          <FormItem label="状态" name="status">
            <RadioGroup
              v-model:value="formData.status"
              :options="[
                { label: '启用', value: 1 },
                { label: '禁用', value: 0 },
              ]"
            />
          </FormItem>
        </Col>

        <Col v-if="!formData.id" :span="24">
          <FormItem
            label="密码"
            name="password"
            :rules="[{ required: true, message: '请输入密码' }]"
          >
            <InputPassword v-model:value="formData.password" autocomplete="new-password" placeholder="请输入密码" />
          </FormItem>
        </Col>

        <Col :span="24">
          <FormItem label="备注" name="remark">
            <Textarea v-model:value="formData.remark" placeholder="请输入备注" :rows="3" />
          </FormItem>
        </Col>
      </Row>
    </Form>
    <template #footer-left>
      <Button :disabled="saving" @click="handleReset">重置</Button>
    </template>
  </AppDrawer>
</template>
