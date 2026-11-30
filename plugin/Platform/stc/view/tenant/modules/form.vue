<template>
  <AppDrawer
    :confirm-loading="saving"
    :open="visible"
    :title="formData.id ? '编辑客户' : '新增客户'" width-size="md"
    ok-text="确定"
    @close="handleCancel"
    @ok="handleOk"
  >
    <Form ref="formRef" :disabled="saving" :model="formData" :rules="formRules" layout="vertical">
      <Row :gutter="[16, 0]">
        <Col :sm="12" :span="24">
          <FormItem label="客户编码" name="code">
            <Input v-model:value="formData.code" placeholder="请输入客户编码" />
          </FormItem>
        </Col>
        <Col :sm="12" :span="24">
          <FormItem label="客户名称" name="name">
            <Input v-model:value="formData.name" placeholder="请输入客户名称" />
          </FormItem>
        </Col>

        <Col :sm="12" :span="24">
          <FormItem label="联系人" name="contact_name">
            <Input v-model:value="formData.contact_name" placeholder="请输入联系人" />
          </FormItem>
        </Col>
        <Col :sm="12" :span="24">
          <FormItem label="联系电话" name="contact_phone">
            <Input v-model:value="formData.contact_phone" placeholder="请输入联系电话" />
          </FormItem>
        </Col>

        <Col :sm="12" :span="24">
          <FormItem label="联系邮箱" name="contact_email">
            <Input v-model:value="formData.contact_email" placeholder="请输入联系邮箱" />
          </FormItem>
        </Col>
        <Col :sm="12" :span="24">
          <FormItem label="套餐编码" name="package_code">
            <Input v-model:value="formData.package_code" placeholder="请输入套餐编码" />
          </FormItem>
        </Col>

        <Col :sm="12" :span="24">
          <FormItem label="到期时间" name="expired_at">
            <DatePicker v-model:value="formData.expired_at" class="w-full" format="YYYY-MM-DD HH:mm:ss" placeholder="请选择到期时间" show-time value-format="YYYY-MM-DD HH:mm:ss" />
          </FormItem>
        </Col>
        <Col :sm="12" :span="24">
          <FormItem label="状态" name="status">
            <RadioGroup v-model:value="formData.status" :options="statusOptions" option-type="button" />
          </FormItem>
        </Col>

        <Col v-if="!formData.id" :span="24">
          <div class="mb-3 mt-1 text-sm font-medium">客户管理员</div>
        </Col>
        <Col v-if="!formData.id" :sm="12" :span="24">
          <FormItem label="管理员用户名" name="system_username">
            <Input v-model:value="formData.system_username" placeholder="请输入管理员用户名" />
          </FormItem>
        </Col>
        <Col v-if="!formData.id" :sm="12" :span="24">
          <FormItem label="管理员初始密码" name="system_password">
            <InputPassword autocomplete="new-password" v-model:value="formData.system_password" placeholder="请输入管理员初始密码" />
          </FormItem>
        </Col>
        <Col v-if="!formData.id" :sm="12" :span="24">
          <FormItem label="管理员昵称" name="system_nickname">
            <Input v-model:value="formData.system_nickname" placeholder="请输入管理员昵称" />
          </FormItem>
        </Col>
        <Col v-if="!formData.id" :sm="12" :span="24">
          <FormItem label="管理员邮箱" name="system_email">
            <Input v-model:value="formData.system_email" placeholder="请输入管理员邮箱" />
          </FormItem>
        </Col>

        <Col v-if="hasWorkspaceAccess" :span="24">
          <Spin v-if="workspaceLoading" class="mb-3" size="small" tip="正在读取数据库配置..." />
          <Alert v-else-if="workspaceError" class="mb-3" type="error" show-icon :message="workspaceError">
            <template #action>
              <Button size="small" @click="retryWorkspaceSettings">重试</Button>
            </template>
          </Alert>
          <WorkspaceConnectionForm
            v-else
            v-model:connection="formData.workspace_connection"
            v-model:mode="formData.database_mode"
            :disabled="saving"
            :password-optional="workspacePasswordOptional"
            :testing="workspaceTesting"
            :test-result="workspaceTestResult"
            @test="testWorkspaceConnection"
          />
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
import { useAccess } from '@vben/access';
import { computed, reactive, ref, watch } from 'vue';
import { Alert, Button, Col, DatePicker, Form, FormItem, Input, InputPassword, message, RadioGroup, Row, Spin } from 'ant-design-vue';

