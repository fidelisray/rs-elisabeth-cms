<?php

declare(strict_types=1);

namespace App\Services\Export;

use App\Exceptions\ExportAbortedException;
use App\Models\AuditLog;
use App\Models\QuestionnaireResponse;
use App\Models\User;
use App\Services\FeedbackService;
use App\Services\QuestionnaireAnalyticsService;
use App\Support\QuestionnaireDefinition;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Laporan Eksekutif PDF Kepuasan Pasien per Unit Layanan (0 PII).
 *
 * ATURAN KEAMANAN:
 * - Membutuhkan permission Export:QuestionnaireResponse (via QuestionnaireResponsePolicy::export).
 * - Kolom teks bebas `suggestions` tidak pernah dibaca atau ditampilkan di PDF eksekutif
 *   guna mencegah kebocoran tidak sengaja identitas pasien.
 * - Seluruh label pertanyaan dan unit layanan baku Bahasa Indonesia untuk STARKES/SNARS.
 */
class QuestionnaireExecutivePdfService
{
    public function __construct(
        private readonly ExecutivePdfWriter $pdfWriter,
        private readonly ExecutivePdfPeriodResolver $periodResolver,
        private readonly ExecutivePdfSvgChartBuilder $chartBuilder,
    ) {}

    /**
     * @param  Builder<QuestionnaireResponse>  $tableFilteredQuery
     * @param  array<string, mixed>  $safeTableFilters
     *
     * @throws ExportAbortedException
     */
    public function export(
        Builder $tableFilteredQuery,
        User $actor,
        string $periodPreset = ExecutivePdfPeriodResolver::PRESET_ACTIVE_FILTERS,
        ?string $customFrom = null,
        ?string $customTo = null,
        ?string $selectedUnit = null,
        bool $includeSignature = true,
        array $safeTableFilters = [],
        ?Carbon $referenceNow = null,
    ): StreamedResponse {
        Gate::forUser($actor)->authorize('export', QuestionnaireResponse::class);

        $period = $this->periodResolver->resolve($periodPreset, $customFrom, $customTo, $referenceNow);
        $normalizedUnit = $this->normalizeUnit($selectedUnit);
        $query = $this->resolveQuery($tableFilteredQuery, $period, $normalizedUnit);
        $count = (clone $query)->count();

        $this->pdfWriter->enforceGuards($actor->id, $count);

        $timezone = (string) config('app.timezone', 'Asia/Jakarta');
        $now = ($referenceNow ? $referenceNow->copy() : now())->timezone($timezone);
        $reportData = $this->assembleReportData(
            query: $query,
            actor: $actor,
            period: $period,
            normalizedUnit: $normalizedUnit,
            includeSignature: $includeSignature,
            safeTableFilters: $safeTableFilters,
            now: $now,
        );

        AuditLog::record('report.exported', null, [
            'module' => 'questionnaires',
            'format' => 'pdf',
            'report_type' => 'executive_summary',
            'row_count' => $count,
            'period_preset' => $period['preset'],
            'include_signature' => $includeSignature,
            'filters' => $this->buildAuditFilters($period, $normalizedUnit, $safeTableFilters),
        ]);

        $unitSlug = $normalizedUnit ?? 'semua-unit';
        $filename = 'laporan-kepuasan-pasien-'.$unitSlug.'-'.$now->format('Ymd-His').'.pdf';

        return $this->pdfWriter->download('pdf.questionnaire-executive-report', $reportData, $filename);
    }

    /**
     * Susun payload agregat non-PII (juga digunakan untuk inspeksi konten teruji tanpa PII).
     *
     * @param  Builder<QuestionnaireResponse>  $tableFilteredQuery
     * @param  array<string, mixed>  $safeTableFilters
     * @return array<string, mixed>
     *
     * @throws ExportAbortedException
     */
    public function buildReportData(
        Builder $tableFilteredQuery,
        User $actor,
        string $periodPreset = ExecutivePdfPeriodResolver::PRESET_ACTIVE_FILTERS,
        ?string $customFrom = null,
        ?string $customTo = null,
        ?string $selectedUnit = null,
        bool $includeSignature = true,
        array $safeTableFilters = [],
        ?Carbon $referenceNow = null,
    ): array {
        Gate::forUser($actor)->authorize('export', QuestionnaireResponse::class);

        $period = $this->periodResolver->resolve($periodPreset, $customFrom, $customTo, $referenceNow);
        $normalizedUnit = $this->normalizeUnit($selectedUnit);
        $query = $this->resolveQuery($tableFilteredQuery, $period, $normalizedUnit);
        $timezone = (string) config('app.timezone', 'Asia/Jakarta');
        $now = ($referenceNow ? $referenceNow->copy() : now())->timezone($timezone);

        return $this->assembleReportData(
            query: $query,
            actor: $actor,
            period: $period,
            normalizedUnit: $normalizedUnit,
            includeSignature: $includeSignature,
            safeTableFilters: $safeTableFilters,
            now: $now,
        );
    }

