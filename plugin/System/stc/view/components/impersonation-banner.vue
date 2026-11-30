<script setup lang="ts">
import { computed, onUnmounted, ref } from 'vue';
import { useUserStore } from '@vben/stores';
import { Alert, Button, Space } from 'ant-design-vue';
import { useAuthStore } from '#/store';

const userStore = useUserStore();
const authStore = useAuthStore();
const pending = ref(false);
const now = ref(Date.now());
const timer = window.setInterval(() => { now.value = Date.now(); }, 1000);
onUnmounted(() => window.clearInterval(timer));
const info = computed(() => userStore.userInfo as any);
const remaining = computed(() => Math.max(0, Number(info.value?.session_expires_at || 0) - Math.floor(now.value / 1000)));
const countdown = computed(() => `${Math.floor(remaining.value / 60)}:${String(remaining.value % 60).padStart(2, '0')}`);

async function exit() {
  if (pending.value) return;
  pending.value = true;
  try { await authStore.logout(false); }
  finally { pending.value = false; }
}
</script>

<template>
  <aside v-if="info?.impersonated" class="impersonation-banner" aria-live="polite">
    <Alert type="warning" show-icon>
      <template #message>
        <Space wrap>
          <span>正在以 {{ info.realName || info.username }} 的身份操作 · {{ remaining > 0 ? `剩余 ${countdown}` : '模拟登录已到期' }}</span>
          <Button size="small" :loading="pending" @click="exit">退出模拟登录</Button>
        </Space>
      </template>
    </Alert>
  </aside>
</template>

<style scoped>
.impersonation-banner { position: fixed; z-index: 1100; inset-inline: 16px; bottom: 16px; margin-inline: auto; width: fit-content; max-width: calc(100vw - 32px); box-shadow: var(--ant-boxShadowSecondary); }
</style>
