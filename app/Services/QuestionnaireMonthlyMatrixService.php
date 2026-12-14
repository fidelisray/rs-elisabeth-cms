<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\QuestionnaireMonthlyBaseline;
use App\Models\QuestionnaireResponse;
use App\Support\QuestionnaireDefinition;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Mesin agregasi matriks bulanan (Jan-Des) Kuesioner Kepuasan Pasien per 3 unit & 13 dimensi.
 *
 * Menegakkan cut-off WIB (Asia/Jakarta), prioritas Live-First terhadap baseline historis
 * (anti-double-counting), metodologi Weighted, bulan kosong bernilai null ("-"), dan nol PII.
 */
class QuestionnaireMonthlyMatrixService
{
    public const CACHE_VERSION_KEY = 'rse:questionnaire_matrix:version';

    /**
     * @var array<int, string>
     */
    public const MONTH_LABELS = [
        1 => 'JAN',
        2 => 'FEB',
        3 => 'MAR',
        4 => 'APR',
        5 => 'MEI',
        6 => 'JUN',
        7 => 'JUL',
        8 => 'AGU',
        9 => 'SEP',
        10 => 'OKT',
        11 => 'NOV',
        12 => 'DES',
    ];

    /**
     * @var list<string>
     */
    public const UNIT_ORDER = ['rawat-jalan', 'rawat-inap', 'igd'];

    /**
     * @var list<string>
     */
    public const SOURCES = ['all', 'qr_barcode', 'web_public'];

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

    public static function normalizeUnit(?string $unit): string
    {
        if (is_string($unit) && in_array($unit, self::UNIT_ORDER, true)) {
            return $unit;
        }

        return 'all';
    }

    public static function normalizeSource(?string $source): string
    {
        if (is_string($source) && in_array($source, self::SOURCES, true)) {
            return $source;
        }

        return 'all';
    }

    /**
     * Daftar tahun yang tersedia (dari respons live, baseline historis, dan tahun aktif WIB).
     *
     * @return list<int>
     */
    public function availableYears(): array
    {
        $timezone = (string) config('app.timezone', 'Asia/Jakarta');
        $currentYear = (int) now($timezone)->year;
        $years = [$currentYear => true];

        $driver = DB::connection()->getDriverName();
        $yearExpr = $driver === 'pgsql'
            ? 'EXTRACT(YEAR FROM COALESCE(submitted_at, created_at))::int'
            : "CAST(strftime('%Y', COALESCE(submitted_at, created_at)) AS INTEGER)";

        $liveYears = DB::table('questionnaire_responses')
            ->whereNull('deleted_at')
            ->selectRaw("DISTINCT {$yearExpr} as yr")
            ->pluck('yr');

        foreach ($liveYears as $yr) {
            $intYear = (int) $yr;
            if ($intYear >= 2020 && $intYear <= 2100) {
                $years[$intYear] = true;
            }
        }

        $baselineYears = QuestionnaireMonthlyBaseline::query()
            ->distinct()
            ->pluck('year');

        foreach ($baselineYears as $yr) {
            $intYear = (int) $yr;
            if ($intYear >= 2020 && $intYear <= 2100) {
                $years[$intYear] = true;
            }
        }

        $result = array_keys($years);
        rsort($result);

        return array_values($result);
    }

    /**
     * Susun laporan matriks tahunan lengkap (Jan-Des, 13 dimensi, baris n, demografi, Likert 1-4).
     *
     * @return array<string, mixed>
     */
    public function buildAnnualReport(
        int $year,
        ?string $unit = null,
        ?string $source = null,
        bool $includeBaseline = true,
        bool $bypassCache = false,
    ): array {
        $normalizedUnit = self::normalizeUnit($unit);
        $normalizedSource = self::normalizeSource($source);
        $effectiveIncludeBaseline = $includeBaseline && $normalizedSource === 'all';

        if ($bypassCache) {
            return $this->computeAnnualReport($year, $normalizedUnit, $normalizedSource, $effectiveIncludeBaseline);
        }

        $ttl = max(5, (int) config('questionnaire_analytics.cache_ttl_seconds', 60));
        $cacheKey = sprintf(
            'rse:q_matrix:%s:%d:%s:%s:%d',
            self::currentCacheVersion(),
            $year,
            $normalizedUnit,
            $normalizedSource,
            $effectiveIncludeBaseline ? 1 : 0,
        );

        return Cache::remember(
            $cacheKey,
            $ttl,
            fn (): array => $this->computeAnnualReport($year, $normalizedUnit, $normalizedSource, $effectiveIncludeBaseline),
        );
    }

