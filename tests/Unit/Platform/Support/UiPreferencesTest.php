<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace Tests\Unit\Platform\Support;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Platform\Support\UiPreferences;

/**
 * 默认样式直接决定所有用户能否正常使用页面，非法配置必须安全回退。
 * @internal
 */
#[CoversClass(UiPreferences::class)]
final class UiPreferencesTest extends TestCase
{
    public function testInvalidDimensionsAndStructuredLeafValuesCannotBreakTheInterface(): void
    {
        $value = UiPreferences::normalize([
            'theme' => ['fontSize' => 0, 'radius' => '999', 'colorPrimary' => 'url(https://invalid.example)', 'mode' => []],
            'sidebar' => ['width' => 99999],
        ]);
        self::assertSame(16, $value['theme']['fontSize']);
        self::assertSame('0.5', $value['theme']['radius']);
        self::assertSame('hsl(212 100% 45%)', $value['theme']['colorPrimary']);
        self::assertSame('dark', $value['theme']['mode']);
        self::assertSame(224, $value['sidebar']['width']);
    }

    public function testAdvancedSettingsAndExplicitFalseSurviveNormalization(): void
    {
        $value = UiPreferences::normalize([
            'header' => ['mode' => 'auto-scroll', 'menuAlign' => 'center'],
            'theme' => ['mode' => 'auto', 'fontSize' => 18, 'radius' => '0', 'colorPrimary' => '#1677ff'],
            'sidebar' => ['width' => 280], 'footer' => ['enable' => false, 'fixed' => true],
            'widget' => ['notification' => false], 'unsafe' => ['route' => '/unsafe'],
        ]);
        self::assertSame('auto-scroll', $value['header']['mode']);
        self::assertSame('auto', $value['theme']['mode']);
        self::assertSame(18, $value['theme']['fontSize']);
        self::assertSame('0', $value['theme']['radius']);
        self::assertSame('#1677ff', $value['theme']['colorPrimary']);
        self::assertSame(280, $value['sidebar']['width']);
        self::assertSame(['enable' => false, 'fixed' => true], $value['footer']);
        self::assertFalse($value['widget']['notification']);
        self::assertArrayNotHasKey('unsafe', $value);
    }

    public function testMalformedColorExpressionsFallBackBeforeTheyReachAllUsers(): void
    {
        foreach ([
            'rgb(1)', 'hsl(1)', 'rgb(,,)', 'rgb(1, 2)', 'rgb(1 2)',
            'rgba(1, 2, 3,)', 'rgb(1 2 3 /)', 'rgb(1, 2 3)', 'rgb(1%, 2, 3%)',
            'hsl(120 50 50)', 'hsl(120%, 50%, 50%)', 'hsla(120, 50%, 50%, .)',
            'rgb(1 2 3 4)', 'rgb(1/2/3)', 'rgb(+ - .)', 'rgb(1. 2. 3.)', '#12345',
            'rgb(var(--primary))', 'hsl(calc(120) 50% 50%)', 'red',
        ] as $color) {
            $value = UiPreferences::normalize(['theme' => ['colorPrimary' => $color]]);
            self::assertSame(UiPreferences::defaults()['theme']['colorPrimary'], $value['theme']['colorPrimary'], $color);
        }
    }

    public function testCompleteNumericColorsKeepTheirValues(): void
    {
        foreach ([
            '#abc', '#1677FF', 'rgb(255, 0, 16)', 'RGB(100%, 0%, 50%)',
            'rgba(255, 0, 16, .5)', 'rgb(255 0 16)', 'rgb(25% 50% 75% / 50%)',
            'rgba(255 0 16 / 0.5)', 'hsl(212 100% 45%)', 'hsl(212, 100%, 45%)',
            'hsla(212, 100%, 45%, .5)', 'hsla(212 100% 45% / 50%)',
            'rgb(-10 260 +30)', 'hsl(+120 -10% 150%)',
        ] as $color) {
            $value = UiPreferences::normalize(['theme' => ['colorPrimary' => ' ' . $color . ' ']]);
            self::assertSame($color, $value['theme']['colorPrimary'], $color);
        }
    }
}
