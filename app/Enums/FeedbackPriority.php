<?php

declare(strict_types=1);

namespace App\Enums;

enum FeedbackPriority: string
{
    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';
    case Critical = 'critical';

    public function label(): string
    {
        return match ($this) {
            self::Low => __('Rendah'),
            self::Medium => __('Sedang'),
            self::High => __('Tinggi'),
            self::Critical => __('Kritis'),
        };
    }

    /**
     * Label baku Bahasa Indonesia untuk konsistensi kolom ekspor akreditasi RS.
     */
    public function bakuLabel(): string
    {
        return match ($this) {
            self::Low => 'Rendah',
            self::Medium => 'Sedang',
            self::High => 'Tinggi',
            self::Critical => 'Kritis',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Low => 'gray',
            self::Medium => 'info',
            self::High => 'warning',
            self::Critical => 'danger',
        };
    }

    public function slaHours(): int
    {
        $default = match ($this) {
            self::Critical => 24,
            self::High => 48,
            self::Medium => 72,
            self::Low => 168,
        };

        return max(1, (int) config('feedback_sla.hours_by_priority.'.$this->value, $default));
    }

    public function approachingHours(): int
    {
        $default = match ($this) {
            self::Critical => 6,
            self::High => 12,
            self::Medium => 24,
            self::Low => 24,
        };

        return max(1, (int) config('feedback_sla.approaching_hours_by_priority.'.$this->value, $default));
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::Critical->value => self::Critical->label(),
            self::High->value => self::High->label(),
            self::Medium->value => self::Medium->label(),
            self::Low->value => self::Low->label(),
        ];
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
