/**
 * 角色管理 API。
 */
import { AdminApiService } from '#/api/base';
import { createPageParams, createSearchParams } from '#/api/utils';

export namespace RoleApi {
  export interface RoleInfo {
    id: number;
    name: string;
    sort: number;
    status: number;
    remark: string;
    created_by: number;
    updated_by: number;
    created_at: string;
    updated_at: string;
    deleted_at: string | null;
    menuIds?: number[];
    nodes?: string[];
  }

  export interface RoleOption {
    id: number;
    name: string;
  }

  export interface RoleListParams {
    page?: number;
    pageSize?: number;
    name?: string;
    status?: number;
  }

  export interface RoleFormData {
    id?: number;
    name: string;
    sort: number;
    status: number;
    remark?: string;
    menuIds?: number[];
    nodes?: string[];
  }

  export interface RoleSearchForm {
    name?: string;
    status?: number;
  }

  export interface RoleStatistics {
    total: number;
    today_created: number;
    active: number;
    inactive: number;
    active_count: number;
    inactive_count: number;
    by_status: Record<string, number>;
  }

}

class RoleApiService extends AdminApiService {
  constructor() {
    super();
  }

  async getRoleList(params: RoleApi.RoleListParams = {}) {
    const searchParams = createSearchParams(params);
    const pageParams = createPageParams(params.page, params.pageSize);

    return this.getList<RoleApi.RoleInfo>(
      'platform/role/index',
      pageParams.page,
      pageParams.pageSize,
      searchParams,
    );
  }

  async getRecycleList(params: RoleApi.RoleListParams = {}) {
    const searchParams = createSearchParams(params);
    const pageParams = createPageParams(params.page, params.pageSize);

    return this.getList<RoleApi.RoleInfo>(
      'platform/role/recycle',
      pageParams.page,
      pageParams.pageSize,
      searchParams,
    );
  }

  async getRoleDetail(id: number) {
    return this.getDetail<RoleApi.RoleInfo>('platform/role/info', id);
  }

  async createRole(data: RoleApi.RoleFormData) {
    return this.create<RoleApi.RoleInfo>('platform/role/create', data);
  }

  async updateRole(id: number, data: RoleApi.RoleFormData) {
    return this.update<RoleApi.RoleInfo>('platform/role/update', id, data);
  }

  async deleteRole(id: number) {
    return this.remove('platform/role/delete', id);
  }

  async batchDeleteRoles(ids: number[]) {
    return this.remove('platform/role/delete', ids);
  }

  async recoveryRoles(ids: number[]) {
    return this.put(`platform/role/recovery/${ids.join(',')}`);
  }

  async realDeleteRoles(ids: number[]) {
    return this.delete(`platform/role/real-delete/${ids.join(',')}`);
  }

  async updateRoleStatus(id: number, status: number) {
    return this.updateStatus('platform/role/status', id, status);
  }

  async getRoleOptions(params: Record<string, any> = {}) {
    return this.getOptions<RoleApi.RoleOption>('platform/role/options', params);
  }

  async getRolePermissionTree() {
    return this.getTree<any>('platform/role/permission-tree');
  }

  async getRoleStatistics() {
    return this.get<RoleApi.RoleStatistics>('platform/role/statistics');
  }

  async getRoleNodes(id: number) {
    return this.get<string[]>(`platform/role/nodes/${id}`);
  }

  async assignRoleNodes(id: number, nodes: string[]) {
    return this.put(`platform/role/nodes/${id}`, { nodes });
  }
}

export const roleApiService = new RoleApiService();
