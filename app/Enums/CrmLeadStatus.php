<?php

declare(strict_types=1);

namespace App\Enums;

enum CrmLeadStatus: string
{
    case New = 'new';
    case Contacted = 'contacted';
    case Qualified = 'qualified';
    case Converted = 'converted';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::New => __('Baru'),
            self::Contacted => __('Dihubungi'),
            self::Qualified => __('Kualifikasi'),
            self::Converted => __('Terkonversi'),
            self::Closed => __('Ditutup'),
        };
    }

    public function bakuLabel(): string
    {
        return match ($this) {
            self::New => 'Baru',
            self::Contacted => 'Dihubungi',
            self::Qualified => 'Kualifikasi',
            self::Converted => 'Terkonversi',
            self::Closed => 'Ditutup',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::New => 'info',
            self::Contacted => 'warning',
            self::Qualified => 'primary',
            self::Converted => 'success',
            self::Closed => 'gray',
        };
    }

    public function pipelineStageLabel(): string
    {
        return match ($this) {
            self::New => __('Masuk'),
            self::Contacted => __('Dihubungi'),
            self::Qualified => __('Kualifikasi'),
            self::Converted => __('Terkonversi'),
            self::Closed => __('Ditutup'),
        };
    }

    public function stageOrder(): int
    {
        return match ($this) {
            self::New => 0,
            self::Contacted => 1,
            self::Qualified => 2,
            self::Converted => 3,
            self::Closed => 4,
        };
    }

    /**
     * @return array<string, string>
     */
    public static function pipelineOptions(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            $options[$case->value] = $case->pipelineStageLabel();
        }

        return $options;
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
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
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