import { tenantApiService, type TenantApi } from '@plugin/Platform/stc/view/api';

import type { TenantFormData, TenantType } from '../types';
import AppDrawer from '#/components/app-drawer.vue';
import WorkspaceConnectionForm from './workspace-connection-form.vue';

interface Props {
  visible: boolean;
  data?: TenantType;
}

interface Emits {
  (e: 'update:visible', visible: boolean): void;
  (e: 'success'): void;
}

const props = defineProps<Props>();
const { hasAccessByCodes } = useAccess();
const emit = defineEmits<Emits>();

const formRef = ref();
const saving = ref(false);
const workspaceLoading = ref(false);
const workspaceTesting = ref(false);
const workspaceReady = ref(true);
const workspaceHasSavedPassword = ref(false);
const workspaceSavedConnectionKey = ref('');
const workspaceError = ref('');
const workspaceTestResult = ref('');
let workspaceRequest = 0;
const hasWorkspaceAccess = computed(() => hasAccessByCodes(['platform.workspace.bind']));
const workspacePasswordOptional = computed(() => workspaceHasSavedPassword.value
  && connectionKey(formData.workspace_connection) === workspaceSavedConnectionKey.value);
const defaultWorkspaceConnection = (): TenantApi.WorkspaceConnectionInput => ({
  host: '',
  port: 3306,
  database: '',
  username: '',
  password: '',
});
const formData = reactive<TenantFormData>({
  id: 0,
  code: '',
  name: '',
  contact_name: '',
  contact_phone: '',
  contact_email: '',
  package_code: 'basic',
  expired_at: '',
  status: 1,
  remark: '',
  system_username: '',
  system_password: '',
  system_nickname: '',
  system_phone: '',
  system_email: '',
  database_mode: 'public',
  workspace_revision: 0,
  workspace_connection: defaultWorkspaceConnection(),
});

const statusOptions = [
  { label: '启用', value: 1 },
  { label: '禁用', value: 0 },
];

const formRules: any = {
  code: [
    { required: true, message: '请输入客户编码', trigger: 'blur' },
    { min: 2, max: 50, message: '客户编码长度为 2-50 个字符', trigger: 'blur' },
  ],
  name: [
    { required: true, message: '请输入客户名称', trigger: 'blur' },
    { min: 2, max: 100, message: '客户名称长度为 2-100 个字符', trigger: 'blur' },
  ],
  status: [{ required: true, message: '请选择状态', trigger: 'change' }],
  system_username: [
    { required: true, message: '请输入管理员用户名', trigger: 'blur' },
    { min: 3, max: 20, message: '管理员用户名长度为 3-20 个字符', trigger: 'blur' },
  ],
  system_password: [
    { required: true, message: '请输入管理员初始密码', trigger: 'blur' },
    { min: 5, max: 20, message: '管理员初始密码长度为 5-20 个字符', trigger: 'blur' },
  ],
};

function connectionKey(connection: TenantApi.WorkspaceConnectionInput): string {
  return [connection.host.trim(), Number(connection.port), connection.database.trim(), connection.username.trim()].join('|');
}

watch(
  () => props.visible,
  async (visible) => {
    if (!visible) return;

    ++workspaceRequest;
    workspaceTestResult.value = '';
    workspaceError.value = '';
    workspaceHasSavedPassword.value = false;
    workspaceSavedConnectionKey.value = '';
    workspaceReady.value = !props.data?.id || !hasWorkspaceAccess.value;
    if (props.data) {
      Object.assign(formData, {
        ...props.data,
        expired_at: props.data.expired_at || '',
        database_mode: 'public',
        workspace_revision: 0,
        workspace_connection: defaultWorkspaceConnection(),
      });
      if (props.data.id && hasWorkspaceAccess.value) {
        await loadWorkspaceSettings(props.data.id);
      }
      return;
    }

    Object.assign(formData, {
      id: 0,
      code: '',
      name: '',
      contact_name: '',
      contact_phone: '',
      contact_email: '',
      package_code: 'basic',
      expired_at: '',
      status: 1,
      remark: '',
      database_mode: 'public',
      workspace_revision: 0,
      workspace_connection: defaultWorkspaceConnection(),
      system_username: '',
      system_password: '',
      system_nickname: '',
      system_phone: '',
      system_email: '',
    });
  },
  { immediate: true },
);

