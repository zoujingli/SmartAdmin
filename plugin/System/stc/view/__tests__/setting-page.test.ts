import { mount, flushPromises } from '@vue/test-utils';
import { Button, Input, message } from 'ant-design-vue';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';

const mocks = vi.hoisted(() => ({ get: vi.fn(), put: vi.fn(), getUiMeta: vi.fn() }));
vi.mock('#/api/request', () => ({ requestClient: mocks }));
vi.mock('#/api', () => ({ coreAuthApiService: { getUiMeta: mocks.getUiMeta } }));
vi.mock('#/preferences/user-preferences', () => ({ applyUiMetaPreferences: vi.fn() }));
vi.mock('@vben/access', () => ({ useAccess: () => ({ hasAccessByCodes: () => true }) }));
vi.mock('@vben/common-ui', () => ({ Page: { template: '<div><slot /><slot name="extra" /></div>' }, AdminImageUpload: { template: '<div />' } }));
import SettingPage from '../setting/index.vue';

beforeEach(() => { mocks.get.mockReset(); mocks.put.mockReset(); mocks.getUiMeta.mockReset().mockResolvedValue({}); });

describe('系统配置读取失败保护', () => {
  it('首次加载失败后禁止保存，重试成功才允许写入', async () => {
    mocks.get.mockRejectedValueOnce(new Error('配置暂不可用')).mockResolvedValueOnce({ app_name: '原系统', login_title: '原标题', ui_preferences: {} });
    const page = defineComponent({ setup: (_, { slots }) => () => h('div', [slots.default?.(), slots.extra?.()]) });
    const wrapper = mount(SettingPage, { global: { renderStubDefaultSlot: true, stubs: { Page: page, UiPreferencesEditor: true } } });
    await flushPromises();
    const save = wrapper.findAllComponents(Button).find(item => item.text().includes('保存配置'))!;
    expect(save.props('disabled')).toBe(true);
    // 即使误触或脚本触发事件，也不能拿空表单覆盖服务器配置。
    const inputs = wrapper.findAllComponents(Input);
    inputs[0]!.vm.$emit('update:value', '误保存');
    inputs[1]!.vm.$emit('update:value', '误保存');
    save.vm.$emit('click');
    await flushPromises();
    expect(mocks.put).not.toHaveBeenCalled();
    wrapper.findAllComponents(Button).find(item => item.text().includes('刷新'))!.vm.$emit('click');
    await flushPromises();
    expect(save.props('disabled')).toBe(false);
    wrapper.unmount();
  });

  it('已保存但样式回读失败时明确提示结果并释放操作锁', async () => {
    const saved = { app_name: '原系统', login_title: '原标题', ui_preferences: {} };
    mocks.get.mockResolvedValue(saved);
    mocks.put.mockResolvedValue(saved);
    mocks.getUiMeta.mockRejectedValueOnce(new Error('样式暂不可用'));
    const warning = vi.spyOn(message, 'warning').mockImplementation(vi.fn());
    const page = defineComponent({ setup: (_, { slots }) => () => h('div', [slots.default?.(), slots.extra?.()]) });
    const wrapper = mount(SettingPage, { global: { stubs: { Page: page, UiPreferencesEditor: true } } });
    try {
      await flushPromises();
      const save = wrapper.findAllComponents(Button).find(item => item.text().includes('保存配置'))!;
      save.vm.$emit('click');
      await flushPromises();
      expect(mocks.put).toHaveBeenCalledOnce();
      expect(warning).toHaveBeenCalledWith('系统配置已保存，界面刷新失败，请刷新页面重试');
      expect(save.props('loading')).toBe(false);
    } finally { wrapper.unmount(); warning.mockRestore(); }
  });
});
