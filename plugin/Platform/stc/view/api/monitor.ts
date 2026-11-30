/**
 * Platform 服务监控 API。
 */
import { AdminApiService } from '#/api/base';

export namespace MonitorApi {
  export interface MetricValue {
    total_bytes?: number | null;
    used_bytes?: number | null;
    free_bytes?: number | null;
    usage_rate: number | null;
    display_total?: string | null;
    display_used?: string | null;
    display_free?: string | null;
    sample_mode?: 'estimated' | 'measured' | 'procfs' | 'procfs_cached' | 'unavailable';
    [key: string]: any;
  }

  export interface ProcessHealth {
    name: string;
    display_name: string;
    status: 'disabled' | 'degraded' | 'online' | 'stale' | 'unknown' | string;
    enabled?: boolean;
    expected_instances?: number;
    online_instances?: number;
    node?: string;
    pid?: number | null;
    last_heartbeat_at?: string | null;
    last_success_at?: string | null;
    last_error?: string | null;
    tasks?: ProcessHealth[];
  }

  export interface Snapshot {
    sampled_at: string;
    node?: { name?: string; hostname?: string; [key: string]: any };
    cpu: MetricValue & {
      model?: string;
      logical_cores?: number;
      physical_cores?: number;
      cache?: string;
      idle_rate?: number | null;
    };
    memory: MetricValue & {
      service_bytes?: number | null;
      service_display?: string | null;
      service_sample_mode?: 'process_rss' | 'unavailable';
    };
    disk: MetricValue & { mount?: string; filesystem?: string };
    environment: {
      os?: string;
      timezone?: string;
      started_at?: string;
      uptime_seconds?: number;
      uptime_text?: string;
      [key: string]: any;
    };
    processes: {
      available: boolean;
      items: ProcessHealth[];
      [key: string]: any;
    };
    warnings?: string[];
  }

  export interface About {
    name?: string;
    version?: string;
    os?: string;
    timezone?: string;
    started_at?: string;
    uptime_seconds?: number;
    uptime_text?: string;
    release_notes?: string[];
    [key: string]: any;
  }
}

class MonitorApiService extends AdminApiService {
  async getSnapshot() {
    return this.get<MonitorApi.Snapshot>('platform/monitor/index');
  }

  async getAbout() {
    return this.get<MonitorApi.About>('platform/monitor/about');
  }
}

export const monitorApiService = new MonitorApiService();
