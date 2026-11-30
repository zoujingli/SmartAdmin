import type { RouteRecordRaw } from 'vue-router';

const routes: RouteRecordRaw[] = [
  {
    name: 'SystemRecoveryLayout', path: '/system/recovery', component: () => import('#/layouts/basic.vue'),
    meta: { requireAuth: true, hideInMenu: true, title: '系统管理' },
    children: [
      { name: 'SystemRecoveryHome', path: '', component: () => import('./dashboard/index.vue'), meta: { requireAuth: true, title: '系统工作台' } },
      { name: 'SystemRecoverySetting', path: 'setting', component: () => import('./setting/index.vue'), meta: { requireAuth: true, requiredPermission: 'system.setting.index', title: '系统配置' } },
    ],
  },
  {
    name: 'SystemAuthentication',
    path: '/system/login',
    component: () => import('#/layouts/auth.vue'),
    meta: { hideInTab: true, title: '系统登录' },
    children: [
      {
        name: 'SystemLogin',
        path: '',
        component: () => import('./login/index.vue'),
        meta: { title: '系统登录' },
      },
      {
        name: 'SystemSocialCallback',
        path: '/system/social/callback',
        component: () => import('./login/social-callback.vue'),
        meta: { title: '第三方登录', hideInTab: true },
      },
    ],
  },
];

export default routes;
