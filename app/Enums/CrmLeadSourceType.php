<?php

declare(strict_types=1);

namespace App\Enums;

enum CrmLeadSourceType: string
{
    case Promotion = 'promotion';
    case FacilityService = 'facility_service';
    case RoomFacility = 'room_facility';
    case General = 'general';

    public function label(): string
    {
        return match ($this) {
            self::Promotion => __('Promosi'),
            self::FacilityService => __('Fasilitas & Layanan'),
            self::RoomFacility => __('Kamar Rawat Inap'),
            self::General => __('Umum'),
        };
    }

    public function bakuLabel(): string
    {
        return match ($this) {
            self::Promotion => 'Promosi',
            self::FacilityService => 'Fasilitas & Layanan',
            self::RoomFacility => 'Kamar Rawat Inap',
            self::General => 'Umum',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Promotion => 'warning',
            self::FacilityService => 'info',
            self::RoomFacility => 'primary',
            self::General => 'gray',
        };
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
