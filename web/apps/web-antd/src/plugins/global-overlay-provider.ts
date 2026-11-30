import { defineComponent, h, type Component } from 'vue';

const overlays = new Map<string, Component>();

/** 插件按稳定标识注册浮层，避免后加载的任务弹窗覆盖身份提示。 */
export function configureGlobalOverlay(component: Component | null, key = 'default') {
  if (component) overlays.set(key, component);
  else overlays.delete(key);
}

export function getGlobalOverlay(): Component | null {
  if (!overlays.size) return null;
  return defineComponent({
    name: 'PluginGlobalOverlays',
    setup: () => () => [...overlays].map(([key, component]) => h(component, { key })),
  });
}
