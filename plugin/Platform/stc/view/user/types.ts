export interface UserType {
  id: number
  username: string
  nickname: string
  email?: string
  phone?: string
  roleIds?: (number | string)[]
  status: number
  remark?: string
  password?: string
  created_at?: string
  updated_at?: string
  createdAt?: string
  updatedAt?: string
  roleNames?: string[]
}

export interface UserFormData {
  id?: number
  username: string
  nickname: string
  email: string
  phone: string
  roleIds: number[]
  status: number
  remark?: string
  password?: string
}

export interface UserSearchForm {
  username?: string
  nickname?: string
  email?: string
  phone?: string
  status?: number
}
