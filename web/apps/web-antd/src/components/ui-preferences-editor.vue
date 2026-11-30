<template>
  <Card class="ui-preferences-editor" size="small" title="默认界面样式">
    <Alert
      class="mb-4"
      message="这里设置登录后默认样式；用户仍可在右上角偏好设置中保存个人覆盖。"
      show-icon
      type="info"
    />

    <Row :gutter="[16, 0]">
      <Col :md="12" :span="24">
        <FormItem label="布局模式">
          <Select aria-label="布局模式" v-model:value="local.app.layout" class="w-full">
            <SelectOption v-for="item in layoutOptions" :key="item.value" :value="item.value">{{ item.label }}</SelectOption>
          </Select>
        </FormItem>
      </Col>
      <Col :md="12" :span="24">
        <FormItem label="登录页布局">
          <Select aria-label="登录页布局" v-model:value="local.app.authPageLayout" class="w-full">
            <SelectOption v-for="item in authLayoutOptions" :key="item.value" :value="item.value">{{ item.label }}</SelectOption>
          </Select>
        </FormItem>
      </Col>
      <Col :md="12" :span="24">
        <FormItem label="主题模式">
          <Select aria-label="主题模式" :value="local.theme.mode" class="w-full" @update:value="value => { local.theme.mode = value; selectTheme(local.theme.builtinType); }">
            <SelectOption value="light">浅色</SelectOption>
            <SelectOption value="dark">深色</SelectOption>
            <SelectOption value="auto">跟随系统</SelectOption>
          </Select>
        </FormItem>
      </Col>
      <Col :md="12" :span="24">
        <FormItem label="内置主题">
          <Select aria-label="内置主题" :value="local.theme.builtinType" class="w-full" @update:value="selectTheme">
            <SelectOption v-for="item in themeOptions" :key="item.value" :value="item.value">{{ item.label }}</SelectOption>
          </Select>
        </FormItem>
      </Col>
      <Col :md="12" :span="24">
        <FormItem label="主题色" :name="['ui_preferences', 'theme', 'colorPrimary']" :rules="[{ validator: validateColor, trigger: 'blur' }]">
          <Input aria-label="主题色" v-model:value="local.theme.colorPrimary" :maxlength="80" placeholder="例如 #1677ff 或 hsl(212 100% 45%)" @change="local.theme.builtinType = 'custom'" />
        </FormItem>
      </Col>
      <Col :md="12" :span="24">
        <FormItem label="导航风格">
          <Select aria-label="导航风格" v-model:value="local.navigation.styleType" class="w-full">
            <SelectOption value="rounded">圆润</SelectOption>
            <SelectOption value="plain">朴素</SelectOption>
          </Select>
        </FormItem>
      </Col>
      <Col :md="12" :span="24">
        <FormItem label="标签栏风格">
          <Select aria-label="标签栏风格" v-model:value="local.tabbar.styleType" class="w-full">
            <SelectOption value="chrome">Chrome</SelectOption>
            <SelectOption value="card">卡片</SelectOption>
            <SelectOption value="brisk">轻快</SelectOption>
            <SelectOption value="plain">朴素</SelectOption>
          </Select>
        </FormItem>
      </Col>
      <Col :md="8" :span="24"><FormItem label="折叠侧边栏"><Switch aria-label="折叠侧边栏" v-model:checked="local.sidebar.collapsed" /></FormItem></Col>
      <Col :md="8" :span="24"><FormItem label="显示多标签页"><Switch aria-label="显示多标签页" v-model:checked="local.tabbar.enable" /></FormItem></Col>
      <Col :md="8" :span="24"><FormItem label="显示后台页脚"><Switch aria-label="显示后台页脚" v-model:checked="local.footer.enable" /></FormItem></Col>
      <Col :md="8" :span="24"><FormItem label="灰色模式"><Switch aria-label="灰色模式" v-model:checked="local.app.colorGrayMode" /></FormItem></Col>
      <Col :md="8" :span="24"><FormItem label="色弱模式"><Switch aria-label="色弱模式" v-model:checked="local.app.colorWeakMode" /></FormItem></Col>
      <Col :md="8" :span="24"><FormItem label="页面切换动画"><Switch aria-label="页面切换动画" v-model:checked="local.transition.enable" /></FormItem></Col>
      <Col :span="24">
        <Space wrap>
          <Tag color="processing">布局：{{ layoutLabel }}</Tag>
          <Tag color="success">主题：{{ themeLabel }}</Tag>
          <Tag>菜单：{{ local.navigation.styleType === 'rounded' ? '圆润' : '朴素' }}</Tag>
        </Space>
      </Col>
    </Row>
    <Collapse class="mt-4">
      <CollapsePanel key="layout" header="布局与导航">
        <Row :gutter="[16, 0]">
          <Col :md="12" :span="24"><FormItem label="内容宽度"><Select aria-label="内容宽度" v-model:value="local.app.contentCompact" :options="[{label: '自适应', value: 'wide'}, {label: '定宽居中', value: 'compact'}]" /></FormItem></Col>
          <Col :md="12" :span="24"><FormItem label="侧栏宽度（px）"><InputNumber aria-label="侧栏宽度（px）" v-model:value="local.sidebar.width" :min="160" :max="320" :precision="0" class="w-full" /></FormItem></Col>
          <Col :md="12" :span="24"><FormItem label="页头模式"><Select aria-label="页头模式" v-model:value="local.header.mode" :options="[{label: '固定', value: 'fixed'}, {label: '静态', value: 'static'}, {label: '自动隐藏', value: 'auto'}, {label: '滚动隐藏', value: 'auto-scroll'}]" /></FormItem></Col>
          <Col :md="12" :span="24"><FormItem label="顶部菜单对齐"><Select aria-label="顶部菜单对齐" v-model:value="local.header.menuAlign" :options="[{label: '居左', value: 'start'}, {label: '居中', value: 'center'}, {label: '居右', value: 'end'}]" /></FormItem></Col>
          <Col :md="12" :span="24"><FormItem label="面包屑风格"><Select aria-label="面包屑风格" v-model:value="local.breadcrumb.styleType" :options="[{label: '默认', value: 'normal'}, {label: '背景', value: 'background'}]" /></FormItem></Col>
          <Col :md="12" :span="24"><FormItem label="页面动画"><Select aria-label="页面动画" v-model:value="local.transition.name" :options="[{label: '淡入', value: 'fade'}, {label: '滑入', value: 'fade-slide'}, {label: '向上', value: 'fade-up'}, {label: '向下', value: 'fade-down'}]" /></FormItem></Col>
          <Col :md="12" :span="24"><FormItem label="基础字号（px）"><InputNumber aria-label="基础字号（px）" v-model:value="local.theme.fontSize" :min="15" :max="22" :precision="0" class="w-full" /></FormItem></Col>
          <Col :md="12" :span="24"><FormItem label="圆角（rem）"><Select aria-label="圆角（rem）" v-model:value="local.theme.radius" :options="['0', '0.25', '0.5', '0.75', '1'].map(value => ({label: value, value}))" /></FormItem></Col>
        </Row>
        <Alert message="顶部菜单对齐仅影响顶部导航；分割菜单仅影响混合导航。关闭页脚不影响登录页版权。" type="info" show-icon />
      </CollapsePanel>
      <CollapsePanel key="components" header="界面部件">
        <Row :gutter="[16, 0]">
          <Col v-for="item in componentSwitches" :key="`${item.group}.${item.key}`" :md="12" :span="24">
            <FormItem :label="item.label"><Switch :aria-label="item.label" :checked="Boolean(local[item.group][item.key])" @update:checked="value => local[item.group][item.key] = value" /></FormItem>
          </Col>
        </Row>
      </CollapsePanel>
    </Collapse>
  </Card>
