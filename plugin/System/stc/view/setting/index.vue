<template>
  <Page title="系统配置">
    <template #extra>
      <Space wrap>
        <Button :disabled="saving || resetting || confirming" :loading="loading" @click="load">
          <span class="icon-[lucide--refresh-cw] mr-1" />刷新
        </Button>
        <Button :disabled="!canSave || busy || !loaded" :loading="resetting" @click="confirmReset">
          <span class="icon-[lucide--rotate-ccw] mr-1" />恢复系统默认
        </Button>
        <Button type="primary" :disabled="!canSave || loading || resetting || confirming || !loaded" :loading="saving" @click="save">
          <span class="icon-[lucide--save] mr-1" />保存配置
        </Button>
      </Space>
    </template>

    <Card class="crud-page-shell">
      <Alert
        class="mb-4"
        message="配置仅影响当前客户。恢复默认会清除当前展示设置，个人偏好可在右上角单独保存。"
        show-icon
        type="info"
      />
      <Alert v-if="loadError" class="mb-4" type="error" show-icon message="配置读取失败，请刷新后再修改；未保存的内容不会写入服务器。" />
      <Form ref="formRef" :model="form" :rules="formRules" layout="vertical" :disabled="!canSave || busy || !loaded">
        <Row :gutter="[16, 0]">
          <Col :lg="12" :span="24">
            <Card title="系统品牌" :loading="loading">
              <FormItem label="系统名称" name="app_name">
                <Input v-model:value="form.app_name" :maxlength="80" placeholder="请输入系统名称" />
              </FormItem>
              <FormItem label="系统描述" name="app_description">
                <Textarea v-model:value="form.app_description" :maxlength="255" :rows="3" show-count />
              </FormItem>
              <FormItem label="系统 Logo">
                <AdminImageUpload v-model="logoFieldValue" :allow-select-existing="false" :clearable="true" :disabled="!canSave || busy || !loaded" scene="image" button-text="上传 Logo" />
              </FormItem>
              <FormItem label="登录页标题" name="login_title">
                <Input v-model:value="form.login_title" :maxlength="120" placeholder="请输入登录页标题" />
              </FormItem>
              <FormItem label="登录页说明" name="login_description">
                <Textarea v-model:value="form.login_description" :maxlength="255" :rows="3" show-count />
              </FormItem>
            </Card>
          </Col>
          <Col :lg="12" :span="24">
            <Card title="版权信息" :loading="loading">
              <FormItem label="显示版权信息" name="copyright_enable"><Switch v-model:checked="form.copyright_enable" /></FormItem>
              <FormItem label="公司名称" name="company_name"><Input v-model:value="form.company_name" :maxlength="120" /></FormItem>
              <FormItem label="公司官网" name="company_site_link"><Input v-model:value="form.company_site_link" :maxlength="500" /></FormItem>
              <FormItem label="版权年份" name="copyright_date"><Input v-model:value="form.copyright_date" :maxlength="20" /></FormItem>
              <FormItem label="备案号" name="icp"><Input v-model:value="form.icp" :maxlength="120" /></FormItem>
              <FormItem label="备案链接" name="icp_link"><Input v-model:value="form.icp_link" :maxlength="500" /></FormItem>
            </Card>
          </Col>
        </Row>
        <Card class="mt-4" title="第三方登录">
          <Alert class="mb-4" type="info" show-icon message="仅启用且配置完整的平台会显示在系统登录页。Client Secret 留空会保留原值。" />
          <Row :gutter="[16, 0]">
            <Col v-for="item in socialConfigItems" :key="item.key" :lg="8" :span="24">
              <Card size="small" :title="item.label">
                <FormItem :label="`${item.label}登录`">
                  <Switch v-model:checked="socialConfigs[item.key].status" checked-children="开启" un-checked-children="关闭" />
                </FormItem>
                <FormItem label="应用标识">
                  <Input v-model:value="socialConfigs[item.key].client_id" :placeholder="item.clientPlaceholder" />
                </FormItem>
                <FormItem label="应用密钥">
                  <InputPassword v-model:value="socialConfigs[item.key].client_secret" placeholder="留空保留原密钥" />
                </FormItem>
                <FormItem label="业务入口地址">
                  <Input v-model:value="socialConfigs[item.key].base_url" :placeholder="item.baseUrlPlaceholder" />
                  <div class="text-muted-foreground mt-1 text-xs">用于生成 OAuth 回调地址，留空使用当前访问域名。</div>
                </FormItem>
                <FormItem v-if="item.key === 'dingtalk:web'" label="CorpId">
                  <Input v-model:value="socialConfigs[item.key].corp_id" />
                </FormItem>
                <FormItem v-if="item.key.startsWith('wechat:')" label="授权范围">
                  <Input v-model:value="socialConfigs[item.key].scope" placeholder="按平台配置要求填写" />
                </FormItem>
                <Button
                  v-if="socialConfigs[item.key].status && socialConfigs[item.key].client_id && socialConfigs[item.key].client_secret
                    && (item.key !== 'dingtalk:web' || socialConfigs[item.key].corp_id)"
                  size="small"
                  :loading="socialBindingLoading === item.key"
                  :disabled="Boolean(socialBindingLoading)"
                  @click="bindSocial(item)"
                >
                  授权绑定当前账号
                </Button>
              </Card>
            </Col>
          </Row>
        </Card>
        <Card class="mt-4" title="展示预览">
          <div class="flex items-center gap-4 rounded-lg border border-border p-4">
            <img v-if="form.logo_url" :src="form.logo_url" alt="系统 Logo" class="h-16 w-16 shrink-0 object-contain" />
            <span v-else class="icon-[lucide--image] h-12 w-12 text-muted-foreground" />
            <div class="min-w-0">
              <div class="text-lg font-semibold text-foreground">{{ form.app_name || '系统管理' }}</div>
              <div class="mt-1 text-foreground">{{ form.login_title }}</div>
              <div class="text-muted-foreground">{{ form.login_description }}</div>
            </div>
          </div>
        </Card>
        <UiPreferencesEditor v-if="loaded" v-model="form.ui_preferences" class="mt-4" />
      </Form>
    </Card>
  </Page>