watch(
  () => [formData.database_mode, formData.workspace_connection?.host, formData.workspace_connection?.port, formData.workspace_connection?.database, formData.workspace_connection?.username, formData.workspace_connection?.password],
  () => {
    workspaceTestResult.value = '';
  },
);

async function loadWorkspaceSettings(tenantId: number) {
  const current = ++workspaceRequest;
  workspaceLoading.value = true;
  try {
    const settings = await tenantApiService.getWorkspaceSettings(tenantId);
    if (current !== workspaceRequest) return;
    Object.assign(formData, {
      database_mode: settings.database_mode,
      workspace_revision: settings.workspace_revision,
      workspace_connection: settings.workspace_connection
        ? { ...settings.workspace_connection, password: '' }
        : defaultWorkspaceConnection(),
    });
    workspaceReady.value = true;
    workspaceHasSavedPassword.value = Boolean(settings.workspace_connection);
    workspaceSavedConnectionKey.value = settings.workspace_connection ? connectionKey(settings.workspace_connection) : '';
  } catch {
    if (current !== workspaceRequest) return;
    workspaceError.value = '数据库配置读取失败，请点击重试。';
    workspaceReady.value = false;
  } finally {
    if (current === workspaceRequest) workspaceLoading.value = false;
  }
}

async function retryWorkspaceSettings() {
  if (formData.id && hasWorkspaceAccess.value && !workspaceLoading.value) {
    await loadWorkspaceSettings(formData.id);
  }
}

async function testWorkspaceConnection() {
  if (workspaceTesting.value || formData.database_mode !== 'independent') return;
  const connection = formData.workspace_connection;
  if (!connection || !connection.host.trim() || !connection.database.trim() || !connection.username.trim() || !Number(connection.port) || (!connection.password && !workspacePasswordOptional.value)) {
    message.error('请完整填写独立数据库连接信息');
    return;
  }

  workspaceTesting.value = true;
  workspaceTestResult.value = '';
  try {
    const result = await tenantApiService.testWorkspaceConnection(formData.id || undefined, connection);
    workspaceTestResult.value = result.message || '连接测试成功';
    message.success(workspaceTestResult.value);
  } finally {
    workspaceTesting.value = false;
  }
}

const handleOk = async () => {
  if (saving.value) return;
  saving.value = true;
  try {
    await formRef.value?.validate();
    if (hasWorkspaceAccess.value && formData.id && !workspaceReady.value) {
      throw new Error('数据库配置尚未读取成功，请刷新后重试');
    }
    if (hasWorkspaceAccess.value && formData.database_mode === 'independent') {
      const connection = formData.workspace_connection;
      if (!connection?.host.trim() || !connection.database.trim() || !connection.username.trim() || !Number(connection.port) || (!connection.password && !workspacePasswordOptional.value)) {
        throw new Error('请完整填写独立数据库连接信息');
      }
    }

    const submitData: any = {
      code: formData.code,
      name: formData.name,
      contact_name: formData.contact_name,
      contact_phone: formData.contact_phone,
      contact_email: formData.contact_email,
      package_code: formData.package_code,
      expired_at: formData.expired_at || null,
      status: formData.status,
      remark: formData.remark,
    };
    if (hasWorkspaceAccess.value) {
      submitData.database_mode = formData.database_mode;
      submitData.workspace_revision = formData.workspace_revision;
      if (formData.database_mode === 'independent') {
        submitData.workspace_connection = { ...formData.workspace_connection };
      }
    }

    if (formData.id) {
      await tenantApiService.updateTenant(formData.id, submitData);
      message.success('更新成功');
    } else {
      submitData.system_username = formData.system_username;
      submitData.system_password = formData.system_password;
      submitData.system_nickname = formData.system_nickname || '租户管理员';
      submitData.system_phone = formData.system_phone || formData.contact_phone;
      submitData.system_email = formData.system_email || formData.contact_email;
      await tenantApiService.createTenant(submitData);
      message.success('创建成功');
    }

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