</template>

<script setup lang="ts">
import { computed, reactive, watch } from 'vue';
import { Alert, Card, Col, Collapse, CollapsePanel, FormItem, Input, InputNumber, Row, Select, SelectOption, Space, Switch, Tag } from 'ant-design-vue';
import { BUILT_IN_THEME_PRESETS, preferencesManager } from '@vben/preferences';
import { isValidColor } from '@vben/utils';
import { usePreferredDark } from '@vueuse/core';

// 只维护本页可编辑字段，缺省值取自 Vben，保存和回填以服务端白名单为准。
type UiPreferencesValue = { [key: string]: any };
const props = withDefaults(defineProps<{ modelValue?: UiPreferencesValue }>(), { modelValue: undefined });
const emit = defineEmits<{ (event: 'update:modelValue', value: UiPreferencesValue): void }>();
const builtin = preferencesManager.getInitialPreferences();
const fields = {
  app: ['layout', 'authPageLayout', 'contentCompact', 'colorGrayMode', 'colorWeakMode'],
  breadcrumb: ['enable', 'hideOnlyOne', 'showHome', 'showIcon', 'styleType'],
  footer: ['enable', 'fixed'],
  header: ['enable', 'menuAlign', 'mode'],
  navigation: ['accordion', 'split', 'styleType'],
  sidebar: ['collapsed', 'collapsedButton', 'enable', 'expandOnHover', 'fixedButton', 'width'],
  tabbar: ['draggable', 'enable', 'persist', 'showIcon', 'styleType'],
  theme: ['builtinType', 'colorPrimary', 'fontSize', 'mode', 'radius', 'semiDarkHeader', 'semiDarkSidebar'],
  transition: ['enable', 'name', 'progress'],
  widget: ['fullscreen', 'globalSearch', 'languageToggle', 'lockScreen', 'notification', 'refresh', 'sidebarToggle', 'themeToggle'],
} as const;
const defaults: UiPreferencesValue = Object.fromEntries(Object.entries(fields).map(([group, keys]) => [
  group, Object.fromEntries(keys.map(key => [key, (builtin as any)[group][key]])),
]));