    private function normalizeUnit(?string $unit): ?string
    {
        if (is_string($unit) && array_key_exists($unit, QuestionnaireResponse::TYPES)) {
            return $unit;
        }

        return null;
    }

    /**
     * @param  Builder<QuestionnaireResponse>  $tableFilteredQuery
     * @param  array{use_table_filters: bool, date_from: ?Carbon, date_to: ?Carbon}  $period
     * @return Builder<QuestionnaireResponse>
     */
    private function resolveQuery(Builder $tableFilteredQuery, array $period, ?string $normalizedUnit): Builder
    {
        if ($period['use_table_filters']) {
            return clone $tableFilteredQuery;
        }

        $query = QuestionnaireResponse::query();
        if ($normalizedUnit !== null) {
            $query->where('questionnaire_type', $normalizedUnit);
        }
        if ($period['date_from'] !== null) {
            $query->where('submitted_at', '>=', $period['date_from']);
        }
        if ($period['date_to'] !== null) {
            $query->where('submitted_at', '<=', $period['date_to']);
        }

        return $query;
    }

    /**
     * @param  Builder<QuestionnaireResponse>  $query
     * @param  array{preset: string, use_table_filters: bool, date_from: ?Carbon, date_to: ?Carbon, date_from_iso: ?string, date_to_iso: ?string, label_baku: string}  $period
     * @param  array<string, mixed>  $safeTableFilters
     * @return array<string, mixed>
     */
    private function assembleReportData(
        Builder $query,
        User $actor,
        array $period,
        ?string $normalizedUnit,
        bool $includeSignature,
        array $safeTableFilters,
        Carbon $now,
    ): array {
        $timezone = $now->getTimezone();
        $rows = (clone $query)
            ->reorder()
            ->select([
                'id',
                'questionnaire_type',
                'age_group',
                'gender',
                'payment_method',
                'ratings',
                'positive_answers_count',
                'total_answers_count',
                'submitted_at',
            ])
            ->cursor();

        $totalResponses = 0;
        $totalPositiveAnswers = 0;
        $totalAnswers = 0;

        $unitStats = [];
        foreach (QuestionnaireAnalyticsService::UNIT_ORDER as $unitKey) {
            $unitStats[$unitKey] = [
                'key' => $unitKey,
                'label' => QuestionnaireResponse::TYPES[$unitKey],
                'count' => 0,
                'positive' => 0,
                'total' => 0,
                'aspects' => [],
            ];
        }

        $byPayment = [];
        $byAge = [];
        $byGender = [];
        $datedSamples = [];
        $minDate = null;
        $maxDate = null;

        /** @var QuestionnaireResponse $response */
        foreach ($rows as $response) {
            $totalResponses++;
            $pos = (int) $response->positive_answers_count;
            $tot = (int) $response->total_answers_count;

            // Fallback bila kolom precomputed belum terisi pada data lama
            if ($tot === 0 && is_array($response->ratings) && $response->ratings !== []) {
                foreach ($response->ratings as $scale) {
                    $tot++;
                    if (in_array($scale, FeedbackService::POSITIVE_SCALES, true)) {
                        $pos++;
                    }
                }
            }

            $totalPositiveAnswers += $pos;
            $totalAnswers += $tot;

            $unitKey = (string) $response->questionnaire_type;
            if (isset($unitStats[$unitKey])) {
                $unitStats[$unitKey]['count']++;
                $unitStats[$unitKey]['positive'] += $pos;
                $unitStats[$unitKey]['total'] += $tot;

                foreach ((array) ($response->ratings ?? []) as $code => $scale) {
                    $codeKey = (string) $code;
                    if (! isset($unitStats[$unitKey]['aspects'][$codeKey])) {
                        $unitStats[$unitKey]['aspects'][$codeKey] = ['positive' => 0, 'total' => 0];
                    }
                    $unitStats[$unitKey]['aspects'][$codeKey]['total']++;
                    if (in_array($scale, FeedbackService::POSITIVE_SCALES, true)) {
                        $unitStats[$unitKey]['aspects'][$codeKey]['positive']++;
                    }
                }
            }

            $payment = trim((string) ($response->payment_method ?? '')) ?: 'Tidak Tercatat';
            $age = trim((string) ($response->age_group ?? '')) ?: 'Tidak Tercatat';
            $gender = trim((string) ($response->gender ?? '')) ?: 'Tidak Tercatat';
            $byPayment[$payment] = ($byPayment[$payment] ?? 0) + 1;
            $byAge[$age] = ($byAge[$age] ?? 0) + 1;
            $byGender[$gender] = ($byGender[$gender] ?? 0) + 1;

            if ($response->submitted_at !== null) {
                $localAt = $response->submitted_at->copy()->timezone($timezone);
                $datedSamples[] = ['at' => $localAt, 'positive' => $pos, 'total' => $tot];
                if ($minDate === null || $localAt->lessThan($minDate)) {
                    $minDate = $localAt;
                }
                if ($maxDate === null || $localAt->greaterThan($maxDate)) {
                    $maxDate = $localAt;
                }
            }
        }

        $overallPercent = $totalAnswers > 0 ? (int) round(($totalPositiveAnswers / $totalAnswers) * 100) : null;
        $targetPercent = $this->resolveTargetPercent();

        $visibleUnitKeys = $normalizedUnit !== null
            ? [$normalizedUnit]
            : QuestionnaireAnalyticsService::UNIT_ORDER;

        $unitColors = [
            'rawat-jalan' => '#095988',
            'rawat-inap' => '#0f766e',
            'igd' => '#b45309',
        ];

        $unitRows = [];
        $unitChartItems = [];
        $activeUnits = [];
        $unitAspects = [];

        foreach ($visibleUnitKeys as $unitKey) {
            $stat = $unitStats[$unitKey];
            $pct = $stat['total'] > 0 ? (int) round(($stat['positive'] / $stat['total']) * 100) : null;

            $unitRows[] = [
                'key' => $unitKey,
                'label' => $stat['label'],
                'count' => $stat['count'],
                'percent' => $pct,
            ];

            $unitChartItems[] = [
                'label' => $stat['label'],
                'value' => $pct ?? 0,
                'display' => $pct !== null ? sprintf('%d%% (n=%d)', $pct, $stat['count']) : '0% (n=0)',
                'color' => $unitColors[$unitKey] ?? '#095988',
            ];

            if ($stat['count'] > 0 && $pct !== null) {
                $activeUnits[] = [
                    'label' => $stat['label'],
                    'percent' => $pct,
                    'count' => $stat['count'],
                ];
                $unitAspects[] = [
                    'unit_label' => $stat['label'],
                    'count' => $stat['count'],
                    'percent' => $pct,
                    'breakdown' => $this->buildAspectHighlights($stat['aspects']),
                ];
            }
        }

        $bestUnit = null;
        $lowestUnit = null;
        if ($activeUnits !== []) {
            usort($activeUnits, static fn (array $a, array $b): int => [$b['percent'], $b['count']] <=> [$a['percent'], $a['count']]);
            $bestUnit = $activeUnits[0];
            $lowestUnit = $activeUnits[count($activeUnits) - 1];
        }

        $trendStart = $period['date_from'] ?? $minDate;
        $trendEnd = $period['date_to'] ?? $maxDate;
        $trendResult = $this->buildAdaptiveTrendPoints($datedSamples, $trendStart, $trendEnd);

        $periodLabel = $period['label_baku'];
        if ($period['use_table_filters'] && $minDate !== null && $maxDate !== null) {
            $periodLabel .= sprintf(
                ' (%s s.d. %s)',
                ExecutivePdfPeriodResolver::formatDateBaku($minDate),
                ExecutivePdfPeriodResolver::formatDateBaku($maxDate),
            );
        }

        return [
            'documentTitle' => 'Laporan Ringkasan Kepuasan Pasien per Unit Layanan',
            'documentSubtitle' => 'Ringkasan Mutu Pelayanan IGD, Rawat Jalan, & Rawat Inap (Agregat Tanpa Data Pribadi)',
            'periodLabel' => $periodLabel,
            'scopeDescription' => $this->describeScope($period['use_table_filters'], $normalizedUnit, $safeTableFilters),
            'printedAtLabel' => ExecutivePdfPeriodResolver::formatDateTimeBaku($now),
            'printedDateOnly' => ExecutivePdfPeriodResolver::formatDateBaku($now),
            'printedBy' => $actor->name ?: $actor->email,
            'includeSignature' => $includeSignature,
            'kpi' => [
                'total_responses' => $totalResponses,
                'overall_percent' => $overallPercent,
                'target_percent' => $targetPercent,
                'best_unit' => $bestUnit,
                'lowest_unit' => $lowestUnit,
            ],
            'unitRows' => $unitRows,
            'unitChartSvg' => $this->chartBuilder->buildHorizontalBarsSvg($unitChartItems, [
                'max_value' => 100,
                'label_width' => 120,
                'value_width' => 100,
            ]),
            'trendGranularityLabel' => $trendResult['granularity_label'],
            'trendChartSvg' => $this->chartBuilder->buildTrendChartSvg($trendResult['points'], $targetPercent),
            'demographics' => [
                'payment' => $this->formatDemographicRows($byPayment, $totalResponses),
                'age' => $this->formatDemographicRows($byAge, $totalResponses),
                'gender' => $this->formatDemographicRows($byGender, $totalResponses),
            ],
            'unitAspects' => $unitAspects,
        ];
    }

