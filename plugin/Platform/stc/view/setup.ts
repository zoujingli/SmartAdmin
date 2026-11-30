import type { NotificationItem } from '@vben/layouts';

import { configureUploadEndpoints } from '@vben/common-ui';

import { requestClient } from '#/api/request';
import { getAuthEntryConfig } from '#/api/core/auth';
import { currentTenantCode } from '#/utils/client-identity';
import { configureCacheClearProvider } from '#/plugins/cache-provider';
import { configureAuthEntryMenuProvider } from '#/plugins/menu-provider';
import { configureNotificationProvider } from '#/plugins/notification-provider';
import { configureTaskProgressProvider } from '#/plugins/task-progress-provider';

import { overviewApiService, noticeApiService } from './api';

function formatNoticeDate(value?: null | string) {
  return value || '刚刚';
}

function toNotificationItem(item: any): NotificationItem {
  return {
    id: item.id,
    date: formatNoticeDate(item.published_at || item.created_at),
    isRead: !!item.is_read,
    level: item.level,
    link: item.link || '/platform/notice',
    message: item.content || '平台公告',
    query: item.link ? undefined : { tab: 'inbox' },
    title: item.title,
  };
}

export default function setupPlugin() {
  configureAuthEntryMenuProvider('platform', () => requestClient.get('/platform/auth/menus'));
  configureCacheClearProvider(() => overviewApiService.clearCache());
  configureTaskProgressProvider((taskId, limit = 50) => requestClient.get('/platform/task/status', {
    params: { task_id: taskId, limit },
  }));
  configureNotificationProvider({
    archive: (ids) => noticeApiService.archive(ids),
    archiveAll: () => noticeApiService.archiveAll(),
    async getInbox() {
      const inbox = await noticeApiService.getInbox({ page: 1, pageSize: 10 });
      return (inbox.items || []).map(toNotificationItem);
    },
    async getUnreadCount() {
      const unread = await noticeApiService.getUnreadCount();
      return unread.count || 0;
    },
    read: (ids) => noticeApiService.read(ids),
    readAll: () => noticeApiService.readAll(),
    viewAllPath: '/platform/notice',
    viewAllQuery: { tab: 'inbox' },
  });
  configureUploadEndpoints({
    abort: '/file/upload/abort',
    complete: '/file/upload/complete',
    list: getAuthEntryConfig().fileListPath || '',
    partSign: '/file/upload/part-sign',
    prepare: '/file/upload/prepare',
    relay: '/file/upload/relay',
    relayChunk: '/file/upload/relay-chunk',
    runtime: '/file/upload/runtime',
  }, (): Record<string, string> => {
    // 上传使用独立传输客户端，仍必须携带当前标签页的客户入口，不能借用其他标签页状态。
    const code = currentTenantCode();
    return code ? { 'X-Tenant-Code': code } : {};
  });
}
