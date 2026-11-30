import type { TenantApi } from '@plugin/Platform/stc/view/api';

export interface TenantType {
  id: number
  code: string
  name: string
  contact_name: string
  contact_phone: string
  contact_email: string
  package_code: string
  expired_at?: null | string
  status: number
  remark?: string
  created_at?: string
  updated_at?: string
  deleted_at?: string | null
}

export interface TenantFormData {
  id?: number
  code: string
  name: string
  contact_name: string
  contact_phone: string
  contact_email: string
  package_code: string
  expired_at?: string
  status: number
  remark?: string
  system_username?: string
  system_password?: string
  system_nickname?: string
  system_phone?: string
  system_email?: string
  database_mode: TenantApi.DatabaseMode
  workspace_revision: number
  workspace_connection: TenantApi.WorkspaceConnectionInput
}