    /**
     * @param  array<string, array{positive: int, total: int}>  $aspectCounts
     * @return array{highest: list<array{label: string, percent: int, total: int}>, lowest: list<array{label: string, percent: int, total: int}>}
     */
    private function buildAspectHighlights(array $aspectCounts): array
    {
        if ($aspectCounts === []) {
            return ['highest' => [], 'lowest' => []];
        }

        $items = [];
        foreach ($aspectCounts as $code => $counts) {
            $percent = $counts['total'] > 0 ? (int) round(($counts['positive'] / $counts['total']) * 100) : 0;
            $items[] = [
                'code' => $code,
                'label' => QuestionnaireDefinition::label($code),
                'percent' => $percent,
                'total' => $counts['total'],
            ];
        }

        $highest = $items;
        usort($highest, static fn (array $a, array $b): int => [$b['percent'], $b['total'], $a['code']] <=> [$a['percent'], $a['total'], $b['code']]);

        $lowest = $items;
        usort($lowest, static fn (array $a, array $b): int => [$a['percent'], -$a['total'], $a['code']] <=> [$b['percent'], -$b['total'], $b['code']]);

        return [
            'highest' => array_slice($highest, 0, 3),
            'lowest' => array_slice($lowest, 0, 3),
        ];
    }

    /**
     * Susun bucket tren adaptif sesuai rentang periode: harian (<=31 hari), mingguan (32-120 hari), bulanan (>120 hari).
     *
     * @param  list<array{at: Carbon, positive: int, total: int}>  $samples
     * @return array{granularity_label: string, points: list<array{label: string, percent: ?int, count: int}>}
     */
    private function buildAdaptiveTrendPoints(array $samples, ?Carbon $start, ?Carbon $end): array
    {
        if ($samples === [] || $start === null || $end === null) {
            return [
                'granularity_label' => 'Harian',
                'points' => [],
            ];
        }

        $rangeStart = $start->copy()->startOfDay();
        $rangeEnd = $end->copy()->endOfDay();
        $spanDays = max(1, (int) $rangeStart->diffInDays($rangeEnd) + 1);

        $buckets = [];
        if ($spanDays <= 31) {
            $granularity = 'day';
            $granularityLabel = 'Harian';
            $cursor = $rangeStart->copy();
            while ($cursor->lessThanOrEqualTo($rangeEnd)) {
                $key = $cursor->format('Y-m-d');
                $buckets[$key] = [
                    'label' => $cursor->format('d/m'),
                    'count' => 0,
                    'positive' => 0,
                    'total' => 0,
                ];
                $cursor->addDay();
            }
        } elseif ($spanDays <= 120) {
            $granularity = 'week';
            $granularityLabel = 'Mingguan';
            $cursor = $rangeStart->copy()->startOfWeek(Carbon::MONDAY);
            while ($cursor->lessThanOrEqualTo($rangeEnd)) {
                $key = $cursor->format('o-\WW');
                $buckets[$key] = [
                    'label' => $cursor->format('d/m'),
                    'count' => 0,
                    'positive' => 0,
                    'total' => 0,
                ];
                $cursor->addWeek();
            }
        } else {
            $granularity = 'month';
            $granularityLabel = 'Bulanan';
            $cursor = $rangeStart->copy()->startOfMonth();
            while ($cursor->lessThanOrEqualTo($rangeEnd)) {
                $key = $cursor->format('Y-m');
                $buckets[$key] = [
                    'label' => ExecutivePdfPeriodResolver::formatMonthBaku($cursor),
                    'count' => 0,
                    'positive' => 0,
                    'total' => 0,
                ];
                $cursor->addMonth();
            }
        }

        foreach ($samples as $sample) {
            /** @var Carbon $at */
            $at = $sample['at'];
            $key = match ($granularity) {
                'day' => $at->format('Y-m-d'),
                'week' => $at->copy()->startOfWeek(Carbon::MONDAY)->format('o-\WW'),
                default => $at->format('Y-m'),
            };

            if (! isset($buckets[$key])) {
                continue;
            }

            $buckets[$key]['count']++;
            $buckets[$key]['positive'] += $sample['positive'];
            $buckets[$key]['total'] += $sample['total'];
        }

        $points = [];
        foreach ($buckets as $bucket) {
            $points[] = [
                'label' => $bucket['label'],
                'count' => $bucket['count'],
                'percent' => $bucket['total'] > 0 ? (int) round(($bucket['positive'] / $bucket['total']) * 100) : null,
            ];
        }

        return [
            'granularity_label' => $granularityLabel,
            'points' => $points,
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

    private function resolveTargetPercent(): ?int
    {
        $raw = config('questionnaire_analytics.target_satisfaction_percent');
        if ($raw === null || ! is_numeric($raw)) {
            return null;
        }

        $value = (int) round((float) $raw);

        return ($value >= 1 && $value <= 100) ? $value : null;
    }

    /**
     * @param  array<string, mixed>  $safeTableFilters
     */
    private function describeScope(bool $useTableFilters, ?string $normalizedUnit, array $safeTableFilters): string
    {
        $unitLabel = $normalizedUnit !== null
            ? 'Unit Layanan: '.QuestionnaireResponse::TYPES[$normalizedUnit]
            : 'Seluruh Unit Layanan (IGD, Rawat Jalan, Rawat Inap)';

        if (! $useTableFilters) {
            return $unitLabel.'.';
        }

        $parts = [$unitLabel];
        if (filled($safeTableFilters['date_from'] ?? null) || filled($safeTableFilters['date_to'] ?? null)) {
            $parts[] = sprintf(
                'Tanggal: %s s.d. %s',
                (string) ($safeTableFilters['date_from'] ?? 'Awal'),
                (string) ($safeTableFilters['date_to'] ?? 'Sekarang'),
            );
        }
        if (! empty($safeTableFilters['has_search_query'])) {
            $parts[] = 'Filter pencarian tabel aktif';
        }

        return 'Filter Tabel Aktif: '.implode(' | ', $parts);
    }

    /**
     * @param  array{use_table_filters: bool, date_from_iso: ?string, date_to_iso: ?string}  $period
     * @param  array<string, mixed>  $safeTableFilters
     * @return array<string, mixed>
     */
    private function buildAuditFilters(array $period, ?string $normalizedUnit, array $safeTableFilters): array
    {
        if ($period['use_table_filters']) {
            return $safeTableFilters;
        }

        return array_filter([
            'questionnaire_type' => $normalizedUnit,
            'date_from' => $period['date_from_iso'],
            'date_to' => $period['date_to_iso'],
        ], static fn ($v): bool => $v !== null);
    }
}
