<?php

declare(strict_types=1);

namespace App\Services\Export;

use App\Exceptions\ExportAbortedException;
use App\Models\AuditLog;
use App\Models\QuestionnaireResponse;
use App\Models\User;
use App\Services\FeedbackService;
use App\Services\QuestionnaireAnalyticsService;
use App\Services\QuestionnaireMonthlyMatrixService;
use App\Support\QuestionnaireDefinition;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Laporan Eksekutif PDF Kepuasan Pasien (0 PII):
 * - Mode 1 (A4 Portrait): Laporan Eksekutif Periode (Bagian 1-4 + Bagian 5 rincian 45 butir per 13 dimensi & Likert 1-4).
 * - Mode 2 (A4 Landscape): Laporan Matriks Capaian Tahunan (Jan-Des) format Departemen Marketing.
 */
class QuestionnaireExecutivePdfService
{
    public function __construct(
        private readonly ExecutivePdfWriter $pdfWriter,
        private readonly ExecutivePdfPeriodResolver $periodResolver,
        private readonly ExecutivePdfSvgChartBuilder $chartBuilder,
        private readonly QuestionnaireMonthlyMatrixService $matrixService,
    ) {}

    /**
     * Mode 1: Unduh Laporan Eksekutif Periode (A4 Portrait).
     *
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

        return $this->pdfWriter->download('pdf.questionnaire-executive-report', $reportData, $filename, 'portrait');
    }

    /**
     * Mode 2: Unduh Laporan Matriks Capaian Tahunan Jan-Des (A4 Landscape, 0 PII).
     *
     * @throws ExportAbortedException
     */
    public function exportAnnualMatrix(
        int $year,
        User $actor,
        ?string $selectedUnit = null,
        ?string $sourceFilter = null,
        bool $includeBaseline = true,
        bool $includeSignature = true,
        ?Carbon $referenceNow = null,
    ): StreamedResponse {
        Gate::forUser($actor)->authorize('export', QuestionnaireResponse::class);

        $reportData = $this->buildAnnualMatrixData(
            year: $year,
            actor: $actor,
            selectedUnit: $selectedUnit,
            sourceFilter: $sourceFilter,
            includeBaseline: $includeBaseline,
            includeSignature: $includeSignature,
            referenceNow: $referenceNow,
        );

        $matrix = $reportData['matrix'];
        $guardCount = ! empty($matrix['summary']['has_any_data'])
            ? max(1, (int) $matrix['summary']['total_live_responses'])
            : 0;
        $this->pdfWriter->enforceGuards($actor->id, $guardCount);

        $normalizedUnit = $this->normalizeUnit($selectedUnit);
        $normalizedSource = QuestionnaireMonthlyMatrixService::normalizeSource($sourceFilter);

        AuditLog::record('report.exported', null, [
            'module' => 'questionnaires',
            'format' => 'pdf',
            'report_type' => 'annual_matrix',
            'year' => $year,
            'row_count' => (int) $matrix['summary']['total_live_responses'],
            'include_baseline' => $includeBaseline && $normalizedSource === 'all',
            'include_signature' => $includeSignature,
            'filters' => array_filter([
                'questionnaire_type' => $normalizedUnit,
                'source' => $normalizedSource !== 'all' ? $normalizedSource : null,
            ], static fn ($v): bool => $v !== null),
        ]);

        $timezone = (string) config('app.timezone', 'Asia/Jakarta');
        $now = ($referenceNow ? $referenceNow->copy() : now())->timezone($timezone);
        $unitSlug = $normalizedUnit ?? 'semua-unit';
        $filename = "laporan-matriks-kepuasan-{$year}-{$unitSlug}-".$now->format('Ymd-His').'.pdf';

        return $this->pdfWriter->download('pdf.questionnaire-annual-matrix-report', $reportData, $filename, 'landscape');
    }

    /**
     * Susun payload agregat non-PII untuk Mode 2 (Laporan Matriks Tahunan Landscape).
     *
     * @return array<string, mixed>
     */
    public function buildAnnualMatrixData(
        int $year,
        User $actor,
        ?string $selectedUnit = null,
        ?string $sourceFilter = null,
        bool $includeBaseline = true,
        bool $includeSignature = true,
        ?Carbon $referenceNow = null,
    ): array {
        Gate::forUser($actor)->authorize('export', QuestionnaireResponse::class);

        $timezone = (string) config('app.timezone', 'Asia/Jakarta');
        $now = ($referenceNow ? $referenceNow->copy() : now())->timezone($timezone);
        $normalizedUnit = $this->normalizeUnit($selectedUnit);
        $normalizedSource = QuestionnaireMonthlyMatrixService::normalizeSource($sourceFilter);

        $matrix = $this->matrixService->buildAnnualReport(
            year: $year,
            unit: $normalizedUnit,
            source: $normalizedSource,
            includeBaseline: $includeBaseline,
        );

        $unitScopeText = $normalizedUnit !== null
            ? 'Unit Layanan: '.QuestionnaireResponse::TYPES[$normalizedUnit]
            : 'Seluruh Unit Layanan (Rawat Jalan, Rawat Inap, IGD)';

        $sourceText = match ($normalizedSource) {
            'qr_barcode' => 'Kanal: Kode QR',
            'web_public' => 'Kanal: Website Langsung',
            default => 'Kanal: Semua Kanal (QR & Website)',
        };

        return [
            'documentTitle' => "Laporan Matriks Capaian Kepuasan Pasien Tahun {$year}",
            'documentSubtitle' => 'Rekap Bulanan Respon Positif (%) per Unit & 13 Dimensi Pelayanan (Agregat Tanpa Data Pribadi)',
            'periodLabel' => "Januari s.d. Desember {$year} (WIB)",
            'scopeDescription' => "{$unitScopeText} | {$sourceText}",
            'printedAtLabel' => ExecutivePdfPeriodResolver::formatDateTimeBaku($now),
            'printedDateOnly' => ExecutivePdfPeriodResolver::formatDateBaku($now),
            'printedBy' => $actor->name ?: $actor->email,
            'includeSignature' => $includeSignature,
            'matrix' => $matrix,
        ];
    }

