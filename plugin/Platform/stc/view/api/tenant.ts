/**
 * 租户管理 API。
 */
import { useUserStore } from '@vben/stores';
import { AdminApiService } from '#/api/base';
import { encryptPasswordFields, type PasswordCipherPayload } from '#/api/core/password-crypto';
import { createPageParams, createSearchParams } from '#/api/utils';

const PASSWORD_CRYPTO_URL = '/platform/auth/password-crypto';
const PASSWORD_PURPOSES = {
  businessUserReset: 'system.user.reset_password.password',
  businessUserCreate: 'system.user.create.password',
  userCreate: 'platform.user.create.password',
  workspaceConnection: 'platform.workspace.connection.password',
} as const;

export namespace TenantApi {
  export interface TenantInfo {
    id: number;
    code: string;
    name: string;
    contact_name: string;
    contact_phone: string;
    contact_email: string;
    package_code: string;
    expired_at: null | string;
    status: number;
    database_mode?: DatabaseMode;
    remark: string;
    created_by: number;
    updated_by: number;
    created_at: string;
    updated_at: string;
  }

  export interface TenantListParams {
    page?: number;
    pageSize?: number;
    keyword?: string;
    status?: number;
  }

  export interface TenantOption {
    id: number;
    code: string;
    name: string;
    label: string;
  }

  export interface TenantFormData {
    code: string;
    name: string;
    contact_name?: string;
    contact_phone?: string;
    contact_email?: string;
    package_code?: string;
    expired_at?: null | string;
    status?: number;
    remark?: string;
    system_username?: string;
    system_password?: string;
    system_nickname?: string;
    system_phone?: string;
    system_email?: string;
    database_mode?: DatabaseMode;
    workspace_revision?: number;
    workspace_connection?: WorkspaceConnectionInput;
  }

  export type DatabaseMode = 'public' | 'independent';

  export interface WorkspaceConnectionInput {
    host: string;
    port: number;
    database: string;
    username: string;
    password?: string;
  }

  export interface WorkspaceConnectionView {
    host: string;
    port: number;
    database: string;
    username: string;
  }

  export interface WorkspaceSettings {
    database_mode: DatabaseMode;
    workspace_revision: number;
    workspace_connection: WorkspaceConnectionView | null;
    workspace_active: boolean;
    workspace_state: string;
  }

  export interface TenantStatistics {
    total: number;
    active: number;
    inactive: number;
    today_created: number;
  }

  export interface TenantDomain {
    id: number;
    tenant_id: number;
    domain: string;
    type: 'custom' | 'subdomain';
    primary_domain: number;
    status: number;
    remark: string;
  }

  export interface BusinessUser {
    id: number;
    username: string;
    nickname: string;
    status: number;
    super: number;
    deleted?: boolean;
    role_codes?: string[];
  }

  export interface Workspace {
    id: number; tenant_id: number; name: string; code: string; alias: string; database?: string; active: number;
    connection_state: string; checked_at?: string; maintenance: number; revision: number; state: string; version: string; last_task: number;
    task_status?: string; error: string;
  }

  export interface MaintenanceTask {
    id: number;
    source_id: number;
    tenant_id: number;
    revision: number;
    operation: string;
    operator_id: number;
    target_alias: string;
    target_active: null | number;
    confirm_task_id: number;
    step: string;
    status: string;
    username: string;
    error: string;
    database?: string;
    version: string;
    started_at?: string;
    finished_at?: string;
    backup: string;
    differences?: string;
    actions: { action: string; operator_id: number; at: string; step?: string; backup?: string; error?: string }[];
  }

  export interface BusinessUserCreateData {
    username: string;
    password: string;
    nickname?: string;
    phone?: string;
    email?: string;
    super?: number;
  }

}

export class TenantApiService extends AdminApiService {
  async workspaces(page: number, pageSize: number) {
    return this.get<{ items: TenantApi.Workspace[]; total: number; target_version: string }>('platform/workspace/index', { page, pageSize });
  }

