import type { SupportedLanguagesType } from '@vben/locales';
import type { Preferences } from '@vben/preferences';
import type { DeepPartial, UserInfo } from '@vben/types';
import type { AuthApi } from '#/api';

import { reactive, readonly } from 'vue';

import { loadLocaleMessages } from '@vben/locales';
import {
  preferences,
  preferencesManager,
  resetPreferences,
  updatePreferences,
} from '@vben/preferences';
import { SUPPORT_LANGUAGES } from '@vben/constants';
import { useTimezoneStore } from '@vben/stores';

import { coreAuthApiService } from '#/api';

interface PreferenceSchema {
  [key: string]: PreferenceSchema | true;
}

type PersistableUiPreferences = DeepPartial<Preferences> & {
  timezone?: string;
};

interface RuntimeUiMetaState {
  appDescription: string;
  appVersion: string;
  loginDescription: string;
  loginTitle: string;
}

const runtimeUiMetaState = reactive<RuntimeUiMetaState>({
  appDescription: '',
  appVersion: '',
  loginDescription: '',
  loginTitle: '',
});

/**
 * 认证入口提供的运行期元信息，不写入用户偏好缓存。
 *
 * app_version 只用于 Logo 等品牌展示，避免和 app.name 混在一起后影响浏览器标题、
 * 本地偏好差异计算和用户可保存的界面配置。
 */
const runtimeUiMeta = readonly(runtimeUiMetaState);

const PERSISTABLE_UI_PREFERENCE_SCHEMA = {
  app: {
    locale: true,
    dynamicTitle: true,
    layout: true,
    authPageLayout: true,
    colorGrayMode: true,
    colorWeakMode: true,
    contentCompact: true,
    watermark: true,
    watermarkContent: true,
    enableStickyPreferencesNavigationBar: true,
    preferencesButtonPosition: true,
  },
  breadcrumb: {
    enable: true,
    hideOnlyOne: true,
    showHome: true,
    showIcon: true,
    styleType: true,
  },
  footer: {
    enable: true,
    fixed: true,
  },
  header: {
    enable: true,
    menuAlign: true,
    mode: true,
  },
  navigation: {
    accordion: true,
    split: true,
    styleType: true,
  },
  shortcutKeys: {
    enable: true,
    globalLockScreen: true,
    globalLogout: true,
    globalSearch: true,
  },
  sidebar: {
    autoActivateChild: true,
    collapsed: true,
    collapsedButton: true,
    collapsedShowTitle: true,
    enable: true,
    expandOnHover: true,
    fixedButton: true,
    width: true,
  },
  tabbar: {
    draggable: true,
    enable: true,
    maxCount: true,
    middleClickToClose: true,
    persist: true,
    showIcon: true,
    showMaximize: true,
    showMore: true,
    styleType: true,
    visitHistory: true,
    wheelable: true,
  },
  theme: {
    builtinType: true,
    colorPrimary: true,
    fontSize: true,
    mode: true,
    radius: true,
    semiDarkHeader: true,
    semiDarkSidebar: true,
  },
  transition: {
    enable: true,
    loading: true,
    name: true,
    progress: true,
  },
  widget: {
    fullscreen: true,
    globalSearch: true,
    languageToggle: true,
    lockScreen: true,
    notification: true,
    refresh: true,
    sidebarToggle: true,
    themeToggle: true,
  },
} as const satisfies PreferenceSchema;

const SUPPORTED_LOCALE_VALUES = new Set(
  SUPPORT_LANGUAGES.map((item) => item.value),
);

function isPlainObject(value: unknown): value is Record<string, unknown> {
  return Object.prototype.toString.call(value) === '[object Object]';
}

function sanitizeLeafValue(value: unknown, template: unknown) {
  switch (typeof template) {
    case 'boolean': {
      return typeof value === 'boolean' ? value : undefined;
    }
    case 'number': {
      return typeof value === 'number' && Number.isFinite(value)
        ? value
        : undefined;
    }
    case 'string': {
      return typeof value === 'string' ? value : undefined;
    }
    default: {
      return undefined;
    }
  }
}

function sanitizeBySchema(
  value: unknown,
  template: unknown,
  schema: PreferenceSchema,
): Record<string, unknown> | undefined {
  if (!isPlainObject(value) || !isPlainObject(template)) {
    return undefined;
  }

  const result: Record<string, unknown> = {};

  for (const [key, definition] of Object.entries(schema)) {
    const nextValue = value[key];
    if (nextValue === undefined) {
      continue;
    }

    const templateValue = template[key];
    if (definition === true) {
      const leafValue = sanitizeLeafValue(nextValue, templateValue);
      if (leafValue !== undefined) {
        result[key] = leafValue;
      }
      continue;
    }

    const nestedValue = sanitizeBySchema(nextValue, templateValue, definition);
    if (nestedValue && Object.keys(nestedValue).length > 0) {
      result[key] = nestedValue;
    }
  }

  return Object.keys(result).length > 0 ? result : undefined;
}

