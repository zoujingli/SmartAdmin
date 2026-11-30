/**
 * 用户管理 API。
 */
import { AdminApiService } from '#/api/base';
import { encryptPasswordFields } from '#/api/core/password-crypto';
import { createPageParams, createSearchParams } from '#/api/utils';

const PASSWORD_CRYPTO_URL = '/platform/auth/password-crypto';
const PASSWORD_PURPOSES = {
  userCreate: 'platform.user.create.password',
  userReset: 'platform.user.reset_password.password',
  userUpdate: 'platform.user.update.password',
} as const;

// 用户相关类型定义
export namespace UserApi {
  /** 用户信息 */
  export interface UserInfo {
    id: number;
    tenant_id: number;
    super?: number;
    tenant_super?: boolean;
    username: string;
    nickname: string;
    phone: string;
    email: string;
    avatar: string;
    signed: string;
    status: number;
    remark: string;
    login_ip: string;
    login_time: string;
    extra: any[];
    created_by: number;
    updated_by: number;
    created_at: string;
    updated_at: string;
    deleted_at: string | null;
    roleIds: number[];
    roleNames?: string[];
    createdAt?: string;
    roles: Array<{
      id: number;
      name: string;
      pivot: {
        user_id: number;
        role_id: number;
      };
    }>;
  }

  /** 用户列表参数 */
  export interface UserListParams {
    page?: number;
    pageSize?: number;
    username?: string;
    nickname?: string;
    email?: string;
    phone?: string;
    status?: number;
  }

  /** 用户表单数据 */
  export interface UserFormData {
    id?: number;
    tenant_id?: number;
    super?: number;
    username: string;
    nickname: string;
    email: string;
    phone: string;
    roleIds: number[];
    status: number;
    remark?: string;
    password?: string;
  }

  /** 用户搜索表单 */
  export interface UserSearchForm {
    username?: string;
    nickname?: string;
    email?: string;
    phone?: string;
    status?: number;
  }

  /** 用户统计信息 */
  export interface UserStatistics {
    total: number;
    today_created: number;
    active: number;
    inactive: number;
    active_count: number;
    inactive_count: number;
    by_status: Record<string, number>;
  }

  export interface UserOption {
    id: number;
    username: string;
    nickname: string;
    avatar: string;
    label: string;
  }

  export interface RelationOptions {
    roles: Array<{ id: number; name: string }>;
  }
}

/**
 * 用户管理 API 服务。
 */
class UserApiService extends AdminApiService {
  /**
   * 获取用户列表。
   */
  async getUserList(params: UserApi.UserListParams = {}) {
    const searchParams = createSearchParams(params);
    const pageParams = createPageParams(params.page, params.pageSize);
    return this.getList<UserApi.UserInfo>('platform/user/index', pageParams.page, pageParams.pageSize, searchParams);
  }

  async getRecycleList(params: UserApi.UserListParams = {}) {
    const searchParams = createSearchParams(params);
    const pageParams = createPageParams(params.page, params.pageSize);
    return this.getList<UserApi.UserInfo>('platform/user/recycle', pageParams.page, pageParams.pageSize, searchParams);
  }

  /**
   * 获取用户详情。
   */
  async getUserDetail(id: number) {
    return this.getDetail<UserApi.UserInfo>('platform/user/info', id);
  }

  /**
   * 创建用户。
   */
  async createUser(data: UserApi.UserFormData) {
    const payload = await encryptPasswordFields(data, {
      password: PASSWORD_PURPOSES.userCreate,
    }, { parametersUrl: PASSWORD_CRYPTO_URL });

    return this.create<UserApi.UserInfo>('platform/user/create', payload);
  }

  /**
   * 更新用户。
   */
  async updateUser(id: number, data: UserApi.UserFormData) {
    const payload = await encryptPasswordFields(data, {
      password: PASSWORD_PURPOSES.userUpdate,
    }, { parametersUrl: PASSWORD_CRYPTO_URL });

    return this.update<UserApi.UserInfo>('platform/user/update', id, payload);
  }

  /**
   * 删除用户。
   */
  async deleteUser(id: number) {
    return this.remove('platform/user/delete', id);
  }

  /**
   * 批量删除用户。
   */
  async batchDeleteUsers(ids: number[]) {
    return this.remove('platform/user/delete', ids);
  }

  async recoveryUsers(ids: number[]) {
    return this.put(`platform/user/recovery/${ids.join(',')}`);
  }

  async realDeleteUsers(ids: number[]) {
    return this.delete(`platform/user/real-delete/${ids.join(',')}`);
  }

  /**
   * 更新用户状态。
   */
  async updateUserStatus(id: number, status: number) {
    return this.updateStatus('platform/user/status', id, status);
  }

  /**
   * 重置用户密码。
   */
  async resetUserPassword(id: number, password: string) {
    const payload = await encryptPasswordFields({ password }, {
      password: PASSWORD_PURPOSES.userReset,
    }, { parametersUrl: PASSWORD_CRYPTO_URL });

    return this.put(`platform/user/reset-password/${id}`, payload);
  }

  /**
   * 获取用户统计信息。
   */
  async getUserStatistics() {
    return this.get<UserApi.UserStatistics>('platform/user/statistics');
  }

  async getUserOptions(params: { keyword?: string; limit?: number } = {}) {
    return this.getOptions<UserApi.UserOption>('platform/user/options', createSearchParams(params));
  }

  async getRelationOptions(params: { tenant_id?: number } = {}) {
    return this.get<UserApi.RelationOptions>('platform/user/relation-options', createSearchParams(params));
  }
}

// 导出单例实例
export const userApiService = new UserApiService();
