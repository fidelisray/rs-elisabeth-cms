<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\QuestionnaireResponse;
use App\Support\QuestionnaireDefinition;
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

    /**
     * @var list<string>
     */
    public const CATEGORY_SORTS = ['default', 'lowest_first'];

    /**
     * @var list<string>
     */
    public const VIEW_MODES = ['dimensions', 'period'];

    /**
     * @var array<int, array{short: string, full: string}>
     */
    private const MONTHS_ID = [
        1 => ['short' => 'Jan', 'full' => 'Januari'],
        2 => ['short' => 'Feb', 'full' => 'Februari'],
        3 => ['short' => 'Mar', 'full' => 'Maret'],
        4 => ['short' => 'Apr', 'full' => 'April'],
        5 => ['short' => 'Mei', 'full' => 'Mei'],
        6 => ['short' => 'Jun', 'full' => 'Juni'],
        7 => ['short' => 'Jul', 'full' => 'Juli'],
        8 => ['short' => 'Agu', 'full' => 'Agustus'],
        9 => ['short' => 'Sep', 'full' => 'September'],
        10 => ['short' => 'Okt', 'full' => 'Oktober'],
        11 => ['short' => 'Nov', 'full' => 'November'],
        12 => ['short' => 'Des', 'full' => 'Desember'],
    ];

    /**
     * @var array<int, array{short: string, full: string}>
     */
    private const MONTHS_EN = [
        1 => ['short' => 'Jan', 'full' => 'January'],
        2 => ['short' => 'Feb', 'full' => 'February'],
        3 => ['short' => 'Mar', 'full' => 'March'],
        4 => ['short' => 'Apr', 'full' => 'April'],
        5 => ['short' => 'May', 'full' => 'May'],
        6 => ['short' => 'Jun', 'full' => 'June'],
        7 => ['short' => 'Jul', 'full' => 'July'],
        8 => ['short' => 'Aug', 'full' => 'August'],
        9 => ['short' => 'Sep', 'full' => 'September'],
        10 => ['short' => 'Oct', 'full' => 'October'],
        11 => ['short' => 'Nov', 'full' => 'November'],
        12 => ['short' => 'Dec', 'full' => 'December'],
    ];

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
     * Label filter periode deskriptif khusus widget grafik kategori.
     *
     * @return array<string, string>
     */
    public static function categoryPeriodOptions(): array
    {
        return [
            'day' => __('Harian'),
            'week' => __('Mingguan'),
            'month' => __('Bulanan'),
            'year' => __('Tahunan'),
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

    /**
     * @return array<string, string>
     */
    public static function categorySortOptions(): array
    {
        return [
            'default' => __('Urutan Baku'),
            'lowest_first' => __('Skor Terendah'),
        ];
    }

    public static function normalizeCategorySort(?string $sort): string
    {
        return in_array($sort, self::CATEGORY_SORTS, true) ? (string) $sort : 'default';
    }

    /**
     * @return array<string, string>
     */
    public static function viewModeOptions(): array
    {
        return [
            'dimensions' => __('Per Dimensi'),
            'period' => __('Per Periode'),
        ];
    }

    public static function normalizeViewMode(?string $mode): string
    {
        return in_array($mode, self::VIEW_MODES, true) ? (string) $mode : 'dimensions';
    }

    /**
     * @return array<int, string>
     */
    public static function monthOptions(?string $locale = null): array
    {
        $resolvedLocale = $locale ?? app()->getLocale();
        $map = $resolvedLocale === 'en' ? self::MONTHS_EN : self::MONTHS_ID;
        $options = [];
        foreach ($map as $num => $entry) {
            $options[$num] = $entry['full'];
        }

        return $options;
    }

    /**
     * Normalisasi kombinasi minggu (0..8) dan bulan (0..3) untuk filter Hari (min 7, max 90 hari).
     *
     * @return array{weeks: int, months: int, total_days: int}
     */
    public static function normalizeDayWindow(int $weeks, int $months): array
    {
        $clampedWeeks = max(0, min(8, $weeks));
        $clampedMonths = max(0, min(3, $months));

        if ($clampedWeeks === 0 && $clampedMonths === 0) {
            return [
                'weeks' => 1,
                'months' => 0,
                'total_days' => 7,
            ];
        }

        $totalDays = max(7, min(90, ($clampedWeeks * 7) + ($clampedMonths * 30)));

        return [
            'weeks' => $clampedWeeks,
            'months' => $clampedMonths,
            'total_days' => $totalDays,
        ];
    }

    /**
     * Daftar opsi dimensi untuk dropdown filter mode Per Periode (dikelompokkan per unit saat unit=all).
     *
     * @return array{
     *     all_label: string,
     *     total_count: int,
     *     groups: list<array{unit: string, unit_label: string, items: list<array{value: string, label: string}>}>
     * }
     */
    public static function dimensionOptions(string $unit = 'all'): array
    {
        $normalizedUnit = self::normalizeUnit($unit);
        $unitsToInclude = $normalizedUnit === 'all' ? self::UNIT_ORDER : [$normalizedUnit];
        $unitLabels = self::unitOptions();
        $groups = [];
        $totalCount = 0;

        foreach ($unitsToInclude as $unitKey) {
            $items = [];
            foreach (QuestionnaireDefinition::DIMENSIONS[$unitKey] ?? [] as $dim) {
                $items[] = [
                    'value' => $unitKey.':'.$dim['key'],
                    'label' => $dim['label'],
                ];
                $totalCount++;
            }

            $groups[] = [
                'unit' => $unitKey,
                'unit_label' => $unitLabels[$unitKey] ?? (QuestionnaireResponse::TYPES[$unitKey] ?? $unitKey),
                'items' => $items,
            ];
        }

        return [
            'all_label' => __('Semua Dimensi (:count)', ['count' => $totalCount]),
            'total_count' => $totalCount,
            'groups' => $groups,
        ];
    }

    public static function normalizeDimension(?string $dimension, string $unit = 'all'): string
    {
        if (! is_string($dimension) || $dimension === '' || $dimension === 'all') {
            return 'all';
        }

        $parts = explode(':', $dimension, 2);
        if (count($parts) !== 2) {
            return 'all';
        }

        [$dimUnit, $dimKey] = $parts;
        $normalizedUnit = self::normalizeUnit($unit);

        if ($normalizedUnit !== 'all' && $dimUnit !== $normalizedUnit) {
            return 'all';
        }

        foreach (QuestionnaireDefinition::DIMENSIONS[$dimUnit] ?? [] as $dim) {
            if ($dim['key'] === $dimKey) {
                return $dimUnit.':'.$dimKey;
            }
        }

        return 'all';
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

    /**
     * Susun rincian capaian per kategori pertanyaan (13 dimensi resmi Marketing)
     * menggunakan jendela waktu rolling WIB yang identik dengan buildTrend() dan 0 PII.
     *
     * @param  array<string, mixed>|null  $calendarOptions  Opsi kalender eksplisit opsional (day_weeks, day_months, week_year, week_start_month, week_end_month, selected_year).
     * @return array{
     *     period: string,
     *     unit: string,
     *     context: string,
     *     sort: string,
     *     categories: list<array{
     *         key: string,
     *         composite_key: string,
     *         unit: string,
     *         unit_label: string,
     *         label: string,
     *         chart_label: string,
     *         positive_count: int,
     *         total_answers: int,
     *         positive_percent: ?int,
     *         average_score: ?float,
     *         average_label: string,
     *         unit_responses: int
     *     }>,
     *     summary: array{
     *         total_responses: int,
     *         overall_percent: ?int,
     *         overall_average_score: ?float,
     *         overall_average_label: ?string,
     *         highest_category: ?array{label: string, unit_label: string, percent: int, average_label: string},
     *         lowest_category: ?array{label: string, unit_label: string, percent: int, average_label: string},
     *         active_categories_count: int,
     *         active_units_count: int,
     *         period_label: string,
     *         updated_at_label: string
     *     },
     *     target_percent: ?int
     * }
     */
    public function buildCategoryBreakdown(
        string $period = 'day',
        string $unit = 'all',
        string $context = 'resource',
        string $sort = 'default',
        ?Carbon $referenceNow = null,
        bool $bypassCache = false,
        ?array $calendarOptions = null,
    ): array {
        $normalizedPeriod = self::normalizePeriod($period);
        $normalizedUnit = self::normalizeUnit($unit);
        $normalizedContext = $context === 'resource' ? 'resource' : 'dashboard';
        $normalizedSort = self::normalizeCategorySort($sort);
        $timezone = (string) config('app.timezone', 'Asia/Jakarta');
        $locale = app()->getLocale();
        $now = $referenceNow ? $referenceNow->copy()->timezone($timezone) : now($timezone);
        $targetPercent = $this->resolveTargetPercent();

        if ($bypassCache || $referenceNow !== null) {
            return $this->computeCategoryBreakdown(
                $normalizedPeriod,
                $normalizedUnit,
                $normalizedContext,
                $normalizedSort,
                $now,
                $locale,
                $targetPercent,
                $calendarOptions,
            );
        }

        $ttl = max(5, (int) config('questionnaire_analytics.cache_ttl_seconds', 60));
        $calendarSig = $calendarOptions === null
            ? 'rolling'
            : substr(hash('sha256', (string) json_encode($calendarOptions)), 0, 12);
        $cacheKey = sprintf(
            'rse:qa_cat:%s:%s:%s:%s:%s:%s:%s:%s:%s',
            self::currentCacheVersion(),
            $normalizedPeriod,
            $normalizedUnit,
            $normalizedContext,
            $normalizedSort,
            $locale,
            $targetPercent === null ? 'none' : (string) $targetPercent,
            $calendarSig,
            $now->format('Y-m-d-H'),
        );

        return Cache::remember(
            $cacheKey,
            $ttl,
            fn (): array => $this->computeCategoryBreakdown(
                $normalizedPeriod,
                $normalizedUnit,
                $normalizedContext,
                $normalizedSort,
                $now,
                $locale,
                $targetPercent,
                $calendarOptions,
            ),
        );
    }

    /**
     * Susun rincian capaian per periode kalender eksplisit (Hari, Minggu Senin-Minggu,
     * Bulan Jan-Des, atau 5 Tahun Terakhir) dengan filter unit dan dimensi opsional (0 PII).
     *
     * @param  array<string, mixed>  $calendarOptions
     * @return array{
     *     period: string,
     *     unit: string,
     *     dimension: string,
     *     dimension_label: ?string,
     *     bar_mode: string,
     *     buckets: list<array{
     *         key: string,
     *         short_label: string,
     *         badge_label: string,
     *         group_label: string,
     *         range_label: string,
     *         month_key: ?string,
     *         positive_count: int,
     *         total_answers: int,
     *         total_responses: int,
     *         positive_percent: ?int,
     *         average_score: ?float,
     *         average_label: string,
     *         by_unit: array<string, array{
     *             label: string,
     *             positive_percent: ?int,
     *             average_score: ?float,
     *             average_label: string,
     *             responses: int,
     *             answers: int
     *         }>
     *     }>,
     *     month_groups: list<array{label: string, start_index: int, end_index: int}>,
     *     summary: array{
     *         total_responses: int,
     *         overall_percent: ?int,
     *         overall_average_score: ?float,
     *         overall_average_label: ?string,
     *         highest_period: ?array{badge_label: string, range_label: string, percent: int, average_label: string},
     *         lowest_period: ?array{badge_label: string, range_label: string, percent: int, average_label: string},
     *         filled_buckets_count: int,
     *         total_buckets_count: int,
     *         bucket_unit_word: string,
     *         active_units_count: int,
     *         period_label: string,
     *         updated_at_label: string
     *     },
     *     calendar: array<string, mixed>,
     *     target_percent: ?int
     * }
     */
    public function buildPeriodBreakdown(
        string $period = 'week',
        string $unit = 'all',
        string $dimension = 'all',
        array $calendarOptions = [],
        ?Carbon $referenceNow = null,
        bool $bypassCache = false,
    ): array {
        $normalizedPeriod = self::normalizePeriod($period);
        $normalizedUnit = self::normalizeUnit($unit);
        $normalizedDimension = self::normalizeDimension($dimension, $normalizedUnit);
        $timezone = (string) config('app.timezone', 'Asia/Jakarta');
        $locale = app()->getLocale();
        $now = $referenceNow ? $referenceNow->copy()->timezone($timezone) : now($timezone);
        $targetPercent = $this->resolveTargetPercent();

        if ($bypassCache || $referenceNow !== null) {
            return $this->computePeriodBreakdown(
                $normalizedPeriod,
                $normalizedUnit,
                $normalizedDimension,
                $calendarOptions,
                $now,
                $locale,
                $targetPercent,
            );
        }

        $ttl = max(5, (int) config('questionnaire_analytics.cache_ttl_seconds', 60));
        $calendarSig = substr(hash('sha256', (string) json_encode($calendarOptions)), 0, 12);
        $cacheKey = sprintf(
            'rse:qa_per:%s:%s:%s:%s:%s:%s:%s:%s',
            self::currentCacheVersion(),
            $normalizedPeriod,
            $normalizedUnit,
            $normalizedDimension,
            $locale,
            $targetPercent === null ? 'none' : (string) $targetPercent,
            $calendarSig,
            $now->format('Y-m-d-H'),
        );

        return Cache::remember(
            $cacheKey,
            $ttl,
            fn (): array => $this->computePeriodBreakdown(
                $normalizedPeriod,
                $normalizedUnit,
                $normalizedDimension,
                $calendarOptions,
                $now,
                $locale,
                $targetPercent,
            ),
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
     * @return array{
     *     period: string,
     *     unit: string,
     *     context: string,
     *     sort: string,
     *     categories: list<array{
     *         key: string,
     *         composite_key: string,
     *         unit: string,
     *         unit_label: string,
     *         label: string,
     *         chart_label: string,
     *         positive_count: int,
     *         total_answers: int,
     *         positive_percent: ?int,
     *         average_score: ?float,
     *         average_label: string,
     *         unit_responses: int
     *     }>,
     *     summary: array{
     *         total_responses: int,
     *         overall_percent: ?int,
     *         overall_average_score: ?float,
     *         overall_average_label: ?string,
     *         highest_category: ?array{label: string, unit_label: string, percent: int, average_label: string},
     *         lowest_category: ?array{label: string, unit_label: string, percent: int, average_label: string},
     *         active_categories_count: int,
     *         period_label: string,
     *         updated_at_label: string
     *     },
     *     target_percent: ?int
     * }
     */
    /**
     * @param  array<string, mixed>|null  $calendarOptions
     * @return array<string, mixed>
     */
    private function computeCategoryBreakdown(
        string $period,
        string $unit,
        string $context,
        string $sort,
        Carbon $now,
        string $locale,
        ?int $targetPercent,
        ?array $calendarOptions = null,
    ): array {
        if ($calendarOptions !== null) {
            $spec = $this->resolveCalendarSpec($period, $calendarOptions, $now, $locale);
            $windowStart = $spec['window_start'];
            $windowEnd = $spec['window_end'];
            $periodLabel = $spec['period_label'];
            $dateRangeLabel = $spec['date_range_label'];
            $scopeDurationLabel = $spec['scope_duration_label'];
        } else {
            [, $windowStart, $windowEnd, $periodLabel] = $this->buildBuckets($period, $context, $now, $locale);
            $dateRangeLabel = $this->formatDateRange($windowStart, $windowEnd, $locale);
            $scopeDurationLabel = $periodLabel;
        }

        $unitsToInclude = $unit === 'all' ? self::UNIT_ORDER : [$unit];
        $unitLabels = self::unitOptions();

        // Bangun peta kode pertanyaan -> kunci dimensi untuk lookup O(1) dan akumulator per dimensi.
        $codeToDimension = [];
        $dimensionStats = [];
        $unitResponseCounts = [];

        foreach ($unitsToInclude as $unitKey) {
            $unitResponseCounts[$unitKey] = 0;
            foreach (QuestionnaireDefinition::DIMENSIONS[$unitKey] ?? [] as $dim) {
                $dimKey = $dim['key'];
                $compositeKey = "{$unitKey}:{$dimKey}";
                $dimensionStats[$compositeKey] = [
                    'key' => $dimKey,
                    'composite_key' => $compositeKey,
                    'unit' => $unitKey,
                    'unit_label' => $unitLabels[$unitKey] ?? (QuestionnaireResponse::TYPES[$unitKey] ?? $unitKey),
                    'label' => $dim['label'],
                    'positive' => 0,
                    'total' => 0,
                    'score_sum' => 0,
                    'scored_total' => 0,
                ];

                foreach ($dim['codes'] as $code) {
                    $codeToDimension[$unitKey][$code] = $compositeKey;
                }
            }
        }

        $query = QuestionnaireResponse::query()
            ->select(['questionnaire_type', 'ratings'])
            ->whereIn('questionnaire_type', $unitsToInclude)
            ->whereRaw('COALESCE(submitted_at, created_at) >= ?', [$windowStart->toDateTimeString()])
            ->whereRaw('COALESCE(submitted_at, created_at) <= ?', [$windowEnd->toDateTimeString()]);

        $totalResponses = 0;
        $grandPositive = 0;
        $grandTotalAnswers = 0;
        $grandScoreSum = 0;
        $grandScoredTotal = 0;

        /** @var QuestionnaireResponse $response */
        foreach ($query->cursor() as $response) {
            $unitKey = (string) $response->questionnaire_type;
            if (! array_key_exists($unitKey, $unitResponseCounts)) {
                continue;
            }

            $totalResponses++;
            $unitResponseCounts[$unitKey]++;

            foreach ((array) ($response->ratings ?? []) as $code => $answer) {
                $compositeKey = $codeToDimension[$unitKey][(string) $code] ?? null;
                if ($compositeKey === null || ! isset($dimensionStats[$compositeKey])) {
                    continue;
                }

                $dimensionStats[$compositeKey]['total']++;
                $grandTotalAnswers++;

                if (in_array($answer, FeedbackService::POSITIVE_SCALES, true)) {
                    $dimensionStats[$compositeKey]['positive']++;
                    $grandPositive++;
                }

                $score = QuestionnaireDefinition::scoreForAnswer($answer);
                if ($score !== null) {
                    $dimensionStats[$compositeKey]['score_sum'] += $score;
                    $dimensionStats[$compositeKey]['scored_total']++;
                    $grandScoreSum += $score;
                    $grandScoredTotal++;
                }
            }
        }

        $categories = [];
        $activeCategories = [];
        $showUnitPrefix = $unit === 'all';

        foreach ($dimensionStats as $stat) {
            $total = (int) $stat['total'];
            $positive = (int) $stat['positive'];
            $scoredTotal = (int) $stat['scored_total'];
            $positivePercent = $total > 0 ? (int) round(($positive / $total) * 100) : null;
            $avgScore = $scoredTotal > 0 ? round($stat['score_sum'] / $scoredTotal, 2) : null;
            $avgLabel = $this->formatLikertDecimal($avgScore, $locale);

            $item = [
                'key' => $stat['key'],
                'composite_key' => $stat['composite_key'],
                'unit' => $stat['unit'],
                'unit_label' => $stat['unit_label'],
                'label' => $stat['label'],
                'chart_label' => $showUnitPrefix
                    ? '['.$stat['unit_label'].'] '.$stat['label']
                    : $stat['label'],
                'positive_count' => $positive,
                'total_answers' => $total,
                'positive_percent' => $positivePercent,
                'average_score' => $avgScore,
                'average_label' => $avgLabel,
                'unit_responses' => $unitResponseCounts[$stat['unit']] ?? 0,
            ];

            $categories[] = $item;

            if ($positivePercent !== null) {
                $activeCategories[] = $item;
            }
        }

        if ($sort === 'lowest_first') {
            usort($categories, static function (array $a, array $b): int {
                $aNull = $a['positive_percent'] === null ? 1 : 0;
                $bNull = $b['positive_percent'] === null ? 1 : 0;
                if ($aNull !== $bNull) {
                    return $aNull <=> $bNull;
                }

                return [
                    $a['positive_percent'] ?? 999,
                    $a['average_score'] ?? 999.0,
                    $a['unit'],
                    $a['label'],
                ] <=> [
                    $b['positive_percent'] ?? 999,
                    $b['average_score'] ?? 999.0,
                    $b['unit'],
                    $b['label'],
                ];
            });
        }

        $highestCategory = null;
        $lowestCategory = null;
        if ($activeCategories !== []) {
            $sortedHigh = $activeCategories;
            usort($sortedHigh, static fn (array $a, array $b): int => [
                $b['positive_percent'],
                $b['average_score'] ?? 0.0,
                $b['total_answers'],
            ] <=> [
                $a['positive_percent'],
                $a['average_score'] ?? 0.0,
                $a['total_answers'],
            ]);

            $top = $sortedHigh[0];
            $bottom = $sortedHigh[count($sortedHigh) - 1];

            $highestCategory = [
                'label' => $top['label'],
                'unit_label' => $top['unit_label'],
                'percent' => (int) $top['positive_percent'],
                'average_label' => $top['average_label'],
            ];
            $lowestCategory = [
                'label' => $bottom['label'],
                'unit_label' => $bottom['unit_label'],
                'percent' => (int) $bottom['positive_percent'],
                'average_label' => $bottom['average_label'],
            ];
        }

        $overallPercent = $grandTotalAnswers > 0 ? (int) round(($grandPositive / $grandTotalAnswers) * 100) : null;
        $overallAvgScore = $grandScoredTotal > 0 ? round($grandScoreSum / $grandScoredTotal, 2) : null;
        $activeUnitsCount = count(array_filter($unitResponseCounts, static fn (int $cnt): bool => $cnt > 0));

        return [
            'period' => $period,
            'unit' => $unit,
            'context' => $context,
            'sort' => $sort,
            'categories' => $categories,
            'summary' => [
                'total_responses' => $totalResponses,
                'total_answers' => $grandTotalAnswers,
                'overall_percent' => $overallPercent,
                'overall_average_score' => $overallAvgScore,
                'overall_average_label' => $overallAvgScore !== null ? $this->formatLikertDecimal($overallAvgScore, $locale) : null,
                'highest_category' => $highestCategory,
                'lowest_category' => $lowestCategory,
                'active_categories_count' => count($activeCategories),
                'active_units_count' => $activeUnitsCount,
                'period_label' => $periodLabel,
                'date_range_label' => $dateRangeLabel,
                'scope_duration_label' => $scopeDurationLabel,
                'updated_at_label' => $now->format('H:i').' WIB',
            ],
            'target_percent' => $targetPercent,
        ];
    }

    /**
     * @param  array<string, mixed>  $calendarOptions
     * @return array<string, mixed>
     */
    private function computePeriodBreakdown(
        string $period,
        string $unit,
        string $dimension,
        array $calendarOptions,
        Carbon $now,
        string $locale,
        ?int $targetPercent,
    ): array {
        $spec = $this->resolveCalendarSpec($period, $calendarOptions, $now, $locale);
        $timezone = $now->getTimezone();
        $unitLabels = self::unitOptions();

        // Selesaikan filter dimensi (jika terpilih spesifik) dan daftar unit aktif.
        $allowedCodesByUnit = null;
        $dimensionLabel = null;
        $unitsToInclude = $unit === 'all' ? self::UNIT_ORDER : [$unit];

        if ($dimension !== 'all') {
            [$dimUnit, $dimKey] = explode(':', $dimension, 2);
            foreach (QuestionnaireDefinition::DIMENSIONS[$dimUnit] ?? [] as $dimDef) {
                if ($dimDef['key'] === $dimKey) {
                    $dimensionLabel = $dimDef['label'];
                    $allowedCodesByUnit = [$dimUnit => array_fill_keys($dimDef['codes'], true)];
                    $unitsToInclude = [$dimUnit];
                    break;
                }
            }
        }

        // Inisialisasi akumulator per bucket waktu & per unit.
        $bucketStats = [];
        foreach ($spec['buckets'] as $meta) {
            $byUnit = [];
            foreach (self::UNIT_ORDER as $uKey) {
                $byUnit[$uKey] = [
                    'positive' => 0,
                    'total' => 0,
                    'score_sum' => 0,
                    'scored_total' => 0,
                    'responses' => 0,
                ];
            }

            $bucketStats[$meta['key']] = [
                'meta' => $meta,
                'positive' => 0,
                'total' => 0,
                'score_sum' => 0,
                'scored_total' => 0,
                'responses' => 0,
                'by_unit' => $byUnit,
            ];
        }

        $query = QuestionnaireResponse::query()
            ->select(['questionnaire_type', 'ratings', 'submitted_at', 'created_at'])
            ->whereIn('questionnaire_type', $unitsToInclude)
            ->whereRaw('COALESCE(submitted_at, created_at) >= ?', [$spec['window_start']->toDateTimeString()])
            ->whereRaw('COALESCE(submitted_at, created_at) <= ?', [$spec['window_end']->toDateTimeString()]);

        $totalResponses = 0;
        $grandPositive = 0;
        $grandTotalAnswers = 0;
        $grandScoreSum = 0;
        $grandScoredTotal = 0;
        $activeUnitsSet = [];
        $dateToBucketKey = $spec['date_to_bucket'];

        /** @var QuestionnaireResponse $response */
        foreach ($query->cursor() as $response) {
            $unitKey = (string) $response->questionnaire_type;
            if (! in_array($unitKey, $unitsToInclude, true)) {
                continue;
            }

            $timestamp = $response->submitted_at ?? $response->created_at;
            if ($timestamp === null) {
                continue;
            }

            $localAt = $timestamp->copy()->timezone($timezone);
            $bucketKey = match ($period) {
                'day' => $localAt->format('Y-m-d'),
                'week' => $dateToBucketKey[$localAt->format('Y-m-d')] ?? null,
                'month' => $localAt->format('Y-m'),
                'year' => $localAt->format('Y'),
                default => null,
            };

            if ($bucketKey === null || ! isset($bucketStats[$bucketKey])) {
                continue;
            }

            $ratings = (array) ($response->ratings ?? []);
            $respPositive = 0;
            $respTotal = 0;
            $respScoreSum = 0;
            $respScoredTotal = 0;

            foreach ($ratings as $code => $answer) {
                if ($allowedCodesByUnit !== null && ! isset($allowedCodesByUnit[$unitKey][(string) $code])) {
                    continue;
                }

                $respTotal++;
                if (in_array($answer, FeedbackService::POSITIVE_SCALES, true)) {
                    $respPositive++;
                }

                $score = QuestionnaireDefinition::scoreForAnswer($answer);
                if ($score !== null) {
                    $respScoreSum += $score;
                    $respScoredTotal++;
                }
            }

            if ($respTotal === 0) {
                continue;
            }

            $totalResponses++;
            $activeUnitsSet[$unitKey] = true;
            $grandPositive += $respPositive;
            $grandTotalAnswers += $respTotal;
            $grandScoreSum += $respScoreSum;
            $grandScoredTotal += $respScoredTotal;

            $bucketStats[$bucketKey]['responses']++;
            $bucketStats[$bucketKey]['positive'] += $respPositive;
            $bucketStats[$bucketKey]['total'] += $respTotal;
            $bucketStats[$bucketKey]['score_sum'] += $respScoreSum;
            $bucketStats[$bucketKey]['scored_total'] += $respScoredTotal;

            $bucketStats[$bucketKey]['by_unit'][$unitKey]['responses']++;
            $bucketStats[$bucketKey]['by_unit'][$unitKey]['positive'] += $respPositive;
            $bucketStats[$bucketKey]['by_unit'][$unitKey]['total'] += $respTotal;
            $bucketStats[$bucketKey]['by_unit'][$unitKey]['score_sum'] += $respScoreSum;
            $bucketStats[$bucketKey]['by_unit'][$unitKey]['scored_total'] += $respScoredTotal;
        }

        $bucketsOut = [];
        $filledBuckets = [];

        foreach ($bucketStats as $stat) {
            $meta = $stat['meta'];
            $total = (int) $stat['total'];
            $positive = (int) $stat['positive'];
            $scoredTotal = (int) $stat['scored_total'];
            $positivePercent = ($stat['responses'] > 0 && $total > 0)
                ? (int) round(($positive / $total) * 100)
                : null;
            $avgScore = $scoredTotal > 0 ? round($stat['score_sum'] / $scoredTotal, 2) : null;
            $avgLabel = $this->formatLikertDecimal($avgScore, $locale);

            $byUnitOut = [];
            foreach (self::UNIT_ORDER as $uKey) {
                $uStat = $stat['by_unit'][$uKey];
                $uPct = ($uStat['responses'] > 0 && $uStat['total'] > 0)
                    ? (int) round(($uStat['positive'] / $uStat['total']) * 100)
                    : null;
                $uAvg = $uStat['scored_total'] > 0
                    ? round($uStat['score_sum'] / $uStat['scored_total'], 2)
                    : null;

                $byUnitOut[$uKey] = [
                    'label' => $unitLabels[$uKey] ?? (QuestionnaireResponse::TYPES[$uKey] ?? $uKey),
                    'positive_percent' => $uPct,
                    'average_score' => $uAvg,
                    'average_label' => $this->formatLikertDecimal($uAvg, $locale),
                    'responses' => (int) $uStat['responses'],
                    'answers' => (int) $uStat['total'],
                ];
            }

            $row = [
                'key' => $meta['key'],
                'short_label' => $meta['short_label'],
                'badge_label' => $meta['badge_label'],
                'group_label' => $meta['group_label'],
                'range_label' => $meta['range_label'],
                'month_key' => $meta['month_key'],
                'positive_count' => $positive,
                'total_answers' => $total,
                'total_responses' => (int) $stat['responses'],
                'positive_percent' => $positivePercent,
                'average_score' => $avgScore,
                'average_label' => $avgLabel,
                'by_unit' => $byUnitOut,
            ];

            $bucketsOut[] = $row;
            if ($positivePercent !== null) {
                $filledBuckets[] = $row;
            }
        }

        // Tentukan mode bar adaptif: grouped (3 batang unit) saat ringkas & unit=all & dimension=all,
        // combined (1 batang gabungan/tunggal) saat padat atau difilter unit/dimensi.
        $bucketCount = count($bucketsOut);
        $monthSpan = count($spec['month_groups']);
        $isCompactAllUnits = $unit === 'all'
            && $dimension === 'all'
            && (
                $period === 'month'
                || $period === 'year'
                || ($period === 'day' && $bucketCount <= 14)
                || ($period === 'week' && $monthSpan <= 1)
            );
        $barMode = $isCompactAllUnits ? 'grouped' : 'combined';

        $highestPeriod = null;
        $lowestPeriod = null;
        if ($filledBuckets !== []) {
            $sortedHigh = $filledBuckets;
            usort($sortedHigh, static fn (array $a, array $b): int => [
                $b['positive_percent'],
                $b['average_score'] ?? 0.0,
                $b['total_responses'],
            ] <=> [
                $a['positive_percent'],
                $a['average_score'] ?? 0.0,
                $a['total_responses'],
            ]);

            $top = $sortedHigh[0];
            $bottom = $sortedHigh[count($sortedHigh) - 1];

            $highestPeriod = [
                'badge_label' => $top['badge_label'],
                'range_label' => $top['range_label'],
                'percent' => (int) $top['positive_percent'],
                'average_label' => $top['average_label'],
            ];
            $lowestPeriod = [
                'badge_label' => $bottom['badge_label'],
                'range_label' => $bottom['range_label'],
                'percent' => (int) $bottom['positive_percent'],
                'average_label' => $bottom['average_label'],
            ];
        }

        $overallPercent = $grandTotalAnswers > 0 ? (int) round(($grandPositive / $grandTotalAnswers) * 100) : null;
        $overallAvgScore = $grandScoredTotal > 0 ? round($grandScoreSum / $grandScoredTotal, 2) : null;

        $bucketUnitWord = match ($period) {
            'day' => __('hari terisi'),
            'week' => __('pekan terisi'),
            'month' => __('bulan terisi'),
            'year' => __('tahun terisi'),
            default => __('periode terisi'),
        };

        return [
            'period' => $period,
            'unit' => $unit,
            'dimension' => $dimension,
            'dimension_label' => $dimensionLabel,
            'bar_mode' => $barMode,
            'buckets' => $bucketsOut,
            'month_groups' => $spec['month_groups'],
            'summary' => [
                'total_responses' => $totalResponses,
                'total_answers' => $grandTotalAnswers,
                'overall_percent' => $overallPercent,
                'overall_average_score' => $overallAvgScore,
                'overall_average_label' => $overallAvgScore !== null ? $this->formatLikertDecimal($overallAvgScore, $locale) : null,
                'highest_period' => $highestPeriod,
                'lowest_period' => $lowestPeriod,
                'filled_buckets_count' => count($filledBuckets),
                'total_buckets_count' => $bucketCount,
                'bucket_unit_word' => $bucketUnitWord,
                'active_units_count' => count($activeUnitsSet),
                'period_label' => $spec['period_label'],
                'date_range_label' => $spec['date_range_label'],
                'scope_duration_label' => $spec['scope_duration_label'],
                'updated_at_label' => $now->format('H:i').' WIB',
            ],
            'calendar' => $spec['calendar_meta'],
            'target_percent' => $targetPercent,
        ];
    }

    /**
     * Susun spesifikasi jendela & bucket kalender eksplisit untuk 4 filter (Hari, Minggu, Bulan, Tahun).
     *
     * @param  array<string, mixed>  $options
     * @return array{
     *     window_start: Carbon,
     *     window_end: Carbon,
     *     period_label: string,
     *     date_range_label: string,
     *     scope_duration_label: string,
     *     buckets: list<array{
     *         key: string,
     *         short_label: string,
     *         badge_label: string,
     *         group_label: string,
     *         range_label: string,
     *         month_key: ?string
     *     }>,
     *     date_to_bucket: array<string, string>,
     *     month_groups: list<array{label: string, start_index: int, end_index: int}>,
     *     calendar_meta: array<string, mixed>
     * }
     */
    private function resolveCalendarSpec(string $period, array $options, Carbon $now, string $locale): array
    {
        $timezone = $now->getTimezone();
        $monthMap = $locale === 'en' ? self::MONTHS_EN : self::MONTHS_ID;
        $buckets = [];
        $dateToBucket = [];
        $monthGroups = [];

        if ($period === 'day') {
            $todayOnly = (bool) ($options['day_today_only'] ?? false);
            if ($todayOnly) {
                $days = 1;
                $dayWindow = [
                    'weeks' => 0,
                    'months' => 0,
                    'total_days' => 1,
                    'day_today_only' => true,
                ];
            } else {
                $dayWindow = self::normalizeDayWindow(
                    (int) ($options['day_weeks'] ?? 0),
                    (int) ($options['day_months'] ?? 1),
                );
                $dayWindow['day_today_only'] = false;
                $days = $dayWindow['total_days'];
            }

            $start = $now->copy()->subDays($days - 1)->startOfDay();
            $end = $now->copy()->endOfDay();

            for ($i = 0; $i < $days; $i++) {
                $cursor = $start->copy()->addDays($i);
                $mShort = $monthMap[$cursor->month]['short'];
                $key = $cursor->format('Y-m-d');
                $label = $cursor->day.' '.$mShort;
                $buckets[] = [
                    'key' => $key,
                    'short_label' => $label,
                    'badge_label' => $label,
                    'group_label' => mb_strtoupper($mShort.' '.$cursor->year, 'UTF-8'),
                    'range_label' => $cursor->day.' '.$mShort.' '.$cursor->year,
                    'month_key' => $cursor->format('Y-m'),
                ];
                $dateToBucket[$key] = $key;
            }

            return [
                'window_start' => $start,
                'window_end' => $end,
                'period_label' => $todayOnly ? __('Hari ini') : __(':count hari terakhir', ['count' => $days]),
                'date_range_label' => $this->formatDateRange($start, $end, $locale),
                'scope_duration_label' => $todayOnly
                    ? __('1 hari, Hari ini')
                    : __(':count hari terakhir', ['count' => $days]),
                'buckets' => $buckets,
                'date_to_bucket' => $dateToBucket,
                'month_groups' => [],
                'calendar_meta' => $dayWindow,
            ];
        }

        if ($period === 'week') {
            $currentYear = (int) $now->year;
            $currentMonth = (int) $now->month;
            $year = max(2020, min(2100, (int) ($options['week_year'] ?? $currentYear)));
            $defaultStartMonth = max(1, $currentMonth - 2);
            $startMonth = max(1, min(12, (int) ($options['week_start_month'] ?? $defaultStartMonth)));
            $endMonth = max($startMonth, min(12, (int) ($options['week_end_month'] ?? $currentMonth)));

            $windowStart = Carbon::create($year, $startMonth, 1, 0, 0, 0, $timezone);
            $windowEnd = Carbon::create($year, $endMonth, 1, 0, 0, 0, $timezone)->endOfMonth()->endOfDay();
            $weekPrefix = $locale === 'en' ? 'W' : 'M';

            for ($m = $startMonth; $m <= $endMonth; $m++) {
                $mStart = Carbon::create($year, $m, 1, 0, 0, 0, $timezone);
                $mEnd = $mStart->copy()->endOfMonth()->endOfDay();
                $mShort = $monthMap[$m]['short'];
                $groupLabel = mb_strtoupper($mShort.' '.$year, 'UTF-8');
                $monthKey = sprintf('%04d-%02d', $year, $m);
                $groupStartIdx = count($buckets);

                $weekIdx = 1;
                $cursor = $mStart->copy();
                while ($cursor->lessThanOrEqualTo($mEnd)) {
                    $daysToSunday = 7 - $cursor->dayOfWeekIso;
                    $bucketEnd = $cursor->copy()->addDays($daysToSunday)->endOfDay();
                    if ($bucketEnd->greaterThan($mEnd)) {
                        $bucketEnd = $mEnd->copy();
                    }

                    $shortLabel = $weekPrefix.$weekIdx;
                    $bucketKey = sprintf('%04d-%02d-W%d', $year, $m, $weekIdx);
                    $rangeLabel = $cursor->day === $bucketEnd->day
                        ? sprintf('%d %s %d', $cursor->day, $mShort, $year)
                        : sprintf('%d - %d %s %d', $cursor->day, $bucketEnd->day, $mShort, $year);

                    $buckets[] = [
                        'key' => $bucketKey,
                        'short_label' => $shortLabel,
                        'badge_label' => $mShort.' '.$shortLabel,
                        'group_label' => $groupLabel,
                        'range_label' => $rangeLabel,
                        'month_key' => $monthKey,
                    ];

                    $dayWalk = $cursor->copy();
                    while ($dayWalk->lessThanOrEqualTo($bucketEnd)) {
                        $dateToBucket[$dayWalk->format('Y-m-d')] = $bucketKey;
                        $dayWalk->addDay();
                    }

                    $cursor = $bucketEnd->copy()->addDay()->startOfDay();
                    $weekIdx++;
                }

                $monthGroups[] = [
                    'label' => $groupLabel,
                    'start_index' => $groupStartIdx,
                    'end_index' => count($buckets) - 1,
                ];
            }

            $periodLabel = $startMonth === $endMonth
                ? $monthMap[$startMonth]['full'].' '.$year
                : $monthMap[$startMonth]['short'].' - '.$monthMap[$endMonth]['short'].' '.$year;

            return [
                'window_start' => $windowStart,
                'window_end' => $windowEnd,
                'period_label' => $periodLabel,
                'date_range_label' => $this->formatDateRange($windowStart, $windowEnd, $locale),
                'scope_duration_label' => __(':count pekan kalender, Senin-Minggu', ['count' => count($buckets)]),
                'buckets' => $buckets,
                'date_to_bucket' => $dateToBucket,
                'month_groups' => $monthGroups,
                'calendar_meta' => [
                    'week_year' => $year,
                    'week_start_month' => $startMonth,
                    'week_end_month' => $endMonth,
                ],
            ];
        }

        if ($period === 'month') {
            $year = max(2020, min(2100, (int) ($options['selected_year'] ?? (int) $now->year)));
            $windowStart = Carbon::create($year, 1, 1, 0, 0, 0, $timezone);
            $windowEnd = Carbon::create($year, 12, 31, 23, 59, 59, $timezone);

            for ($m = 1; $m <= 12; $m++) {
                $mShort = $monthMap[$m]['short'];
                $mFull = $monthMap[$m]['full'];
                $key = sprintf('%04d-%02d', $year, $m);
                $buckets[] = [
                    'key' => $key,
                    'short_label' => $mShort,
                    'badge_label' => $mShort.' '.$year,
                    'group_label' => (string) $year,
                    'range_label' => $mFull.' '.$year,
                    'month_key' => $key,
                ];
            }

            return [
                'window_start' => $windowStart,
                'window_end' => $windowEnd,
                'period_label' => $monthMap[1]['short'].' - '.$monthMap[12]['short'].' '.$year,
                'date_range_label' => $this->formatDateRange($windowStart, $windowEnd, $locale),
                'scope_duration_label' => __('12 bulan kalender'),
                'buckets' => $buckets,
                'date_to_bucket' => $dateToBucket,
                'month_groups' => [],
                'calendar_meta' => ['selected_year' => $year],
            ];
        }

        // Tahun: 5 tahun kalender terakhir berakhir di tahun aktif WIB.
        $endYear = (int) $now->year;
        $startYear = $endYear - 4;
        $windowStart = Carbon::create($startYear, 1, 1, 0, 0, 0, $timezone);
        $windowEnd = Carbon::create($endYear, 12, 31, 23, 59, 59, $timezone);

        for ($yr = $startYear; $yr <= $endYear; $yr++) {
            $yrStr = (string) $yr;
            $buckets[] = [
                'key' => $yrStr,
                'short_label' => $yrStr,
                'badge_label' => $yrStr,
                'group_label' => $yrStr,
                'range_label' => __('Tahun :year', ['year' => $yrStr]),
                'month_key' => null,
            ];
        }

        return [
            'window_start' => $windowStart,
            'window_end' => $windowEnd,
            'period_label' => "{$startYear} - {$endYear}",
            'date_range_label' => $this->formatDateRange($windowStart, $windowEnd, $locale),
            'scope_duration_label' => __('5 tahun kalender'),
            'buckets' => $buckets,
            'date_to_bucket' => $dateToBucket,
            'month_groups' => [],
            'calendar_meta' => [
                'start_year' => $startYear,
                'end_year' => $endYear,
            ],
        ];
    }

    private function formatDateRange(Carbon $start, Carbon $end, string $locale): string
    {
        $monthMap = $locale === 'en' ? self::MONTHS_EN : self::MONTHS_ID;
        $startMonth = $monthMap[$start->month]['short'];
        $endMonth = $monthMap[$end->month]['short'];

        if ($start->isSameDay($end)) {
            return sprintf('%d %s %d', $start->day, $startMonth, $start->year);
        }

        if ($start->year === $end->year && $start->month === $end->month) {
            return sprintf('%d - %d %s %d', $start->day, $end->day, $endMonth, $end->year);
        }

        if ($start->year === $end->year) {
            return sprintf('%d %s - %d %s %d', $start->day, $startMonth, $end->day, $endMonth, $end->year);
        }

        return sprintf('%d %s %d - %d %s %d', $start->day, $startMonth, $start->year, $end->day, $endMonth, $end->year);
    }

    private function formatLikertDecimal(?float $score, string $locale): string
    {
        if ($score === null) {
            return '-';
        }

        $decimalSeparator = $locale === 'en' ? '.' : ',';

        return number_format($score, 2, $decimalSeparator, '');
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
