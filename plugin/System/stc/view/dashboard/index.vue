<template>
  <Page title="系统工作台">
    <template #extra>
      <Button :loading="loading" @click="load">
        <span class="icon-[lucide--refresh-cw] mr-1" />
        刷新
      </Button>
    </template>

    <div class="dashboard-shell">
      <Alert
        v-if="failed"
        class="mb-4"
        type="warning"
        show-icon
        message="部分信息加载失败，请刷新重试。未获取的数据以 — 显示。"
      />

      <Skeleton v-if="loading && !tenant.name" active />
      <WorkbenchHeader
        v-else
        class="dashboard-welcome"
        :avatar="userStore.userInfo?.avatar"
      >
        <template #title>{{ tenant.name || '系统工作台' }}</template>
        <template #description>
          欢迎，{{ userStore.userInfo?.realName || userStore.userInfo?.username || '用户' }}。客户编码：{{ tenant.code || '—' }}
        </template>
        <template #extra>
          <Tag :color="isImpersonated ? 'warning' : 'processing'">
            {{ isImpersonated ? '模拟登录中' : '已登录' }}
          </Tag>
        </template>
      </WorkbenchHeader>

      <Row :gutter="[16, 16]" class="dashboard-grid dashboard-stats">
        <Col v-if="hasAccessByCodes(['system.user.index'])" :md="8" :span="24">
          <Card class="dashboard-stat-card" :loading="loading" :bordered="false">
            <div class="dashboard-stat-head">
              <span class="dashboard-stat-icon dashboard-stat-icon--blue">
                <span class="icon-[lucide--users]" />
              </span>
              <span class="dashboard-stat-label">系统用户</span>
            </div>
            <Statistic :value="userCount ?? '—'" :suffix="userCount === null ? '' : '人'" />
          </Card>
        </Col>
        <Col v-if="hasAccessByCodes(['system.role.index'])" :md="8" :span="24">
          <Card class="dashboard-stat-card" :loading="loading" :bordered="false">
            <div class="dashboard-stat-head">
              <span class="dashboard-stat-icon dashboard-stat-icon--violet">
                <span class="icon-[lucide--shield-check]" />
              </span>
              <span class="dashboard-stat-label">系统角色</span>
            </div>
            <Statistic :value="roleCount ?? '—'" :suffix="roleCount === null ? '' : '个'" />
          </Card>
        </Col>
        <Col :md="8" :span="24">
          <Card class="dashboard-stat-card" :loading="loading" :bordered="false">
            <div class="dashboard-stat-head">
              <span class="dashboard-stat-icon dashboard-stat-icon--amber">
                <span class="icon-[lucide--key-round]" />
              </span>
              <span class="dashboard-stat-label">角色授权</span>
            </div>
            <Statistic :value="menuCount ?? '—'" :suffix="menuCount === null ? '' : '项'" />
          </Card>
        </Col>
      </Row>

      <Row :gutter="[16, 16]" class="dashboard-grid dashboard-panels">
        <Col :md="12" :span="24">
          <Card class="dashboard-panel" title="常用入口" :bordered="false">
            <template #extra>
              <span class="dashboard-panel-hint">快速进入常用功能</span>
            </template>
            <Space v-if="hasManagementAccess" wrap>
              <Button
                v-if="hasAccessByCodes(['system.user.index'])"
                type="primary"
                @click="go('/system/user')"
              >
                <span class="icon-[lucide--users] mr-1" />
                系统用户
              </Button>
              <Button
                v-if="hasAccessByCodes(['system.setting.index'])"
                @click="go('/system/recovery/setting')"
              >
                <span class="icon-[lucide--palette] mr-1" />
                系统配置
              </Button>
            </Space>
            <Empty
              v-else
              :image="Empty.PRESENTED_IMAGE_SIMPLE"
              description="暂无管理入口，请从导航进入已授权页面。"
            />
          </Card>
        </Col>
        <Col :md="12" :span="24">
          <Card class="dashboard-panel" title="使用提示" :bordered="false">
            <template #extra>
              <span class="dashboard-panel-hint">权限说明</span>
            </template>
            <Alert
              message="菜单和按钮权限由插件清单统一定义，需要调整访问范围时请联系管理员配置角色权限。"
              show-icon
              type="info"
            />
          </Card>
        </Col>
      </Row>
    </div>
  </Page>
</template>

