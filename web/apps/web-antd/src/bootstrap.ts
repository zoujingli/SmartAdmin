import { createApp, watchEffect } from 'vue';

import { setupPlugins } from 'virtual:smart-plugin-setups';

import { registerAccessDirective } from '@vben/access';
import { registerLoadingDirective } from '@vben/common-ui/es/loading';
import { preferences } from '@vben/preferences';
import { initStores } from '@vben/stores';
import '@vben/styles';
import '@vben/styles/antd';

import { useTitle } from '@vueuse/core';

import { activateAuthEntry, coreAuthApiService, getAuthEntryByRoutePath, getDefaultAuthEntry, getLoginEntryByPath } from '#/api';
import { $t, setupI18n } from '#/locales';
import { applyUiMetaPreferences } from '#/preferences/user-preferences';

import { initComponentAdapter } from './adapter/component';
import { initSetupVbenForm } from './adapter/form';
import App from './app.vue';
import { router } from './router';
import { isProjectFlowProgressDemoRoute } from './router/guard-routes';
import { installChunkRecovery } from './utils/chunk-recovery';
import './styles/crud-interactions.css';

async function bootstrap(namespace: string) {
  // 初始化组件适配器
  await initComponentAdapter();

  // 初始化表单组件
  await initSetupVbenForm();

  // // 设置弹窗的默认配置
  // setDefaultModalProps({
  //   fullscreenButton: false,
  // });
  // // 设置抽屉的默认配置
  // setDefaultDrawerProps({
  //   zIndex: 1020,
  // });

  const app = createApp(App);

  // 注册v-loading指令
  registerLoadingDirective(app, {
    loading: 'loading', // 在这里可以自定义指令名称，也可以明确提供false表示不注册这个指令
    spinning: 'spinning',
  });

  // 国际化 i18n 配置
  await setupI18n(app);

  // 配置 pinia-tore
  await initStores(app, { namespace });

  // 插件运行期能力必须先注册，再读取登录品牌、菜单、上传和通知等 provider。
  await setupPlugins({ app, namespace, router });
  const bootTarget = window.location.hash.replace(/^#/, '') || `${window.location.pathname}${window.location.search}`;
  const bootRoute = router.resolve(bootTarget);
  const bootPath = bootRoute.path;
  const isFlowProgressDemo = isProjectFlowProgressDemoRoute(bootRoute);
  activateAuthEntry(
    isFlowProgressDemo
      ? getDefaultAuthEntry().entry
      : getLoginEntryByPath(bootPath) || getAuthEntryByRoutePath(bootPath) || getDefaultAuthEntry().entry,
  );

  if (!isFlowProgressDemo) {
    try {
      applyUiMetaPreferences(await coreAuthApiService.getUiMeta());
    } catch {
      // 登录前读取后台品牌配置失败时，继续使用内置品牌配置兜底。
    }
  }

  // 安装权限指令
  registerAccessDirective(app);

  // 初始化 tippy
  const { initTippy } = await import('@vben/common-ui/es/tippy');
  initTippy(app);

  // 配置路由及路由守卫
  app.use(router);
  installChunkRecovery(router, namespace);

  // 配置Motion插件
  const { MotionPlugin } = await import('@vben/plugins/motion');
  app.use(MotionPlugin);

  // 动态更新标题
  watchEffect(() => {
    if (preferences.app.dynamicTitle) {
      const routeTitle = router.currentRoute.value.meta?.title;
      const pageTitle = (routeTitle ? `${$t(routeTitle)} - ` : '') + preferences.app.name;
      useTitle(pageTitle);
    }
  });

  app.mount('#app');
}

export { bootstrap };