    /**
     * Query builder baca saran pasien (Panel CMS saja, tidak pernah dipakai di PDF/Dasbor).
     *
     * @return Builder<QuestionnaireResponse>
     */
    public function querySuggestions(
        int $year,
        ?int $month = null,
        ?string $unit = null,
        ?string $source = null,
        ?string $search = null,
    ): Builder {
        $timezone = (string) config('app.timezone', 'Asia/Jakarta');

        if ($month !== null && $month >= 1 && $month <= 12) {
            $start = Carbon::create($year, $month, 1, 0, 0, 0, $timezone);
            $end = $start->copy()->endOfMonth()->endOfDay();
        } else {
            $start = Carbon::create($year, 1, 1, 0, 0, 0, $timezone);
            $end = Carbon::create($year, 12, 31, 23, 59, 59, $timezone);
        }

        $query = QuestionnaireResponse::query()
            ->select([
                'id',
                'questionnaire_type',
                'age_group',
                'gender',
                'payment_method',
                'positive_answers_count',
                'total_answers_count',
                'suggestions',
                'source',
                'locale',
                'submitted_at',
                'created_at',
            ])
            ->whereNotNull('suggestions')
            ->whereRaw("TRIM(COALESCE(suggestions, '')) <> ''")
            ->whereRaw('COALESCE(submitted_at, created_at) >= ?', [$start->toDateTimeString()])
            ->whereRaw('COALESCE(submitted_at, created_at) <= ?', [$end->toDateTimeString()]);

        $normalizedUnit = self::normalizeUnit($unit);
        if ($normalizedUnit !== 'all') {
            $query->where('questionnaire_type', $normalizedUnit);
        }

        $normalizedSource = self::normalizeSource($source);
        if ($normalizedSource !== 'all') {
            $query->where('source', $normalizedSource);
        }

        $trimmedSearch = is_string($search) ? trim($search) : '';
        if ($trimmedSearch !== '') {
            $escaped = addcslashes($trimmedSearch, '%_\\');
            $driver = DB::connection()->getDriverName();
            if ($driver === 'pgsql') {
                $query->where('suggestions', 'ILIKE', "%{$escaped}%");
            } else {
                $query->where('suggestions', 'LIKE', "%{$escaped}%");
            }
        }

        return $query->orderByDesc('submitted_at')->orderByDesc('id');
    }

