import { AdminApiService } from '#/api/base';

export namespace SettingApi {
  export interface PlatformSettingPayload {
    app_name: string;
    app_version: string;
    app_description: string;
    login_title: string;
    login_description: string;
    logo_url: string;
    logo_file_id: number;
    copyright_enable: boolean;
    company_name: string;
    company_site_link: string;
    copyright_date: string;
    icp: string;
    icp_link: string;
    ui_preferences: Record<string, any>;
  }

  export type PlatformSetting = PlatformSettingPayload;
}

class SettingApiService extends AdminApiService {
  async getInfo() {
    return this.get<SettingApi.PlatformSetting>('platform/setting/info');
  }

  async resetInfo() {
    return this.put<SettingApi.PlatformSetting>('platform/setting/reset');
  }

  async updateInfo(data: SettingApi.PlatformSettingPayload) {
    return this.put<SettingApi.PlatformSetting>('platform/setting/info', data);
  }
}

export const settingApiService = new SettingApiService();
