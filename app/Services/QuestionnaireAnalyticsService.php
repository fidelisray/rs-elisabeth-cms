<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\QuestionnaireResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Layanan agregasi seri waktu kepuasan pasien berbasis SQL GROUP BY (SQLite & PostgreSQL 15)
 * tanpa menyentuh kolom teks bebas/PII, lengkap dengan cache berversi dan invalidasi instan.
 */
class QuestionnaireAnalyticsService
{
    public const CACHE_VERSION_KEY = 'rse:questionnaire_analytics:version';

    /**
     * @var list<string>
     */
    public const PERIODS = ['day', 'week', 'month', 'year'];

    /**
     * @var list<string>
     */
    public const UNIT_ORDER = ['rawat-jalan', 'rawat-inap', 'igd'];

    public static function invalidateCache(): void
    {
        Cache::forever(self::CACHE_VERSION_KEY, (string) Str::uuid());
    }

    public static function currentCacheVersion(): string
    {
        $version = Cache::get(self::CACHE_VERSION_KEY);
        if (is_string($version) && $version !== '') {
            return $version;
        }

        $initial = (string) Str::uuid();
        Cache::forever(self::CACHE_VERSION_KEY, $initial);

        return $initial;
    }

    /**
     * @return array<string, string>
     */
    public static function periodOptions(): array
    {
        return [
            'day' => __('Hari'),
            'week' => __('Minggu'),
            'month' => __('Bulan'),
            'year' => __('Tahun'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function unitOptions(): array
    {
        return [
            'all' => __('Semua Layanan'),
            'rawat-jalan' => __('Rawat Jalan'),
            'rawat-inap' => __('Rawat Inap'),
            'igd' => __('IGD'),
        ];
    }

    public static function normalizePeriod(?string $period): string
    {
        return in_array($period, self::PERIODS, true) ? (string) $period : 'day';
    }

    public static function normalizeUnit(?string $unit): string
    {
        if ($unit === 'all' || array_key_exists((string) $unit, QuestionnaireResponse::TYPES)) {
            return (string) $unit;
        }

        return 'all';
    }

    /**
     * Susun data tren kepuasan pasien sesuai granularitas, unit, dan konteks tampilan.
     *
     * @return array{
     *     period: string,
     *     unit: string,
     *     context: string,
     *     labels: list<string>,
     *     bucket_keys: list<string>,
     *     series: array<string, array{
     *         key: string,
     *         label: string,
     *         percentages: list<?int>,
     *         counts: list<int>,
     *         total_responses: int,
     *         average_percent: ?int
     *     }>,
     *     summary: array{
     *         total_responses: int,
     *         overall_percent: ?int,
     *         active_units_count: int,
     *         period_label: string,
     *         updated_at_label: string
     *     },
     *     target_percent: ?int
     * }
     */
    public function buildTrend(
        string $period = 'day',
        string $unit = 'all',
        string $context = 'dashboard',
        ?Carbon $referenceNow = null,
        bool $bypassCache = false,
    ): array {
        $normalizedPeriod = self::normalizePeriod($period);
        $normalizedUnit = self::normalizeUnit($unit);
        $normalizedContext = $context === 'resource' ? 'resource' : 'dashboard';
        $timezone = (string) config('app.timezone', 'Asia/Jakarta');
        $locale = app()->getLocale();
        $now = $referenceNow ? $referenceNow->copy()->timezone($timezone) : now($timezone);
        $targetPercent = $this->resolveTargetPercent();

        if ($bypassCache || $referenceNow !== null) {
            return $this->computeTrend($normalizedPeriod, $normalizedUnit, $normalizedContext, $now, $locale, $targetPercent);
        }

        $ttl = max(5, (int) config('questionnaire_analytics.cache_ttl_seconds', 60));
        $cacheKey = sprintf(
            'rse:qa_trend:%s:%s:%s:%s:%s:%s:%s',
            self::currentCacheVersion(),
            $normalizedPeriod,
            $normalizedUnit,
            $normalizedContext,
            $locale,
            $targetPercent === null ? 'none' : (string) $targetPercent,
            $now->format('Y-m-d-H'),
        );

        return Cache::remember(
            $cacheKey,
            $ttl,
            fn (): array => $this->computeTrend($normalizedPeriod, $normalizedUnit, $normalizedContext, $now, $locale, $targetPercent),
        );
    }

    private function resolveTargetPercent(): ?int
    {
        $raw = config('questionnaire_analytics.target_satisfaction_percent');
        if ($raw === null || ! is_numeric($raw)) {
            return null;
        }

        $intVal = (int) $raw;

        return $intVal > 0 ? min(100, $intVal) : null;
    }

    /**
     * @return array{
     *     period: string,
     *     unit: string,
     *     context: string,
     *     labels: list<string>,
     *     bucket_keys: list<string>,
     *     series: array<string, array{
     *         key: string,
     *         label: string,
     *         percentages: list<?int>,
     *         counts: list<int>,
     *         total_responses: int,
     *         average_percent: ?int
     *     }>,
     *     summary: array{
     *         total_responses: int,
     *         overall_percent: ?int,
     *         active_units_count: int,
     *         period_label: string,
     *         updated_at_label: string
     *     },
     *     target_percent: ?int
     * }
     */
    private function computeTrend(
        string $period,
        string $unit,
        string $context,
        Carbon $now,
        string $locale,
        ?int $targetPercent,
    ): array {
        [$buckets, $windowStart, $windowEnd, $periodLabel] = $this->buildBuckets($period, $context, $now, $locale);
        $bucketKeys = array_map('strval', array_keys($buckets));
        $labels = array_values($buckets);

        $unitsToInclude = $unit === 'all' ? self::UNIT_ORDER : [$unit];

        $driver = DB::connection()->getDriverName();
        $bucketExpr = $this->bucketExpression($driver, $period);

        $query = DB::table('questionnaire_responses')
            ->selectRaw("questionnaire_type, {$bucketExpr} as bucket_key, COUNT(*) as responses_count, COALESCE(SUM(positive_answers_count), 0) as positive_sum, COALESCE(SUM(total_answers_count), 0) as total_sum")
            ->whereNull('deleted_at')
            ->whereRaw('COALESCE(submitted_at, created_at) >= ?', [$windowStart->toDateTimeString()])
            ->whereRaw('COALESCE(submitted_at, created_at) <= ?', [$windowEnd->toDateTimeString()]);

        if ($unit !== 'all') {
            $query->where('questionnaire_type', $unit);
        }

        $rows = $query
            ->groupByRaw("questionnaire_type, {$bucketExpr}")
            ->get();

        // Indeks hasil SQL menurut [unit][bucket_key].
        $matrix = [];
        foreach ($rows as $row) {
            $type = (string) $row->questionnaire_type;
            $key = (string) $row->bucket_key;
            $matrix[$type][$key] = [
                'count' => (int) $row->responses_count,
                'positive' => (int) $row->positive_sum,
                'total' => (int) $row->total_sum,
            ];
        }

        $series = [];
        $grandResponses = 0;
        $grandPositive = 0;
        $grandTotalAnswers = 0;
        $activeUnitsCount = 0;

        $unitLabels = self::unitOptions();

        foreach ($unitsToInclude as $unitKey) {
            $percentages = [];
            $counts = [];
            $unitResponses = 0;
            $unitPositive = 0;
            $unitTotalAnswers = 0;

            foreach ($bucketKeys as $bucketKey) {
                $cell = $matrix[$unitKey][$bucketKey] ?? null;
                $count = $cell['count'] ?? 0;
                $positive = $cell['positive'] ?? 0;
                $totalAnswers = $cell['total'] ?? 0;

                $counts[] = $count;
                // Periode kosong (0 respons) diwakili null (jeda), bukan 0% palsu.
                $percentages[] = ($count > 0 && $totalAnswers > 0)
                    ? (int) round(($positive / $totalAnswers) * 100)
                    : null;

                $unitResponses += $count;
                $unitPositive += $positive;
                $unitTotalAnswers += $totalAnswers;
            }

            if ($unitResponses > 0) {
                $activeUnitsCount++;
            }

            $grandResponses += $unitResponses;
            $grandPositive += $unitPositive;
            $grandTotalAnswers += $unitTotalAnswers;

            $series[$unitKey] = [
                'key' => $unitKey,
                'label' => $unitLabels[$unitKey] ?? (QuestionnaireResponse::TYPES[$unitKey] ?? $unitKey),
                'percentages' => $percentages,
                'counts' => $counts,
                'total_responses' => $unitResponses,
                'average_percent' => $unitTotalAnswers > 0
                    ? (int) round(($unitPositive / $unitTotalAnswers) * 100)
                    : null,
            ];
        }

        return [
            'period' => $period,
            'unit' => $unit,
            'context' => $context,
            'labels' => $labels,
            'bucket_keys' => $bucketKeys,
            'series' => $series,
            'summary' => [
                'total_responses' => $grandResponses,
                'overall_percent' => $grandTotalAnswers > 0
                    ? (int) round(($grandPositive / $grandTotalAnswers) * 100)
                    : null,
                'active_units_count' => $activeUnitsCount,
                'period_label' => $periodLabel,
                'updated_at_label' => $now->format('H:i').' WIB',
            ],
            'target_percent' => $targetPercent,
        ];
    }

    /**
     * @return array{0: array<string, string>, 1: Carbon, 2: Carbon, 3: string}
     */
    private function buildBuckets(string $period, string $context, Carbon $now, string $locale): array
    {
        $buckets = [];
        $localizedNow = $now->copy()->locale($locale);

        if ($period === 'day') {
            $days = max(2, (int) config(
                $context === 'resource' ? 'questionnaire_analytics.windows.day_resource' : 'questionnaire_analytics.windows.day_dashboard',
                $context === 'resource' ? 30 : 14,
            ));

            $start = $now->copy()->subDays($days - 1)->startOfDay();
            $end = $now->copy()->endOfDay();

            for ($i = 0; $i < $days; $i++) {
                $cursor = $start->copy()->addDays($i)->locale($locale);
                $buckets[$cursor->format('Y-m-d')] = $cursor->translatedFormat('d M');
            }

            return [
                $buckets,
                $start,
                $end,
                __(':count hari terakhir', ['count' => $days]),
            ];
        }

        if ($period === 'week') {
            $weeks = max(2, (int) config('questionnaire_analytics.windows.week', 12));
            $currentWeekStart = $now->copy()->startOfWeek(Carbon::MONDAY)->startOfDay();
            $start = $currentWeekStart->copy()->subWeeks($weeks - 1);
            $end = $now->copy()->endOfDay();

            for ($i = 0; $i < $weeks; $i++) {
                $cursor = $start->copy()->addWeeks($i)->locale($locale);
                $buckets[$cursor->format('Y-m-d')] = $cursor->translatedFormat('d M');
            }

            return [
                $buckets,
                $start,
                $end,
                __(':count minggu terakhir', ['count' => $weeks]),
            ];
        }

        if ($period === 'month') {
            $months = max(2, (int) config('questionnaire_analytics.windows.month', 12));
            $currentMonthStart = $now->copy()->startOfMonth()->startOfDay();
            $start = $currentMonthStart->copy()->subMonths($months - 1);
            $end = $now->copy()->endOfDay();

            for ($i = 0; $i < $months; $i++) {
                $cursor = $start->copy()->addMonths($i)->locale($locale);
                $buckets[$cursor->format('Y-m')] = $cursor->translatedFormat('M Y');
            }

            return [
                $buckets,
                $start,
                $end,
                __(':count bulan terakhir', ['count' => $months]),
            ];
        }

        $years = max(2, (int) config('questionnaire_analytics.windows.year', 5));
        $currentYearStart = $localizedNow->copy()->startOfYear()->startOfDay();
        $start = $currentYearStart->copy()->subYears($years - 1);
        $end = $now->copy()->endOfDay();

        for ($i = 0; $i < $years; $i++) {
            $cursor = $start->copy()->addYears($i);
            $yearKey = $cursor->format('Y');
            $buckets[$yearKey] = $yearKey;
        }

        return [
            $buckets,
            $start,
            $end,
            __(':count tahun terakhir', ['count' => $years]),
        ];
    }

    /**
     * Ekspresi GROUP BY tanggal portabel lintas PostgreSQL 15 dan SQLite.
     * Mode week menyelaraskan awal pekan Senin (ISO week) pada kedua engine.
     */
    private function bucketExpression(string $driver, string $period): string
    {
        if ($driver === 'pgsql') {
            return match ($period) {
                'day' => "to_char(COALESCE(submitted_at, created_at), 'YYYY-MM-DD')",
                'week' => "to_char(date_trunc('week', COALESCE(submitted_at, created_at)), 'YYYY-MM-DD')",
                'month' => "to_char(COALESCE(submitted_at, created_at), 'YYYY-MM')",
                'year' => "to_char(COALESCE(submitted_at, created_at), 'YYYY')",
                default => "to_char(COALESCE(submitted_at, created_at), 'YYYY-MM-DD')",
            };
        }

        return match ($period) {
            'day' => "strftime('%Y-%m-%d', COALESCE(submitted_at, created_at))",
            'week' => "date(COALESCE(submitted_at, created_at), 'weekday 0', '-6 days')",
            'month' => "strftime('%Y-%m', COALESCE(submitted_at, created_at))",
            'year' => "strftime('%Y', COALESCE(submitted_at, created_at))",
            default => "strftime('%Y-%m-%d', COALESCE(submitted_at, created_at))",
        };
    }
}