  async getWorkspaceTenantOptions(params: { keyword?: string; limit?: number } = {}) {
    return this.getOptions<TenantApi.TenantOption>('platform/workspace/tenant-options', createSearchParams(params));
  }

  async bindWorkspace(tenant: number, workspaceConnection: TenantApi.WorkspaceConnectionInput, revision: number) {
    const payload = await this.encryptWorkspaceConnection({
      workspace_connection: workspaceConnection,
      revision,
    });

    return this.post(`platform/workspace/bind/${tenant}`, payload);
  }

  async getWorkspaceSettings(tenantId: number) {
    return this.get<TenantApi.WorkspaceSettings>(`platform/workspace/settings/${tenantId}`);
  }

  async testWorkspaceConnection(tenantId: number | undefined, workspaceConnection: TenantApi.WorkspaceConnectionInput) {
    const payload = await this.encryptWorkspaceConnection({
      tenant_id: tenantId,
      workspace_connection: workspaceConnection,
    });

    return this.post<{ database?: string; message?: string; success?: boolean }>('platform/workspace/test-connection', payload);
  }

  async switchWorkspace(row: TenantApi.Workspace) {
    return this.post(`platform/workspace/${row.id}/switch`, { revision: row.revision, active: !Number(row.active) });
  }

  async maintenanceTask(id: number, taskId: number) {
    return this.get<TenantApi.MaintenanceTask>(`platform/workspace/${id}/tasks/${taskId}`);
  }

  async runWorkspace(row: TenantApi.Workspace, operation: string, fields: { username?: string; password?: string; admin_password?: string; task_id?: number; confirm_task_id?: number } = {}) {
    const purposes: Record<string, string> = {};
    if (fields.password) purposes.password = 'platform.workspace.initialize.password';
    if (fields.admin_password) purposes.admin_password = `platform.workspace.${operation}.${useUserStore().userInfo?.userId}.${row.tenant_id}.${row.id}.${row.revision}.${fields.task_id || 0}`;
    const data = await encryptPasswordFields(fields, purposes, { parametersUrl: PASSWORD_CRYPTO_URL });
    return this.post<{ task_id: number }>(`platform/workspace/${row.id}/${operation}`, { ...data, revision: row.revision });
  }

  async getTenantList(params: TenantApi.TenantListParams = {}) {
    const searchParams = createSearchParams(params);
    const pageParams = createPageParams(params.page, params.pageSize);

    return this.getList<TenantApi.TenantInfo>('platform/tenant/index', pageParams.page, pageParams.pageSize, searchParams);
  }

  async getRecycleList(params: TenantApi.TenantListParams = {}) {
    const searchParams = createSearchParams(params);
    const pageParams = createPageParams(params.page, params.pageSize);

    return this.getList<TenantApi.TenantInfo>('platform/tenant/recycle', pageParams.page, pageParams.pageSize, searchParams);
  }

  async getTenantDetail(id: number) {
    return this.getDetail<TenantApi.TenantInfo>('platform/tenant/info', id);
  }

  async createTenant(data: TenantApi.TenantFormData) {
    const payload = await encryptPasswordFields(data, {
      system_password: PASSWORD_PURPOSES.userCreate,
    }, { parametersUrl: PASSWORD_CRYPTO_URL });
    const workspacePayload = await this.encryptWorkspaceConnection(payload);

    return this.create<TenantApi.TenantInfo>('platform/tenant/create', workspacePayload);
  }

  async updateTenant(id: number, data: TenantApi.TenantFormData) {
    const payload = await encryptPasswordFields(data, {
      system_password: PASSWORD_PURPOSES.userCreate,
    }, { parametersUrl: PASSWORD_CRYPTO_URL });
    const workspacePayload = await this.encryptWorkspaceConnection(payload);

    return this.update<TenantApi.TenantInfo>('platform/tenant/update', id, workspacePayload);
  }

