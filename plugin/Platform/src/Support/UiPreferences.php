<?php

declare(strict_types=1);
/**
 * This file is part of SmartAdmin.
 *
 * @contact Anyon <zoujingli@qq.com>
 * @license https://github.com/zoujingli/SmartAdmin/blob/master/LICENSE
 * @document https://zoujingli.github.io/SmartAdmin
 */

namespace Platform\Support;

/**
 * 平台与业务端共用的 UI 样式配置白名单。
 *
 * 配置只保存布局、主题和常用部件，账号级偏好仍由 UserPreferenceService 负责，
 * 避免客户管理员把任意前端对象写入配置或影响权限、路由和认证行为。
 */
final class UiPreferences
{
    /**
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        return [
            'app' => [
                'layout' => 'sidebar-nav',
                'authPageLayout' => 'panel-right',
                'contentCompact' => 'wide',
                'colorGrayMode' => false,
                'colorWeakMode' => false,
            ],
            'breadcrumb' => [
                'enable' => true,
                'hideOnlyOne' => false,
                'showHome' => false,
                'showIcon' => true,
                'styleType' => 'normal',
            ],
            'footer' => [
                'enable' => false,
                'fixed' => false,
            ],
            'header' => [
                'enable' => true,
                'menuAlign' => 'start',
                'mode' => 'fixed',
            ],
            'navigation' => [
                'accordion' => true,
                'split' => true,
                'styleType' => 'rounded',
            ],
            'sidebar' => [
                'collapsed' => false,
                'collapsedButton' => true,
                'enable' => true,
                'expandOnHover' => true,
                'fixedButton' => true,
                'width' => 224,
            ],
            'tabbar' => [
                'draggable' => true,
                'enable' => true,
                'persist' => true,
                'showIcon' => true,
                'styleType' => 'chrome',
            ],
            'theme' => [
                'builtinType' => 'default',
                'colorPrimary' => 'hsl(212 100% 45%)',
                'fontSize' => 16,
                'mode' => 'dark',
                'radius' => '0.5',
                'semiDarkHeader' => false,
                'semiDarkSidebar' => false,
            ],
            'transition' => [
                'enable' => true,
                'name' => 'fade-slide',
                'progress' => true,
            ],
            'widget' => [
                'fullscreen' => true,
                'globalSearch' => true,
                'languageToggle' => true,
                'lockScreen' => true,
                'notification' => true,
                'refresh' => true,
                'sidebarToggle' => true,
                'themeToggle' => true,
            ],
        ];
    }

    /**
     * 合并默认值并只保留已声明的叶子字段。
     *
     * @return array<string, mixed>
     */
    public static function normalize(mixed $value): array
    {
        if (is_string($value)) {
            $decoded = json_decode(trim($value), true);
            $value = is_array($decoded) ? $decoded : [];
        }
        if (!is_array($value)) {
            $value = [];
        }

        return self::normalizeNode($value, self::defaults());
    }

    /**
     * @param array<string, mixed> $value
     * @param array<string, mixed> $template
     * @return array<string, mixed>
     */
    private static function normalizeNode(array $value, array $template, string $prefix = ''): array
    {
        $result = [];
        foreach ($template as $key => $default) {
            if (!array_key_exists($key, $value)) {
                $result[$key] = $default;
                continue;
            }

            $current = $value[$key];
            $path = $prefix === '' ? $key : $prefix . '.' . $key;
            if (is_array($default)) {
                $result[$key] = is_array($current)
                    ? self::normalizeNode($current, $default, $path)
                    : $default;
                continue;
            }

            $result[$key] = self::normalizeLeaf($current, $default, $path);
        }

        return $result;
    }

