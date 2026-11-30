import type { UserInfo } from '@vben/types';

import { beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { createApp } from 'vue';
import { createPinia, setActivePinia } from 'pinia';

import {
  clearCache,
  preferences,
  preferencesManager,
  resetPreferences,
  updatePreferences,
} from '@vben/preferences';
import { useTimezoneStore } from '@vben/stores';

import {
  applyUiMetaPreferences,
  applySavedUiPreferences,
  buildPersistableUiPreferencesPayload,
  extractSavedUiPreferences,
  runtimeUiMeta,
} from '../user-preferences';
import { setupI18n } from '../../locales';

vi.mock('#/api', () => ({
  coreAuthApiService: {
    getUiMeta: vi.fn().mockResolvedValue({
      app_description: '',
      app_name: 'SmartAdmin',
      app_version: '1.0.0',
      login_description: '',
      login_title: '',
      logo_file_id: 0,
      logo_url: '',
      copyright: {
        companyName: 'SmartAdmin',
        companySiteLink: '',
        date: '2026',
        enable: true,
        icp: '',
        icpLink: '',
      },
    }),
  },
}));

function createUserInfo(profileExtra: Record<string, unknown>): UserInfo {
  return {
    avatar: '',
    desc: '',
    homePath: '/',
    profile: {
      extra: profileExtra,
    },
    realName: '',
    token: '',
    userId: '1',
    username: 'tester',
  };
}

describe('user ui preferences helpers', () => {
  beforeAll(async () => {
    await setupI18n(createApp({}));
  });

  beforeEach(() => {
    setActivePinia(createPinia());
    clearCache();
    resetPreferences();
  });

  it('builds complete whitelist payload and excludes runtime-only fields', () => {
    updatePreferences({
      app: {
        isMobile: true,
        locale: 'en-US',
        name: 'Ignored Name',
      },
      logo: {
        enable: false,
      },
      theme: {
        mode: 'light',
      },
    });

    const payload = buildPersistableUiPreferencesPayload('Asia/Tokyo');
    expect(payload).toMatchObject({
      app: {
        locale: 'en-US',
      },
      theme: {
        mode: 'light',
      },
      timezone: 'Asia/Tokyo',
    });
  });

  it('keeps builtin values selected by the user when the tenant uses different defaults', async () => {
    const { coreAuthApiService } = await import('#/api');
    const original = await coreAuthApiService.getUiMeta();
    const tenantMeta = { ...original, ui_preferences: { theme: { mode: 'light' } } };
    applyUiMetaPreferences(tenantMeta);
    updatePreferences({ theme: { mode: 'dark' } });
    const payload = buildPersistableUiPreferencesPayload('Asia/Tokyo');
    vi.mocked(coreAuthApiService.getUiMeta).mockResolvedValueOnce(tenantMeta);
    await applySavedUiPreferences(createUserInfo({ ui_preferences: payload }));
    expect(preferences.theme.mode).toBe('dark');
    expect(payload.app).not.toHaveProperty('name');
    expect(payload.app).not.toHaveProperty('isMobile');
    expect(payload).not.toHaveProperty('logo');
  });

  it('sanitizes saved preferences from user extra', () => {
    const userInfo = createUserInfo({
      ui_preferences: {
        app: {
          defaultAvatar: 'ignored',
          locale: 'en-US',
        },
        theme: {
          mode: 'light',
        },
        timezone: 'Asia/Shanghai',
      },
    });

    expect(extractSavedUiPreferences(userInfo)).toEqual({
      app: {
        locale: 'en-US',
      },
      theme: {
        mode: 'light',
      },
      timezone: 'Asia/Shanghai',
    });
  });

  it('ignores unsupported saved timezones', () => {
    const saved = extractSavedUiPreferences(createUserInfo({
      ui_preferences: { timezone: 'Not/A_Timezone' },
    }));

    expect(saved).not.toHaveProperty('timezone');
  });

  it('resets local preferences when server has no saved payload', async () => {
    await useTimezoneStore().setTimezone('Asia/Tokyo');
    updatePreferences({
      app: {
        locale: 'en-US',
      },
      theme: {
        mode: 'light',
      },
    });

    await applySavedUiPreferences(createUserInfo({}));

    expect(preferences.app.locale).toBe('zh-CN');
    expect(preferences.theme.mode).toBe('dark');
    expect(useTimezoneStore().timezone).toBe('Asia/Tokyo');
  });

  it('applies saved preferences and overrides stale local cache', async () => {
    await useTimezoneStore().setTimezone('Asia/Tokyo');
    updatePreferences({
      app: {
        locale: 'zh-CN',
      },
      theme: {
        mode: 'light',
      },
      widget: {
        refresh: false,
      },
    });

    await applySavedUiPreferences(createUserInfo({
      ui_preferences: {
        app: {
          locale: 'en-US',
        },
        sidebar: {
          collapsed: true,
        },
        timezone: 'Asia/Shanghai',
      },
    }));

    expect(preferences.app.locale).toBe('en-US');
    expect(preferences.sidebar.collapsed).toBe(true);
    expect(preferences.theme.mode).toBe('dark');
    expect(preferences.widget.refresh).toBe(true);
    expect(preferences).not.toHaveProperty('timezone');
    expect(useTimezoneStore().timezone).toBe('Asia/Shanghai');
  });

  it('applies a timezone-only account preference without changing layout preferences', async () => {
    await useTimezoneStore().setTimezone('Asia/Tokyo');

    await applySavedUiPreferences(createUserInfo({
      ui_preferences: { timezone: 'Asia/Shanghai' },
    }));

    expect(useTimezoneStore().timezone).toBe('Asia/Shanghai');
    expect(preferences).not.toHaveProperty('timezone');
  });

  it('applies runtime logo and restores builtin logo when cleared', () => {
    const initialLogo = preferencesManager.getInitialPreferences().logo.source;
    const uiMeta = {
      app_description: '',
      app_name: 'SmartAdmin',
      app_version: '1.0.0',
      login_description: '',
      login_title: '',
      logo_file_id: 1,
      logo_url: 'https://example.com/logo.png',
      copyright: {
        companyName: 'SmartAdmin',
        companySiteLink: '',
        date: '2026',
        enable: true,
        icp: '',
        icpLink: '',
      },
    };

    applyUiMetaPreferences(uiMeta);
    expect(preferences.logo.source).toBe('https://example.com/logo.png');
    expect(runtimeUiMeta.appVersion).toBe('1.0.0');

    applyUiMetaPreferences({
      ...uiMeta,
      logo_file_id: 0,
      logo_url: '',
    });
    expect(preferences.logo.source).toBe(initialLogo);
  });

  it('syncs copyright switch to footer visibility', () => {
    const uiMeta = {
      app_description: '',
      app_name: 'SmartAdmin',
      app_version: '1.0.0',
      login_description: '',
      login_title: '',
      logo_file_id: 0,
      logo_url: '',
      copyright: {
        companyName: 'SmartAdmin',
        companySiteLink: '',
        date: '2026',
        enable: true,
        icp: '',
        icpLink: '',
      },
    };

    applyUiMetaPreferences(uiMeta);
    expect(preferences.copyright.enable).toBe(true);
    expect(preferences.footer.enable).toBe(true);

    applyUiMetaPreferences({
      ...uiMeta,
      copyright: {
        ...uiMeta.copyright,
        enable: false,
      },
    });
    expect(preferences.copyright.enable).toBe(false);
    expect(preferences.footer.enable).toBe(false);
  });

  it('respects an explicitly disabled footer while keeping login copyright enabled', async () => {
    const { coreAuthApiService } = await import('#/api');
    applyUiMetaPreferences({
      ...await coreAuthApiService.getUiMeta(),
      ui_preferences: { footer: { enable: false, fixed: true } },
    });
    expect(preferences.copyright.enable).toBe(true);
    expect(preferences.footer.enable).toBe(false);
    expect(preferences.footer.fixed).toBe(true);
  });
});