  private async encryptWorkspaceConnection<T extends Record<string, any>>(data: T): Promise<T> {
    const connection = data.workspace_connection as TenantApi.WorkspaceConnectionInput | undefined;
    if (!connection || typeof connection !== 'object') {
      return data;
    }

    type WorkspaceConnectionPayload = Omit<TenantApi.WorkspaceConnectionInput, 'password'> & {
      password?: PasswordCipherPayload | string;
    };
    const encrypted = { ...data, workspace_connection: { ...connection } as WorkspaceConnectionPayload };
    if (typeof connection.password === 'string' && connection.password.length > 0) {
      const passwordPayload = await encryptPasswordFields(
        { password: connection.password },
        { password: PASSWORD_PURPOSES.workspaceConnection },
        { parametersUrl: PASSWORD_CRYPTO_URL },
      );
      encrypted.workspace_connection.password = passwordPayload.password as unknown as PasswordCipherPayload;
    } else {
      delete encrypted.workspace_connection.password;
    }

    return encrypted as T;
  }

  async deleteTenant(id: number) {
    return this.remove('platform/tenant/delete', id);
  }

  async batchDeleteTenants(ids: number[]) {
    return this.remove('platform/tenant/delete', ids);
  }

  async recoveryTenants(ids: number[]) {
    return this.put(`platform/tenant/recovery/${ids.join(',')}`);
  }

  async realDeleteTenants(ids: number[]) {
    return this.delete(`platform/tenant/real-delete/${ids.join(',')}`);
  }

  async updateTenantStatus(id: number, status: number) {
    return this.updateStatus('platform/tenant/status', id, status);
  }

  async getStatistics(params: TenantApi.TenantListParams = {}) {
    return this.get<TenantApi.TenantStatistics>('platform/tenant/statistics', createSearchParams(params));
  }

  async getTenantOptions(params: { keyword?: string; limit?: number } = {}) {
    return this.getOptions<TenantApi.TenantOption>('platform/tenant/options', createSearchParams(params));
  }

  async getDomains(tenantId: number) {
    return this.get<TenantApi.TenantDomain[]>(`platform/tenant/${tenantId}/domains`);
  }

  async saveDomain(tenantId: number, data: Partial<TenantApi.TenantDomain>) {
    return this.post<TenantApi.TenantDomain>(`platform/tenant/${tenantId}/domains`, data);
  }

  async deleteDomain(domainId: number) {
    return this.remove('platform/tenant/domains', domainId);
  }

  async getBusinessUsers(tenantId: number, params: { page?: number; pageSize?: number; keyword?: string } = {}) {
    return this.get<{ items: TenantApi.BusinessUser[]; pageInfo: { total: number } }>(`platform/tenant/${tenantId}/business-users`, params);
  }

  async createBusinessUser(tenantId: number, data: TenantApi.BusinessUserCreateData) {
    const payload = await encryptPasswordFields(data, {
      password: PASSWORD_PURPOSES.businessUserCreate,
    }, { parametersUrl: PASSWORD_CRYPTO_URL });
    return this.post<TenantApi.BusinessUser>(`platform/tenant/${tenantId}/business-users`, payload);
  }

  async grantBusinessSuper(tenantId: number, userId: number) {
    return this.put(`platform/tenant/${tenantId}/business-users/${userId}/super`);
  }

  async revokeBusinessSuper(tenantId: number, userId: number) {
    return this.remove(`platform/tenant/${tenantId}/business-users`, `${userId}/super`);
  }

  async restoreBusinessUser(tenantId: number, userId: number) {
    return this.put(`platform/tenant/${tenantId}/business-users/${userId}/restore`);
  }

  async resetBusinessUserPassword(tenantId: number, userId: number, password: string) {
    const payload = await encryptPasswordFields({ password }, {
      password: PASSWORD_PURPOSES.businessUserReset,
    }, { parametersUrl: PASSWORD_CRYPTO_URL });
    return this.put(`platform/tenant/${tenantId}/business-users/${userId}/password`, payload);
  }

  async impersonateBusinessUser(tenantId: number, userId: number) {
    return this.post<{ credential: string; expires_at: string; ttl: number }>(`platform/tenant/${tenantId}/business-users/${userId}/impersonate`);
  }

}

export const tenantApiService = new TenantApiService();
