<?php

declare(strict_types=1);

namespace App\Services\Export;

use App\Enums\FeedbackPriority;
use App\Enums\FeedbackSlaStatus;
use App\Enums\HospitalComplaintUnit;
use App\Exceptions\ExportAbortedException;
use App\Models\AuditLog;
use App\Models\Feedback;
use App\Models\FeedbackCategory;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Laporan Eksekutif PDF Kepatuhan SLA & Profil Kritik Saran Pasien (0 PII).
 *
 * ATURAN KEAMANAN:
 * - Membutuhkan permission Export:Feedback (via FeedbackPolicy::export).
 * - Query hanya memilih kolom agregat terstruktur; PII pelapor/pasien, isi keluhan,
 *   solusi yang diharapkan, teks "lainnya" bebas, dan internal_note tidak pernah dibaca.
 * - Setiap unduhan PDF dicatat ke AuditLog tanpa PII.
 */
class FeedbackExecutivePdfService
{
    public function __construct(
        private readonly ExecutivePdfWriter $pdfWriter,
        private readonly ExecutivePdfPeriodResolver $periodResolver,
        private readonly ExecutivePdfSvgChartBuilder $chartBuilder,
    ) {}

    /**
     * @param  Builder<Feedback>  $tableFilteredQuery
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
        bool $includeSignature = true,
        array $safeTableFilters = [],
        ?Carbon $referenceNow = null,
    ): StreamedResponse {
        Gate::forUser($actor)->authorize('export', Feedback::class);

        $period = $this->periodResolver->resolve($periodPreset, $customFrom, $customTo, $referenceNow);
        $query = $this->resolveQuery($tableFilteredQuery, $period);
        $count = (clone $query)->count();

        $this->pdfWriter->enforceGuards($actor->id, $count);

        $timezone = (string) config('app.timezone', 'Asia/Jakarta');
        $now = ($referenceNow ? $referenceNow->copy() : now())->timezone($timezone);
        $reportData = $this->assembleReportData(
            query: $query,
            actor: $actor,
            period: $period,
            includeSignature: $includeSignature,
            safeTableFilters: $safeTableFilters,
            now: $now,
        );

        AuditLog::record('report.exported', null, [
            'module' => 'feedbacks',
            'format' => 'pdf',
            'report_type' => 'executive_summary',
            'row_count' => $count,
            'period_preset' => $period['preset'],
            'include_signature' => $includeSignature,
            'filters' => $this->buildAuditFilters($period, $safeTableFilters),
        ]);

        $filename = 'laporan-sla-kritik-saran-'.$now->format('Ymd-His').'.pdf';

        return $this->pdfWriter->download('pdf.feedback-executive-report', $reportData, $filename);
    }

    /**
     * Susun payload agregat non-PII (juga digunakan untuk inspeksi konten teruji tanpa PII).
     *
     * @param  Builder<Feedback>  $tableFilteredQuery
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
        bool $includeSignature = true,
        array $safeTableFilters = [],
        ?Carbon $referenceNow = null,
    ): array {
        Gate::forUser($actor)->authorize('export', Feedback::class);

        $period = $this->periodResolver->resolve($periodPreset, $customFrom, $customTo, $referenceNow);
        $query = $this->resolveQuery($tableFilteredQuery, $period);
        $timezone = (string) config('app.timezone', 'Asia/Jakarta');
        $now = ($referenceNow ? $referenceNow->copy() : now())->timezone($timezone);

        return $this->assembleReportData(
            query: $query,
            actor: $actor,
            period: $period,
            includeSignature: $includeSignature,
            safeTableFilters: $safeTableFilters,
            now: $now,
        );
    }

    /**
     * @param  Builder<Feedback>  $tableFilteredQuery
     * @param  array{use_table_filters: bool, date_from: ?Carbon, date_to: ?Carbon}  $period
     * @return Builder<Feedback>
     */
    private function resolveQuery(Builder $tableFilteredQuery, array $period): Builder
    {
        if ($period['use_table_filters']) {
            return clone $tableFilteredQuery;
        }

        $query = Feedback::query();
        if ($period['date_from'] !== null) {
            $query->where('submitted_at', '>=', $period['date_from']);
        }
        if ($period['date_to'] !== null) {
            $query->where('submitted_at', '<=', $period['date_to']);
        }

        return $query;
    }