    /**
     * @return array<string, mixed>
     */
    private function computeAnnualReport(
        int $year,
        string $unit,
        string $source,
        bool $includeBaseline,
    ): array {
        $timezone = (string) config('app.timezone', 'Asia/Jakarta');
        $yearStart = Carbon::create($year, 1, 1, 0, 0, 0, $timezone);
        $yearEnd = Carbon::create($year, 12, 31, 23, 59, 59, $timezone);

        $visibleUnits = $unit === 'all' ? self::UNIT_ORDER : [$unit];

        // Struktur akumulator live per unit.
        $live = [];
        foreach ($visibleUnits as $unitKey) {
            $live[$unitKey] = [
                'months_n' => array_fill(1, 12, 0),
                'months_items' => [],
                'likert_items' => [],
                'likert_counts' => [1 => 0, 2 => 0, 3 => 0, 4 => 0],
                'likert_score_sum' => 0,
                'likert_scored_total' => 0,
                'positive_total' => 0,
                'answers_total' => 0,
                'demographics' => [
                    'age' => [],
                    'gender' => [],
                    'payment' => [],
                    'source' => [],
                ],
            ];
        }

        $globalDemo = [
            'age' => [],
            'gender' => [],
            'payment' => [],
            'source' => [],
        ];
        $globalLiveResponses = 0;
        $globalLikertSum = 0;
        $globalLikertTotal = 0;

        $query = QuestionnaireResponse::query()
            ->select([
                'id',
                'questionnaire_type',
                'age_group',
                'gender',
                'payment_method',
                'ratings',
                'positive_answers_count',
                'total_answers_count',
                'source',
                'submitted_at',
                'created_at',
            ])
            ->whereIn('questionnaire_type', $visibleUnits)
            ->whereRaw('COALESCE(submitted_at, created_at) >= ?', [$yearStart->toDateTimeString()])
            ->whereRaw('COALESCE(submitted_at, created_at) <= ?', [$yearEnd->toDateTimeString()]);

        if ($source !== 'all') {
            $query->where('source', $source);
        }

        /** @var QuestionnaireResponse $response */
        foreach ($query->cursor() as $response) {
            $unitKey = (string) $response->questionnaire_type;
            if (! isset($live[$unitKey])) {
                continue;
            }

            $timestamp = $response->submitted_at ?? $response->created_at;
            if ($timestamp === null) {
                continue;
            }

            $month = (int) $timestamp->copy()->timezone($timezone)->month;
            if ($month < 1 || $month > 12) {
                continue;
            }

            $globalLiveResponses++;
            $live[$unitKey]['months_n'][$month]++;

            $age = trim((string) ($response->age_group ?? '')) ?: 'Tidak Tercatat';
            $gender = trim((string) ($response->gender ?? '')) ?: 'Tidak Tercatat';
            $payment = trim((string) ($response->payment_method ?? '')) ?: 'Tidak Tercatat';
            $respSource = $this->normalizeSourceLabel((string) ($response->source ?? 'qr_barcode'));

            foreach ([
                'age' => $age,
                'gender' => $gender,
                'payment' => $payment,
                'source' => $respSource,
            ] as $bucket => $val) {
                $live[$unitKey]['demographics'][$bucket][$val] = ($live[$unitKey]['demographics'][$bucket][$val] ?? 0) + 1;
                $globalDemo[$bucket][$val] = ($globalDemo[$bucket][$val] ?? 0) + 1;
            }

            foreach ((array) ($response->ratings ?? []) as $code => $answer) {
                $codeKey = (string) $code;
                $isPositive = in_array($answer, FeedbackService::POSITIVE_SCALES, true);
                $score = QuestionnaireDefinition::scoreForAnswer($answer);

                if (! isset($live[$unitKey]['months_items'][$codeKey][$month])) {
                    $live[$unitKey]['months_items'][$codeKey][$month] = ['positive' => 0, 'total' => 0];
                }
                $live[$unitKey]['months_items'][$codeKey][$month]['total']++;
                if ($isPositive) {
                    $live[$unitKey]['months_items'][$codeKey][$month]['positive']++;
                }

                $live[$unitKey]['answers_total']++;
                if ($isPositive) {
                    $live[$unitKey]['positive_total']++;
                }

                if (! isset($live[$unitKey]['likert_items'][$codeKey])) {
                    $live[$unitKey]['likert_items'][$codeKey] = [
                        'total' => 0,
                        'positive' => 0,
                        'score_sum' => 0,
                        'scored_total' => 0,
                        'counts' => [1 => 0, 2 => 0, 3 => 0, 4 => 0],
                    ];
                }
                $live[$unitKey]['likert_items'][$codeKey]['total']++;
                if ($isPositive) {
                    $live[$unitKey]['likert_items'][$codeKey]['positive']++;
                }

                if ($score !== null) {
                    $live[$unitKey]['likert_items'][$codeKey]['counts'][$score]++;
                    $live[$unitKey]['likert_items'][$codeKey]['score_sum'] += $score;
                    $live[$unitKey]['likert_items'][$codeKey]['scored_total']++;

                    $live[$unitKey]['likert_counts'][$score]++;
                    $live[$unitKey]['likert_score_sum'] += $score;
                    $live[$unitKey]['likert_scored_total']++;

                    $globalLikertSum += $score;
                    $globalLikertTotal++;
                }
            }
        }

        // Ambil baseline historis jika diaktifkan dan filter kanal = semua.
        $baselines = [];
        if ($includeBaseline) {
            $baselineRows = QuestionnaireMonthlyBaseline::query()
                ->where('year', $year)
                ->whereIn('questionnaire_type', $visibleUnits)
                ->get();

            foreach ($baselineRows as $row) {
                $baselines[$row->questionnaire_type][$row->month][$row->question_code] = $row;
            }
        }

        $unitsOutput = [];
        $hasAnyData = false;
        $hasAnyBaseline = false;
        $baselineMonthsSet = [];
        $grandWeightedPositive = 0.0;
        $grandWeightedTotal = 0.0;
        $grandKnownRespondents = 0;

        foreach ($visibleUnits as $unitKey) {
            $unitData = $this->assembleUnitBlock(
                $unitKey,
                $live[$unitKey],
                $baselines[$unitKey] ?? [],
            );

            if ($unitData['has_data']) {
                $hasAnyData = true;
            }
            if ($unitData['has_baseline_data']) {
                $hasAnyBaseline = true;
                foreach ($unitData['month_origins'] as $m => $origin) {
                    if ($origin === 'baseline') {
                        $baselineMonthsSet[$m] = true;
                    }
                }
            }

            $grandWeightedPositive += $unitData['_weighted_positive'];
            $grandWeightedTotal += $unitData['_weighted_total'];
            $grandKnownRespondents += $unitData['total_respondents'];

            unset($unitData['_weighted_positive'], $unitData['_weighted_total']);
            $unitsOutput[] = $unitData;
        }

        $baselineMonths = array_keys($baselineMonthsSet);
        sort($baselineMonths);

        $overallPositivePercent = $grandWeightedTotal > 0.0
            ? round(($grandWeightedPositive / $grandWeightedTotal) * 100, 1)
            : null;
        $overallAverageScore = $globalLikertTotal > 0
            ? round($globalLikertSum / $globalLikertTotal, 2)
            : null;

        return [
            'year' => $year,
            'unit' => $unit,
            'source' => $source,
            'include_baseline' => $includeBaseline,
            'months' => self::MONTH_LABELS,
            'summary' => [
                'total_live_responses' => $globalLiveResponses,
                'total_respondents' => $grandKnownRespondents,
                'overall_positive_percent' => $overallPositivePercent,
                'overall_average_score' => $overallAverageScore,
                'overall_average_label' => $overallAverageScore !== null ? $this->formatIndonesianDecimal($overallAverageScore) : null,
                'has_any_data' => $hasAnyData,
                'has_baseline_data' => $hasAnyBaseline,
                'baseline_months' => $baselineMonths,
                'by_source' => [
                    'qr_barcode' => (int) ($globalDemo['source']['Kode QR'] ?? 0),
                    'web_public' => (int) ($globalDemo['source']['Website'] ?? 0),
                ],
            ],
            'demographics' => [
                'age' => $this->formatDemographicRows($globalDemo['age'], $globalLiveResponses),
                'gender' => $this->formatDemographicRows($globalDemo['gender'], $globalLiveResponses),
                'payment' => $this->formatDemographicRows($globalDemo['payment'], $globalLiveResponses),
                'source' => $this->formatDemographicRows($globalDemo['source'], $globalLiveResponses),
            ],
            'units' => $unitsOutput,
        ];
    }

