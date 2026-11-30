import { defineComponent, h, nextTick } from 'vue';
import { shallowMount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import { Button, Input, RadioGroup } from 'ant-design-vue';

import PermissionPicker from '../permission-picker.vue';

const TreeStub = defineComponent({
  name: 'PermissionTreeStub',
  props: ['checkedKeys', 'treeData'],
  emits: ['check'],
  setup: (_, { slots }) => () => h('div', slots.default?.()),
});

function renderTreeTitles(node: any, slots: any): any[] {
  return [
    slots.title?.({ key: node.key, dataRef: node }),
    ...(node.children ?? []).flatMap((child: any) => renderTreeTitles(child, slots)),
  ];
}

const TitleTreeStub = defineComponent({
  name: 'PermissionTitleTreeStub',
  props: ['checkedKeys', 'treeData'],
  emits: ['check'],
  setup(props, { slots }) {
    return () => h(
      'div',
      (props.treeData ?? []).flatMap((node: any) => renderTreeTitles(node, slots)),
    );
  },
});

const groups = [
  {
    key: 'platform',
    label: '平台管理',
    selectable: true,
    children: [
      {
        key: 'platform.user',
        label: '用户管理',
        code: 'platform.user',
        children: [
          { key: 'platform.user.index', label: '用户列表', code: 'platform.user.index' },
          { key: 'platform.user.create', label: '新增用户', code: 'platform.user.create' },
        ],
      },
    ],
  },
];

const systemGroups = [
  {
    key: 'group:system.user',
    label: 'system.user',
    selectable: false,
    children: [
      { key: 'system.user.index', label: '用户列表', code: 'system.user.index', selectable: true },
      { key: 'system.user.create', label: '新增用户', code: 'system.user.create', selectable: true },
    ],
  },
  {
    key: 'group:system.role',
    label: 'system.role',
    selectable: false,
    children: [
      { key: 'system.role.index', label: '角色列表', code: 'system.role.index', selectable: true },
    ],
  },
];

const deepSystemGroups = [
  {
    key: 'group:menu:1',
    label: '项目管理',
    selectable: false,
    children: [
      {
        key: 'menu:2',
        label: '工作协同',
        selectable: false,
        children: [
          {
            key: 'menu:3',
            label: '售后管理',
            selectable: false,
            children: [
              { key: 'project.after-sale.index', label: '售后管理', code: 'project.after-sale.index', selectable: true },
              { key: 'project.after-sale.create', label: '新增售后工单', code: 'project.after-sale.create', selectable: true },
            ],
          },
        ],
      },
    ],
  },
];

function findButton(wrapper: ReturnType<typeof shallowMount>, text: string) {
  return wrapper.findAllComponents(Button).find((button) => button.text() === text);
}

describe('PermissionPicker', () => {
  it('renders labels for every nested tree node', () => {
    const wrapper = shallowMount(PermissionPicker, {
      global: {
        renderStubDefaultSlot: true,
        stubs: { ATree: TitleTreeStub, Tree: TitleTreeStub, 'a-tree': TitleTreeStub },
      },
      props: { groups, modelValue: [] },
    });

    expect(wrapper.text()).toContain('平台管理');
    expect(wrapper.text()).toContain('用户管理');
    expect(wrapper.text()).toContain('用户列表');
    expect(wrapper.text()).toContain('新增用户');
    wrapper.unmount();
  });

  it('checks ancestors when a nested permission is selected', async () => {
    const wrapper = shallowMount(PermissionPicker, {
      global: { renderStubDefaultSlot: true, stubs: { ATree: TreeStub, Tree: TreeStub, 'a-tree': TreeStub } },
      props: { groups, modelValue: [] },
    });
    const tree = wrapper.findComponent(TreeStub);

    tree.vm.$emit('check', [], {
      checked: true,
      node: { key: 'platform.user.index' },
    });
    await nextTick();

    expect(new Set(wrapper.emitted('update:modelValue')?.at(-1)?.[0] as string[])).toEqual(new Set([
      'platform.user.index',
      'platform.user',
      'platform',
    ]));
    wrapper.unmount();
  });

  it('keeps hidden selected permissions while filtering and selecting visible results', async () => {
    const wrapper = shallowMount(PermissionPicker, {
      global: { renderStubDefaultSlot: true, stubs: { ATree: TreeStub, Tree: TreeStub, 'a-tree': TreeStub } },
      props: { checkStrictly: true, groups, modelValue: ['platform.user.create'] },
    });
    wrapper.findComponent(Input).vm.$emit('update:value', '用户列表');
    await nextTick();

    const visibleTree = wrapper.findComponent(TreeStub).props('treeData') as any[];
    expect(visibleTree[0].children[0].children.map((node: any) => node.key)).toEqual(['platform.user.index']);

    wrapper.findComponent(TreeStub).vm.$emit('check', [], {
      checked: true,
      node: { key: 'platform.user.index' },
    });
    await nextTick();

    expect(wrapper.emitted('update:modelValue')?.at(-1)?.[0]).toEqual([
      'platform.user.create',
      'platform.user.index',
    ]);
    wrapper.unmount();
  });

  it('selects and clears only the currently filtered results', async () => {
    const wrapper = shallowMount(PermissionPicker, {
      global: { renderStubDefaultSlot: true, stubs: { ATree: TreeStub, Tree: TreeStub, 'a-tree': TreeStub } },
      props: { checkStrictly: true, groups: systemGroups, modelValue: ['system.user.create'] },
    });

    wrapper.findComponent(Input).vm.$emit('update:value', '用户列表');
    await nextTick();
    findButton(wrapper, '全选当前')?.vm.$emit('click');
    await nextTick();

    expect(wrapper.emitted('update:modelValue')?.at(-1)?.[0]).toEqual([
      'system.user.create',
      'system.user.index',
    ]);

    findButton(wrapper, '清空当前')?.vm.$emit('click');
    await nextTick();
    expect(wrapper.emitted('update:modelValue')?.at(-1)?.[0]).toEqual(['system.user.create']);
    wrapper.unmount();
  });

  it('keeps hidden permissions when toggling a filtered group', async () => {
    const wrapper = shallowMount(PermissionPicker, {
      global: { renderStubDefaultSlot: true, stubs: { ATree: TreeStub, Tree: TreeStub, 'a-tree': TreeStub } },
      props: { checkStrictly: true, groups: systemGroups, modelValue: ['system.user.create'] },
    });

    wrapper.findComponent(Input).vm.$emit('update:value', '用户列表');
    await nextTick();
    wrapper.findComponent(TreeStub).vm.$emit('check', [], {
      checked: true,
      node: { key: 'group:system.user' },
    });
    await nextTick();

    expect(wrapper.emitted('update:modelValue')?.at(-1)?.[0]).toEqual([
      'system.user.create',
      'system.user.index',
    ]);
    wrapper.unmount();
  });

  it('filters to selected nodes without losing the complete selection set', async () => {
    const wrapper = shallowMount(PermissionPicker, {
      global: { renderStubDefaultSlot: true, stubs: { ATree: TreeStub, Tree: TreeStub, 'a-tree': TreeStub } },
      props: { checkStrictly: true, groups, modelValue: ['platform.user.create', 'platform.user.index'] },
    });

    wrapper.findComponent(RadioGroup).vm.$emit('update:value', 'selected');
    await nextTick();

    const visibleTree = wrapper.findComponent(TreeStub).props('treeData') as any[];
    expect(visibleTree[0].children[0].children.map((node: any) => node.key)).toEqual([
      'platform.user.index',
      'platform.user.create',
    ]);

    findButton(wrapper, '清空当前')?.vm.$emit('click');
    await nextTick();
    expect(wrapper.emitted('update:modelValue')?.at(-1)?.[0]).toEqual([]);
    wrapper.unmount();
  });

  it('does not show unselected descendants in selected-only mode', async () => {
    const wrapper = shallowMount(PermissionPicker, {
      global: { renderStubDefaultSlot: true, stubs: { ATree: TreeStub, Tree: TreeStub, 'a-tree': TreeStub } },
      props: { checkStrictly: true, groups: systemGroups, modelValue: ['system.user.index'] },
    });

    wrapper.findComponent(RadioGroup).vm.$emit('update:value', 'selected');
    await nextTick();

    const visibleTree = wrapper.findComponent(TreeStub).props('treeData') as any[];
    expect(visibleTree).toHaveLength(1);
    expect(visibleTree[0].key).toBe('group:system.user');
    expect(visibleTree[0].children).toEqual([
      expect.objectContaining({ key: 'system.user.index', children: [] }),
    ]);
    wrapper.unmount();
  });

  it('keeps non-selectable group keys out of selection while selecting visible nodes', async () => {
    const wrapper = shallowMount(PermissionPicker, {
      global: { renderStubDefaultSlot: true, stubs: { ATree: TreeStub, Tree: TreeStub, 'a-tree': TreeStub } },
      props: { checkStrictly: true, groups: systemGroups, modelValue: [] },
    });

    findButton(wrapper, '全选当前')?.vm.$emit('click');
    await nextTick();

    expect(wrapper.emitted('update:modelValue')?.at(-1)?.[0]).toEqual([
      'system.user.index',
      'system.user.create',
      'system.role.index',
    ]);
    expect(wrapper.emitted('update:modelValue')?.at(-1)?.[0]).not.toContain('group:system.user');
    wrapper.unmount();
  });

  it('selects a complete system group without submitting its group key', async () => {
    const wrapper = shallowMount(PermissionPicker, {
      global: { renderStubDefaultSlot: true, stubs: { ATree: TreeStub, Tree: TreeStub, 'a-tree': TreeStub } },
      props: { checkStrictly: true, groups: systemGroups, modelValue: [] },
    });
    const tree = wrapper.findComponent(TreeStub);

    tree.vm.$emit('check', [], {
      checked: true,
      node: { key: 'group:system.user' },
    });
    await nextTick();

    expect(wrapper.emitted('update:modelValue')?.at(-1)?.[0]).toEqual([
      'system.user.index',
      'system.user.create',
    ]);
    expect(wrapper.emitted('update:modelValue')?.at(-1)?.[0]).not.toContain('group:system.user');
    wrapper.unmount();
  });

  it('shows complete and partial selection states for system groups', async () => {
    const completeWrapper = shallowMount(PermissionPicker, {
      global: { renderStubDefaultSlot: true, stubs: { ATree: TreeStub, Tree: TreeStub, 'a-tree': TreeStub } },
      props: {
        checkStrictly: true,
        groups: systemGroups,
        modelValue: ['system.user.index', 'system.user.create'],
      },
    });
    await nextTick();

    expect(completeWrapper.findComponent(TreeStub).props('checkedKeys')).toEqual({
      checked: ['system.user.index', 'system.user.create', 'group:system.user'],
      halfChecked: [],
    });
    completeWrapper.unmount();

    const partialWrapper = shallowMount(PermissionPicker, {
      global: { renderStubDefaultSlot: true, stubs: { ATree: TreeStub, Tree: TreeStub, 'a-tree': TreeStub } },
      props: {
        checkStrictly: true,
        groups: systemGroups,
        modelValue: ['system.user.index'],
      },
    });
    await nextTick();

    expect(partialWrapper.findComponent(TreeStub).props('checkedKeys')).toEqual({
      checked: ['system.user.index'],
      halfChecked: ['group:system.user'],
    });
    partialWrapper.unmount();
  });

  it('preserves historical permission codes missing from the current directory', async () => {
    const wrapper = shallowMount(PermissionPicker, {
      global: { renderStubDefaultSlot: true, stubs: { ATree: TreeStub, Tree: TreeStub, 'a-tree': TreeStub } },
      props: { checkStrictly: true, groups: systemGroups, modelValue: ['system.legacy.export'] },
    });

    findButton(wrapper, '全选当前')?.vm.$emit('click');
    await nextTick();

    expect(wrapper.emitted('update:modelValue')?.at(-1)?.[0]).toEqual([
      'system.legacy.export',
      'system.user.index',
      'system.user.create',
      'system.role.index',
    ]);
    wrapper.unmount();
  });

  it('calculates nested directory half-selection without submitting directory keys', async () => {
    const wrapper = shallowMount(PermissionPicker, {
      global: { renderStubDefaultSlot: true, stubs: { ATree: TreeStub, Tree: TreeStub, 'a-tree': TreeStub } },
      props: {
        checkStrictly: true,
        groups: deepSystemGroups,
        modelValue: ['project.after-sale.index'],
      },
    });
    await nextTick();

    expect(wrapper.findComponent(TreeStub).props('checkedKeys')).toEqual({
      checked: ['project.after-sale.index'],
      halfChecked: ['group:menu:1', 'menu:2', 'menu:3'],
    });

    wrapper.findComponent(TreeStub).vm.$emit('check', [], {
      checked: true,
      node: { key: 'menu:3' },
    });
    await nextTick();

    expect(wrapper.emitted('update:modelValue')?.at(-1)?.[0]).toEqual([
      'project.after-sale.index',
      'project.after-sale.create',
    ]);
    expect(wrapper.emitted('update:modelValue')?.at(-1)?.[0]).not.toContain('menu:3');
    wrapper.unmount();
  });
});
