<template>
  <template v-if="!fixedIndependent">
    <FormItem label="数据库模式">
      <RadioGroup
        :disabled="disabled"
        :options="modeOptions"
        option-type="button"
        :value="mode"
        @update:value="(value) => emit('update:mode', value as TenantApi.DatabaseMode)"
      />
    </FormItem>
  </template>

  <template v-if="mode === 'independent'">
    <div class="mb-1 mt-1 text-sm font-medium">独立数据库连接</div>
    <p class="mb-3 text-xs text-muted-foreground">
      仅支持 MySQL。连接测试只读取数据库名称和版本，不会写入客户数据。
    </p>
    <Row :gutter="[16, 0]">
      <Col :sm="16" :span="24">
        <FormItem label="数据库地址" required>
          <Input
            :disabled="disabled"
            :maxlength="255"
            :value="connection.host"
            placeholder="例如 127.0.0.1 或 db.example.com"
            @update:value="(value) => updateConnection('host', value)"
          />
        </FormItem>
      </Col>
      <Col :sm="8" :span="24">
        <FormItem label="端口" required>
          <InputNumber
            class="w-full"
            :disabled="disabled"
            :max="65535"
            :min="1"
            :value="connection.port"
            @update:value="(value) => updateConnection('port', Number(value || 3306))"
          />
        </FormItem>
      </Col>
      <Col :sm="12" :span="24">
        <FormItem label="数据库名" required>
          <Input
            :disabled="disabled"
            :maxlength="64"
            :value="connection.database"
            placeholder="请输入数据库名"
            @update:value="(value) => updateConnection('database', value)"
          />
        </FormItem>
      </Col>
      <Col :sm="12" :span="24">
        <FormItem label="数据库账号" required>
          <Input
            :disabled="disabled"
            :maxlength="128"
            :value="connection.username"
            placeholder="请输入数据库账号"
            @update:value="(value) => updateConnection('username', value)"
          />
        </FormItem>
      </Col>
      <Col :span="24">
        <FormItem :label="passwordOptional ? '数据库密码（留空沿用已保存密码）' : '数据库密码'" :required="!passwordOptional">
          <InputPassword
            autocomplete="new-password"
            :disabled="disabled"
            :placeholder="passwordOptional ? '留空沿用已保存密码' : '请输入数据库密码'"
            :value="connection.password || ''"
            @update:value="(value) => updateConnection('password', value)"
          />
        </FormItem>
      </Col>
      <Col :span="24">
        <div class="flex w-full flex-wrap items-start gap-3">
          <Button
            type="primary"
            :disabled="disabled || testDisabled"
            :loading="testing"
            :title="testDisabled ? '请先完整填写独立数据库连接信息' : undefined"
            @click="emit('test')"
          >
            测试连接
          </Button>
          <span v-if="testDisabled && !testing" class="text-xs text-muted-foreground">
            {{ passwordOptional ? '请填写地址、端口、数据库名和账号后测试。' : '请填写地址、端口、数据库名、账号和密码后测试。' }}
          </span>
          <Alert v-if="testResult" class="mb-0 min-w-0 flex-1" type="success" show-icon :message="testResult" />
        </div>
      </Col>
    </Row>
  </template>
</template>

<script setup lang="ts">
import { computed } from 'vue';
import { Alert, Button, Col, FormItem, Input, InputNumber, InputPassword, RadioGroup, Row } from 'ant-design-vue';

import type { TenantApi } from '@plugin/Platform/stc/view/api';

interface Props {
  connection: TenantApi.WorkspaceConnectionInput;
  disabled?: boolean;
  fixedIndependent?: boolean;
  mode: TenantApi.DatabaseMode;
  passwordOptional?: boolean;
  testResult?: string;
  testing?: boolean;
}

const props = withDefaults(defineProps<Props>(), {
  disabled: false,
  fixedIndependent: false,
  passwordOptional: false,
  testResult: '',
  testing: false,
});

const emit = defineEmits<{
  (event: 'test'): void;
  (event: 'update:connection', value: TenantApi.WorkspaceConnectionInput): void;
  (event: 'update:mode', value: TenantApi.DatabaseMode): void;
}>();

const modeOptions = [
  { label: '公共数据库', value: 'public' },
  { label: '独立数据库', value: 'independent' },
];

const testDisabled = computed(() => {
  const connection = props.connection;
  return !connection.host.trim()
    || !connection.database.trim()
    || !connection.username.trim()
    || !Number(connection.port)
    || (!props.passwordOptional && !connection.password);
});

function updateConnection(key: keyof TenantApi.WorkspaceConnectionInput, value: string | number) {
  emit('update:connection', { ...props.connection, [key]: value });
}
</script>
