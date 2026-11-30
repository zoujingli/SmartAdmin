import type { Router, RouteRecordRaw } from 'vue-router';

import type {
  ExRouteRecordRaw,
  MenuRecordRaw,
  RouteMeta,
} from '@vben-core/typings';

import { mapTree, sortTree } from '@vben-core/shared/utils';

/**
 * 根据 routes 生成菜单列表
 * @param routes - 路由配置列表
 * @param router - Vue Router 实例
 * @returns 生成的菜单列表
 */
function generateMenus(
  routes: RouteRecordRaw[],
  router: Router,
): MenuRecordRaw[] {
  // 将路由列表转换为一个以 name 为键的对象映射
  const finalRoutesMap: { [key: string]: string } = Object.fromEntries(
    router.getRoutes().map(({ name, path }) => [name, path]),
  );

  const directories = new Set<string>();
  let menus = mapTree<ExRouteRecordRaw, MenuRecordRaw>(routes, (route) => {
    // 获取最终的路由路径
    const path = finalRoutesMap[route.name as string] ?? route.path ?? '';

    const {
      meta = {} as RouteMeta,
      name: routeName,
      redirect,
      children = [],
    } = route;
    const {
      activeIcon,
      badge,
      badgeType,
      badgeVariants,
      hideChildrenInMenu = false,
      icon,
      link,
      order,
      title = '',
    } = meta;
    const routeSort = Number((route as Record<string, any>).sort ?? NaN);

    // 确保菜单名称不为空
    const name = (title || routeName || '') as string;

    // 处理子菜单
    const resultChildren = hideChildrenInMenu
      ? []
      : ((children as MenuRecordRaw[]) ?? []);

    // 设置子菜单的父子关系
    if (resultChildren.length > 0) {
      resultChildren.forEach((child) => {
        child.parents = [...(route.parents ?? []), path];
        child.parent = path;
      });
    }

    // 目录菜单没有页面组件，点击时必须进入 redirect 指向的首个真实页面，避免 RouterView 渲染空白。
    const redirectPath =
      !link && redirect && !hideChildrenInMenu && resultChildren.length > 0
        ? String(redirect)
        : undefined;

    // 确定最终路径
    const resultPath = hideChildrenInMenu
      ? link || redirect || path
      : link || path;

    const menuItem: MenuRecordRaw = {
      activeIcon,
      badge,
      badgeType,
      badgeVariants,
      icon,
      name,
      order:
        typeof order === 'number' ? order : Number.isFinite(routeSort) ? 0 - routeSort : undefined,
      parent: route.parent,
      parents: route.parents,
      path: resultPath,
      show: !meta.hideInMenu,
      children: resultChildren,
    };

    if ('typeCode' in meta && meta.typeCode === 'D' && !hideChildrenInMenu) directories.add(resultPath);

    if (redirectPath) {
      menuItem.redirectPath = redirectPath;
    }

    return menuItem;
  });

  // 对菜单进行排序，避免order=0时被替换成999的问题
  menus = sortTree(menus, (a, b) => (a?.order ?? 999) - (b?.order ?? 999));

  // 隐藏入口仍保留路由，但不能让只有隐藏页面的目录出现在侧栏。
  function visibleTree(items: MenuRecordRaw[]): MenuRecordRaw[] {
    return items.filter((item) => item.show).map((item) => ({
      ...item,
      children: visibleTree(item.children || []),
    })).filter((item) => !directories.has(item.path) || item.children.length > 0);
  }
  return visibleTree(menus);
}

export { generateMenus };