    private static function normalizeLeaf(mixed $value, mixed $default, string $path): mixed
    {
        // 样式直接作用于所有用户的页面，结构化叶子和超范围尺寸不能进入运行期。
        if (!is_scalar($value)) {
            return $default;
        }
        if (in_array($path, ['theme.fontSize', 'sidebar.width'], true)) {
            [$min, $max] = $path === 'theme.fontSize' ? [15, 22] : [160, 320];
            $number = filter_var($value, FILTER_VALIDATE_INT);
            return $number !== false && $number >= $min && $number <= $max ? $number : $default;
        }
        if ($path === 'theme.radius') {
            return in_array((string)$value, ['0', '0.25', '0.5', '0.75', '1'], true) ? (string)$value : $default;
        }
        if ($path === 'theme.colorPrimary') {
            // 完整校验三通道及可选透明度，避免非法颜色通过 API 后被前端解析为黑色。
            // 逗号 RGB 的单位必须一致；HSL 的饱和度与亮度必须是百分比，不接受 CSS 外部引用。
            $color = trim((string)$value);
            $number = '[+-]?(?:\d+(?:\.\d+)?|\.\d+)';
            $alpha = $number . '%?';
            $rgbComma = '(?:' . implode('\s*,\s*', array_fill(0, 3, $number))
                . '|' . implode('\s*,\s*', array_fill(0, 3, $number . '%')) . ')';
            $hslComma = "{$number}\\s*,\\s*{$number}%\\s*,\\s*{$number}%";
            $rgbSpace = "{$number}%?\\s+{$number}%?\\s+{$number}%?";
            $hslSpace = "{$number}\\s+{$number}%\\s+{$number}%";
            $rgb = "(?:{$rgbComma}(?:\\s*,\\s*{$alpha})?|{$rgbSpace}(?:\\s*/\\s*{$alpha})?)";
            $hsl = "(?:{$hslComma}(?:\\s*,\\s*{$alpha})?|{$hslSpace}(?:\\s*/\\s*{$alpha})?)";
            $pattern = "~\\A(?:#[0-9a-f]{3}(?:[0-9a-f]{3})?|rgba?\\(\\s*{$rgb}\\s*\\)|hsla?\\(\\s*{$hsl}\\s*\\))\\z~i";
            return preg_match($pattern, $color) === 1 ? $color : $default;
        }
        if (is_bool($default)) {
            if (is_bool($value)) {
                return $value;
            }
            if (is_int($value) || is_string($value)) {
                return filter_var($value, FILTER_VALIDATE_BOOL);
            }
            return $default;
        }

        if (is_int($default)) {
            $number = filter_var($value, FILTER_VALIDATE_INT);
            return $number === false ? $default : max(0, (int)$number);
        }

        $text = trim((string)$value);
        if ($text === '') {
            return $default;
        }

        return match ($default) {
            'sidebar-nav', 'header-nav', 'mixed-nav', 'full-content' => in_array($text, ['sidebar-nav', 'header-nav', 'mixed-nav', 'full-content'], true) ? $text : $default,
            'panel-left', 'panel-right' => in_array($text, ['panel-left', 'panel-center', 'panel-right'], true) ? $text : $default,
            'wide', 'compact' => in_array($text, ['wide', 'compact'], true) ? $text : $default,
            'normal', 'background' => in_array($text, ['normal', 'background'], true) ? $text : $default,
            'start', 'center', 'end' => in_array($text, ['start', 'center', 'end'], true) ? $text : $default,
            'fixed', 'static', 'auto', 'auto-scroll' => in_array($text, ['fixed', 'static', 'auto', 'auto-scroll'], true) ? $text : $default,
            'plain', 'rounded' => in_array($text, ['plain', 'rounded'], true) ? $text : $default,
            'chrome', 'card', 'brisk' => in_array($text, ['chrome', 'card', 'brisk', 'plain'], true) ? $text : $default,
            'default', 'deep-blue', 'deep-green', 'green', 'orange', 'pink', 'red', 'rose', 'sky-blue', 'slate', 'stone', 'violet', 'yellow', 'zinc', 'neutral', 'gray', 'custom' => in_array($text, ['default', 'deep-blue', 'deep-green', 'green', 'orange', 'pink', 'red', 'rose', 'sky-blue', 'slate', 'stone', 'violet', 'yellow', 'zinc', 'neutral', 'gray', 'custom'], true) ? $text : $default,
            'dark', 'light' => in_array($text, ['dark', 'light', 'auto'], true) ? $text : $default,
            'fade', 'fade-down', 'fade-slide', 'fade-up' => in_array($text, ['fade', 'fade-down', 'fade-slide', 'fade-up'], true) ? $text : $default,
            default => mb_substr($text, 0, 255),
        };
    }
}