    /**
     * Susun payload agregat non-PII untuk Mode 1 (Laporan Eksekutif Periode Portrait).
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
        $grandScoreSum = 0;
        $grandScoredTotal = 0;

        $unitStats = [];
        foreach (QuestionnaireAnalyticsService::UNIT_ORDER as $unitKey) {
            $unitStats[$unitKey] = [
                'key' => $unitKey,
                'label' => QuestionnaireResponse::TYPES[$unitKey],
                'count' => 0,
                'positive' => 0,
                'total' => 0,
                'score_sum' => 0,
                'scored_total' => 0,
                'scale_counts' => [1 => 0, 2 => 0, 3 => 0, 4 => 0],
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
                        $unitStats[$unitKey]['aspects'][$codeKey] = [
                            'positive' => 0,
                            'total' => 0,
                            'score_sum' => 0,
                            'scored_total' => 0,
                            'counts' => [1 => 0, 2 => 0, 3 => 0, 4 => 0],
                        ];
                    }
                    $unitStats[$unitKey]['aspects'][$codeKey]['total']++;
                    if (in_array($scale, FeedbackService::POSITIVE_SCALES, true)) {
                        $unitStats[$unitKey]['aspects'][$codeKey]['positive']++;
                    }

                    $score = QuestionnaireDefinition::scoreForAnswer($scale);
                    if ($score !== null) {
                        $unitStats[$unitKey]['aspects'][$codeKey]['counts'][$score]++;
                        $unitStats[$unitKey]['aspects'][$codeKey]['score_sum'] += $score;
                        $unitStats[$unitKey]['aspects'][$codeKey]['scored_total']++;

                        $unitStats[$unitKey]['scale_counts'][$score]++;
                        $unitStats[$unitKey]['score_sum'] += $score;
                        $unitStats[$unitKey]['scored_total']++;

                        $grandScoreSum += $score;
                        $grandScoredTotal++;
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
        $overallAverageScore = $grandScoredTotal > 0 ? round($grandScoreSum / $grandScoredTotal, 2) : null;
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
        $unitQuestionDetails = [];

        foreach ($visibleUnitKeys as $unitKey) {
            $stat = $unitStats[$unitKey];
            $pct = $stat['total'] > 0 ? (int) round(($stat['positive'] / $stat['total']) * 100) : null;
            $unitAvg = $stat['scored_total'] > 0 ? round($stat['score_sum'] / $stat['scored_total'], 2) : null;
            $unitAvgLabel = $unitAvg !== null ? $this->formatIndonesianDecimal($unitAvg) : null;

            $unitRows[] = [
                'key' => $unitKey,
                'label' => $stat['label'],
                'count' => $stat['count'],
                'percent' => $pct,
                'average_score' => $unitAvg,
                'average_label' => $unitAvgLabel,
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
                    'average_score' => $unitAvg,
                    'average_label' => $unitAvgLabel,
                    'breakdown' => $this->buildAspectHighlights($stat['aspects']),
                ];
            }

            // Bagian 5 menyertakan seluruh unit terlihat (termasuk n=0 dengan status kosong eksplisit).
            $unitQuestionDetails[] = $this->buildUnitQuestionDetails($unitKey, $stat, $pct, $unitAvg, $unitAvgLabel);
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
                'overall_average_score' => $overallAverageScore,
                'overall_average_label' => $overallAverageScore !== null ? $this->formatIndonesianDecimal($overallAverageScore) : null,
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
            'unitQuestionDetails' => $unitQuestionDetails,
        ];
    }

    /**
     * Susun rincian seluruh butir pertanyaan per unit dikelompokkan dalam 13 dimensi resmi.
     *
     * @param  array<string, mixed>  $stat
     * @return array<string, mixed>
     */
    private function buildUnitQuestionDetails(
        string $unitKey,
        array $stat,
        ?int $unitPercent,
        ?float $unitAverage,
        ?string $unitAverageLabel,
    ): array {
        $aspects = (array) $stat['aspects'];
        $seenCodes = [];
        $dimensions = [];
        $flatQuestions = [];
        $number = 0;

        foreach (QuestionnaireDefinition::dimensionsForUnit($unitKey) as $dim) {
            $dimQuestions = [];
            foreach ($dim['items'] as $itemDef) {
                $number++;
                $code = $itemDef['code'];
                $seenCodes[$code] = true;
                $row = $this->formatDetailQuestionRow(
                    number: $number,
                    code: $code,
                    label: $itemDef['statement'],
                    scaleType: $itemDef['scale'],
                    aspectStat: $aspects[$code] ?? null,
                );
                $dimQuestions[] = $row;
                $flatQuestions[] = $row;
            }

            $dimensions[] = [
                'key' => $dim['key'],
                'label' => $dim['label'],
                'questions' => $dimQuestions,
            ];
        }

        // Sertakan kode historis tambahan (jika ada pada data lama) agar nol data terbuang.
        $extraQuestions = [];
        foreach ($aspects as $code => $aspectStat) {
            if (isset($seenCodes[$code])) {
                continue;
            }
            $number++;
            $row = $this->formatDetailQuestionRow(
                number: $number,
                code: (string) $code,
                label: QuestionnaireDefinition::label((string) $code),
                scaleType: 'legacy',
                aspectStat: $aspectStat,
            );
            $extraQuestions[] = $row;
            $flatQuestions[] = $row;
        }
        if ($extraQuestions !== []) {
            $dimensions[] = [
                'key' => 'legacy_other',
                'label' => 'Butir Tambahan / Historis',
                'questions' => $extraQuestions,
            ];
        }

        $unitScoredTotal = (int) $stat['scored_total'];
        $summaryCounts = [];
        for ($score = 1; $score <= 4; $score++) {
            $cnt = (int) ($stat['scale_counts'][$score] ?? 0);
            $summaryCounts[$score] = [
                'count' => $cnt,
                'percent' => $unitScoredTotal > 0 ? (int) round(($cnt / $unitScoredTotal) * 100) : 0,
            ];
        }

        return [
            'key' => $unitKey,
            'label' => $stat['label'],
            'report_header' => QuestionnaireDefinition::UNIT_REPORT_HEADERS[$unitKey] ?? strtoupper($unitKey),
            'question_count' => count(QuestionnaireDefinition::QUESTIONS[$unitKey] ?? []),
            'count' => (int) $stat['count'],
            'percent' => $unitPercent,
            'average_score' => $unitAverage,
            'average_label' => $unitAverageLabel,
            'is_empty' => (int) $stat['count'] === 0,
            'dimensions' => $dimensions,
            'questions' => $flatQuestions,
            'summary_row' => [
                'total_answers' => $unitScoredTotal,
                'counts' => $summaryCounts,
                'average_score' => $unitAverage,
                'average_label' => $unitAverageLabel ?? '-',
                'positive_percent' => $unitPercent,
                'tone' => $this->toneForAverage($unitAverage),
            ],
        ];
    }