</template>

<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import type { FormInstance, FormProps } from 'ant-design-vue';
import { useAccess } from '@vben/access';
import type { UploadFieldValue } from '@vben/common-ui';
import { Alert, Button, Card, Col, Form, FormItem, Input, InputPassword, message, Modal, Row, Space, Switch, Textarea } from 'ant-design-vue';
import { AdminImageUpload, Page } from '@vben/common-ui';

import { requestClient } from '#/api/request';
import { coreAuthApiService } from '#/api';
import { applyUiMetaPreferences } from '#/preferences/user-preferences';
import UiPreferencesEditor from '#/components/ui-preferences-editor.vue';

defineOptions({ name: 'SystemSetting' });

const { hasAccessByCodes } = useAccess();
const canSave = computed(() => hasAccessByCodes(['system.setting.save']));
const formRef = ref<FormInstance>();
const loaded = ref(false);
const loadError = ref(false);
const confirming = ref(false);
const formRules: NonNullable<FormProps['rules']> = {
  app_name: [{ required: true, whitespace: true, message: '请输入系统名称', trigger: 'blur' }],
  login_title: [{ required: true, whitespace: true, message: '请输入登录页标题', trigger: 'blur' }],
  company_site_link: [{ pattern: /^https?:\/\/[^\s/]+(?:[^\s]*)?$/i, message: '请输入完整的 http 或 https 地址', trigger: 'blur' }],
  icp_link: [{ pattern: /^https?:\/\/[^\s/]+(?:[^\s]*)?$/i, message: '请输入完整的 http 或 https 地址', trigger: 'blur' }],
};
const loading = ref(false);
const saving = ref(false);
const resetting = ref(false);
const socialBindingLoading = ref('');
const busy = computed(() => loading.value || saving.value || resetting.value || confirming.value);
const form = reactive<Record<string, any>>({
  app_name: '',
  app_description: '',
  login_title: '',
  login_description: '',
  logo_url: '',
  logo_file_id: 0,
  copyright_enable: true,
  company_name: '',
  company_site_link: '',
  copyright_date: '',
  icp: '',
  icp_link: '',
  ui_preferences: {},
});

const socialConfigItems = [
  { key: 'dingtalk:web', provider: 'dingtalk', productType: 'web', label: '钉钉', clientPlaceholder: 'Client ID', baseUrlPlaceholder: 'https://system.example.com' },
  { key: 'wechat:open_platform', provider: 'wechat', productType: 'open_platform', label: '微信开放平台', clientPlaceholder: 'AppID', baseUrlPlaceholder: 'https://system.example.com' },
  { key: 'wechat:official_account', provider: 'wechat', productType: 'official_account', label: '微信公众号', clientPlaceholder: 'AppID', baseUrlPlaceholder: 'https://system.example.com' },
  { key: 'qq:web', provider: 'qq', productType: 'web', label: 'QQ', clientPlaceholder: 'AppID', baseUrlPlaceholder: 'https://system.example.com' },
];