function sanitizeUiPreferences(value: unknown): PersistableUiPreferences {
  const initialPreferences = preferencesManager.getInitialPreferences();

  const sanitized = (sanitizeBySchema(
    value,
    initialPreferences,
    PERSISTABLE_UI_PREFERENCE_SCHEMA,
  ) ?? {}) as PersistableUiPreferences;

  // locale 会影响语言包动态加载，保存和回放时必须限定在已注册语言内。
  if (
    sanitized.app?.locale &&
    !SUPPORTED_LOCALE_VALUES.has(sanitized.app.locale)
  ) {
    delete sanitized.app.locale;
  }

  // Intl 在运行环境中校验 IANA 时区，避免非法账号数据进入 Day.js 时区设置。
  if (isPlainObject(value) && typeof value.timezone === 'string') {
    try {
      new Intl.DateTimeFormat('en-US', { timeZone: value.timezone });
      sanitized.timezone = value.timezone;
    } catch {
      // 无效时区按未配置处理，登录后保留当前浏览器时区。
    }
  }

  return sanitized;
}

function extractSavedUiPreferences(
  userInfo: null | UserInfo,
): PersistableUiPreferences {
  const extra = userInfo?.profile?.extra;
  if (!isPlainObject(extra)) {
    return {};
  }

  return sanitizeUiPreferences(extra.ui_preferences);
}

function buildPersistableUiPreferencesPayload(timezone: string): PersistableUiPreferences {
  // 保存完整个人白名单；内置默认值也可能覆盖客户配置，不能按内置值做差异后丢弃。
  return sanitizeUiPreferences({ ...preferences, timezone });
}

function normalizeMetaText(value: unknown): string {
  return typeof value === 'string' ? value.trim() : '';
}

function applyUiMetaPreferences(uiMeta: null | undefined | AuthApi.UiMeta) {
  if (!uiMeta) {
    return;
  }

  runtimeUiMetaState.appDescription = normalizeMetaText(uiMeta.app_description);
  runtimeUiMetaState.appVersion = normalizeMetaText(uiMeta.app_version);
  runtimeUiMetaState.loginDescription = normalizeMetaText(
    uiMeta.login_description,
  );
  runtimeUiMetaState.loginTitle = normalizeMetaText(uiMeta.login_title);

  const copyrightEnable = uiMeta.copyright?.enable ?? true;
  const serverPreferences = sanitizeUiPreferences(uiMeta.ui_preferences);
  const payload: DeepPartial<Preferences> = {
    ...serverPreferences,
    app: {
      ...serverPreferences.app,
      name: uiMeta.app_name || preferences.app.name,
    },
    copyright: {
      ...serverPreferences.copyright,
      companyName: uiMeta.copyright?.companyName || '',
      companySiteLink: uiMeta.copyright?.companySiteLink || '',
      date: uiMeta.copyright?.date || '',
      enable: copyrightEnable,
      icp: uiMeta.copyright?.icp || '',
      icpLink: uiMeta.copyright?.icpLink || '',
    },
    footer: {
      ...serverPreferences.footer,
      // 登录版权与后台页脚分别配置；仅未提供页脚配置的旧响应沿用版权开关。
      enable: serverPreferences.footer?.enable ?? copyrightEnable,
    },
    logo: {
      source: uiMeta.logo_url || preferencesManager.getInitialPreferences().logo.source,
    },
  };

  updatePreferences(payload);
}

async function applySavedUiPreferences(userInfo: null | UserInfo) {
  resetPreferences();
  await loadLocaleMessages(preferences.app.locale as SupportedLanguagesType);

  try {
    // UI 元信息属于登录前也需要读取的品牌配置；多认证入口共用前端壳，
    // 登录后仍必须走公开认证入口，不能调用只面向特定后台鉴权链路的入口私有数据接口。
    applyUiMetaPreferences(await coreAuthApiService.getUiMeta());
  } catch {
    // 后台元信息读取失败时使用内置配置兜底。
  }

  const savedPreferences = extractSavedUiPreferences(userInfo);
  if (Object.keys(savedPreferences).length === 0) {
    return savedPreferences;
  }

  const { timezone, ...savedLayoutPreferences } = savedPreferences;
  if (Object.keys(savedLayoutPreferences).length > 0) {
    updatePreferences(savedLayoutPreferences);
  }

  // 账号已有时区时覆盖本机值；旧账号缺少该字段时保留本机时区。
  if (timezone) {
    await useTimezoneStore().setTimezone(timezone);
  }

  const locale = savedLayoutPreferences.app?.locale;
  if (locale) {
    await loadLocaleMessages(locale as SupportedLanguagesType);
  }

  return savedPreferences;
}

export {
  applyUiMetaPreferences,
  applySavedUiPreferences,
  buildPersistableUiPreferencesPayload,
  extractSavedUiPreferences,
  runtimeUiMeta,
};
