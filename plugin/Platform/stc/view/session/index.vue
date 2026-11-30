<template>
  <Page
    title="在线会话"
    description="管理当前平台账号的活跃登录会话。撤销后，该会话的访问令牌将失效。"
  >
    <template #extra>
      <Button :loading="loading" @click="loadSessions">
        <span class="icon-[lucide--refresh-cw] mr-1" />刷新
      </Button>
    </template>

    <Card class="mb-5">
      <Row :gutter="[16, 16]" class="crud-search-grid">
        <Col>
          <SearchField label="搜索内容">
            <Input v-model:value="searchForm.keyword" allow-clear placeholder="账号 / 昵称" />
          </SearchField>
        </Col>
        <Col class="crud-search-grid__actions">
          <Space wrap>
            <Button type="primary" :loading="loading" @click="handleSearch">
              <span class="icon-[lucide--search] mr-1" />搜索
            </Button>
            <Button :disabled="loading" @click="handleReset">
              <span class="icon-[lucide--refresh-cw] mr-1" />重置
            </Button>
          </Space>
        </Col>
      </Row>
    </Card>

    <CrudStatCards class="mb-5" :items="summaryCards" />

    <CrudNoticeAlert
      v-if="loadError"
      custom-class="mb-5"
      type="error"
      message="在线会话加载失败，当前列表与统计数据暂不可用。"
    >
      <template #action><Button size="small" :loading="loading" @click="loadSessions">重试</Button></template>
    </CrudNoticeAlert>

    <Card>
      <CrudTableHeader
        title="平台账号会话"
        description="每行对应一个有效的平台注册会话。"
        :count-text="loadError ? '暂不可用' : `${pagination.total} 条记录`"
      />
      <Table
        :columns="columns"
        :data-source="sessionData"
        :loading="loading"
        :locale="buildCrudTableLocale(loadError ? '加载失败' : '暂无在线会话')"
        :pagination="pagination"
        :scroll="tableScroll"
        row-key="session_id"
        @change="handleTableChange"
      >
        <template #bodyCell="{ column, record }">
          <template v-if="column.key === 'account'">
            <div class="min-w-0">
              <div class="truncate font-medium">{{ record.nickname || record.username || '-' }}</div>
              <div class="truncate text-xs text-muted-foreground">{{ record.username || '-' }}</div>
            </div>
          </template>
          <template v-else-if="column.key === 'session'">
            <span class="font-mono text-xs">{{ record.session_id.slice(0, 8) }}</span>
          </template>
          <template v-else-if="column.key === 'last_active_at'">
            {{ record.last_active_at || '-' }}
          </template>
          <template v-else-if="column.key === 'expires_at'">
            {{ formatExpiry(record.expires_at) }}
          </template>
          <template v-else-if="column.key === 'action'">
            <CrudTableActions :actions="sessionActions(record as SessionApi.SessionInfo)" />
          </template>
        </template>
      </Table>
    </Card>
  </Page>
</template>

<script setup lang="ts">
import type { SessionApi } from '@plugin/Platform/stc/view/api';

import { computed, onMounted, reactive, ref } from 'vue';
import dayjs from 'dayjs';
import { useAccess } from '@vben/access';
import {
  buildCrudTableLocale,
  CrudNoticeAlert,
  CrudStatCards,
  CrudTableHeader,
  Page,
} from '@vben/common-ui';
import { Button, Card, Col, Input, message, Row, Space, Table } from 'ant-design-vue';

import { sessionApiService } from '@plugin/Platform/stc/view/api';
import CrudTableActions from '#/components/crud-table-actions.vue';
import SearchField from '#/components/crud-search-field.vue';
import { buildTableScrollX, estimateVisibleActionColumnWidth } from '#/utils/table';

const { hasAccessByCodes } = useAccess();
const canRevokeSessions = computed(() => hasAccessByCodes(['platform.session.revoke']));
const searchForm = reactive({ keyword: '' });
const loading = ref(false);
const loadError = ref(false);
const sessionData = ref<SessionApi.SessionInfo[]>([]);
const statistics = ref<SessionApi.SessionStatistics | null>(null);
const pagination = reactive({
  current: 1,
  pageSize: 15,
  total: 0,
  showSizeChanger: true,
  showQuickJumper: true,
  showTotal: (total: number) => `共 ${total} 条记录`,
});

const summaryCards = computed(() => [
  {
    desc: '当前活跃的平台账号会话数量。',
    icon: 'icon-[lucide--monitor-check]',
    label: '在线会话',
    value: loadError.value ? '—' : String(statistics.value?.session_count ?? 0),
  },
  {
    desc: '当前至少有一个活跃会话的平台账号数量。',
    icon: 'icon-[lucide--users]',
    label: '在线账号',
    value: loadError.value ? '—' : String(statistics.value?.user_count ?? 0),
  },
]);

const actionColumnWidth = computed(() => estimateVisibleActionColumnWidth(
  [sessionActions({} as SessionApi.SessionInfo)],
  { maxWidth: 160 },
));
const columns = computed(() => [
  { title: '账号', key: 'account', width: 220 },
  { title: '会话标识', key: 'session', width: 120 },
  { title: '最近活跃', dataIndex: 'last_active_at', key: 'last_active_at', width: 190 },
  { title: '过期时间', dataIndex: 'expires_at', key: 'expires_at', width: 190 },
  ...(canRevokeSessions.value
    ? [{ title: '操作', key: 'action', width: actionColumnWidth.value, fixed: 'right' as const }]
    : []),
]);
const tableScroll = computed(() => buildTableScrollX(columns.value, { minWidth: 760 }));

function sessionActions(record: SessionApi.SessionInfo) {
  return [
    {
      label: '撤销会话',
      visible: canRevokeSessions.value,
      danger: true,
      confirmTitle: '确认撤销该在线会话？',
      confirmContent: `${record.nickname || record.username || '该账号'}需要重新登录才能继续访问。`,
      onClick: () => handleRevoke(record),
    },
  ];
}

function formatExpiry(expiresAt: number) {
  return expiresAt > 0 ? dayjs(expiresAt * 1000).format('YYYY-MM-DD HH:mm:ss') : '-';
}

async function loadSessions() {
  if (loading.value) return;
  loading.value = true;
  loadError.value = false;
  try {
    const response = await sessionApiService.getSessionList({
      page: pagination.current,
      pageSize: pagination.pageSize,
      keyword: searchForm.keyword.trim(),
    });
    sessionData.value = response.items || [];
    pagination.total = response.total || 0;
    statistics.value = response.extra?.statistics || null;
  } catch {
    loadError.value = true;
    sessionData.value = [];
    pagination.total = 0;
    statistics.value = null;
    message.error('获取在线会话失败');
  } finally {
    loading.value = false;
  }
}

function handleSearch() {
  pagination.current = 1;
  loadSessions();
}

function handleReset() {
  searchForm.keyword = '';
  pagination.current = 1;
  loadSessions();
}

function handleTableChange(pag: { current?: number; pageSize?: number }) {
  pagination.current = pag.current || 1;
  pagination.pageSize = pag.pageSize || 15;
  loadSessions();
}

async function handleRevoke(record: SessionApi.SessionInfo) {
  // 会话标识仅用于本次撤销请求，成功后立即刷新列表移除已撤销记录。
  await sessionApiService.revokeSession(record.session_id);
  message.success('在线会话已撤销');
  await loadSessions();
}

onMounted(loadSessions);
</script>