    /**
     * @param  Builder<Feedback>  $query
     * @param  array{preset: string, use_table_filters: bool, date_from: ?Carbon, date_to: ?Carbon, date_from_iso: ?string, date_to_iso: ?string, label_baku: string}  $period
     * @param  array<string, mixed>  $safeTableFilters
     * @return array<string, mixed>
     */
    private function assembleReportData(
        Builder $query,
        User $actor,
        array $period,
        bool $includeSignature,
        array $safeTableFilters,
        Carbon $now,
    ): array {
        $rows = (clone $query)
            ->without('categoryItems')
            ->reorder()
            ->select([
                'id',
                'status',
                'priority',
                'assigned_unit',
                'submitted_at',
                'sla_due_at',
                'resolved_at',
                'updated_at',
            ])
            ->cursor();

        $total = 0;
        $statusCounts = ['baru' => 0, 'diproses' => 0, 'selesai' => 0];
        $slaCounts = [
            FeedbackSlaStatus::ResolvedOnTime->value => 0,
            FeedbackSlaStatus::ResolvedLate->value => 0,
            FeedbackSlaStatus::OnTrack->value => 0,
            FeedbackSlaStatus::Approaching->value => 0,
            FeedbackSlaStatus::Breached->value => 0,
            FeedbackSlaStatus::Unscheduled->value => 0,
        ];
        $priorityCounts = [
            FeedbackPriority::Critical->value => 0,
            FeedbackPriority::High->value => 0,
            FeedbackPriority::Medium->value => 0,
            FeedbackPriority::Low->value => 0,
        ];
        $unitCounts = [];
        $categoryCounts = [];
        $criticalOpen = 0;
        $resolutionHoursSum = 0.0;
        $resolutionHoursCount = 0;
        $minDate = null;
        $maxDate = null;

        /** @var Feedback $feedback */
        foreach ($rows as $feedback) {
            $total++;

            $status = (string) ($feedback->status ?? 'baru');
            if (isset($statusCounts[$status])) {
                $statusCounts[$status]++;
            }

            $priority = $feedback->priorityEnum()->value;
            $priorityCounts[$priority] = ($priorityCounts[$priority] ?? 0) + 1;

            if (in_array($status, ['baru', 'diproses'], true) && $priority === FeedbackPriority::Critical->value) {
                $criticalOpen++;
            }

            $slaStatus = $feedback->slaStatus($now)->value;
            $slaCounts[$slaStatus] = ($slaCounts[$slaStatus] ?? 0) + 1;

            if ($status === 'selesai' && $feedback->submitted_at !== null && $feedback->resolved_at !== null) {
                $minutes = $feedback->submitted_at->diffInMinutes($feedback->resolved_at, false);
                if ($minutes >= 0) {
                    $resolutionHoursSum += ($minutes / 60);
                    $resolutionHoursCount++;
                }
            }

            if ($feedback->submitted_at !== null) {
                $submittedLocal = $feedback->submitted_at->copy()->timezone($now->getTimezone());
                if ($minDate === null || $submittedLocal->lessThan($minDate)) {
                    $minDate = $submittedLocal;
                }
                if ($maxDate === null || $submittedLocal->greaterThan($maxDate)) {
                    $maxDate = $submittedLocal;
                }
            }

            $unitCase = HospitalComplaintUnit::tryFrom((string) ($feedback->assigned_unit ?? ''));
            $unitLabel = $unitCase ? $unitCase->bakuLabel() : 'Belum Ditugaskan';
            $unitCounts[$unitLabel] = ($unitCounts[$unitLabel] ?? 0) + 1;
        }

        // Agregasi kategori keluhan langsung via 1 query SQL GROUP BY pada tabel ternormalisasi feedback_categories.
        $categoryRows = FeedbackCategory::query()
            ->whereIn('feedback_id', (clone $query)->without('categoryItems')->reorder()->select('id'))
            ->selectRaw('category, COUNT(*) AS aggregate_count')
            ->groupBy('category')
            ->orderByDesc('aggregate_count')
            ->orderBy('category')
            ->get();

        foreach ($categoryRows as $row) {
            $cleanCategory = trim((string) $row->category);
            if ($cleanCategory !== '') {
                $categoryCounts[$cleanCategory] = (int) $row->aggregate_count;
            }
        }

        $resolvedWithSla = $slaCounts[FeedbackSlaStatus::ResolvedOnTime->value] + $slaCounts[FeedbackSlaStatus::ResolvedLate->value];
        $slaCompliancePercent = $resolvedWithSla > 0
            ? (int) round(($slaCounts[FeedbackSlaStatus::ResolvedOnTime->value] / $resolvedWithSla) * 100)
            : null;
        $resolvedPercent = $total > 0 ? (int) round(($statusCounts['selesai'] / $total) * 100) : 0;
        $totalBreachedOrLate = $slaCounts[FeedbackSlaStatus::Breached->value] + $slaCounts[FeedbackSlaStatus::ResolvedLate->value];
        $avgResolutionHours = $resolutionHoursCount > 0 ? round($resolutionHoursSum / $resolutionHoursCount, 1) : null;

        // Grafik 1: Distribusi Kepatuhan SLA
        $slaChartItems = [
            [
                'label' => FeedbackSlaStatus::ResolvedOnTime->bakuLabel(),
                'value' => $slaCounts[FeedbackSlaStatus::ResolvedOnTime->value],
                'display' => $this->formatCountPercent($slaCounts[FeedbackSlaStatus::ResolvedOnTime->value], $total),
                'color' => '#0f766e',
            ],
            [
                'label' => FeedbackSlaStatus::ResolvedLate->bakuLabel(),
                'value' => $slaCounts[FeedbackSlaStatus::ResolvedLate->value],
                'display' => $this->formatCountPercent($slaCounts[FeedbackSlaStatus::ResolvedLate->value], $total),
                'color' => '#b45309',
            ],
            [
                'label' => FeedbackSlaStatus::OnTrack->bakuLabel().' (Aktif)',
                'value' => $slaCounts[FeedbackSlaStatus::OnTrack->value],
                'display' => $this->formatCountPercent($slaCounts[FeedbackSlaStatus::OnTrack->value], $total),
                'color' => '#095988',
            ],
            [
                'label' => FeedbackSlaStatus::Approaching->bakuLabel().' (Aktif)',
                'value' => $slaCounts[FeedbackSlaStatus::Approaching->value],
                'display' => $this->formatCountPercent($slaCounts[FeedbackSlaStatus::Approaching->value], $total),
                'color' => '#d97706',
            ],
            [
                'label' => FeedbackSlaStatus::Breached->bakuLabel().' (Aktif)',
                'value' => $slaCounts[FeedbackSlaStatus::Breached->value],
                'display' => $this->formatCountPercent($slaCounts[FeedbackSlaStatus::Breached->value], $total),
                'color' => '#be123c',
            ],
        ];
        if ($slaCounts[FeedbackSlaStatus::Unscheduled->value] > 0) {
            $slaChartItems[] = [
                'label' => FeedbackSlaStatus::Unscheduled->bakuLabel(),
                'value' => $slaCounts[FeedbackSlaStatus::Unscheduled->value],
                'display' => $this->formatCountPercent($slaCounts[FeedbackSlaStatus::Unscheduled->value], $total),
                'color' => '#64748b',
            ];
        }

        // Grafik 2: Distribusi Prioritas
        $priorityColors = [
            FeedbackPriority::Critical->value => '#be123c',
            FeedbackPriority::High->value => '#d97706',
            FeedbackPriority::Medium->value => '#095988',
            FeedbackPriority::Low->value => '#64748b',
        ];
        $priorityChartItems = [];
        foreach ([FeedbackPriority::Critical, FeedbackPriority::High, FeedbackPriority::Medium, FeedbackPriority::Low] as $case) {
            $cnt = $priorityCounts[$case->value] ?? 0;
            $priorityChartItems[] = [
                'label' => $case->bakuLabel(),
                'value' => $cnt,
                'display' => $this->formatCountPercent($cnt, $total),
                'color' => $priorityColors[$case->value],
            ];
        }

        // Grafik 3: Top Unit PIC (maks 8 + Unit Lainnya)
        arsort($unitCounts);
        $unitChartItems = [];
        $otherUnitsCount = 0;
        $unitIndex = 0;
        foreach ($unitCounts as $unitLabel => $cnt) {
            if ($unitIndex < 8) {
                $unitChartItems[] = [
                    'label' => $unitLabel,
                    'value' => $cnt,
                    'display' => $this->formatCountPercent($cnt, $total),
                    'color' => $unitLabel === 'Belum Ditugaskan' ? '#64748b' : '#095988',
                ];
            } else {
                $otherUnitsCount += $cnt;
            }
            $unitIndex++;
        }
        if ($otherUnitsCount > 0) {
            $unitChartItems[] = [
                'label' => 'Unit Lainnya',
                'value' => $otherUnitsCount,
                'display' => $this->formatCountPercent($otherUnitsCount, $total),
                'color' => '#475569',
            ];
        }

        // Tabel Kategori Keluhan
        arsort($categoryCounts);
        $categoryRows = [];
        foreach ($categoryCounts as $catLabel => $cnt) {
            $categoryRows[] = [
                'label' => $catLabel,
                'count' => $cnt,
                'percent' => $total > 0 ? round(($cnt / $total) * 100, 1) : 0.0,
            ];
        }

        $periodLabel = $period['label_baku'];
        if ($period['use_table_filters'] && $minDate !== null && $maxDate !== null) {
            $periodLabel .= sprintf(
                ' (%s s.d. %s)',
                ExecutivePdfPeriodResolver::formatDateBaku($minDate),
                ExecutivePdfPeriodResolver::formatDateBaku($maxDate),
            );
        }

        return [
            'documentTitle' => 'Laporan Ringkasan Kepatuhan SLA & Profil Kritik Saran',
            'documentSubtitle' => 'Ringkasan Mutu Penanganan Keluhan Pasien (Agregat Tanpa Data Pribadi)',
            'periodLabel' => $periodLabel,
            'scopeDescription' => $this->describeScope($period['use_table_filters'], $safeTableFilters),
            'printedAtLabel' => ExecutivePdfPeriodResolver::formatDateTimeBaku($now),
            'printedDateOnly' => ExecutivePdfPeriodResolver::formatDateBaku($now),
            'printedBy' => $actor->name ?: $actor->email,
            'includeSignature' => $includeSignature,
            'kpi' => [
                'total' => $total,
                'baru' => $statusCounts['baru'],
                'diproses' => $statusCounts['diproses'],
                'selesai' => $statusCounts['selesai'],
                'resolved_percent' => $resolvedPercent,
                'sla_compliance_percent' => $slaCompliancePercent,
                'resolved_with_sla' => $resolvedWithSla,
                'active_breached' => $slaCounts[FeedbackSlaStatus::Breached->value],
                'total_breached_or_late' => $totalBreachedOrLate,
                'critical_open' => $criticalOpen,
                'avg_resolution_hours' => $avgResolutionHours,
            ],
            'slaChartSvg' => $this->chartBuilder->buildHorizontalBarsSvg($slaChartItems, [
                'max_value' => max(1, $total),
            ]),
            'priorityChartSvg' => $this->chartBuilder->buildHorizontalBarsSvg($priorityChartItems, [
                'max_value' => max(1, $total),
            ]),
            'unitChartSvg' => $this->chartBuilder->buildHorizontalBarsSvg($unitChartItems),
            'categoryRows' => $categoryRows,
        ];
    }

