import { shallowMount } from '@vue/test-utils';
import { nextTick, ref } from 'vue';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { FormItem, Input, Select } from 'ant-design-vue';
import { BUILT_IN_THEME_PRESETS } from '@vben/preferences';

import UiPreferencesEditor from '../ui-preferences-editor.vue';

const preferredDark = ref(false);
vi.mock('@vueuse/core', async (importOriginal) => ({
  ...await importOriginal<typeof import('@vueuse/core')>(),
  usePreferredDark: () => preferredDark,
}));

describe('UiPreferencesEditor', () => {
  beforeEach(() => { preferredDark.value = false; });

  it('selecting a built-in theme changes the effective primary color', async () => {
    const wrapper = shallowMount(UiPreferencesEditor, {
      props: { modelValue: {} }, global: { renderStubDefaultSlot: true },
    });
    const preset = wrapper.findAllComponents(Select).find(item => item.props('value') === 'default')!;
    preset.vm.$emit('update:value', 'green');
    await nextTick();
    const updates = wrapper.emitted('update:modelValue')!;
    expect((updates.at(-1)![0] as any).theme).toMatchObject({
      builtinType: 'green', colorPrimary: BUILT_IN_THEME_PRESETS.find(item => item.type === 'green')!.color,
    });
    wrapper.unmount();
  });

  it.each(['neutral', 'zinc', 'slate', 'gray'])('uses the %s preset primary color for the selected mode', async (type) => {
    const wrapper = shallowMount(UiPreferencesEditor, {
      props: { modelValue: { theme: { mode: 'dark' } } }, global: { renderStubDefaultSlot: true },
    });
    const theme = BUILT_IN_THEME_PRESETS.find(item => item.type === type)!;
    const selects = wrapper.findAllComponents(Select);
    selects.find(item => item.attributes('aria-label') === '内置主题')!.vm.$emit('update:value', type);
    await nextTick();
    expect((wrapper.emitted('update:modelValue')!.at(-1)![0] as any).theme.colorPrimary).toBe(theme.darkPrimaryColor);

    selects.find(item => item.attributes('aria-label') === '主题模式')!.vm.$emit('update:value', 'light');
    await nextTick();
    expect((wrapper.emitted('update:modelValue')!.at(-1)![0] as any).theme.colorPrimary).toBe(theme.primaryColor);
    wrapper.unmount();
  });

  it('follows the system mode for built-in colors and preserves custom colors', async () => {
    const wrapper = shallowMount(UiPreferencesEditor, {
      props: { modelValue: { theme: { mode: 'auto' } } }, global: { renderStubDefaultSlot: true },
    });
    const selects = wrapper.findAllComponents(Select);
    selects.find(item => item.attributes('aria-label') === '内置主题')!.vm.$emit('update:value', 'neutral');
    await nextTick();
    expect((wrapper.emitted('update:modelValue')!.at(-1)![0] as any).theme.colorPrimary).toBe('hsl(240 5.9% 10%)');
    preferredDark.value = true;
    await nextTick();
    expect((wrapper.emitted('update:modelValue')!.at(-1)![0] as any).theme.colorPrimary).toBe('hsl(0 0% 98%)');

    const color = wrapper.findComponent(Input);
    color.vm.$emit('update:value', '#008800');
    color.vm.$emit('change');
    await nextTick();
    preferredDark.value = false;
    selects.find(item => item.attributes('aria-label') === '主题模式')!.vm.$emit('update:value', 'dark');
    await nextTick();
    expect((wrapper.emitted('update:modelValue')!.at(-1)![0] as any).theme).toMatchObject({
      builtinType: 'custom', colorPrimary: '#008800',
    });
    wrapper.unmount();
  });

  it('rejects colors that the browser accepts but the theme parser cannot render', async () => {
    const supports = vi.spyOn(CSS, 'supports').mockReturnValue(true);
    const wrapper = shallowMount(UiPreferencesEditor, {
      props: { modelValue: {} }, global: { renderStubDefaultSlot: true },
    });
    const item = wrapper.findAllComponents(FormItem).find(item => item.props('label') === '主题色')!;
    const validator = (item.props('rules') as any[])[0].validator;
    await expect(validator({}, 'rgb(1. 2. 3.)')).rejects.toThrow();
    await expect(validator({}, 'rgb(25% 50% 75% / 50%)')).resolves.toBeUndefined();
    wrapper.unmount();
    supports.mockRestore();
  });

  it('does not echo server configuration and emits each user edit once', async () => {
    const wrapper = shallowMount(UiPreferencesEditor, {
      props: { modelValue: {} },
      global: { renderStubDefaultSlot: true },
    });
    await wrapper.setProps({ modelValue: { theme: { mode: 'light', builtinType: 'default', colorPrimary: '#1677ff' } } });
    await nextTick();
    expect(wrapper.emitted('update:modelValue')).toBeUndefined();

    wrapper.findComponent(Input).vm.$emit('update:value', '#008800');
    await nextTick();
    const updates = wrapper.emitted('update:modelValue')!;
    expect(updates).toHaveLength(1);
    await wrapper.setProps({ modelValue: updates[0]![0] as any });
    await nextTick();
    expect(wrapper.emitted('update:modelValue')).toHaveLength(1);
    wrapper.unmount();
  });
});
