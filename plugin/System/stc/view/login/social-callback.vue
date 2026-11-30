<script lang="ts" setup>
import { onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { Alert, Button, Card, Spin, message } from 'ant-design-vue';
import { coreAuthApiService } from '#/api';
import { useAuthStore } from '#/store';

defineOptions({ name: 'SystemSocialCallback' });

const route = useRoute();
const router = useRouter();
const authStore = useAuthStore();
const loading = ref(true);
const error = ref('');

function queryValue(name: string): string {
  const value = route.query[name];
  return String(Array.isArray(value) ? value[0] || '' : value || '').trim();
}

async function completeAuthorization() {
  const provider = queryValue('provider');
  const productType = queryValue('product_type');
  const code = queryValue('code');
  const state = queryValue('state');
  const purpose = queryValue('purpose') || 'login';
  const requestedRedirect = queryValue('redirect');
  const redirect = requestedRedirect && !(purpose === 'login' && requestedRedirect === '/system/social/callback')
    ? requestedRedirect
    : '/system/recovery';
  const oauthError = queryValue('error_description') || queryValue('error');
  if (oauthError) {
    error.value = oauthError;
    return;
  }
  if (!provider || !productType || !code || !state) {
    error.value = '第三方授权参数不完整，请返回登录页重试';
    return;
  }
  if (purpose === 'bind') {
    const userId = Number(queryValue('user_id')) || undefined;
    await coreAuthApiService.socialBind({
      provider,
      user_id: userId,
      product_type: productType,
      code,
      state,
      redirect,
    });
    message.success('第三方账号绑定成功');
    await router.replace(redirect);
    return;
  }
  await authStore.socialLogin({
    provider,
    product_type: productType,
    code,
    state,
    redirect,
  }, undefined, { rethrow: true });
}

onMounted(async () => {
  try {
    await completeAuthorization();
  } catch (cause: any) {
    error.value = cause?.message || '第三方登录失败，请返回登录页重试';
  } finally {
    loading.value = false;
  }
});

function goLogin() {
  void router.replace('/system/login');
}
</script>

<template>
  <div class="flex min-h-full items-center justify-center p-6">
    <Card class="w-full max-w-md" :bordered="false">
      <Spin :spinning="loading">
        <div class="py-8 text-center">
          <div v-if="!error" class="text-lg font-medium">正在完成第三方登录</div>
          <Alert v-else class="text-left" type="error" show-icon :message="error">
            <template #action><Button size="small" @click="goLogin">返回登录</Button></template>
          </Alert>
        </div>
      </Spin>
    </Card>
  </div>
</template>
