<?php

declare(strict_types=1);

namespace App\Enums;

use Illuminate\Support\Carbon;

enum SiteThemePreset: string
{
    case Christmas = 'christmas';
    case NewYear = 'new_year';
    case LunarNewYear = 'lunar_new_year';
    case Ramadan = 'ramadan';
    case Easter = 'easter';
    case Independence = 'independence';

    public function isImplemented(): bool
    {
        return match ($this) {
            self::Christmas,
            self::NewYear,
            self::LunarNewYear,
            self::Ramadan,
            self::Easter,
            self::Independence => true,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Christmas => __('Natal (Classic Festive)'),
            self::NewYear => __('Tahun Baru'),
            self::LunarNewYear => __('Tahun Baru Imlek'),
            self::Ramadan => __('Ramadan & Idulfitri'),
            self::Easter => __('Paskah'),
            self::Independence => __('Hari Kemerdekaan RI'),
        };
    }

    public function dropdownLabel(): string
    {
        if ($this->isImplemented()) {
            return $this->label();
        }

        return $this->label().' ('.__('Segera Hadir').')';
    }

    public function badgeColor(): string
    {
        return match ($this) {
            self::Christmas => 'danger',
            self::NewYear => 'info',
            self::LunarNewYear => 'warning',
            self::Ramadan => 'success',
            self::Easter => 'primary',
            self::Independence => 'danger',
        };
    }

    public function defaultCampaignVersion(?Carbon $now = null): string
    {
        $year = ($now ?? now((string) config('app.timezone', 'Asia/Jakarta')))->format('Y');

        return "{$this->value}-{$year}-v1";
    }

    /**
     * @return array<string, string>
     */
    public static function selectOptions(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            $options[$case->value] = $case->dropdownLabel();
        }

        return $options;
    }

    /**
     * @return array<string, string>
     */
    public static function filterOptions(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }

    /**
     * @return list<string>
     */
    public static function implementedValues(): array
    {
        return array_values(array_map(
            static fn (self $case): string => $case->value,
            array_filter(self::cases(), static fn (self $case): bool => $case->isImplemented())
        ));
    }

    /**
     * @return list<string>
     */
    public static function allValues(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
