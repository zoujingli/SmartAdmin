import { AdminApiService } from '#/api/base';
import { createPageParams } from '#/api/utils';

export namespace SessionApi {
  export interface SessionInfo {
    session_id: string;
    user_id: number;
    username: string;
    nickname: string;
    last_active_at: string;
    expires_at: number;
  }

  export interface SessionListParams {
    page?: number;
    pageSize?: number;
    keyword?: string;
  }

  export interface SessionStatistics {
    user_count: number;
    session_count: number;
  }
}

class SessionApiService extends AdminApiService {
  async getSessionList(params: SessionApi.SessionListParams = {}) {
    const pageParams = createPageParams(params.page, params.pageSize);
    return this.getList<SessionApi.SessionInfo>(
      'platform/session/list',
      pageParams.page,
      pageParams.pageSize,
      { keyword: params.keyword },
    );
  }

  /** 会话标识只走请求体，避免暴露在 URL 和代理访问日志中。 */
  async revokeSession(sessionId: string) {
    return this.post<{ username: string; nickname: string }>('platform/session/revoke', {
      session_id: sessionId,
    });
  }
}

export const sessionApiService = new SessionApiService();
