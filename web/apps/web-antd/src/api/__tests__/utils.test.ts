import { describe, expect, it } from 'vitest';

import { sanitizeErrorForLog, sanitizeLogValue } from '#/api/utils';

describe('API 日志脱敏', () => {
  it('递归脱敏密码、令牌和数据库连接信息', () => {
    const value = sanitizeLogValue({
      password: 'p@ss',
      token: 'token-value',
      workspace_connection: {
        host: 'db.internal',
        username: 'saas',
        database: 'customer_a',
      },
      safe: 'visible',
    }) as Record<string, any>;

    expect(value).toMatchObject({
      password: '[已脱敏]',
      token: '[已脱敏]',
      workspace_connection: '[已脱敏]',
      safe: 'visible',
    });
  });

  it('限制递归深度、数组数量和字符串长度', () => {
    const nested = { level: { level: { level: { level: { value: 'hidden' } } } } };
    const list = Array.from({ length: 55 }, (_, index) => index);
    const longText = 'a'.repeat(600);
    const value = sanitizeLogValue({ nested, list, longText }) as Record<string, any>;

    expect(value.nested.level.level.level).toBe('[已截断]');
    expect(value.list).toHaveLength(50);
    expect(value.longText).toHaveLength(500);
  });

  it('脱敏文本中的 Bearer 和 Basic 凭据', () => {
    const value = sanitizeLogValue('Authorization: Bearer abc123, Basic dGVzdA==');

    expect(value).toBe('Authorization: [已脱敏], Basic [已脱敏]');
  });

  it('错误日志只保留摘要，不输出 Axios 配置和原始响应对象', () => {
    const value = sanitizeErrorForLog({
      name: 'AxiosError',
      message: 'request failed password=secret',
      code: 'ERR_BAD_REQUEST',
      config: { data: { password: 'secret' }, headers: { Authorization: 'Bearer secret' } },
      request: { responseText: 'secret' },
      response: {
        status: 500,
        data: { code: 500, info: 'database=customer_a failed', path: '/platform/workspace' },
      },
    });

    expect(value).toEqual({
      name: 'AxiosError',
      message: 'request failed password=[已脱敏]',
      code: 'ERR_BAD_REQUEST',
      status: 500,
      response: { code: 500, info: 'database=[已脱敏] failed', path: '/platform/workspace' },
    });
    expect(value).not.toHaveProperty('config');
    expect(value).not.toHaveProperty('request');
  });
});
