<script lang="ts" setup>
import type { VbenFormSchema } from '@vben/common-ui';

import { computed, markRaw, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { AuthenticationLogin, SliderCaptcha, VbenButton, z } from '@vben/common-ui';
import { SvgDingDingIcon, SvgQQChatIcon, SvgWeChatIcon } from '@vben/icons';
import { Alert, Button, Select, SelectOption, Spin } from 'ant-design-vue';
import { coreAuthApiService } from '#/api';
import { requestClient } from '#/api/request';
import { useAuthStore } from '#/store';
import { currentTenantCode } from '#/utils/client-identity';
import {
  clearStoredTenantId,
  mergeTenantSelectionOption,
  normalizeTenantSelectionOption,
  readStoredTenantId,
  resolveInitialTenantSelection,
  writeStoredTenantId,
  type TenantSelectionOption,
} from './tenant-selection';

defineOptions({ name: 'SystemLogin' });

type TenantOption = TenantSelectionOption;

const authStore = useAuthStore();
const route = useRoute();
const router = useRouter();
const tenantCode = ref(currentTenantCode());
const tenant = ref<{ code: string; name: string }>();
const tenantOptions = ref<TenantOption[]>([]);
const selectedTenantOption = ref<TenantOption | null>(null);
const cachedTenantId = ref<number | null>(null);
const tenantOptionsLoading = ref(false);
let tenantOptionsRequestId = 0;
const loading = ref(true);
const error = ref('');
const socialOptions = ref<Array<{ provider: string; product_type: string; label: string; icon: string }>>([]);
const socialLoading = ref(false);
const socialLoadingKey = ref('');
let socialOptionsRequestId = 0;
const socialIcons: Record<string, any> = {
  dingtalk: markRaw(SvgDingDingIcon),
  wechat: markRaw(SvgWeChatIcon),
  qq: markRaw(SvgQQChatIcon),
};
const socialOptionsVisible = computed(() => socialOptions.value.length > 0);
const formSchema = computed((): VbenFormSchema[] => [
  {
    component: 'VbenInput',
    componentProps: { autocomplete: 'username', placeholder: '请输入用户账号' },
    fieldName: 'username',
    label: '用户账号',
    rules: z.string().min(1, '请输入用户账号'),
  },
  {
    component: 'VbenInputPassword',
    componentProps: { autocomplete: 'current-password', placeholder: '请输入用户密码' },
    fieldName: 'password',
    label: '用户密码',
    rules: z.string().min(1, '请输入用户密码'),
  },
  {
    component: markRaw(SliderCaptcha),
    componentProps: { successText: '验证通过', text: '拖动滑块完成验证' },
    fieldName: 'captcha',
    label: '安全验证',
    rules: z.boolean().refine((value) => value, { message: '请完成安全验证' }),
  },
]);

function parseTenantOptions(result: any): TenantOption[] {
  const rawItems: unknown[] = Array.isArray(result)
    ? result
    : Array.isArray(result?.items)
      ? result.items
      : [];
  return rawItems.map((item: unknown) => normalizeTenantSelectionOption(item)).filter((item): item is TenantOption => item !== null);
}

async function loadTenantOptions(keyword = '', initial = false) {
  const requestId = ++tenantOptionsRequestId;
  tenantOptionsLoading.value = true;
  try {
    const result = await requestClient.get<{ items?: unknown[] }>('system/auth/tenant-options', {
      params: { keyword: keyword.trim(), limit: initial ? 100 : 20 },
    });
    if (requestId !== tenantOptionsRequestId) return;
    let options = parseTenantOptions(result);
    if (initial) {
      cachedTenantId.value = await readStoredTenantId();
      let restored = cachedTenantId.value ? options.find((item) => item.id === cachedTenantId.value) || null : null;
      if (cachedTenantId.value && !restored) {
        try {
          const selectedResult = await requestClient.get<{ items?: unknown[] }>('system/auth/tenant-options', {
            params: { id: cachedTenantId.value, limit: 1 },
          });
          restored = parseTenantOptions(selectedResult).find((item) => item.id === cachedTenantId.value) || null;
          if (restored) options = mergeTenantSelectionOption(options, restored);
        } catch {
          restored = null;
        }
      }
      selectedTenantOption.value = resolveInitialTenantSelection(
        restored ? [restored] : options,
        cachedTenantId.value,
      );
      tenantCode.value = selectedTenantOption.value?.code || '';
    }
    tenantOptions.value = mergeTenantSelectionOption(options, selectedTenantOption.value);
  } catch (cause: any) {
    if (requestId === tenantOptionsRequestId) {
      tenantOptions.value = [];
      error.value = cause?.message || '系统列表加载失败，请重试';
    }
  } finally {
    if (requestId === tenantOptionsRequestId) tenantOptionsLoading.value = false;
  }
}

function handleTenantChange(value: unknown) {
  tenantCode.value = String(value || '').trim().toLowerCase();
  error.value = '';
  const selected = tenantOptions.value.find((item) => item.code === tenantCode.value) || null;
  selectedTenantOption.value = selected;
  if (selected) void writeStoredTenantId(selected.id);
  else void clearStoredTenantId();
  // 客户主体切换或清空时，令旧客户的异步响应失效，避免已清空选择后又显示旧的第三方登录入口。
  socialOptionsRequestId += 1;
  socialOptions.value = [];
  if (tenantCode.value) void loadSocialOptions(tenantCode.value);
}

function parseSocialOptions(result: any) {
  const items = Array.isArray(result) ? result : Array.isArray(result?.items) ? result.items : [];
  return items
    .map((item: any) => ({
      provider: String(item?.provider || '').trim(),
      product_type: String(item?.product_type || '').trim(),
      label: String(item?.label || item?.name || '').trim(),
      icon: String(item?.icon || item?.provider || '').trim(),
    }))
    .filter((item: any) => item.provider && item.product_type && item.label);
}

async function loadSocialOptions(code = '') {
  const requestId = ++socialOptionsRequestId;
  try {
    const options = parseSocialOptions(await coreAuthApiService.getSocialOptions(code));
    if (requestId === socialOptionsRequestId) socialOptions.value = options;
  } catch {
    if (requestId === socialOptionsRequestId) socialOptions.value = [];
  }
}

async function startSocialLogin(item: { provider: string; product_type: string }) {
  const code = String(tenant.value?.code || tenantCode.value || '').trim().toLowerCase();
  if (!tenant.value && !code) {
    error.value = '请先选择客户主体';
    return;
  }
  const key = `${item.provider}:${item.product_type}`;
  if (socialLoading.value) return;
  socialLoading.value = true;
  socialLoadingKey.value = key;
  try {
    const queryRedirect = Array.isArray(route.query.redirect) ? route.query.redirect[0] : route.query.redirect;
    let redirect = String(queryRedirect || '').trim();
    try {
      redirect = decodeURIComponent(redirect);
    } catch {
      redirect = '';
    }
    const target = redirect.startsWith('/system/')
      && !redirect.startsWith('//')
      && redirect !== '/system/social/callback'
      ? redirect
      : '/system/recovery';
    const result = await coreAuthApiService.getSocialAuthorize(item.provider, item.product_type, target, code);
    if (!result?.authorize_url) throw new Error('授权地址不可用');
    window.location.assign(result.authorize_url);
  } catch (cause: any) {
    error.value = cause?.message || '第三方登录暂不可用，请稍后重试';
  } finally {
    socialLoading.value = false;
    socialLoadingKey.value = '';
  }
}

async function retryPublicMetadata() {
  if (loading.value) return;
  loading.value = true;
  error.value = '';
  try {
    tenant.value = (await coreAuthApiService.getUiMeta()).tenant;
    tenantCode.value = tenant.value?.code || tenantCode.value;
    if (!tenant.value) await loadTenantOptions('', true);
    await loadSocialOptions(tenant.value?.code || tenantCode.value);
  } catch (cause: any) {
    error.value = cause?.message || '客户入口不可用，请重试';
  } finally {
    loading.value = false;
  }
}

async function handleSubmit(values: Record<string, any>) {
  const code = String(tenant.value?.code || tenantCode.value || '').trim().toLowerCase();
  if (!tenant.value) {
    if (!/^[a-z0-9][a-z0-9_-]{1,49}$/.test(code)) {
      error.value = '请选择有效系统编号';
      return;
    }
    if (!tenantOptions.value.some((item) => item.code === code)) {
      error.value = '请从系统编号列表中选择系统';
      return;
    }
    // 登录请求从公共入口切换到客户路径，让后续 Token、菜单和标签页按客户隔离。
    const target = new URL(window.location.href);
    target.pathname = `/t/${encodeURIComponent(code)}/`;
    target.search = '';
    window.history.replaceState(null, '', target.href);
  }
  await authStore.authLogin({ ...values, tenant_code: code });
}

onMounted(async () => {
  try {
    tenant.value = (await coreAuthApiService.getUiMeta()).tenant;
    tenantCode.value = tenant.value?.code || tenantCode.value;
    if (!tenant.value) await loadTenantOptions('', true);
    await loadSocialOptions(tenant.value?.code || tenantCode.value);
    const credential = Array.isArray(route.query.credential) ? route.query.credential[0] : route.query.credential;
    if (tenant.value && typeof credential === 'string' && credential) {
      // 交接凭据仅消费一次，先移出地址栏及浏览器当前历史，刷新不会再次提交。
      const { credential: _credential, ...query } = route.query;
      await router.replace({ path: route.path, query });
      await authStore.impersonateLogin(credential);
    }
  } catch (cause: any) { error.value = cause?.message || '客户入口不可用，请重试'; }
  finally { loading.value = false; }
});
</script>

<template>
  <div class="system-login-spin">
    <Spin :spinning="loading">
      <div class="w-full">
        <Alert v-if="error" class="mb-4" :message="error" type="error" show-icon>
          <template #action><Button size="small" @click="retryPublicMetadata">重试</Button></template>
        </Alert>
        <AuthenticationLogin v-if="!loading" :form-schema="formSchema" :loading="authStore.loginLoading"
          :show-field-labels="true"
          :remember-me-key="`SYSTEM_USERNAME_${tenant?.code || tenantCode || 'PUBLIC'}`" :show-code-login="false"
          :show-forget-password="false" :show-qrcode-login="false" :show-register="false"
          :show-third-party-login="socialOptionsVisible" submit-button-text="进入工作台" @submit="handleSubmit">
          <template #form-before>
            <div v-if="!tenant" class="mb-5">
              <label for="system-login-tenant" class="text-foreground mb-2 block text-sm font-medium">客户主体</label>
              <Select id="system-login-tenant" v-model:value="tenantCode" class="system-login-select w-full" size="large" show-search
                :filter-option="false" :loading="tenantOptionsLoading" allow-clear placeholder="请选择客户主体，可按名称或编号搜索"
                @change="handleTenantChange" @search="loadTenantOptions" @keydown.enter.stop>
                <SelectOption v-for="item in tenantOptions" :key="item.code" :value="item.code" :label="item.label">
                  <span class="system-login-tenant-option">
                    <span class="truncate">{{ item.name }}</span>
                    <span class="text-muted-foreground shrink-0 text-xs">{{ item.code }}</span>
                  </span>
                </SelectOption>
              </Select>
            </div>
          </template>
          <template #remember-extra>
            <span v-if="tenant" class="text-muted-foreground text-xs">系统空间 · {{ tenant.code }}</span>
          </template>
          <template #third-party-login>
            <div v-if="socialOptionsVisible" class="mt-4">
              <div class="text-muted-foreground flex items-center gap-2 text-xs">
                <span class="bg-border h-px flex-1"></span><span>其他登录方式</span><span class="bg-border h-px flex-1"></span>
              </div>
              <div class="mt-4 flex justify-center gap-4">
                <VbenButton v-for="item in socialOptions" :key="`${item.provider}:${item.product_type}`"
                  class="relative" size="icon" variant="outline" :title="item.label" :aria-label="item.label" :disabled="socialLoading"
                  @click="startSocialLogin(item)">
                  <component :is="socialIcons[item.icon] || socialIcons[item.provider]" class="size-5" />
                  <span v-if="socialLoadingKey === `${item.provider}:${item.product_type}`" class="absolute inset-0 flex items-center justify-center rounded-full bg-background/70 text-xs">...</span>
                </VbenButton>
              </div>
            </div>
          </template>
        </AuthenticationLogin>
      </div>
    </Spin>
  </div>
</template>

<style scoped>
.system-login-spin,
.system-login-spin :deep(.ant-spin-nested-loading),
.system-login-spin :deep(.ant-spin-container) {
  width: 100%;
}

.system-login-select :deep(.ant-select-selector) {
  display: flex;
  align-items: center;
  height: 40px !important;
  min-height: 40px !important;
  padding: 0 0.75rem !important;
  border-color: hsl(var(--input)) !important;
  border-radius: 0.375rem !important;
  background-color: hsl(var(--background)) !important;
}

.system-login-select :deep(.ant-select-selection-item) {
  display: flex;
  align-items: center;
  height: 38px !important;
  min-width: 0;
  line-height: normal;
}

.system-login-select :deep(.ant-select-selection-placeholder) {
  line-height: 38px;
}

.system-login-select :deep(.ant-select-selection-search-input) {
  height: 38px !important;
  line-height: 38px !important;
}

.system-login-tenant-option {
  display: flex;
  align-items: center;
  justify-content: space-between;
  width: 100%;
  min-width: 0;
  gap: 1rem;
  line-height: 1.25;
}

.system-login-select :deep(.ant-select-selection-item) .system-login-tenant-option {
  height: 100%;
  line-height: 1.25;
}
</style>
