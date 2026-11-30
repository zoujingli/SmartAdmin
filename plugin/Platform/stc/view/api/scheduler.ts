/**
 * Platform 定时任务 API。
 */
import { AdminApiService } from '#/api/base';
import { createPageParams, createSearchParams } from '#/api/utils';

export namespace SchedulerApi {
  export interface TaskDefinition {
    code: string;
    name: string;
    description: string;
    group: string;
    owner_plugin: string;
    timeout: number;
  }

  export interface ScheduleTypeOption {
    label: string;
    value: string;
  }

  export interface OwnerTypeOption {
    owner_plugin: string;
    owner_type: string;
    name: string;
    description: string;
  }

  export interface OwnerOption {
    owner_plugin: string;
    owner_type: string;
    owner_id: number;
    owner_name: string;
    params?: Record<string, any>;
  }

  export interface ScheduledTask {
    id: number;
    tenant_id: number;
    owner_plugin: string;
    owner_type: string;
    owner_id: number;
    owner_name: string;
    code: string;
    name: string;
    group_name: string;
    schedule_type: string;
    schedule_config: Record<string, any>;
    params: Record<string, any>;
    timeout: number;
    next_run_at: string;
    last_run_at: string;
    last_status: string;
    last_message: string;
    running: number;
    locked_until: string | null;
    lock_token?: string;
    status: number;
    remark: string;
    created_at: string;
    updated_at: string;
  }

  export interface ScheduledTaskLog {
    execution_key?: string | null;
    scheduled_at?: string | null;
    id: number;
    tenant_id: number;
    task_id: number;
    owner_plugin: string;
    owner_type: string;
    owner_id: number;
    owner_name: string;
    task_code: string;
    task_name: string;
    trigger_type: string;
    status: string;
    message: string;
    result: Record<string, any>;
    started_at: string;
    finished_at: string;
    duration_ms: number;
    created_at: string;
    updated_at: string;
  }

  export interface TaskListParams {
    page?: number;
    pageSize?: number;
    keyword?: string;
    status?: number;
    schedule_type?: string;
    last_status?: string;
    code?: string;
    owner_plugin?: string;
    owner_type?: string;
    owner_id?: number;
  }

  export interface LogListParams {
    page?: number;
    pageSize?: number;
    keyword?: string;
    task_id?: number;
    task_code?: string;
    status?: string;
    trigger_type?: string;
    owner_plugin?: string;
    owner_type?: string;
    owner_id?: number;
  }

  export interface TaskFormData {
    code: string;
    owner_plugin: string;
    owner_type: string;
    owner_id: number;
    owner_name?: string;
    name: string;
    schedule_type: string;
    schedule_config: Record<string, any>;
    params?: Record<string, any>;
    timeout?: number;
    status?: number;
    remark?: string;
  }

  export interface TaskOptions {
    tasks: TaskDefinition[];
    owner_types: OwnerTypeOption[];
    schedule_types: ScheduleTypeOption[];
  }

  export interface LocalTask extends Pick<ScheduledTask, 'name' | 'code' | 'schedule_type' | 'schedule_config' | 'next_run_at' | 'last_status'> {
    plugin: string;
    key: string;
    tenant: number;
  }

  export interface RuntimeInfo {
    instance: string;
    local_tasks: LocalTask[];
    loaded_plan_count: number;
    process: string;
    default_enabled: boolean;
    switch_env: null | string;
    registered_task_count: number;
    server_time: string;
  }
}

class SchedulerApiService extends AdminApiService {
  async getTaskList(params: SchedulerApi.TaskListParams = {}) {
    const pageParams = createPageParams(params.page, params.pageSize);
    return this.getList<SchedulerApi.ScheduledTask>('platform/scheduler/task/index', pageParams.page, pageParams.pageSize, createSearchParams(params));
  }

  async getTaskDetail(id: number) {
    return this.getDetail<SchedulerApi.ScheduledTask>('platform/scheduler/task/info', id);
  }

  async createTask(data: SchedulerApi.TaskFormData) {
    return this.create<SchedulerApi.ScheduledTask>('platform/scheduler/task/create', data);
  }

  async updateTask(id: number, data: SchedulerApi.TaskFormData) {
    return this.update<SchedulerApi.ScheduledTask>('platform/scheduler/task/update', id, data);
  }

  async updateTaskStatus(id: number, status: number) {
    return this.updateStatus('platform/scheduler/task/status', id, status);
  }

  async runTask(id: number) {
    return this.post<{ message: string; status: 'failed' | 'success' | 'unknown' }>(`platform/scheduler/task/run/${id}`);
  }

  async deleteTask(id: number) {
    return this.remove('platform/scheduler/task/delete', id);
  }

  async getTaskOptions() {
    return this.get<SchedulerApi.TaskOptions>('platform/scheduler/task/options');
  }

  async getOwnerTypes(ownerPlugin: string) {
    return this.get<SchedulerApi.OwnerTypeOption[]>('platform/scheduler/task/owner-types', { owner_plugin: ownerPlugin });
  }

  async getOwnerOptions(params: { owner_plugin: string; owner_type: string; keyword?: string; page?: number; pageSize?: number }) {
    const pageParams = createPageParams(params.page, params.pageSize);
    return this.getList<SchedulerApi.OwnerOption>('platform/scheduler/task/owner-options', pageParams.page, pageParams.pageSize, createSearchParams(params));
  }

  async getRuntimeInfo() {
    return this.get<SchedulerApi.RuntimeInfo>('platform/scheduler/task/runtime');
  }

  async getLogList(params: SchedulerApi.LogListParams = {}) {
    const pageParams = createPageParams(params.page, params.pageSize);
    return this.getList<SchedulerApi.ScheduledTaskLog>('platform/scheduler/log/index', pageParams.page, pageParams.pageSize, createSearchParams(params));
  }

  async getLogDetail(id: number) {
    return this.getDetail<SchedulerApi.ScheduledTaskLog>('platform/scheduler/log/info', id);
  }
}

export const schedulerApiService = new SchedulerApiService();
