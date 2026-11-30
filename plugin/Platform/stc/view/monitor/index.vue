<template>
  <Page title="服务监控">
    <template #extra>
      <Space wrap class="justify-end">
        <span class="text-foreground/60 text-sm">{{ snapshot.sampled_at ? `采样于 ${snapshot.sampled_at}` : '尚未采样' }}</span>
        <Space :size="8" align="center">
          <span class="text-foreground/60 text-sm">自动刷新</span>
          <Switch v-model:checked="autoRefresh" :loading="loading" aria-label="自动刷新" />
        </Space>
        <Button :loading="loading" @click="loadAll"><span class="icon-[lucide--refresh-cw] mr-1" />刷新</Button>
      </Space>
    </template>

    <div class="monitor-page">
      <Card class="crud-page-shell">
        <Alert v-if="loadError || snapshot.warnings?.length" class="mb-5" type="warning" show-icon :message="warningMessage()">
          <template #action>
            <Button v-if="loadError" size="small" :loading="loading" @click="loadAll">重试</Button>
          </template>
        </Alert>
        <Tabs v-model:activeKey="activeTab" class="crud-page-tabs">
          <TabPane key="overview" tab="运行概览" class="min-w-0">
            <Card class="monitor-resource-card" title="CPU 信息" :loading="loading">
              <div class="monitor-resource-layout">
                <Descriptions bordered :column="1" size="middle" class="monitor-resource-details">
                  <DescriptionsItem label="型号">{{ snapshot.cpu.model || '—' }}</DescriptionsItem>
                  <DescriptionsItem label="核心数">物理核心数：{{ snapshot.cpu.physical_cores ?? '—' }}，逻辑核心数：{{ snapshot.cpu.logical_cores ?? '—' }}</DescriptionsItem>
                  <DescriptionsItem label="缓存">{{ snapshot.cpu.cache || '—' }}</DescriptionsItem>
                  <DescriptionsItem label="使用率">{{ snapshot.cpu.usage_rate === null ? '—' : `${percent(snapshot.cpu.usage_rate)}%` }}</DescriptionsItem>
                  <DescriptionsItem label="空闲率">{{ snapshot.cpu.idle_rate === null || snapshot.cpu.idle_rate === undefined ? '—' : `${percent(snapshot.cpu.idle_rate)}%` }}</DescriptionsItem>
                  <DescriptionsItem label="采样方式">{{ sampleMode(snapshot.cpu.sample_mode) }}</DescriptionsItem>
                </Descriptions>
                <div class="monitor-resource-gauge">
                  <EchartsUI v-if="snapshot.cpu.usage_rate !== null" ref="cpuGaugeRef" height="350px" width="350px" />
                  <div v-else class="monitor-gauge-empty">暂无样本</div>
                </div>
              </div>
            </Card>

            <Card class="monitor-resource-card" title="内存信息" :loading="loading">
              <div class="monitor-resource-layout">
                <Descriptions bordered :column="1" size="middle" class="monitor-resource-details">
                  <DescriptionsItem label="总内存">{{ byteText(snapshot.memory.display_total, snapshot.memory.total_bytes) }}</DescriptionsItem>
                  <DescriptionsItem label="已用内存">{{ byteText(snapshot.memory.display_used, snapshot.memory.used_bytes) }}</DescriptionsItem>
                  <DescriptionsItem label="空闲内存">{{ byteText(snapshot.memory.display_free, snapshot.memory.free_bytes) }}</DescriptionsItem>
                  <DescriptionsItem label="服务占用">{{ byteText(snapshot.memory.service_display, snapshot.memory.service_bytes) }}</DescriptionsItem>
                  <DescriptionsItem label="使用率">{{ snapshot.memory.usage_rate === null ? '—' : `${percent(snapshot.memory.usage_rate)}%` }}</DescriptionsItem>
                </Descriptions>
                <div class="monitor-resource-gauge">
                  <EchartsUI v-if="snapshot.memory.usage_rate !== null" ref="memoryGaugeRef" height="350px" width="350px" />
                  <div v-else class="monitor-gauge-empty">暂无样本</div>
                </div>
              </div>
            </Card>

            <Card class="monitor-resource-card" title="磁盘信息" :loading="loading">
              <Descriptions bordered :column="2" size="middle" class="monitor-disk-details">
                <DescriptionsItem label="总空间">{{ byteText(snapshot.disk.display_total, snapshot.disk.total_bytes) }}</DescriptionsItem>
                <DescriptionsItem label="已使用">{{ byteText(snapshot.disk.display_used, snapshot.disk.used_bytes) }}</DescriptionsItem>
                <DescriptionsItem label="剩余空间">{{ byteText(snapshot.disk.display_free, snapshot.disk.free_bytes) }}</DescriptionsItem>
                <DescriptionsItem label="使用率">{{ snapshot.disk.usage_rate === null ? '—' : `${percent(snapshot.disk.usage_rate)}%` }}</DescriptionsItem>
                <DescriptionsItem label="采集范围" :span="2">{{ diskScope(snapshot.disk.mount) }}</DescriptionsItem>
              </Descriptions>
            </Card>

            <Card class="monitor-resource-card" title="环境信息" :loading="loading">
              <Descriptions bordered :column="2" size="middle">
                <DescriptionsItem label="节点">{{ snapshot.node?.name || snapshot.node?.hostname || '—' }}</DescriptionsItem>
                <DescriptionsItem label="操作系统">{{ snapshot.environment.os || '—' }}</DescriptionsItem>
                <DescriptionsItem label="时区">{{ snapshot.environment.timezone || '—' }}</DescriptionsItem>
                <DescriptionsItem label="启动时间">{{ snapshot.environment.started_at || '—' }}</DescriptionsItem>
                <DescriptionsItem label="运行时长">{{ snapshot.environment.uptime_text || '—' }}</DescriptionsItem>
              </Descriptions>
            </Card>

            <Card class="monitor-resource-card" title="进程运行状态" :loading="loading">
              <template #extra><span class="text-foreground/60 text-sm">节点：{{ snapshot.processes.node || snapshot.node?.name || '—' }}</span></template>
                  <CrudNoticeAlert v-if="!snapshot.processes.available" class="mb-4" type="warning" message="健康存储当前不可用，进程状态暂标记为未知；服务器基础指标不受影响。" />
                  <Table :columns="processColumns" :data-source="snapshot.processes.items" :pagination="false" :locale="buildCrudTableLocale(snapshot.processes.available ? '暂无进程健康数据' : '进程健康数据暂不可用')" row-key="name" :scroll="processTableScroll" size="small">
                    <template #bodyCell="{ column, record }">
                      <template v-if="column.key === 'name'">
                        <div class="font-medium">{{ record.display_name || record.name }}</div>
                        <div class="text-foreground/60 text-xs">{{ record.name }}</div>
                      </template>
                      <template v-else-if="column.key === 'status'">
                        <Tag :color="statusColor(record.status)">{{ statusText(record.status) }}</Tag>
                      </template>
                      <template v-else-if="column.key === 'instances'">
                        {{ record.online_instances ?? '未知' }} / {{ record.expected_instances ?? '未知' }}
                      </template>
                      <template v-else-if="column.key === 'heartbeat'">
                        {{ record.last_heartbeat_at || '未知' }}
                      </template>
                      <template v-else-if="column.key === 'success'">
                        {{ record.last_success_at || '未知' }}
                      </template>
                      <template v-else-if="column.key === 'error'">
                        <span class="text-foreground/60">{{ record.last_error || '—' }}</span>
                      </template>
                    </template>
                  </Table>
            </Card>
          </TabPane>

          <TabPane key="about" tab="关于系统" class="min-w-0">
            <Card title="系统信息与运行状态" :loading="loading">
              <CrudDetailDescriptions>
                <DescriptionsItem label="应用名称">{{ about.name || '—' }}</DescriptionsItem>
                <DescriptionsItem label="应用版本">{{ about.version || '—' }}</DescriptionsItem>
                <DescriptionsItem label="操作系统">{{ about.os || '—' }}</DescriptionsItem>
                <DescriptionsItem label="时区">{{ about.timezone || '—' }}</DescriptionsItem>
                <DescriptionsItem label="启动时间">{{ about.started_at || '—' }}</DescriptionsItem>
                <DescriptionsItem label="运行时长">{{ about.uptime_text || '—' }}</DescriptionsItem>
              </CrudDetailDescriptions>
              <Alert v-if="about.release_notes?.length" class="mt-5" type="info" show-icon message="版本说明">
                <template #description><ul class="mb-0 pl-5"><li v-for="item in about.release_notes" :key="item">{{ item }}</li></ul></template>
              </Alert>
            </Card>
          </TabPane>
        </Tabs>
      </Card>
    </div>
  </Page>
