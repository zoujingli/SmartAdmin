import path from 'node:path';
import { fileURLToPath } from 'node:url';

import vue from '@vitejs/plugin-vue';
import { defineConfig } from 'vitest/config';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const projectRoot = path.resolve(__dirname, '..');

export default defineConfig({
  plugins: [vue()],
  resolve: {
    alias: {
      '#': path.resolve(__dirname, 'apps/web-antd/src'),
      // 插件页面位于 web 外，组件用例沿用主应用的单份 Vue 和 UI 依赖。
      'vue': path.resolve(__dirname, 'node_modules/vue'),
      '@vue/test-utils': path.resolve(__dirname, 'node_modules/@vue/test-utils'),
      'ant-design-vue': path.resolve(__dirname, 'apps/web-antd/node_modules/ant-design-vue'),
      'vue-router': path.resolve(__dirname, 'apps/web-antd/node_modules/vue-router'),
      '@plugin': path.resolve(projectRoot, 'plugin'),
      '@vben/access': path.resolve(__dirname, 'packages/effects/access/src/index.ts'),
      '@vben/stores': path.resolve(__dirname, 'packages/stores/src/index.ts'),
      '@vben/common-ui': path.resolve(__dirname, 'packages/effects/common-ui/src/index.ts'),
      '@vben/plugins/echarts': path.resolve(
        __dirname,
        'packages/effects/plugins/src/echarts/index.ts',
      ),
      // 页面单测不加载 web-antd 的 Vite 插件，给认证请求模块提供空的插件入口。
      'virtual:smart-plugin-auth-entries': path.resolve(
        __dirname,
        'test-stubs/smart-plugin-auth-entries.ts',
      ),
    },
  },
  server: {
    fs: {
      allow: [projectRoot],
    },
  },
  test: {
    environment: 'happy-dom',
    include: [
      '**/*.{test,spec}.?(c|m)[jt]s?(x)',
      '../plugin/*/stc/view/**/*.{test,spec}.?(c|m)[jt]s?(x)',
    ],
    setupFiles: ['./vitest.setup.ts'],
  },
});