const socialConfigs = reactive<Record<string, any>>(Object.fromEntries(socialConfigItems.map((item) => [item.key, {
  provider: item.provider, product_type: item.productType, status: false, client_id: '', client_secret: '', corp_id: '', scope: '', base_url: '',
}])));

// 复用上传组件的标准资源对象，始终提交客户文件 ID 供后端校验归属。
const logoFieldValue = computed<UploadFieldValue>({
  get: () => form.logo_url ? {
    id: Number(form.logo_file_id), url: form.logo_url, preview_url: form.logo_url,
    download_url: form.logo_url, hash: null, suffix: '', origin_name: 'Logo', object_name: 'Logo',
    storage_mode: 0, storage_path: '', mime_type: '', size_byte: 0, size_info: '',
  } : null,
  set: (value) => {
    const asset = Array.isArray(value) ? value[0] : value;
    form.logo_url = asset?.url || '';
    form.logo_file_id = asset?.id || 0;
  },
});

function syncSocialConfigs(items: unknown) {
  for (const item of socialConfigItems) {
    Object.assign(socialConfigs[item.key], {
      provider: item.provider,
      product_type: item.productType,
      status: false,
      client_id: '',
      client_secret: '',
      corp_id: '',
      scope: '',
      base_url: '',
    });
  }
  if (!Array.isArray(items)) return;
  for (const item of socialConfigItems) {
    const saved = items.find((entry: any) => `${entry?.provider}:${entry?.product_type}` === item.key);
    if (saved) Object.assign(socialConfigs[item.key], saved, { status: Number(saved.status) === 1 });
  }
}

async function bindSocial(item: (typeof socialConfigItems)[number]) {
  if (socialBindingLoading.value) return;
  socialBindingLoading.value = item.key;
  try {
    const result = await coreAuthApiService.getSocialBindAuthorize(item.provider, item.productType, '/system/setting');
    if (!result?.authorize_url) throw new Error('授权地址不可用');
    window.location.assign(result.authorize_url);
  } catch (cause: any) {
    message.error(cause?.message || '第三方账号授权失败，请稍后重试');
  } finally {
    socialBindingLoading.value = '';
  }
}

function confirmReset() {
  if (!canSave.value || busy.value || !loaded.value) return;
  confirming.value = true;
  Modal.confirm({
    title: '恢复系统默认配置',
    content: '将覆盖当前客户已保存的品牌、登录展示和默认界面样式，个人偏好不受影响。',
    okText: '确认恢复', cancelText: '取消', okType: 'danger',
    onCancel: () => { confirming.value = false; },
    onOk: async () => { confirming.value = false; await reset(); },
    afterClose: () => { confirming.value = false; },
  });
}

async function load() {
  if (busy.value) return;
  loading.value = true;
  loaded.value = false;
  loadError.value = false;
  try {
    Object.assign(form, await requestClient.get<any>('system/setting/info'));
    syncSocialConfigs(form.social_configs);
    loaded.value = true;
    formRef.value?.clearValidate();
  } catch {
    loadError.value = true;
  } finally {
    loading.value = false;
  }
}

async function save() {
  if (busy.value || !canSave.value || !loaded.value) return;
  saving.value = true;
  try {
    await formRef.value?.validate();
    const payload = { ...form, social_configs: Object.values(socialConfigs).map((item) => ({ ...item, status: item.status ? 1 : 0 })) };
    const result = await requestClient.put<any>('system/setting/info', payload);
    Object.assign(form, result);
    syncSocialConfigs(form.social_configs);
    try {
      applyUiMetaPreferences(await coreAuthApiService.getUiMeta());
    } catch {
      // 配置已经持久化；样式回读失败不能误导用户再次保存。
      message.warning('系统配置已保存，界面刷新失败，请刷新页面重试');
      return;
    }
    message.success('系统配置已保存');
  } catch {
    // 表单校验定位到字段；接口错误沿用统一拦截器，保留输入以便重试。
  } finally {
    saving.value = false;
  }
}

async function reset() {
  if (busy.value || !canSave.value || !loaded.value) return;
  resetting.value = true;
  try {
    const result = await requestClient.put<any>('system/setting/reset');
    Object.assign(form, result);
    syncSocialConfigs(form.social_configs);
    formRef.value?.clearValidate();
    try {
      applyUiMetaPreferences(await coreAuthApiService.getUiMeta());
    } catch {
      message.warning('系统默认配置已恢复，界面刷新失败，请刷新页面重试');
      return;
    }
    message.success('已恢复系统默认展示配置');
  } finally {
    resetting.value = false;
  }
}

onMounted(load);
</script>