</template>

<script setup lang="ts">
import { nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import type { EchartsUIType } from '@vben/plugins/echarts';
import { EchartsUI, useEcharts } from '@vben/plugins/echarts';
import { Alert, Button, Card, Descriptions, DescriptionsItem, Space, Switch, Table, Tabs, TabPane, Tag, message, theme } from 'ant-design-vue';
import { CrudDetailDescriptions, CrudNoticeAlert, Page, buildCrudTableLocale } from '@vben/common-ui';
import { monitorApiService, type MonitorApi } from '../api';
import { buildTableScrollX } from '#/utils/table';

defineOptions({ name: 'PlatformMonitor' });

const activeTab = ref('overview');
const loading = ref(false);
const loadError = ref(false);
const autoRefresh = ref(false);
let timer: ReturnType<typeof setInterval> | null = null;
const { token } = theme.useToken();
const cpuGaugeRef = ref<EchartsUIType>();
const memoryGaugeRef = ref<EchartsUIType>();
const diskGaugeRef = ref<EchartsUIType>();
const { renderEcharts: renderCpuGauge } = useEcharts(cpuGaugeRef);
const { renderEcharts: renderMemoryGauge } = useEcharts(memoryGaugeRef);
const { renderEcharts: renderDiskGauge } = useEcharts(diskGaugeRef);

const snapshot = reactive<MonitorApi.Snapshot>({
  sampled_at: '',
  node: {},
  cpu: { usage_rate: null },
  memory: { usage_rate: null },
  disk: { usage_rate: null },
  environment: {},
  processes: { available: false, items: [] },
  warnings: [],
});
const about = reactive<MonitorApi.About>({});

function resetSnapshot() {
  // 失败响应不能继续展示上一轮采样，所有指标回到明确的未知状态。
  Object.assign(snapshot, {
    sampled_at: '',
    node: {},
    cpu: { usage_rate: null },
    memory: { usage_rate: null },
    disk: { usage_rate: null },
    environment: {},
    processes: { available: false, items: [] },
    warnings: [],
  });
}

function resetAbout() {
  Object.assign(about, {
    name: '',
    version: '',
    os: '',
    timezone: '',
    started_at: '',
    uptime_text: '',
    release_notes: [],
  });
}

const processColumns = [
  { title: '进程', key: 'name', width: 220 },
  { title: '状态', key: 'status', width: 110 },
  { title: '实例', key: 'instances', width: 100 },
  { title: '最近心跳', key: 'heartbeat', width: 180 },
  { title: '最近成功', key: 'success', width: 180 },
  { title: '最近错误', key: 'error' },
];
const processTableScroll = buildTableScrollX(processColumns, { minWidth: 900 });

function percent(value: unknown): number {
  const number = Number(value);
  return Number.isFinite(number) ? Math.max(0, Math.min(100, Number(number.toFixed(2)))) : 0;
}
function sampleMode(value?: string) {
  return value === 'measured' ? '精确采样' : value === 'estimated' || value === 'load_average' ? '近似计算' : value === 'procfs' ? '系统采样' : value === 'procfs_cached' ? '缓存采样' : value === 'filesystem' ? '系统采样' : '不可用';
}
function byteText(display: unknown, value: unknown): string {
  if (typeof display === 'string' && display.trim() !== '') return display;
  if (value === null || value === undefined || value === '') return '未知';
  const bytes = Number(value);
  if (!Number.isFinite(bytes) || bytes < 0) return '未知';
  const units = ['B', 'KB', 'MB', 'GB', 'TB'];
  let current = bytes;
  let index = 0;
  while (current >= 1024 && index < units.length - 1) { current /= 1024; index += 1; }
  return `${current.toFixed(index === 0 ? 0 : 2)} ${units[index]}`;
}
function diskScope(value?: string): string {
  return value === 'application' ? '运行目录所在卷' : value || '—';
}
type GaugeOption = Parameters<typeof renderCpuGauge>[0];
function gaugeOption(name: string, value: unknown): GaugeOption {
  const percentValue = percent(value);
  const colors = token.value;
  const color = percentValue >= 90 ? colors.colorError : percentValue >= 75 ? colors.colorWarning : colors.colorPrimary;
  return {
    backgroundColor: 'transparent',
    animation: true,
    tooltip: { formatter: `${name}：{c}%` },
    series: [{
      type: 'gauge',
      min: 0,
      max: 100,
      startAngle: 225,
      endAngle: -45,
      pointer: { show: true, length: '60%', width: 4, itemStyle: { color } },
      progress: { show: true, width: 12, roundCap: true, itemStyle: { color } },
      axisLine: { lineStyle: { width: 12, color: [[1, colors.colorFillSecondary]] } },
      axisTick: { show: true, distance: -16, length: 4, lineStyle: { color: colors.colorTextTertiary, width: 1 } },
      splitLine: { show: true, distance: -16, length: 8, lineStyle: { color: colors.colorTextTertiary, width: 2 } },
      title: { show: true, color: colors.colorTextSecondary, fontSize: 16, offsetCenter: [0, '28%'] },
      axisLabel: {
        show: true,
        distance: 28,
        color: colors.colorTextTertiary,
        fontSize: 12,
        formatter: (axisValue: number) => axisValue % 10 === 0 ? `${axisValue}` : '',
      },
      detail: { valueAnimation: true, formatter: '{value}', color: colors.colorText, fontSize: 34, offsetCenter: [0, '0%'] },
      data: [{ value: percentValue, name }],
    }],
  };
}
function renderGauges(): void {
  if (snapshot.cpu.usage_rate !== null && cpuGaugeRef.value) void renderCpuGauge(gaugeOption('CPU 使用率', snapshot.cpu.usage_rate));
  if (snapshot.memory.usage_rate !== null && memoryGaugeRef.value) void renderMemoryGauge(gaugeOption('内存使用率', snapshot.memory.usage_rate));
  if (snapshot.disk.usage_rate !== null && diskGaugeRef.value) void renderDiskGauge(gaugeOption('磁盘使用率', snapshot.disk.usage_rate));
}
function statusText(value?: string) {
  return ({ online: '在线', degraded: '降级', stale: '已过期', disabled: '已停用', unknown: '未知' } as Record<string, string>)[value || ''] || '未知';
}
function statusColor(value?: string) {
  return ({ online: 'success', degraded: 'warning', stale: 'error', disabled: 'default', unknown: 'warning' } as Record<string, string>)[value || ''] || 'default';
}
function warningMessage(): string {
  const labels: Record<string, string> = {
    cpu_unavailable: 'CPU 尚未完成可比采样',
    memory_unavailable: '内存指标暂不可用',
    service_memory_unavailable: '服务进程内存指标暂不可用',
    disk_unavailable: '磁盘指标暂不可用',
    process_health_unavailable: '健康存储暂不可用，进程状态为未知',
  };
  const items = (snapshot.warnings || []).map(item => labels[item] || item);
  if (loadError.value) items.unshift('部分监控接口请求失败');
  return items.length > 0 ? `${items.join('；')}。无法确认的指标以“未知”显示。` : '部分运行信息暂不可用，当前无法确认的指标以“未知”显示。';
}
function apply<T extends object>(target: T, value: Partial<T> | null | undefined) {
  if (value) Object.assign(target, value);
}

async function loadAll() {
  if (loading.value) return;
  loading.value = true;
  loadError.value = false;
  const results = await Promise.allSettled([monitorApiService.getSnapshot(), monitorApiService.getAbout()]);
  if (results[0].status === 'fulfilled') apply(snapshot, results[0].value);
  else resetSnapshot();
  if (results[1].status === 'fulfilled') apply(about, results[1].value);
  else resetAbout();
  loadError.value = results.some(result => result.status === 'rejected');
  if (loadError.value && results.every(result => result.status === 'rejected')) message.warning('服务监控暂时无法读取，请稍后重试。');
  loading.value = false;
}
function updateTimer() {
  if (timer) { clearInterval(timer); timer = null; }
  if (autoRefresh.value) timer = setInterval(() => void loadAll(), 30_000);
}
watch(autoRefresh, updateTimer);
watch([
  loading,
  () => token.value.colorPrimary,
  () => snapshot.cpu.usage_rate,
  () => snapshot.memory.usage_rate,
  () => snapshot.disk.usage_rate,
], () => {
  if (loading.value) return;
  void nextTick(renderGauges);
}, { flush: 'post' });
onMounted(() => void loadAll());
onBeforeUnmount(() => { if (timer) clearInterval(timer); });
</script>

<style scoped>
.monitor-page {
  min-width: 0;
}

.monitor-resource-card {
  min-width: 0;
  margin-bottom: 0;
}

.monitor-resource-card :deep(.ant-card-body) {
  padding: 24px;
}

.monitor-resource-layout {
  display: grid;
  grid-template-columns: minmax(0, 1fr) 390px;
  align-items: center;
  gap: 28px;
  min-width: 0;
}

.monitor-resource-details {
  min-width: 0;
}

.monitor-resource-details :deep(.ant-descriptions-item-label) {
  width: 150px;
}

.monitor-resource-gauge {
  display: flex;
  min-height: 350px;
  align-items: center;
  justify-content: center;
  overflow: hidden;
}

.monitor-gauge-empty {
  display: flex;
  width: 300px;
  height: 300px;
  align-items: center;
  justify-content: center;
  border: 1px dashed var(--ant-colorBorderSecondary);
  border-radius: 50%;
  color: var(--ant-colorTextTertiary);
}

@media (max-width: 1100px) {
  .monitor-resource-layout {
    grid-template-columns: minmax(0, 1fr) 320px;
  }

  .monitor-resource-gauge :deep(div) {
    max-width: 320px;
    max-height: 320px;
  }
}

@media (max-width: 768px) {
  .monitor-resource-layout {
    grid-template-columns: minmax(0, 1fr);
  }

  .monitor-resource-gauge {
    min-height: 300px;
  }

  .monitor-resource-details :deep(.ant-descriptions-item-label) {
    width: 110px;
  }
}
</style>
