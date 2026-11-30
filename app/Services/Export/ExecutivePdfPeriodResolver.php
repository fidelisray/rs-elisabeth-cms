<?php

declare(strict_types=1);

namespace App\Services\Export;

use App\Exceptions\ExportAbortedException;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Resolusi preset periode Laporan Eksekutif PDF dalam zona waktu RS (WIB)
 * serta pemformat tanggal baku Bahasa Indonesia untuk dokumen akreditasi.
 */
class ExecutivePdfPeriodResolver
{
    public const PRESET_ACTIVE_FILTERS = 'active_filters';

    public const PRESET_THIS_MONTH = 'this_month';

    public const PRESET_LAST_MONTH = 'last_month';

    public const PRESET_THIS_QUARTER = 'this_quarter';

    public const PRESET_THIS_YEAR = 'this_year';

    public const PRESET_CUSTOM = 'custom';

    /**
     * @var array<int, string>
     */
    private const MONTHS_ID = [
        1 => 'Jan',
        2 => 'Feb',
        3 => 'Mar',
        4 => 'Apr',
        5 => 'Mei',
        6 => 'Jun',
        7 => 'Jul',
        8 => 'Agu',
        9 => 'Sep',
        10 => 'Okt',
        11 => 'Nov',
        12 => 'Des',
    ];

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::PRESET_ACTIVE_FILTERS => __('Ikuti Filter Tabel Aktif'),
            self::PRESET_THIS_MONTH => __('Bulan Ini'),
            self::PRESET_LAST_MONTH => __('Bulan Lalu'),
            self::PRESET_THIS_QUARTER => __('Kuartal Ini'),
            self::PRESET_THIS_YEAR => __('Tahun Ini'),
            self::PRESET_CUSTOM => __('Rentang Tanggal Kustom'),
        ];
    }

    /**
     * @return array{
     *     preset: string,
     *     use_table_filters: bool,
     *     date_from: ?Carbon,
     *     date_to: ?Carbon,
     *     date_from_iso: ?string,
     *     date_to_iso: ?string,
     *     label_baku: string
     * }
     *
     * @throws ExportAbortedException
     */
    public function resolve(
        string $preset = self::PRESET_ACTIVE_FILTERS,
        ?string $customFrom = null,
        ?string $customTo = null,
        ?Carbon $referenceNow = null,
    ): array {
        $timezone = (string) config('app.timezone', 'Asia/Jakarta');
        $now = ($referenceNow ? $referenceNow->copy() : now())->timezone($timezone);

        $normalized = array_key_exists($preset, self::options())
            ? $preset
            : self::PRESET_ACTIVE_FILTERS;

        if ($normalized === self::PRESET_ACTIVE_FILTERS) {
            return [
                'preset' => $normalized,
                'use_table_filters' => true,
                'date_from' => null,
                'date_to' => null,
                'date_from_iso' => null,
                'date_to_iso' => null,
                'label_baku' => 'Sesuai Filter Tabel Aktif',
            ];
        }

        if ($normalized === self::PRESET_CUSTOM) {
            if (! filled($customFrom) || ! filled($customTo)) {
                throw ExportAbortedException::invalidDateRange();
            }

            try {
                $from = Carbon::parse((string) $customFrom, $timezone)->startOfDay();
                $to = Carbon::parse((string) $customTo, $timezone)->endOfDay();
            } catch (Throwable) {
                throw ExportAbortedException::invalidDateRange();
            }

            if ($from->greaterThan($to)) {
                throw ExportAbortedException::invalidDateRange();
            }

            return $this->packageRange($normalized, $from, $to, 'Rentang Kustom');
        }

        return match ($normalized) {
            self::PRESET_THIS_MONTH => $this->packageRange(
                $normalized,
                $now->copy()->startOfMonth()->startOfDay(),
                $now->copy()->endOfMonth()->endOfDay(),
                'Bulan Ini',
            ),
            self::PRESET_LAST_MONTH => $this->packageRange(
                $normalized,
                $now->copy()->subMonthNoOverflow()->startOfMonth()->startOfDay(),
                $now->copy()->subMonthNoOverflow()->endOfMonth()->endOfDay(),
                'Bulan Lalu',
            ),
            self::PRESET_THIS_QUARTER => $this->packageRange(
                $normalized,
                $now->copy()->firstOfQuarter()->startOfDay(),
                $now->copy()->lastOfQuarter()->endOfDay(),
                'Kuartal '.$now->quarter.' '.$now->year,
            ),
            self::PRESET_THIS_YEAR => $this->packageRange(
                $normalized,
                $now->copy()->startOfYear()->startOfDay(),
                $now->copy()->endOfYear()->endOfDay(),
                'Tahun '.$now->year,
            ),
            default => $this->packageRange(
                self::PRESET_THIS_MONTH,
                $now->copy()->startOfMonth()->startOfDay(),
                $now->copy()->endOfMonth()->endOfDay(),
                'Bulan Ini',
            ),
        };
    }

    public static function formatDateBaku(Carbon $date): string
    {
        $month = self::MONTHS_ID[$date->month] ?? $date->format('M');

        return sprintf('%02d %s %04d', $date->day, $month, $date->year);
    }

    public static function formatDateTimeBaku(Carbon $date): string
    {
        return self::formatDateBaku($date).', '.$date->format('H:i').' WIB';
    }

    public static function formatMonthBaku(Carbon $date): string
    {
        $month = self::MONTHS_ID[$date->month] ?? $date->format('M');

        return sprintf('%s %04d', $month, $date->year);
    }

    /**
     * @return array{
     *     preset: string,
     *     use_table_filters: bool,
     *     date_from: Carbon,
     *     date_to: Carbon,
     *     date_from_iso: string,
     *     date_to_iso: string,
     *     label_baku: string
     * }
     */
    private function packageRange(string $preset, Carbon $from, Carbon $to, string $suffix): array
    {
        return [
            'preset' => $preset,
            'use_table_filters' => false,
            'date_from' => $from,
            'date_to' => $to,
            'date_from_iso' => $from->format('Y-m-d'),
            'date_to_iso' => $to->format('Y-m-d'),
            'label_baku' => sprintf(
                '%s s.d. %s (%s)',
                self::formatDateBaku($from),
                self::formatDateBaku($to),
                $suffix,
            ),
        ];
    }
}
