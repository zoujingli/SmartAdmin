import type { RouteRecordRaw } from 'vue-router';

const routes: RouteRecordRaw[] = [
  {
    name: 'PlatformAuthentication',
    path: '/platform/login',
    component: () => import('#/layouts/auth.vue'),
    meta: {
      hideInTab: true,
      title: '平台登录',
    },
    children: [
      {
        name: 'PlatformLogin',
        path: '',
        component: () => import('#/views/_core/authentication/login.vue'),
        meta: {
          title: '平台登录',
        },
      },
    ],
  },
  {
    name: 'PlatformNoticeLayout',
    path: '/platform/notice',
    component: () => import('#/layouts/basic.vue'),
    // 固定通知入口也使用公共壳；只有收件权限的用户无需依赖管理菜单才能进入。
    children: [{
      name: 'PlatformNoticeInbox', path: '', component: () => import('./notice/index.vue'),
      meta: { hideInMenu: true, requireAuth: true, title: '通知中心' },
    }],
    meta: {
      hideInBreadcrumb: true,
      hideInMenu: true,
      requireAuth: true,
      title: '通知中心',
    },
  },
];

export default routes;
