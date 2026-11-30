import { mount } from '@vue/test-utils';
import { defineComponent, h } from 'vue';
import { describe, expect, it } from 'vitest';

import { configureGlobalOverlay, getGlobalOverlay } from '../global-overlay-provider';

describe('plugin global overlays', () => {
  it('keeps the identity banner visible when another plugin registers its task dialog', () => {
    const banner = defineComponent(() => () => h('aside', '目标身份提示'));
    const tasks = defineComponent(() => () => h('section', '任务进度'));
    configureGlobalOverlay(banner, 'identity');
    configureGlobalOverlay(tasks, 'tasks');
    const wrapper = mount(getGlobalOverlay()!);
    expect(wrapper.text()).toContain('目标身份提示');
    expect(wrapper.text()).toContain('任务进度');
    wrapper.unmount();
    configureGlobalOverlay(null, 'identity');
    configureGlobalOverlay(null, 'tasks');
  });
});
