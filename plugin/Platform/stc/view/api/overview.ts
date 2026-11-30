import { AdminApiService } from '#/api/base';

export namespace OverviewApi {
  export interface Statistics {
    user_count: number;
    role_count: number;
    menu_count: number;
    node_count: number;
    log_count: number;
    online_count: number;
    online_session_count: number;
    today_logs: number;
    recent_users: Array<{
      id: number;
      username: string;
      nickname: string;
      created_at: string;
    }>;
  }

  export interface PlatformInfo {
    name: string;
    version: string;
    server_time: string;
    timezone: string;
    memory_limit: string;
    max_execution_time: string;
  }

  export interface UiMeta {
    app_name: string;
    app_version: string;
    app_description: string;
    login_title: string;
    login_description: string;
    logo_url: string;
    logo_file_id: number;
    copyright: {
      enable: boolean;
      companyName: string;
      companySiteLink: string;
      date: string;
      icp: string;
      icpLink: string;
    };
    ui_preferences?: Record<string, any>;
  }

  export interface CapabilityItem {
    key: string;
    name: string;
    description: string;
  }

  export interface ModuleItem {
    key: string;
    name: string;
    path: string;
    icon: string;
    summary: string;
    features: string[];
    page_count: number;
    action_count: number;
    hidden_page_count: number;
  }

  export interface OnlineUserItem {
    user_id: number;
    username: string;
    nickname: string;
    user_model: string;
    last_active_at: string;
    expires_at: number;
  }

  export interface WorkbenchTodoItem {
    action_text?: string;
    completed: boolean;
    content: string;
    date: string;
    level?: 'danger' | 'info' | 'success' | 'warning';
    title: string;
    url?: string;
  }

  export interface CapabilityOverview {
    summary: {
      module_count: number;
      common_capability_count: number;
      cache_driver: string;
      cache_dynamic: boolean;
      permission_strategy: string;
      menu_source: string;
      online_user_count: number;
      online_session_count: number;
    };
    common_features: CapabilityItem[];
    modules: ModuleItem[];
    online_users: OnlineUserItem[];
  }
}

class OverviewApiService extends AdminApiService {
  async getStatistics() {
    return this.get<OverviewApi.Statistics>('platform/overview/index');
  }

  async getPlatformInfo() {
    return this.get<OverviewApi.PlatformInfo>('platform/overview/info');
  }

  async getConfig() {
    return this.get<Record<string, any>>('platform/overview/config');
  }

  async getCapabilities() {
    return this.get<OverviewApi.CapabilityOverview>('platform/overview/capabilities');
  }

  async getWorkbenchTodos() {
    return this.get<OverviewApi.WorkbenchTodoItem[]>('platform/overview/todos');
  }

  async getUiMeta() {
    return this.get<OverviewApi.UiMeta>('platform/overview/ui-meta');
  }

  async clearCache() {
    return this.post<{
      items: string[];
      message: string;
      scope: 'global' | 'self';
    }>('platform/overview/clear-cache');
  }

  async updateConfig(data: Record<string, any>) {
    return this.put<Record<string, any>>('platform/overview/config', data);
  }
}

export const overviewApiService = new OverviewApiService();