<script lang="ts" setup>
import { computed, onMounted, reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
import { Alert, Button, Card, Col, Empty, Row, Skeleton, Space, Statistic, Tag } from 'ant-design-vue';
import { useAccess } from '@vben/access';
import { useUserStore } from '@vben/stores';
import { Page, WorkbenchHeader } from '@vben/common-ui';
import { requestClient } from '#/api/request';

defineOptions({ name: 'SystemDashboard' });
const router = useRouter();
const userStore = useUserStore();
const { hasAccessByCodes } = useAccess();
const hasManagementAccess = computed(() => ['system.user.index', 'system.setting.index'].some(code => hasAccessByCodes([code])));
const loading = ref(false);
const failed = ref(false);
const userCount = ref<number | null>(null);
const roleCount = ref<number | null>(null);
const menuCount = ref<number | null>(null);
const isImpersonated = ref(false);
const tenant = reactive({ name: '', code: '' });

async function load() {
  if (loading.value) return;
  loading.value = true;
  failed.value = false;
  // 各卡片独立获取；失败与真实零值区分，单个权限或接口错误不抹掉整个工作台。
  const results = await Promise.allSettled([
    requestClient.get<any>('system/user/profile'),
    requestClient.get<any>('system/auth/tenant'),
    hasAccessByCodes(['system.user.index']) ? requestClient.get<any>('system/user/index', { params: { page: 1, pageSize: 1 } }) : null,
    hasAccessByCodes(['system.role.index']) ? requestClient.get<any>('system/role/index', { params: { page: 1, pageSize: 1 } }) : null,
    requestClient.get<any>('system/menu/current'),
  ]);
  const [profile, tenantInfo, users, roles, menu] = results.map(result => result.status === 'fulfilled' ? result.value : null);
  failed.value = results.some(result => result.status === 'rejected');
  tenant.name = String(tenantInfo?.name || '');
  tenant.code = String(tenantInfo?.code || '');
  userCount.value = users?.pageInfo ? Number(users.pageInfo.total) : null;
  roleCount.value = roles?.pageInfo ? Number(roles.pageInfo.total) : null;
  menuCount.value = Array.isArray(menu?.menus) ? menu.menus.filter((item: any) => item.type === 'M').length : null;
  isImpersonated.value = Boolean(profile?.impersonated);
  loading.value = false;
}
function go(path: string) { void router.push(path); }
onMounted(load);
</script>

<style scoped>
.dashboard-shell {
  width: 100%;
  max-width: 1440px;
  margin: 0 auto;
  padding: 0 4px 24px;
}

.dashboard-welcome {
  overflow: hidden;
  border-radius: 16px;
}

.dashboard-grid {
  width: 100%;
}

.dashboard-stats {
  margin-top: 16px;
}

.dashboard-stat-card,
.dashboard-panel {
  height: 100%;
  border-radius: 14px;
}

.dashboard-stat-card :deep(.ant-card-body) {
  padding: 20px 22px;
}

.dashboard-stat-head {
  display: flex;
  align-items: center;
  gap: 10px;
  margin-bottom: 12px;
}

.dashboard-stat-icon {
  display: inline-flex;
  width: 32px;
  height: 32px;
  align-items: center;
  justify-content: center;
  border-radius: 10px;
  font-size: 17px;
}

.dashboard-stat-icon--blue {
  color: var(--ant-colorPrimary, hsl(var(--primary)));
  background: var(--ant-colorPrimaryBg, hsl(var(--primary) / 12%));
}

.dashboard-stat-icon--violet {
  color: var(--ant-colorSuccess, hsl(var(--success)));
  background: var(--ant-colorSuccessBg, hsl(var(--success) / 12%));
}

.dashboard-stat-icon--amber {
  color: var(--ant-colorWarning, hsl(var(--warning)));
  background: var(--ant-colorWarningBg, hsl(var(--warning) / 12%));
}

.dashboard-stat-label {
  color: hsl(var(--muted-foreground));
  font-size: 14px;
}

.dashboard-stat-card :deep(.ant-statistic-content) {
  font-size: 28px;
  line-height: 1.2;
}

.dashboard-stat-card :deep(.ant-statistic-content-suffix) {
  margin-left: 6px;
  color: hsl(var(--muted-foreground));
  font-size: 14px;
}

.dashboard-panels {
  margin-top: 16px;
}

.dashboard-panel :deep(.ant-card-head) {
  min-height: 54px;
  padding: 0 20px;
}

.dashboard-panel :deep(.ant-card-body) {
  min-height: 104px;
  padding: 20px;
}

.dashboard-panel-hint {
  color: hsl(var(--muted-foreground));
  font-size: 12px;
}

@media (max-width: 767px) {
  .dashboard-shell {
    padding: 0 0 16px;
  }

  .dashboard-welcome :deep(.card-box) {
    padding: 20px;
  }

  .dashboard-welcome :deep(.size-20) {
    width: 56px;
    height: 56px;
  }

  .dashboard-welcome :deep(h1) {
    font-size: 18px;
  }

  .dashboard-welcome :deep(.mt-1) {
    line-height: 1.6;
  }

  .dashboard-stat-card :deep(.ant-card-body),
  .dashboard-panel :deep(.ant-card-body) {
    padding: 16px;
  }

  .dashboard-panel :deep(.ant-card-head) {
    padding: 0 16px;
  }

  .dashboard-panel-hint {
    display: none;
  }
}
</style>