    /**
     * @param  array{positive: int, total: int, score_sum: int, scored_total: int, counts: array<int, int>}|null  $aspectStat
     * @return array<string, mixed>
     */
    private function formatDetailQuestionRow(
        int $number,
        string $code,
        string $label,
        string $scaleType,
        ?array $aspectStat,
    ): array {
        $total = (int) ($aspectStat['total'] ?? 0);
        $positive = (int) ($aspectStat['positive'] ?? 0);
        $scoredTotal = (int) ($aspectStat['scored_total'] ?? 0);
        $scoreSum = (int) ($aspectStat['score_sum'] ?? 0);
        $rawCounts = $aspectStat['counts'] ?? [1 => 0, 2 => 0, 3 => 0, 4 => 0];

        $counts = [];
        for ($score = 1; $score <= 4; $score++) {
            $cnt = (int) ($rawCounts[$score] ?? 0);
            $counts[$score] = [
                'count' => $cnt,
                'percent' => $scoredTotal > 0 ? (int) round(($cnt / $scoredTotal) * 100) : 0,
            ];
        }

        $avg = $scoredTotal > 0 ? round($scoreSum / $scoredTotal, 2) : null;
        $posPct = $total > 0 ? (int) round(($positive / $total) * 100) : null;

        return [
            'number' => $number,
            'code' => $code,
            'label' => $label,
            'scale_type' => $scaleType,
            'total' => $total,
            'counts' => $counts,
            'average_score' => $avg,
            'average_label' => $avg !== null ? $this->formatIndonesianDecimal($avg) : '-',
            'positive_percent' => $posPct,
            'tone' => $this->toneForAverage($avg),
        ];
    }

    private function toneForAverage(?float $average): string
    {
        if ($average === null) {
            return 'muted';
        }

        return match (true) {
            $average >= 3.25 => 'ok',
            $average >= 2.50 => 'neutral',
            $average >= 1.75 => 'warn',
            default => 'danger',
        };
    }

    private function formatIndonesianDecimal(float $value): string
    {
        return number_format($value, 2, ',', '');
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