const local = reactive<UiPreferencesValue>(clone(defaults));
const preferredDark = usePreferredDark();

const layoutOptions = [
  { label: '侧边栏导航', value: 'sidebar-nav' },
  { label: '顶部导航', value: 'header-nav' },
  { label: '混合导航', value: 'mixed-nav' },
  { label: '全宽内容', value: 'full-content' },
];
const authLayoutOptions = [
  { label: '左侧面板', value: 'panel-left' },
  { label: '居中面板', value: 'panel-center' },
  { label: '右侧面板', value: 'panel-right' },
];
const themeNames: Record<string, string> = {
  default: '默认蓝', violet: '紫色', pink: '粉色', yellow: '黄色', 'sky-blue': '天蓝', green: '绿色',
  zinc: '锌灰', 'deep-green': '深绿', 'deep-blue': '深蓝', orange: '橙色', rose: '玫红',
  neutral: '中性灰', slate: '蓝灰', gray: '灰色', custom: '自定义',
};
const themeOptions = BUILT_IN_THEME_PRESETS.map(item => ({ label: themeNames[item.type] || item.type, value: item.type }));
const componentSwitches = [
  ['header', 'enable', '显示页头'], ['footer', 'fixed', '固定页脚'],
  ['breadcrumb', 'enable', '显示面包屑'], ['breadcrumb', 'hideOnlyOne', '单项面包屑隐藏'],
  ['breadcrumb', 'showHome', '面包屑显示首页'], ['breadcrumb', 'showIcon', '面包屑显示图标'],
  ['navigation', 'accordion', '菜单手风琴模式'], ['navigation', 'split', '分割混合导航菜单'],
  ['sidebar', 'enable', '显示侧边栏'], ['sidebar', 'collapsedButton', '显示侧栏折叠按钮'],
  ['sidebar', 'expandOnHover', '悬浮展开侧栏'], ['sidebar', 'fixedButton', '显示侧栏固定按钮'],
  ['tabbar', 'draggable', '标签页允许拖拽'], ['tabbar', 'persist', '刷新保留标签页'], ['tabbar', 'showIcon', '标签页显示图标'],
  ['theme', 'semiDarkHeader', '浅色时使用深色页头'], ['theme', 'semiDarkSidebar', '浅色时使用深色侧栏'],
  ['transition', 'progress', '显示顶部加载进度'],
  ['widget', 'fullscreen', '显示全屏按钮'], ['widget', 'globalSearch', '显示全局搜索'],
  ['widget', 'languageToggle', '显示语言切换'], ['widget', 'lockScreen', '显示锁屏按钮'],
  ['widget', 'notification', '显示通知按钮'], ['widget', 'refresh', '显示刷新按钮'],
  ['widget', 'sidebarToggle', '显示导航切换'], ['widget', 'themeToggle', '显示主题切换'],
].map(([group, key, label]) => ({group: group!, key: key!, label: label!}));

