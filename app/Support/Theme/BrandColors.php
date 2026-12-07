<?php

declare(strict_types=1);

namespace App\Support\Theme;

use Filament\Support\Colors\Color;
use Filament\Support\Facades\FilamentColor;

final class BrandColors
{
    /**
     * RS Elisabeth Clinical Teal (primary palette):
     * - Shade 500 = #14B8A6 (dark primary button; contrast vs #05201C = 6.86:1 WCAG AA+)
     * - Shade 300 = #5EEAD4 (dark accent text; contrast vs #0F3A3A = 8.42:1, vs #0F1829 = 12.00:1)
     * - Shade 600 = #0F766E (light primary button; contrast vs #FFFFFF = 5.47:1 WCAG AA)
     * - Shade 700 = #115E59 (light hover; contrast vs #FFFFFF = 7.45:1 WCAG AAA)
     *
     * @return array<int, string>
     */
    public static function primary(): array
    {
        return [
            50 => '#f0fdfa',
            100 => '#ccfbf1',
            200 => '#99f6e4',
            300 => '#5eead4',
            400 => '#2dd4bf',
            500 => '#14b8a6',
            600 => '#0f766e',
            700 => '#115e59',
            800 => '#134e4a',
            900 => '#0f3a3a',
            950 => '#05201c',
        ];
    }

    /**
     * RS Elisabeth Clinical Emerald (success semantic palette):
     * - Shade 400 = #34D399 (dark success text; contrast vs #0B1A1B = 9.27:1 WCAG AAA)
     * - Shade 600 = #0F7A59 (light success button; contrast vs #FFFFFF = 5.32:1 WCAG AA)
     *
     * @return array<int, string>
     */
    public static function secondary(): array
    {
        return [
            50 => '#ecfdf5',
            100 => '#d1fae5',
            200 => '#a7f3d0',
            300 => '#6ee7b7',
            400 => '#34d399',
            500 => '#159e74',
            600 => '#0f7a59',
            700 => '#0c6147',
            800 => '#094d38',
            900 => '#0b1a1b',
            950 => '#052e21',
        ];
    }

    /**
     * Deep Navy-Slate neutrals aligned with the RS Elisabeth Dark/Light surface tokens:
     * - 950 = #0A101C (dark page), 900 = #0F1829 (dark card), 800 = #1E2A3F (dark border),
     *   700 = #26344D (dark input border), 400 = #9AA8BD (dark secondary text, 7.36:1 vs #0F1829).
     *
     * @return array<int, string>
     */
    public static function neutral(): array
    {
        return [
            50 => '#f8fafc',
            100 => '#f1f5f9',
            200 => '#e2e8f0',
            300 => '#cbd5e1',
            400 => '#9aa8bd',
            500 => '#64748b',
            600 => '#475569',
            700 => '#26344d',
            800 => '#1e2a3f',
            900 => '#0f1829',
            950 => '#0a101c',
        ];
    }

    /**
     * Calibrated sky-blue info ramp (#7DB7FF on #0D172A = 8.60:1 WCAG AAA).
     *
     * @return array<int, string>
     */
    public static function info(): array
    {
        return [
            50 => '#eff6ff',
            100 => '#dbeafe',
            200 => '#bfdbfe',
            300 => '#7db7ff',
            400 => '#60a5fa',
            500 => '#3b82f6',
            600 => '#1d4ed8',
            700 => '#1e40af',
            800 => '#1d3b6b',
            900 => '#0d172a',
            950 => '#091120',
        ];
    }

    /**
     * Calibrated amber warning ramp (#FBBF24 on #171409 = 11.03:1 WCAG AAA).
     *
     * @return array<int, string>
     */
    public static function warning(): array
    {
        return [
            50 => '#fffbeb',
            100 => '#fef3c7',
            200 => '#fde68a',
            300 => '#fcd34d',
            400 => '#fbbf24',
            500 => '#f59e0b',
            600 => '#b45309',
            700 => '#92400e',
            800 => '#4a3512',
            900 => '#171409',
            950 => '#120f06',
        ];
    }

    /**
     * Semantic color map for Filament 5.7 components and panel registration.
     *
     * @return array<string, array<int, string>>
     */
    public static function filamentColors(): array
    {
        return [
            'primary' => self::primary(),
            'gray' => self::neutral(),
            'info' => self::info(),
            'success' => self::secondary(),
            'warning' => self::warning(),
            'danger' => Color::Rose,
        ];
    }

    public static function register(): void
    {
        FilamentColor::register(self::filamentColors());
    }
}
