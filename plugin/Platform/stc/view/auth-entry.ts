import type { RouteRecordStringComponent } from '@vben/types';

const menus: RouteRecordStringComponent[] = [];

/**
 * Platform 提供独立控制端认证入口，web 壳只负责扫描和消费。
 */
export default {
  authBase: '/platform/auth',
  default: false,
  entry: 'platform',
  fileListPath: '/platform/file/index',
  homePath: '/platform/notice',
  loginPath: '/platform/login',
  menus,
  name: '平台管理',
  passwordPurposes: {
    authChangeNew: 'platform.auth.password.new_password',
    authChangeOld: 'platform.auth.password.old_password',
    authLogin: 'platform.auth.login.password',
    userCreate: 'platform.user.create.password',
    userReset: 'platform.user.reset_password.password',
    userUpdate: 'platform.user.update.password',
  },
  permissionPrefixes: ['platform.'],
  profilePath: '/account/profile',
  routePrefixes: ['/platform', '/account/profile'],
  userModel: 'Platform\\Model\\PlatformUser',
  userModelIncludes: ['PlatformUser'],
};
