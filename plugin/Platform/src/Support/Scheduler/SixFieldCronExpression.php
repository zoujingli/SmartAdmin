<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace Platform\Support\Scheduler;

/**
 * 解析平台任务使用的六字段 Crontab，并按当前 PHP 时区计算下一次执行时间。
 */
final class SixFieldCronExpression
{
    private const SEARCH_DAYS = 366 * 8;

    /** @var array{second:list<int>,minute:list<int>,hour:list<int>,day:list<int>,month:list<int>,weekday:list<int>} */
    private array $fields;

    /** @var array{0:bool,1:bool} */
    private array $dayWildcards;

    public function __construct(string $expression)
    {
        $parts = preg_split('/\s+/', trim($expression));
        if (!is_array($parts) || count($parts) !== 6) {
            throw new \InvalidArgumentException('表达式必须包含秒、分、时、日、月、周六段');
        }

        $months = [
            'JAN' => 1, 'FEB' => 2, 'MAR' => 3, 'APR' => 4, 'MAY' => 5, 'JUN' => 6,
            'JUL' => 7, 'AUG' => 8, 'SEP' => 9, 'OCT' => 10, 'NOV' => 11, 'DEC' => 12,
        ];
        $weekdays = [
            'SUN' => 0, 'MON' => 1, 'TUE' => 2, 'WED' => 3, 'THU' => 4, 'FRI' => 5, 'SAT' => 6,
        ];
        $second = self::parseField($parts[0], 0, 59);
        $minute = self::parseField($parts[1], 0, 59);
        $hour = self::parseField($parts[2], 0, 23);
        $day = self::parseField($parts[3], 1, 31, allowQuestion: true);
        $month = self::parseField($parts[4], 1, 12, $months);
        $weekday = self::parseField($parts[5], 0, 7, $weekdays, true);

        // 先把表达式编译成升序候选值，执行时只需匹配日期并组合时分秒。
        $this->fields = [
            'second' => $second['values'],
            'minute' => $minute['values'],
            'hour' => $hour['values'],
            'day' => $day['values'],
            'month' => $month['values'],
            'weekday' => array_values(array_unique(array_map(static fn (int $value): int => $value === 7 ? 0 : $value, $weekday['values']))),
        ];
        $this->dayWildcards = [$day['wildcard'], $weekday['wildcard']];
    }

    public function getNextRunDate(\DateTimeImmutable $base): \DateTimeImmutable
    {
        $dayStart = $base->setTime(0, 0, 0);
        // 日历字段不含年份，八年窗口覆盖公历闰日最长间隔，并避免逐秒扫描远期表达式。
        for ($offset = 0; $offset < self::SEARCH_DAYS; ++$offset) {
            $day = $offset === 0 ? $dayStart : $dayStart->modify(sprintf('+%d days', $offset));
            if (!$this->matchesDate($day)) {
                continue;
            }

            foreach ($this->fields['hour'] as $hour) {
                foreach ($this->fields['minute'] as $minute) {
                    foreach ($this->fields['second'] as $second) {
                        $candidate = $day->setTime($hour, $minute, $second);
                        if ($candidate > $base) {
                            return $candidate;
                        }
                    }
                }
            }
        }

        throw new \RuntimeException('表达式在未来八年内没有可执行时间');
    }

    /**
     * @param array<string, int> $names
     * @return array{values:list<int>,wildcard:bool}
     */
    private static function parseField(
        string $field,
        int $minimum,
        int $maximum,
        array $names = [],
        bool $allowQuestion = false,
    ): array {
        $field = strtoupper($field);
        if ($field === '' || ($field === '?' && !$allowQuestion)) {
            throw new \InvalidArgumentException('字段格式无效');
        }
        if (str_contains($field, '?') && $field !== '?') {
            throw new \InvalidArgumentException('问号只能单独用于日或周字段');
        }

        // 通配、列表、范围和步长统一展开为有限集合，越界及空分段在这里拒绝。
        $values = [];
        foreach (explode(',', $field) as $segment) {
            $parts = explode('/', $segment);
            if (count($parts) > 2 || $parts[0] === '') {
                throw new \InvalidArgumentException('字段列表或步长格式无效');
            }

            $step = isset($parts[1]) && ctype_digit($parts[1]) ? (int)$parts[1] : 1;
            if ((isset($parts[1]) && !ctype_digit($parts[1])) || $step < 1) {
                throw new \InvalidArgumentException('字段步长必须为正整数');
            }

            $range = explode('-', $parts[0]);
            if ($parts[0] === '*' || ($parts[0] === '?' && $allowQuestion)) {
                $start = $minimum;
                $end = $maximum;
            } elseif (count($range) === 2) {
                $start = self::parseValue($range[0], $minimum, $maximum, $names);
                $end = self::parseValue($range[1], $minimum, $maximum, $names);
            } elseif (count($range) === 1) {
                $start = self::parseValue($range[0], $minimum, $maximum, $names);
                $end = isset($parts[1]) ? $maximum : $start;
            } else {
                throw new \InvalidArgumentException('字段范围格式无效');
            }

            if ($start > $end) {
                throw new \InvalidArgumentException('字段范围起始值不能大于结束值');
            }

            for ($value = $start; $value <= $end;) {
                $values[$value] = true;
                if ($step > $end - $value) {
                    break;
                }
                $value += $step;
            }
        }

        if ($values === []) {
            throw new \InvalidArgumentException('字段不能为空');
        }

        ksort($values);

        return [
            'values' => array_map('intval', array_keys($values)),
            // 完整范围仍是显式日历限制，不能被等同于 * 后跳过日/周并集匹配。
            'wildcard' => $field === '*' || ($allowQuestion && $field === '?'),
        ];
    }

    /**
     * @param array<string, int> $names
     */
    private static function parseValue(string $value, int $minimum, int $maximum, array $names): int
    {
        if (isset($names[$value])) {
            return $names[$value];
        }
        if (!ctype_digit($value)) {
            throw new \InvalidArgumentException('字段只支持数字和有效的月份、星期缩写');
        }

        $number = (int)$value;
        if ($number < $minimum || $number > $maximum) {
            throw new \InvalidArgumentException(sprintf('字段值必须在 %d 到 %d 之间', $minimum, $maximum));
        }

        return $number;
    }

    private function matchesDate(\DateTimeImmutable $day): bool
    {
        if (!in_array((int)$day->format('n'), $this->fields['month'], true)) {
            return false;
        }

        $dayOfMonthMatches = in_array((int)$day->format('j'), $this->fields['day'], true);
        $dayOfWeekMatches = in_array((int)$day->format('w'), $this->fields['weekday'], true);
        [$dayOfMonthWildcard, $dayOfWeekWildcard] = $this->dayWildcards;

        // 日与周都有限制时遵循 Cron 规则取并集，只有一侧受限时则按受限侧匹配。
        if ($dayOfMonthWildcard && $dayOfWeekWildcard) {
            return true;
        }
        if ($dayOfMonthWildcard) {
            return $dayOfWeekMatches;
        }
        if ($dayOfWeekWildcard) {
            return $dayOfMonthMatches;
        }

        return $dayOfMonthMatches || $dayOfWeekMatches;
    }
}
