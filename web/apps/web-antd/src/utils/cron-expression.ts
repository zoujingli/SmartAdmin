import cronstrue from 'cronstrue/i18n';

type CronFieldRule = {
  label: string;
  minimum: number;
  maximum: number;
  names?: Record<string, number>;
  allowQuestion?: boolean;
};

const monthNames = {
  JAN: 1,
  FEB: 2,
  MAR: 3,
  APR: 4,
  MAY: 5,
  JUN: 6,
  JUL: 7,
  AUG: 8,
  SEP: 9,
  OCT: 10,
  NOV: 11,
  DEC: 12,
};

const weekdayNames = {
  SUN: 0,
  MON: 1,
  TUE: 2,
  WED: 3,
  THU: 4,
  FRI: 5,
  SAT: 6,
};

const cronFieldRules: CronFieldRule[] = [
  { label: '秒', minimum: 0, maximum: 59 },
  { label: '分', minimum: 0, maximum: 59 },
  { label: '时', minimum: 0, maximum: 23 },
  { label: '日', minimum: 1, maximum: 31, allowQuestion: true },
  { label: '月', minimum: 1, maximum: 12, names: monthNames },
  { label: '周', minimum: 0, maximum: 7, names: weekdayNames, allowQuestion: true },
];

/** 中文预览只放行 Platform 解析器支持的语法，避免翻译器展示后端无法保存的规则。 */
export function describeCronExpression(expression: string) {
  const fields = expression.trim().split(/\s+/);
  if (fields.length !== 6) throw new Error('表达式必须包含六段：秒 分 时 日 月 周');

  fields.forEach((field, index) => validateCronField(field, cronFieldRules[index]!));

  let translated: string;
  try {
    translated = cronstrue.toString(expression, { locale: 'zh_CN' });
  } catch {
    throw new Error('表达式格式无效，无法生成中文释义');
  }

  const [seconds, minutes, hours, day, month, weekday] = fields;
  const isFixedDailyTime = [seconds, minutes, hours].every((field) => /^\d+$/.test(field || ''))
    && day === '*'
    && month === '*'
    && weekday === '*';
  if (isFixedDailyTime) {
    return `每天 ${pad(hours || '0')}:${pad(minutes || '0')}:${pad(seconds || '0')} 执行`;
  }

  const description = translated.replaceAll(', ', '，');
  return /^\d+$/.test(seconds || '') && Number(seconds) === 0 ? `${description}；秒字段固定为 00` : description;
}

function validateCronField(field: string, rule: CronFieldRule) {
  const normalized = field.toUpperCase();
  if (!normalized || (normalized === '?' && !rule.allowQuestion) || (normalized.includes('?') && normalized !== '?')) {
    throw new Error(`表达式${rule.label}字段格式无效`);
  }

  for (const segment of normalized.split(',')) {
    const parts = segment.split('/');
    const rangeText = parts[0];
    const stepText = parts[1];
    if (parts.length > 2 || !rangeText || (stepText !== undefined && !/^\d+$/.test(stepText))) {
      throw new Error(`表达式${rule.label}字段列表或步长格式无效`);
    }

    const step = stepText === undefined ? 1 : Number(stepText);
    if (step < 1) throw new Error(`表达式${rule.label}字段步长必须为正整数`);

    const range = rangeText.split('-');
    let start: number;
    let end: number;
    if (rangeText === '*' || (rangeText === '?' && rule.allowQuestion)) {
      start = rule.minimum;
      end = rule.maximum;
    } else if (range.length === 2 && range[1] !== undefined) {
      start = parseCronValue(range[0] || '', rule);
      end = parseCronValue(range[1], rule);
    } else if (range.length === 1) {
      start = parseCronValue(rangeText, rule);
      end = stepText === undefined ? start : rule.maximum;
    } else {
      throw new Error(`表达式${rule.label}字段范围格式无效`);
    }

    if (start > end) throw new Error(`表达式${rule.label}字段范围起始值不能大于结束值`);
  }
}

function parseCronValue(value: string, rule: CronFieldRule) {
  const namedValue = rule.names?.[value];
  if (namedValue !== undefined) return namedValue;
  if (!/^\d+$/.test(value)) throw new Error(`表达式${rule.label}字段包含不支持的值`);

  const number = Number(value);
  if (number < rule.minimum || number > rule.maximum) {
    throw new Error(`表达式${rule.label}字段值必须在 ${rule.minimum} 到 ${rule.maximum} 之间`);
  }

  return number;
}

function pad(value: string) {
  return String(Number(value)).padStart(2, '0');
}
