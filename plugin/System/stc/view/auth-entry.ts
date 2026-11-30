import type { RouteRecordStringComponent } from '@vben/types';

const menus: RouteRecordStringComponent[] = [];

/** 系统端是默认认证入口；客户由域名、路径或 X-Tenant-Code 解析。 */
export default {
  authBase: '/system/auth',
  default: true,
  entry: 'system',
  fileListPath: '/system/file/index',
  homePath: '/system/recovery',
  loginPath: '/system/login',
  menus,
  name: '系统管理',
  passwordPurposes: {
    authChangeNew: 'system.auth.password.new_password',
    authChangeOld: 'system.auth.password.old_password',
    authLogin: 'system.auth.login.password',
    userCreate: 'system.user.create.password',
    userReset: 'system.user.reset_password.password',
    userUpdate: 'system.user.update.password',
  },
  permissionPrefixes: ['system.', 'project.', 'smart.'],
  profilePath: '/system/profile',
  routePrefixes: ['/system', '/project', '/smart', '/agent'],
  userModel: 'System\\Model\\SystemUser',
  userModelIncludes: ['SystemUser'],
};