    /**
     * @param  array<string, mixed>  $unitLive
     * @param  array<int, array<string, QuestionnaireMonthlyBaseline>>  $unitBaselines
     * @return array<string, mixed>
     */
    private function assembleUnitBlock(string $unitKey, array $unitLive, array $unitBaselines): array
    {
        $monthOrigins = [];
        $monthRespondentCounts = [];
        $hasLiveData = false;
        $hasBaselineData = false;
        $hasUnweightedBaselineMonths = false;
        $totalKnownRespondents = 0;
        $liveRespondents = 0;

        for ($m = 1; $m <= 12; $m++) {
            $nLive = (int) ($unitLive['months_n'][$m] ?? 0);
            if ($nLive > 0) {
                $monthOrigins[$m] = 'live';
                $monthRespondentCounts[$m] = $nLive;
                $hasLiveData = true;
                $liveRespondents += $nLive;
                $totalKnownRespondents += $nLive;

                continue;
            }

            if (! empty($unitBaselines[$m])) {
                $monthOrigins[$m] = 'baseline';
                $hasBaselineData = true;
                $baselineN = $this->resolveBaselineMonthRespondentCount($unitBaselines[$m]);
                $monthRespondentCounts[$m] = $baselineN;

                if ($baselineN !== null && $baselineN > 0) {
                    $totalKnownRespondents += $baselineN;
                } else {
                    $hasUnweightedBaselineMonths = true;
                }

                continue;
            }

            $monthOrigins[$m] = 'empty';
            $monthRespondentCounts[$m] = null;
        }

        $dimensions = [];
        $questionNumber = 0;
        $monthWeightedPos = array_fill(1, 12, 0.0);
        $monthWeightedTot = array_fill(1, 12, 0.0);
        $unitWeightedPos = 0.0;
        $unitWeightedTot = 0.0;

        foreach (QuestionnaireDefinition::dimensionsForUnit($unitKey) as $dim) {
            $dimItems = [];

            foreach ($dim['items'] as $itemDef) {
                $questionNumber++;
                $code = $itemDef['code'];

                $monthPercents = [];
                $monthRounded = [];
                $itemPosSum = 0.0;
                $itemTotSum = 0.0;
                $itemUnweightedValues = [];

                for ($m = 1; $m <= 12; $m++) {
                    $origin = $monthOrigins[$m];

                    if ($origin === 'live') {
                        $cell = $unitLive['months_items'][$code][$m] ?? null;
                        $tot = (int) ($cell['total'] ?? 0);
                        $pos = (int) ($cell['positive'] ?? 0);

                        if ($tot > 0) {
                            $pct = ($pos / $tot) * 100.0;
                            $monthPercents[$m] = round($pct, 1);
                            $monthRounded[$m] = (int) round($pct);
                            $itemPosSum += $pos;
                            $itemTotSum += $tot;
                            $itemUnweightedValues[] = $pct;

                            $monthWeightedPos[$m] += $pos;
                            $monthWeightedTot[$m] += $tot;
                            $unitWeightedPos += $pos;
                            $unitWeightedTot += $tot;
                        } else {
                            $monthPercents[$m] = null;
                            $monthRounded[$m] = null;
                        }
                    } elseif ($origin === 'baseline' && isset($unitBaselines[$m][$code])) {
                        $row = $unitBaselines[$m][$code];
                        $pct = max(0.0, min(100.0, (float) $row->positive_percent));
                        $monthPercents[$m] = round($pct, 1);
                        $monthRounded[$m] = (int) round($pct);
                        $itemUnweightedValues[] = $pct;

                        $weight = ($row->respondent_count !== null && $row->respondent_count > 0)
                            ? (float) $row->respondent_count
                            : 1.0;
                        $estPos = ($row->positive_count !== null && $row->respondent_count !== null && $row->respondent_count > 0)
                            ? (float) $row->positive_count
                            : ($pct / 100.0) * $weight;

                        $itemPosSum += $estPos;
                        $itemTotSum += $weight;
                        $monthWeightedPos[$m] += $estPos;
                        $monthWeightedTot[$m] += $weight;
                        $unitWeightedPos += $estPos;
                        $unitWeightedTot += $weight;
                    } else {
                        $monthPercents[$m] = null;
                        $monthRounded[$m] = null;
                    }
                }

                // Saat ada bulan baseline tanpa jumlah n, hindari distorsi bobot ekstrem antara n=1 dan n=200.
                if ($hasUnweightedBaselineMonths) {
                    $annualPercent = $itemUnweightedValues !== []
                        ? round(array_sum($itemUnweightedValues) / count($itemUnweightedValues), 1)
                        : null;
                } else {
                    $annualPercent = $itemTotSum > 0.0
                        ? round(($itemPosSum / $itemTotSum) * 100.0, 1)
                        : null;
                }

                $likertStat = $unitLive['likert_items'][$code] ?? [
                    'total' => 0,
                    'positive' => 0,
                    'score_sum' => 0,
                    'scored_total' => 0,
                    'counts' => [1 => 0, 2 => 0, 3 => 0, 4 => 0],
                ];

                $dimItems[] = [
                    'number' => $questionNumber,
                    'code' => $code,
                    'label' => $itemDef['label'],
                    'statement' => $itemDef['statement'],
                    'scale' => $itemDef['scale'],
                    'months' => $monthPercents,
                    'month_rounded' => $monthRounded,
                    'annual_percent' => $annualPercent,
                    'likert' => $this->formatLikertRow($likertStat),
                ];
            }

            $dimensions[] = [
                'key' => $dim['key'],
                'label' => $dim['label'],
                'items' => $dimItems,
            ];
        }

        $monthlyAverages = [];
        $activeMonthAvgValues = [];
        for ($m = 1; $m <= 12; $m++) {
            if ($monthWeightedTot[$m] > 0.0) {
                $avg = round(($monthWeightedPos[$m] / $monthWeightedTot[$m]) * 100.0, 1);
                $monthlyAverages[$m] = $avg;
                $activeMonthAvgValues[] = $avg;
            } else {
                $monthlyAverages[$m] = null;
            }
        }

        if ($hasUnweightedBaselineMonths) {
            $annualAverage = $activeMonthAvgValues !== []
                ? round(array_sum($activeMonthAvgValues) / count($activeMonthAvgValues), 1)
                : null;
        } else {
            $annualAverage = $unitWeightedTot > 0.0
                ? round(($unitWeightedPos / $unitWeightedTot) * 100.0, 1)
                : null;
        }

        $likertSummary = $this->formatLikertRow([
            'total' => (int) $unitLive['answers_total'],
            'positive' => (int) $unitLive['positive_total'],
            'score_sum' => (int) $unitLive['likert_score_sum'],
            'scored_total' => (int) $unitLive['likert_scored_total'],
            'counts' => $unitLive['likert_counts'],
        ]);

        return [
            'key' => $unitKey,
            'label' => QuestionnaireDefinition::UNIT_LABELS[$unitKey] ?? $unitKey,
            'report_header' => QuestionnaireDefinition::UNIT_REPORT_HEADERS[$unitKey] ?? strtoupper($unitKey),
            'question_count' => $questionNumber,
            'has_data' => $hasLiveData || $hasBaselineData,
            'has_live_data' => $hasLiveData,
            'has_baseline_data' => $hasBaselineData,
            'has_unweighted_baseline_months' => $hasUnweightedBaselineMonths,
            'month_origins' => $monthOrigins,
            'month_respondent_counts' => $monthRespondentCounts,
            'total_respondents' => $totalKnownRespondents,
            'live_respondents' => $liveRespondents,
            'dimensions' => $dimensions,
            'monthly_averages' => $monthlyAverages,
            'annual_average' => $annualAverage,
            'likert_summary' => $likertSummary,
            'demographics' => [
                'age' => $this->formatDemographicRows($unitLive['demographics']['age'], $liveRespondents),
                'gender' => $this->formatDemographicRows($unitLive['demographics']['gender'], $liveRespondents),
                'payment' => $this->formatDemographicRows($unitLive['demographics']['payment'], $liveRespondents),
                'source' => $this->formatDemographicRows($unitLive['demographics']['source'], $liveRespondents),
            ],
            '_weighted_positive' => $unitWeightedPos,
            '_weighted_total' => $unitWeightedTot,
        ];
    }

