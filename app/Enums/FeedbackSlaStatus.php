<?php

declare(strict_types=1);

namespace App\Enums;

enum FeedbackSlaStatus: string
{
    case Breached = 'breached';
    case Approaching = 'approaching';
    case OnTrack = 'on_track';
    case ResolvedOnTime = 'resolved_on_time';
    case ResolvedLate = 'resolved_late';
    case Unscheduled = 'unscheduled';

    public function label(): string
    {
        return match ($this) {
            self::Breached => __('Lewat SLA'),
            self::Approaching => __('Mendekati SLA'),
            self::OnTrack => __('Sesuai SLA'),
            self::ResolvedOnTime => __('Selesai Tepat Waktu'),
            self::ResolvedLate => __('Selesai Lewat SLA'),
            self::Unscheduled => __('Tanpa Target SLA'),
        };
    }

    /**
     * Label baku Bahasa Indonesia untuk kolom ekspor akreditasi RS.
     */
    public function bakuLabel(): string
    {
        return match ($this) {
            self::Breached => 'Lewat SLA',
            self::Approaching => 'Mendekati SLA',
            self::OnTrack => 'Sesuai SLA',
            self::ResolvedOnTime => 'Selesai Tepat Waktu',
            self::ResolvedLate => 'Selesai Lewat SLA',
            self::Unscheduled => 'Tanpa Target SLA',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Breached, self::ResolvedLate => 'danger',
            self::Approaching => 'warning',
            self::OnTrack => 'info',
            self::ResolvedOnTime => 'success',
            self::Unscheduled => 'gray',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::Breached->value => self::Breached->label(),
            self::Approaching->value => self::Approaching->label(),
            self::OnTrack->value => self::OnTrack->label(),
            self::ResolvedOnTime->value => self::ResolvedOnTime->label(),
            self::ResolvedLate->value => self::ResolvedLate->label(),
        ];
    }
}
