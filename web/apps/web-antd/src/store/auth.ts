import { reloadForChangedIdentity } from '#/utils/client-identity';
import type { Recordable, UserInfo } from '@vben/types';

import { ref } from 'vue';
import { useRouter } from 'vue-router';

import { resetAllStores, useAccessStore, useTabbarStore, useUserStore } from '@vben/stores';

import { message, notification } from 'ant-design-vue';
import { defineStore } from 'pinia';

import {
  coreAuthApiService,
  coreUserApiService,
  clearAuthToken,
  getAuthEntry,
  getAuthEntryByRoutePath,
  getAuthHomePath,
  getAuthLoginPath,
  isAuthLoginPath,
} from '#/api';
import { sanitizeErrorForLog } from '#/api/utils';
import { $t } from '#/locales';
import { applySavedUiPreferences } from '#/preferences/user-preferences';

export const useAuthStore = defineStore('auth', () => {
  const accessStore = useAccessStore();
  const tabbarStore = useTabbarStore();
  const userStore = useUserStore();
  const router = useRouter();

  const loginLoading = ref(false);

  /**
   * 异步处理登录操作
   * Asynchronously handle the login process
   * @param params 登录表单数据
   */
  async function authLogin(
    params: Recordable<any>,
    onSuccess?: () => Promise<void> | void,
  ) {
    let userInfo: null | UserInfo = null;
    try {
      loginLoading.value = true;
      const loginResult = await coreAuthApiService.login(params);
      userInfo = await completeLogin(loginResult, onSuccess);
    } catch (error: any) {
      console.error('Login error:', sanitizeErrorForLog(error));
    } finally {
      loginLoading.value = false;
    }

    return {
      userInfo,
    };
  }

  /**
   * 平台代登录只交换一次性交接凭据，后续登录态仍按业务入口独立保存。
   */
  async function impersonateLogin(credential: string, onSuccess?: () => Promise<void> | void) {
    let userInfo: null | UserInfo = null;
    try {
      loginLoading.value = true;
      userInfo = await completeLogin(await coreAuthApiService.impersonate(credential), onSuccess);
    } catch (error: any) {
      console.error('Impersonation login error:', sanitizeErrorForLog(error));
    } finally {
      loginLoading.value = false;
    }

    return { userInfo };
  }

  async function socialLogin(
    params: { provider: string; product_type: string; code: string; state: string; redirect?: string },
    onSuccess?: () => Promise<void> | void,
    options: { rethrow?: boolean } = {},
  ) {
    let userInfo: null | UserInfo = null;
    try {
      loginLoading.value = true;
      userInfo = await completeLogin(await coreAuthApiService.socialLogin(params), onSuccess);
    } catch (error: any) {
      console.error('Social login error:', sanitizeErrorForLog(error));
      if (options.rethrow) throw error;
    } finally {
      loginLoading.value = false;
    }
    return { userInfo };
  }

  async function completeLogin(loginResult: any, onSuccess?: () => Promise<void> | void): Promise<null | UserInfo> {
    const token = loginResult?.token;
    if (!token) {
      return null;
    }

    accessStore.setAccessToken(token);
    // 新身份在独立缓存空间初始化，避免先把目标用户资料写入旧身份缓存。
    const redirectQuery = router.currentRoute.value.query.redirect;
    let redirect = String(Array.isArray(redirectQuery) ? redirectQuery[0] || '' : redirectQuery || '');
    try { redirect = decodeURIComponent(redirect); } catch { redirect = ''; }
    const redirectPath = redirect.split(/[?#]/)[0] || '';
    const target = redirect.startsWith('/') && !redirect.startsWith('//')
      && !isAuthLoginPath(redirectPath) && getAuthEntryByRoutePath(redirectPath) === getAuthEntry()
      ? redirect : getAuthHomePath();
    if (reloadForChangedIdentity(target)) return null;
    // 多认证入口共用前端壳，但菜单和路由必须按当前入口重新生成；
    // 否则入口切换时会沿用内存中的上一套菜单，出现跨入口菜单污染。
    accessStore.setAccessMenus([]);
    accessStore.setAccessRoutes([]);
    accessStore.setAccessCodes([]);
    accessStore.setIsAccessChecked(false);
    // 登录入口或账号切换后，历史标签页可能仍指向上一身份有权访问的页面；
    // 这里和权限路由一起重置，避免新身份看到不可用标签后再被访问拒绝。
    tabbarStore.$reset();

    const userInfo = await fetchUserInfo();
    const accessCodes = await coreAuthApiService.getAccessCodes();
    userStore.setUserInfo(userInfo);
    accessStore.setAccessCodes(Array.isArray(accessCodes) ? accessCodes : []);

    if (accessStore.loginExpired) {
      accessStore.setLoginExpired(false);
    } else {
      onSuccess
        ? await onSuccess()
        : await router.push(target);
    }

    if (userInfo?.realName) {
      notification.success({
        description: `${$t('authentication.loginSuccessDesc')}:${userInfo.realName}`,
        duration: 3,
        message: $t('authentication.loginSuccess'),
      });
    }

    return userInfo;
  }

  async function logout(redirect: boolean = true) {
    const loginPath = getAuthLoginPath();
    const currentRoute = router.currentRoute.value;
    const shouldCarryRedirect = redirect
      && currentRoute.path !== loginPath
      && !isAuthLoginPath(currentRoute.path)
      && currentRoute.path !== '/';
    const impersonated = Boolean((userStore.userInfo as any)?.impersonated);
    try {
      if (impersonated) await coreAuthApiService.logout();
      else await Promise.race([
        coreAuthApiService.logout(),
        new Promise((resolve) => setTimeout(resolve, 2000)),
      ]);
    } catch (error) {
      if (impersonated) { message.error('退出代登录未完成，请重试'); throw error; }
    }
    clearAuthToken();
    resetAllStores();
    accessStore.setLoginExpired(false);

    if (reloadForChangedIdentity(loginPath)) return;

    // 回登录页带上当前路由地址
    await router.replace({
      path: loginPath,
      query: shouldCarryRedirect
        ? {
            // 登录页和认证页不能再次作为 redirect 目标，否则入口切换或登录失效时会形成多层嵌套跳转参数。
            redirect: encodeURIComponent(currentRoute.fullPath),
          }
        : {},
    });
  }

  async function fetchUserInfo() {
    let userInfo: null | UserInfo = null;

    const maxRetries = 3;

    for (let attempt = 1; attempt <= maxRetries; attempt += 1) {
      try {
        userInfo = await coreUserApiService.getUserInfo();
        if (userInfo) {
          userStore.setUserInfo(userInfo);
          await applySavedUiPreferences(userInfo);
          return userInfo;
        }

        throw new Error('获取用户信息响应为空');
      } catch (error: any) {
        const responseData = error?.response?.data;
        const status = Number(responseData?.code ?? error?.response?.status);
        const hasBusinessResponse = responseData && typeof responseData === 'object' && 'code' in responseData;
        const errorText = `${error?.code ?? ''} ${error?.message ?? ''} ${error?.toString?.() ?? ''}`;
        const isTransientFailure = error?.code === 'ECONNABORTED'
          || error?.code === 'ERR_NETWORK'
          || errorText.includes('Network Error')
          || errorText.includes('timeout');
        // Token/权限失败和后端标准业务响应不会因为重试而恢复，立即交给路由守卫做登录态收敛；
        // 只对网络抖动或超时保留短重试，避免 Project profile 401 连续弹出同一条错误。
        const shouldRetry = status !== 401 && status !== 403 && !hasBusinessResponse && isTransientFailure;
        if (!shouldRetry || attempt >= maxRetries) {
          console.warn('获取用户信息失败，不再重试:', sanitizeErrorForLog(error));
          throw error;
        }

        console.warn(`获取用户信息失败，重试 ${attempt}/${maxRetries}:`, sanitizeErrorForLog(error));
        await new Promise(resolve => setTimeout(resolve, 100));
      }
    }

    throw new Error('获取用户信息失败，请重新登录');
  }

  function $reset() {
    loginLoading.value = false;
  }

  return {
    $reset,
    authLogin,
    impersonateLogin,
    socialLogin,
    fetchUserInfo,
    loginLoading,
    logout,
  };
});