function selectTheme(value: unknown) {
  if (typeof value !== 'string') return;
  local.theme!.builtinType = value;
  const preset = BUILT_IN_THEME_PRESETS.find(item => item.type === value);
  if (!preset || value === 'custom') return;
  // 沿用 Vben 预设的深浅色主色；模式变化不能覆盖用户手工配置的自定义颜色。
  const isDark = local.theme.mode === 'dark' || (local.theme.mode === 'auto' && preferredDark.value);
  local.theme.colorPrimary = (isDark ? preset.darkPrimaryColor || preset.primaryColor : preset.primaryColor) || preset.color;
}

watch(preferredDark, () => {
  if (local.theme.mode === 'auto') selectTheme(local.theme.builtinType);
});

async function validateColor(_rule: unknown, value: unknown) {
  // 同时校验浏览器语法与 Vben 色值解析能力，避免保存后回退或渲染为黑色。
  if (typeof value !== 'string' || !/^(?:#[0-9a-f]{3}(?:[0-9a-f]{3})?|(?:rgb|hsl)a?\([\d.,%\s\/+-]+\))$/i.test(value.trim()) || !CSS.supports('color', value) || !isValidColor(value)) {
    throw new Error('请输入有效的 3/6 位十六进制或数值 rgb/hsl 颜色');
  }
}

const layoutLabel = computed(() => layoutOptions.find((item) => item.value === local.app.layout)?.label || local.app.layout);
const themeLabel = computed(() => themeOptions.find((item) => item.value === local.theme.builtinType)?.label || local.theme.builtinType);

watch(
  () => props.modelValue,
  (value) => {
    const next = merge(defaults, value || {});
    // 父表单回填相同值时不重建嵌套对象，避免双向深度监听循环触发。
    if (JSON.stringify(next) !== JSON.stringify(local)) Object.assign(local, next);
  },
  { deep: true, immediate: true },
);
watch(local, (value) => {
  if (JSON.stringify(value) !== JSON.stringify(merge(defaults, props.modelValue || {}))) {
    emit('update:modelValue', clone(value));
  }
}, { deep: true });

function merge<T extends Record<string, any>>(base: T, value: Partial<T>): T {
  const result: Record<string, any> = { ...base };
  for (const [key, current] of Object.entries(value || {})) {
    result[key] = current && typeof current === 'object' && !Array.isArray(current)
      ? merge(result[key] || {}, current)
      : current;
  }
  return result as T;
}

function clone<T>(value: T): T {
  return JSON.parse(JSON.stringify(value)) as T;
}
</script>

<style scoped>
.ui-preferences-editor :deep(.ant-form-item) { margin-bottom: 16px; }
.ui-preferences-editor :deep(.ant-switch) { margin-top: 4px; }
</style>