    private function formatCountPercent(int $count, int $total): string
    {
        $pct = $total > 0 ? (int) round(($count / $total) * 100) : 0;

        return sprintf('%d (%d%%)', $count, $pct);
    }

    /**
     * @param  array<string, mixed>  $safeTableFilters
     */
    private function describeScope(bool $useTableFilters, array $safeTableFilters): string
    {
        if (! $useTableFilters) {
            return 'Seluruh data kritik & saran pada periode terpilih.';
        }

        $parts = [];
        if (filled($safeTableFilters['status'] ?? null)) {
            $parts[] = 'Status: '.ucfirst((string) $safeTableFilters['status']);
        }
        if (filled($safeTableFilters['priority'] ?? null)) {
            $prio = FeedbackPriority::tryFrom((string) $safeTableFilters['priority']);
            $parts[] = 'Prioritas: '.($prio ? $prio->bakuLabel() : (string) $safeTableFilters['priority']);
        }
        if (filled($safeTableFilters['assigned_unit'] ?? null)) {
            $unit = HospitalComplaintUnit::tryFrom((string) $safeTableFilters['assigned_unit']);
            $parts[] = 'Unit PIC: '.($unit ? $unit->bakuLabel() : (string) $safeTableFilters['assigned_unit']);
        }
        if (filled($safeTableFilters['sla_status'] ?? null)) {
            $sla = FeedbackSlaStatus::tryFrom((string) $safeTableFilters['sla_status']);
            $parts[] = 'SLA: '.($sla ? $sla->bakuLabel() : (string) $safeTableFilters['sla_status']);
        }
        if (! empty($safeTableFilters['unresolved'])) {
            $parts[] = 'Hanya Kasus Belum Selesai';
        }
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

        return $parts === []
            ? 'Seluruh data pada tabel Kritik & Saran.'
            : 'Filter Tabel Aktif: '.implode(' | ', $parts);
    }

    /**
     * @param  array{use_table_filters: bool, date_from_iso: ?string, date_to_iso: ?string}  $period
     * @param  array<string, mixed>  $safeTableFilters
     * @return array<string, mixed>
     */
    private function buildAuditFilters(array $period, array $safeTableFilters): array
    {
        if ($period['use_table_filters']) {
            return $safeTableFilters;
        }

        return array_filter([
            'date_from' => $period['date_from_iso'],
            'date_to' => $period['date_to_iso'],
        ], static fn ($v): bool => $v !== null);
    }
}
