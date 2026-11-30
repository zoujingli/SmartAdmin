import { describe, expect, it } from 'vitest';
import { describeCronExpression } from '../cron-expression';

describe('describeCronExpression', () => {
  it('describes a fixed daily time with seconds', () => {
    expect(describeCronExpression('0 45 3 * * *')).toBe('每天 03:45:00 执行');
  });

  it('keeps a fixed zero second from implying a per-minute schedule', () => {
    expect(describeCronExpression('0 0 9 * * SUN')).toBe('在上午 09:00，仅星期日；秒字段固定为 00');
  });

  it('rejects special syntax that the scheduler does not support', () => {
    expect(() => describeCronExpression('0 0 0 L * *')).toThrow('表达式');
  });

  it('accepts ranges, steps, aliases, and question marks supported by the scheduler', () => {
    expect(() => describeCronExpression('0-10/2 45 3 1-31 JAN-MAR MON-FRI')).not.toThrow();
    expect(() => describeCronExpression('0 0 9 ? * SUN')).not.toThrow();
  });
});