    /**
     * @param  array<string, QuestionnaireMonthlyBaseline>  $monthRows
     */
    private function resolveBaselineMonthRespondentCount(array $monthRows): ?int
    {
        foreach ($monthRows as $row) {
            if ($row->respondent_count !== null && $row->respondent_count > 0) {
                return (int) $row->respondent_count;
            }
        }

        return null;
    }

    /**
     * @param  array{total: int, positive: int, score_sum: int, scored_total: int, counts: array<int, int>}  $stat
     * @return array{
     *     total: int,
     *     counts: array<int, array{count: int, percent: int}>,
     *     average_score: ?float,
     *     average_label: string,
     *     positive_percent: ?int
     * }
     */
    private function formatLikertRow(array $stat): array
    {
        $scoredTotal = (int) $stat['scored_total'];
        $total = (int) $stat['total'];
        $counts = [];

        for ($score = 1; $score <= 4; $score++) {
            $cnt = (int) ($stat['counts'][$score] ?? 0);
            $counts[$score] = [
                'count' => $cnt,
                'percent' => $scoredTotal > 0 ? (int) round(($cnt / $scoredTotal) * 100) : 0,
            ];
        }

        $avg = $scoredTotal > 0 ? round($stat['score_sum'] / $scoredTotal, 2) : null;
        $posPct = $total > 0 ? (int) round(($stat['positive'] / $total) * 100) : null;

        return [
            'total' => $total,
            'counts' => $counts,
            'average_score' => $avg,
            'average_label' => $avg !== null ? $this->formatIndonesianDecimal($avg) : '-',
            'positive_percent' => $posPct,
        ];
    }

    /**
     * @param  array<string, int>  $counts
     * @return list<array{label: string, count: int, percent: float}>
     */
    private function formatDemographicRows(array $counts, int $total): array
    {
        arsort($counts);
        $rows = [];

        foreach ($counts as $label => $count) {
            $rows[] = [
                'label' => $label,
                'count' => $count,
                'percent' => $total > 0 ? round(($count / $total) * 100, 1) : 0.0,
            ];
        }

        return $rows;
    }

    private function normalizeSourceLabel(string $source): string
    {
        return match ($source) {
            'qr_barcode' => 'Kode QR',
            'web_public', 'web' => 'Website',
            default => $source !== '' ? $source : 'Lainnya',
        };
    }

    private function formatIndonesianDecimal(float $value): string
    {
        return number_format($value, 2, ',', '');
    }
}
