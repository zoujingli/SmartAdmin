import { configureGlobalOverlay } from '#/plugins/global-overlay-provider';
import ImpersonationBanner from './components/impersonation-banner.vue';
import { configureAuthEntryMenuProvider } from '#/plugins/menu-provider';
import { requestClient } from '#/api/request';

type SystemMenuRow = {
  id: number;
  pid?: number;
  name?: string;
  code?: string;
  route?: string;
  component?: string;
  icon?: string;
  redirect?: string;
  link?: string;
  iframe_src?: string;
  hide_in_menu?: number;
  hide_in_breadcrumb?: number;
  hide_in_tab?: number;
  keep_alive?: number;
  affix_tab?: number;
  sort?: number;
  status?: number;
  type?: string;
};

/**
 * 系统端菜单由 System API 返回已按租户和权限裁剪的清单平面行，
 * 这里仅负责恢复路由树，页面组件仍由 Vite 插件页面映射解析。
 */
function toMenuTree(rows: SystemMenuRow[]) {
  const nodes = new Map<number, any>();
  const roots: any[] = [];
  for (const row of rows) {
    // 后端已经过滤按钮节点；前端再做一次防御，避免旧缓存或第三方清单把权限行恢复成空路由。
    if (String(row.type || 'M') === 'B') continue;
    const id = Number(row.id || 0);
    if (id <= 0) continue;
    nodes.set(id, {
      id,
      parentId: Number(row.pid || 0),
      name: 'system_menu_' + id,
      path: String(row.route || ''),
      route: String(row.route || ''),
      component: String(row.component || ''),
      icon: String(row.icon || ''),
      type: String(row.type || 'M'),
      typeCode: String(row.type || 'M'),
      typeValue: String(row.type || 'M') === 'D' ? '目录' : '菜单',
      status: Number(row.status ?? 1),
      sort: Number(row.sort || 0),
      permission: String(row.code || ''),
      code: String(row.code || ''),
      redirect: String(row.redirect || ''),
      link: String(row.link || ''),
      iframeSrc: String(row.iframe_src || ''),
      meta: {
        title: String(row.name || ''),
        icon: String(row.icon || ''),
        order: -Number(row.sort || 0),
        hideInMenu: Number(row.hide_in_menu || 0) === 1,
        hideInBreadcrumb: Number(row.hide_in_breadcrumb || 0) === 1,
        hideInTab: Number(row.hide_in_tab || 0) === 1,
        keepAlive: Number(row.keep_alive || 0) === 1,
        affixTab: Number(row.affix_tab || 0) === 1,
        typeCode: String(row.type || 'M'),
        typeValue: String(row.type || 'M') === 'D' ? '目录' : '菜单',
      },
      children: [],
    });
  }
  for (const node of nodes.values()) {
    const parent = nodes.get(Number(node.parentId || 0));
    if (parent) parent.children.push(node);
    else roots.push(node);
  }
  const sortTree = (items: any[]) => {
    items.sort((left, right) => Number(right.sort || 0) - Number(left.sort || 0) || Number(left.id) - Number(right.id));
    items.forEach((item) => sortTree(item.children));
  };
  sortTree(roots);
  const pruneEmptyChildren = (node: any) => {
    if (!node.children?.length) {
      delete node.children;
      return node;
    }
    node.children = node.children.map((child: any) => pruneEmptyChildren(child));
    return node;
  };
  return roots.map((node) => pruneEmptyChildren(node));
}

export default function setupPlugin() {
  configureGlobalOverlay(ImpersonationBanner, 'system.impersonation');
  configureAuthEntryMenuProvider('system', async () => {
    const data = await requestClient.get<{ menus?: SystemMenuRow[] }>('system/menu/current');
    return toMenuTree(Array.isArray(data?.menus) ? data.menus : []);
  });
}

export { toMenuTree };
