<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Models\QuestionnaireResponse;
use App\Services\QuestionnaireAnalyticsService;
use App\Services\QuestionnaireMonthlyMatrixService;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\On;

/**
 * Widget grafik Chart.js Mode Ganda ("Per Dimensi" & "Per Periode") untuk
 * "Respons per Kategori Pertanyaan" pada halaman /admin/questionnaires.
 */
class QuestionnaireCategoryChartWidget extends ChartWidget
{
    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.questionnaire-category-chart-widget';

    public string $viewMode = 'dimensions';

    public string $period = 'day';

    public string $unit = 'all';

    public string $sortOrder = 'default';

    public int $dayWeeks = 0;

    public int $dayMonths = 1;

    public bool $dayOnlyToday = false;

    public int $weekYear = 2026;

    public int $weekStartMonth = 10;

    public int $weekEndMonth = 12;

    public int $selectedYear = 2026;

    public string $dimension = 'all';

    /**
     * @var array<string, mixed>|null
     */
    protected ?array $breakdownCache = null;

    /**
     * @var array<string, mixed>|null
     */
    protected ?array $periodBreakdownCache = null;

    public function mount(): void
    {
        $timezone = (string) config('app.timezone', 'Asia/Jakarta');
        $now = now($timezone);
        $availableYears = app(QuestionnaireMonthlyMatrixService::class)->availableYears();
        $defaultYear = $availableYears[0] ?? (int) $now->year;

        $this->weekYear = $defaultYear;
        $this->selectedYear = $defaultYear;
        $this->weekEndMonth = (int) $now->month;
        $this->weekStartMonth = max(1, $this->weekEndMonth - 2);
    }

    public static function canView(): bool
    {
        $user = Auth::user();
        if (! $user) {
            return false;
        }

        return Gate::forUser($user)->allows('viewAny', QuestionnaireResponse::class);
    }

    public function getHeading(): ?string
    {
        return __('Respons per Kategori Pertanyaan');
    }

    public function getDescription(): ?string
    {
        if ($this->viewMode === 'period') {
            return match ($this->period) {
                'day' => __('Capaian skor positif (%) dan rata-rata Likert (1-4) per tanggal kalender pada rentang hari terpilih.'),
                'week' => __('Capaian skor positif (%) dan rata-rata Likert (1-4) per pekan kalender Senin-Minggu pada rentang bulan terpilih.'),
                'month' => __('Capaian skor positif (%) dan rata-rata Likert (1-4) per bulan kalender sepanjang tahun terpilih.'),
                'year' => __('Capaian skor positif (%) dan rata-rata Likert (1-4) dalam 5 tahun kalender terakhir.'),
                default => __('Capaian skor positif (%) dan rata-rata Likert (1-4) per periode kalender terpilih.'),
            };
        }

        return __('Perbandingan skor positif (%) dan rata-rata Likert (1-4) pada 13 dimensi pelayanan sesuai periode dan unit layanan terpilih.');
    }

    public function getPollingInterval(): ?string
    {
        $interval = trim((string) config('questionnaire_analytics.polling_interval', '30s.visible'));

        return $interval !== '' ? $interval : null;
    }

    #[On('rse-questionnaire-analytics-filter-changed')]
    public function syncFromTrendFilters(string $period, string $unit): void
    {
        $this->period = QuestionnaireAnalyticsService::normalizePeriod($period);
        $this->unit = QuestionnaireAnalyticsService::normalizeUnit($unit);
        $this->dimension = QuestionnaireAnalyticsService::normalizeDimension($this->dimension, $this->unit);
        if ($this->period === 'day') {
            $this->dayOnlyToday = false;
        }
        $this->resetWidgetCaches();
    }

    #[On('rse-questionnaire-analytics-refresh')]
    public function handleTrendRefresh(): void
    {
        $this->resetWidgetCaches();
    }

    public function setViewMode(string $mode): void
    {
        $this->viewMode = QuestionnaireAnalyticsService::normalizeViewMode($mode);
        $this->resetWidgetCaches();
    }

    public function setPeriod(string $period): void
    {
        $this->period = QuestionnaireAnalyticsService::normalizePeriod($period);
        $this->resetWidgetCaches();
    }

    public function setUnit(string $unit): void
    {
        $this->unit = QuestionnaireAnalyticsService::normalizeUnit($unit);
        $this->dimension = QuestionnaireAnalyticsService::normalizeDimension($this->dimension, $this->unit);
        $this->resetWidgetCaches();
    }

    public function setSortOrder(string $sort): void
    {
        $this->sortOrder = QuestionnaireAnalyticsService::normalizeCategorySort($sort);
        $this->resetWidgetCaches();
    }

    public function applyDayToday(): void
    {
        $this->dayOnlyToday = true;
        $this->resetWidgetCaches();
    }

    public function applyDayPreset(int $weeks, int $months): void
    {
        $normalized = QuestionnaireAnalyticsService::normalizeDayWindow($weeks, $months);
        $this->dayWeeks = $normalized['weeks'];
        $this->dayMonths = $normalized['months'];
        $this->dayOnlyToday = false;
        $this->resetWidgetCaches();
    }

    public function updatedDayWeeks(): void
    {
        $normalized = QuestionnaireAnalyticsService::normalizeDayWindow($this->dayWeeks, $this->dayMonths);
        $this->dayWeeks = $normalized['weeks'];
        $this->dayMonths = $normalized['months'];
        $this->dayOnlyToday = false;
        $this->resetWidgetCaches();
    }

    public function updatedDayMonths(): void
    {
        $normalized = QuestionnaireAnalyticsService::normalizeDayWindow($this->dayWeeks, $this->dayMonths);
        $this->dayWeeks = $normalized['weeks'];
        $this->dayMonths = $normalized['months'];
        $this->dayOnlyToday = false;
        $this->resetWidgetCaches();
    }

    public function updatedWeekYear(): void
    {
        $this->weekYear = max(2020, min(2100, $this->weekYear));
        $this->resetWidgetCaches();
    }

    public function updatedWeekStartMonth(): void
    {
        $this->weekStartMonth = max(1, min(12, $this->weekStartMonth));
        if ($this->weekEndMonth < $this->weekStartMonth) {
            $this->weekEndMonth = $this->weekStartMonth;
        }
        $this->resetWidgetCaches();
    }

    public function updatedWeekEndMonth(): void
    {
        $this->weekEndMonth = max(1, min(12, $this->weekEndMonth));
        if ($this->weekEndMonth < $this->weekStartMonth) {
            $this->weekEndMonth = $this->weekStartMonth;
        }
        $this->resetWidgetCaches();
    }

    public function updatedSelectedYear(): void
    {
        $this->selectedYear = max(2020, min(2100, $this->selectedYear));
        $this->resetWidgetCaches();
    }

    public function updatedDimension(): void
    {
        $this->dimension = QuestionnaireAnalyticsService::normalizeDimension($this->dimension, $this->unit);
        $this->resetWidgetCaches();
    }

    public function refreshNow(): void
    {
        QuestionnaireAnalyticsService::invalidateCache();
        $this->resetWidgetCaches();
    }

    private function resetWidgetCaches(): void
    {
        $this->cachedData = null;
        $this->breakdownCache = null;
        $this->periodBreakdownCache = null;
        $this->dataChecksum = null;
    }

    protected function getType(): string
    {
        return 'bar';
    }

    public function shouldShowSubFilterBar(): bool
    {
        return true;
    }

    /**
     * @return array<string, int|bool>
     */
    public function calendarOptions(): array
    {
        $dayWindow = QuestionnaireAnalyticsService::normalizeDayWindow($this->dayWeeks, $this->dayMonths);

        return [
            'day_weeks' => $dayWindow['weeks'],
            'day_months' => $dayWindow['months'],
            'day_today_only' => $this->dayOnlyToday,
            'week_year' => $this->weekYear,
            'week_start_month' => $this->weekStartMonth,
            'week_end_month' => max($this->weekStartMonth, $this->weekEndMonth),
            'selected_year' => $this->selectedYear,
        ];
    }

    public function isEmpty(): bool
    {
        $activeData = $this->viewMode === 'period'
            ? $this->getPeriodBreakdown()
            : $this->getBreakdown();

        return (int) ($activeData['summary']['total_responses'] ?? 0) === 0;
    }

    public function getCanvasHeight(): string
    {
        if ($this->viewMode === 'period') {
            return $this->period === 'week' ? '336px' : '312px';
        }

        $count = count($this->getBreakdown()['categories'] ?? []);
        if ($this->unit === 'all' && $this->sortOrder === 'default') {
            return '560px';
        }

        if ($this->unit === 'all' || $count >= 10) {
            return '476px';
        }

        return $count >= 5 ? '268px' : '236px';
    }

    public function getChartMinWidth(): ?string
    {
        if ($this->viewMode !== 'period' || $this->period !== 'day') {
            return null;
        }

        $bucketCount = count($this->getPeriodBreakdown()['buckets'] ?? []);
        if ($bucketCount <= 31) {
            return null;
        }

        return ($bucketCount * 28).'px';
    }

    /**
     * @return array<string, mixed>
     */
    public function getBreakdown(): array
    {
        if ($this->breakdownCache !== null) {
            return $this->breakdownCache;
        }

        return $this->breakdownCache = app(QuestionnaireAnalyticsService::class)->buildCategoryBreakdown(
            period: $this->period,
            unit: $this->unit,
            context: 'resource',
            sort: $this->sortOrder,
            calendarOptions: $this->calendarOptions(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function getPeriodBreakdown(): array
    {
        if ($this->periodBreakdownCache !== null) {
            return $this->periodBreakdownCache;
        }

        return $this->periodBreakdownCache = app(QuestionnaireAnalyticsService::class)->buildPeriodBreakdown(
            period: $this->period,
            unit: $this->unit,
            dimension: $this->dimension,
            calendarOptions: $this->calendarOptions(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function getData(): array
    {
        if ($this->viewMode === 'period') {
            return $this->buildPeriodChartData();
        }

        return $this->buildDimensionsChartData();
    }

    protected function getOptions(): RawJs
    {
        if ($this->viewMode === 'period') {
            return $this->buildPeriodChartOptions();
        }

        return $this->buildDimensionsChartOptions();
    }

    /**
     * @return array<string, mixed>
     */
    private function buildDimensionsChartData(): array
    {
        $breakdown = $this->getBreakdown();
        $categories = $breakdown['categories'];
        $useGroupHeaders = $this->unit === 'all' && $this->sortOrder === 'default';

        // Palet Light default (plugin rseCategoryEnhancer menyelaraskan Light/Dark secara langsung saat draw/update).
        $lightPalette = [
            'rawat-jalan' => '#0D9488',
            'rawat-inap' => '#2563EB',
            'igd' => '#B45309',
        ];

        $labels = [];
        $values = [];
        $fills = [];
        $rowTypes = [];
        $groupTitles = [];
        $units = [];
        $fullLabels = [];
        $unitLabels = [];
        $likertLabels = [];
        $answerCounts = [];
        $respondentCounts = [];

        $previousUnit = null;

        foreach ($categories as $item) {
            $unitKey = (string) $item['unit'];

            if ($useGroupHeaders && $unitKey !== $previousUnit) {
                $labels[] = '';
                $values[] = null;
                $fills[] = 'rgba(0,0,0,0)';
                $rowTypes[] = 'group';
                $groupTitles[] = mb_strtoupper((string) $item['unit_label'], 'UTF-8');
                $units[] = $unitKey;
                $fullLabels[] = '';
                $unitLabels[] = (string) $item['unit_label'];
                $likertLabels[] = '';
                $answerCounts[] = 0;
                $respondentCounts[] = 0;
                $previousUnit = $unitKey;
            }

            $labels[] = ($this->unit === 'all' && ! $useGroupHeaders)
                ? (string) $item['chart_label']
                : (string) $item['label'];
            $values[] = $item['positive_percent'];
            $fills[] = $lightPalette[$unitKey] ?? '#0D9488';
            $rowTypes[] = 'item';
            $groupTitles[] = '';
            $units[] = $unitKey;
            $fullLabels[] = (string) $item['label'];
            $unitLabels[] = (string) $item['unit_label'];
            $likertLabels[] = (string) $item['average_label'];
            $answerCounts[] = (int) $item['total_answers'];
            $respondentCounts[] = (int) $item['unit_responses'];
        }

        return [
            'labels' => $labels,
            'datasets' => [
                [
                    'label' => __('Skor Positif (%)'),
                    'data' => $values,
                    'backgroundColor' => $fills,
                    'borderColor' => $fills,
                    'borderWidth' => 0,
                    'borderRadius' => 6,
                    'borderSkipped' => false,
                    'barThickness' => 16,
                    '_rseRowTypes' => $rowTypes,
                    '_rseGroupTitles' => $groupTitles,
                    '_rseUnits' => $units,
                    '_rseFullLabels' => $fullLabels,
                    '_rseUnitLabels' => $unitLabels,
                    '_rseLikerts' => $likertLabels,
                    '_rseAnswers' => $answerCounts,
                    '_rseRespondents' => $respondentCounts,
                ],
            ],
        ];
    }

    private function buildDimensionsChartOptions(): RawJs
    {
        $breakdown = $this->getBreakdown();
        $targetPercent = $breakdown['target_percent'];
        $targetJs = is_int($targetPercent) ? (string) $targetPercent : 'null';
        $targetLabelJs = is_int($targetPercent)
            ? $this->jsSingleQuote(__('Target :target%', ['target' => $targetPercent]))
            : "''";

        $positiveLabel = $this->jsSingleQuote(__('Skor Positif'));
        $likertLabel = $this->jsSingleQuote(__('Rata-rata Likert'));
        $basisLabel = $this->jsSingleQuote(__('Basis'));
        $answersWord = $this->jsSingleQuote(__('jawaban'));
        $respondentsWord = $this->jsSingleQuote(__('responden'));
        $noDataLabel = $this->jsSingleQuote(__('Belum ada data pada periode ini'));
        $maxLikertText = $this->jsSingleQuote(app()->getLocale() === 'en' ? '4.00' : '4,00');

        return RawJs::make(<<<JS
            {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                layout: {
                    padding: {
                        top: 26,
                        right: 108,
                        bottom: 4,
                        left: 6,
                    },
                },
                animation: (typeof window !== 'undefined' && window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches)
                    ? false
                    : { duration: 200 },
                plugins: {
                    legend: {
                        display: false,
                    },
                    rseCategoryEnhancer: {
                        enabled: true,
                        mode: 'dimensions',
                        targetPercent: {$targetJs},
                        targetLabel: {$targetLabelJs},
                    },
                    tooltip: {
                        filter: (item) => {
                            const ds = item.dataset || {};
                            const types = Array.isArray(ds._rseRowTypes) ? ds._rseRowTypes : [];
                            return types[item.dataIndex] !== 'group';
                        },
                        callbacks: {
                            title: (items) => {
                                if (!items || !items.length) {
                                    return '';
                                }
                                const ctx = items[0];
                                const ds = ctx.dataset || {};
                                const full = Array.isArray(ds._rseFullLabels) ? ds._rseFullLabels[ctx.dataIndex] : ctx.label;
                                const unitName = Array.isArray(ds._rseUnitLabels) ? ds._rseUnitLabels[ctx.dataIndex] : '';
                                return unitName ? (unitName + ' - ' + full) : full;
                            },
                            label: (ctx) => {
                                const ds = ctx.dataset || {};
                                const val = ctx.parsed ? ctx.parsed.x : null;
                                if (val === null || typeof val === 'undefined') {
                                    return {$noDataLabel};
                                }
                                const idx = ctx.dataIndex;
                                const likert = Array.isArray(ds._rseLikerts) ? ds._rseLikerts[idx] : '-';
                                const ans = Array.isArray(ds._rseAnswers) ? ds._rseAnswers[idx] : 0;
                                const resp = Array.isArray(ds._rseRespondents) ? ds._rseRespondents[idx] : 0;
                                return [
                                    {$positiveLabel} + ': ' + val + '%',
                                    {$likertLabel} + ': ' + likert + ' / ' + {$maxLikertText},
                                    {$basisLabel} + ': ' + ans + ' ' + {$answersWord} + ' (' + resp + ' ' + {$respondentsWord} + ')',
                                ];
                            },
                        },
                    },
                },
                scales: {
                    x: {
                        min: 0,
                        max: 100,
                        border: {
                            display: false,
                        },
                        grid: {
                            display: true,
                            color: () => document.documentElement.classList.contains('dark') ? 'rgba(148, 163, 184, 0.12)' : 'rgba(148, 163, 184, 0.24)',
                        },
                        ticks: {
                            stepSize: 20,
                            color: () => document.documentElement.classList.contains('dark') ? '#9AA8BD' : '#475569',
                            callback: (value) => value + '%',
                        },
                    },
                    y: {
                        border: {
                            display: false,
                        },
                        grid: {
                            display: false,
                        },
                        ticks: {
                            autoSkip: false,
                            crossAlign: 'far',
                            padding: 12,
                            color: () => document.documentElement.classList.contains('dark') ? '#E8EEF7' : '#0F172A',
                            font: {
                                size: 12,
                                weight: '500',
                            },
                            callback: function (value) {
                                const raw = this.getLabelForValue(value) || '';
                                if (!raw) {
                                    return '';
                                }
                                const isNarrow = typeof window !== 'undefined' && window.innerWidth < 640;
                                const maxPerLine = isNarrow ? 20 : 34;
                                if (raw.length <= maxPerLine) {
                                    return raw;
                                }
                                const words = raw.split(' ');
                                const lines = [];
                                let line = '';
                                for (let i = 0; i < words.length; i++) {
                                    const candidate = line ? (line + ' ' + words[i]) : words[i];
                                    if (candidate.length > maxPerLine && line) {
                                        lines.push(line);
                                        line = words[i];
                                    } else {
                                        line = candidate;
                                    }
                                }
                                if (line) {
                                    lines.push(line);
                                }
                                return lines.slice(0, 2);
                            },
                        },
                    },
                },
            }
        JS);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPeriodChartData(): array
    {
        $periodData = $this->getPeriodBreakdown();
        $buckets = $periodData['buckets'];
        $barMode = (string) $periodData['bar_mode'];
        $targetPercent = $periodData['target_percent'];

        $labels = [];
        $rangeLabels = [];
        $likertLabels = [];
        $answerCounts = [];
        $respondentCounts = [];
        $byUnitMeta = [];

        foreach ($buckets as $bucket) {
            $labels[] = (string) $bucket['short_label'];
            $rangeLabels[] = (string) $bucket['range_label'];
            $likertLabels[] = (string) $bucket['average_label'];
            $answerCounts[] = (int) $bucket['total_answers'];
            $respondentCounts[] = (int) $bucket['total_responses'];
            $byUnitMeta[] = $bucket['by_unit'];
        }

        $unitLightColors = [
            'rawat-jalan' => '#0D9488',
            'rawat-inap' => '#2563EB',
            'igd' => '#B45309',
        ];
        $unitLabelsMap = QuestionnaireAnalyticsService::unitOptions();

        if ($barMode === 'grouped') {
            $datasets = [];
            foreach (QuestionnaireAnalyticsService::UNIT_ORDER as $idx => $uKey) {
                $uData = [];
                $uLikerts = [];
                $uAnswers = [];
                $uRespondents = [];

                foreach ($buckets as $bucket) {
                    $uCell = $bucket['by_unit'][$uKey] ?? null;
                    $uData[] = $uCell['positive_percent'] ?? null;
                    $uLikerts[] = $uCell['average_label'] ?? '-';
                    $uAnswers[] = (int) ($uCell['answers'] ?? 0);
                    $uRespondents[] = (int) ($uCell['responses'] ?? 0);
                }

                $color = $unitLightColors[$uKey] ?? '#0D9488';
                $dataset = [
                    'label' => $unitLabelsMap[$uKey] ?? $uKey,
                    'data' => $uData,
                    'backgroundColor' => $color,
                    'borderColor' => $color,
                    'borderWidth' => 0,
                    'borderRadius' => 5,
                    'borderSkipped' => false,
                    'maxBarThickness' => 24,
                    '_rseRole' => 'grouped_unit',
                    '_rseUnitKey' => $uKey,
                    '_rseLikerts' => $uLikerts,
                    '_rseAnswers' => $uAnswers,
                    '_rseRespondents' => $uRespondents,
                ];

                if ($idx === 0) {
                    $dataset['_rseRangeLabels'] = $rangeLabels;
                    $dataset['_rseMonthGroups'] = $periodData['month_groups'];
                }

                $datasets[] = $dataset;
            }

            return [
                'labels' => $labels,
                'datasets' => $datasets,
            ];
        }

        // Mode combined (1 batang gabungan atau 1 unit/dimensi terpilih).
        $effectiveUnitKey = $this->unit !== 'all'
            ? $this->unit
            : ($this->dimension !== 'all' ? explode(':', $this->dimension, 2)[0] : 'all');

        $values = [];
        $fills = [];
        $belowFlags = [];
        $baseColor = $effectiveUnitKey === 'all'
            ? '#6D28D9'
            : ($unitLightColors[$effectiveUnitKey] ?? '#6D28D9');

        foreach ($buckets as $bucket) {
            $val = $bucket['positive_percent'];
            $isBelow = $val !== null && is_int($targetPercent) && $val < $targetPercent;
            $values[] = $val;
            $belowFlags[] = $isBelow;
            $fills[] = $isBelow ? '#B45309' : $baseColor;
        }

        return [
            'labels' => $labels,
            'datasets' => [
                [
                    'label' => $effectiveUnitKey === 'all'
                        ? __('Skor Gabungan (3 Unit)')
                        : ($unitLabelsMap[$effectiveUnitKey] ?? __('Skor Positif (%)')),
                    'data' => $values,
                    'backgroundColor' => $fills,
                    'borderColor' => $fills,
                    'borderWidth' => 0,
                    'borderRadius' => 6,
                    'borderSkipped' => false,
                    'maxBarThickness' => 42,
                    '_rseRole' => 'combined',
                    '_rseUnitKey' => $effectiveUnitKey,
                    '_rseBelowFlags' => $belowFlags,
                    '_rseRangeLabels' => $rangeLabels,
                    '_rseMonthGroups' => $periodData['month_groups'],
                    '_rseLikerts' => $likertLabels,
                    '_rseAnswers' => $answerCounts,
                    '_rseRespondents' => $respondentCounts,
                    '_rseByUnit' => $byUnitMeta,
                ],
            ],
        ];
    }

    private function buildPeriodChartOptions(): RawJs
    {
        $periodData = $this->getPeriodBreakdown();
        $barMode = (string) $periodData['bar_mode'];
        $targetPercent = $periodData['target_percent'];
        $hasMonthGroups = $this->period === 'week' && ! empty($periodData['month_groups']);
        $showUnitBreakdownInTooltip = $barMode === 'combined' && $this->unit === 'all' && $this->dimension === 'all';

        $targetJs = is_int($targetPercent) ? (string) $targetPercent : 'null';
        $targetLabelJs = is_int($targetPercent)
            ? $this->jsSingleQuote(__('Target :target%', ['target' => $targetPercent]))
            : "''";
        $barModeJs = $this->jsSingleQuote($barMode);
        $hasMonthGroupsJs = $hasMonthGroups ? 'true' : 'false';
        $showUnitBreakdownJs = $showUnitBreakdownInTooltip ? 'true' : 'false';
        $bottomPad = $hasMonthGroups ? 30 : 8;
        $rightPad = is_int($targetPercent) ? 16 : 8;

        $positiveLabel = $this->jsSingleQuote(__('Skor Positif'));
        $likertLabel = $this->jsSingleQuote(__('Rata-rata Likert'));
        $basisLabel = $this->jsSingleQuote(__('Basis'));
        $answersWord = $this->jsSingleQuote(__('jawaban'));
        $respondentsWord = $this->jsSingleQuote(__('responden'));
        $noDataLabel = $this->jsSingleQuote(__('Belum ada respons'));
        $maxLikertText = $this->jsSingleQuote(app()->getLocale() === 'en' ? '4.00' : '4,00');

        return RawJs::make(<<<JS
            {
                indexAxis: 'x',
                responsive: true,
                maintainAspectRatio: false,
                layout: {
                    padding: {
                        top: 28,
                        right: {$rightPad},
                        bottom: {$bottomPad},
                        left: 4,
                    },
                },
                animation: (typeof window !== 'undefined' && window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches)
                    ? false
                    : { duration: 200 },
                interaction: {
                    mode: 'index',
                    intersect: false,
                },
                plugins: {
                    legend: {
                        display: false,
                    },
                    rseCategoryEnhancer: {
                        enabled: true,
                        mode: 'period',
                        barMode: {$barModeJs},
                        hasMonthGroups: {$hasMonthGroupsJs},
                        targetPercent: {$targetJs},
                        targetLabel: {$targetLabelJs},
                    },
                    tooltip: {
                        callbacks: {
                            title: (items) => {
                                if (!items || !items.length) {
                                    return '';
                                }
                                const first = items[0];
                                const chart = first.chart;
                                const ds0 = chart && chart.data && chart.data.datasets ? chart.data.datasets[0] : {};
                                const ranges = Array.isArray(ds0._rseRangeLabels) ? ds0._rseRangeLabels : [];
                                return ranges[first.dataIndex] || first.label || '';
                            },
                            label: (ctx) => {
                                const ds = ctx.dataset || {};
                                const idx = ctx.dataIndex;
                                const val = ctx.parsed ? ctx.parsed.y : null;

                                if (ds._rseRole === 'grouped_unit') {
                                    if (val === null || typeof val === 'undefined') {
                                        return ds.label + ': -';
                                    }
                                    const likert = Array.isArray(ds._rseLikerts) ? ds._rseLikerts[idx] : '-';
                                    const resp = Array.isArray(ds._rseRespondents) ? ds._rseRespondents[idx] : 0;
                                    return ds.label + ': ' + val + '% · Likert ' + likert + ' (' + resp + ' ' + {$respondentsWord} + ')';
                                }

                                if (val === null || typeof val === 'undefined') {
                                    return {$noDataLabel};
                                }

                                const likert = Array.isArray(ds._rseLikerts) ? ds._rseLikerts[idx] : '-';
                                const ans = Array.isArray(ds._rseAnswers) ? ds._rseAnswers[idx] : 0;
                                const resp = Array.isArray(ds._rseRespondents) ? ds._rseRespondents[idx] : 0;
                                const lines = [
                                    {$positiveLabel} + ': ' + val + '%',
                                    {$likertLabel} + ': ' + likert + ' / ' + {$maxLikertText},
                                    {$basisLabel} + ': ' + ans + ' ' + {$answersWord} + ' (' + resp + ' ' + {$respondentsWord} + ')',
                                ];

                                if ({$showUnitBreakdownJs} && Array.isArray(ds._rseByUnit) && ds._rseByUnit[idx]) {
                                    const unitMap = ds._rseByUnit[idx];
                                    const keys = ['rawat-jalan', 'rawat-inap', 'igd'];
                                    for (let i = 0; i < keys.length; i++) {
                                        const u = unitMap[keys[i]];
                                        if (!u) {
                                            continue;
                                        }
                                        if (u.positive_percent !== null && typeof u.positive_percent !== 'undefined') {
                                            lines.push('• ' + u.label + ': ' + u.positive_percent + '% (' + u.responses + ' ' + {$respondentsWord} + ')');
                                        } else {
                                            lines.push('• ' + u.label + ': -');
                                        }
                                    }
                                }

                                return lines;
                            },
                        },
                    },
                },
                scales: {
                    x: {
                        border: {
                            display: false,
                        },
                        grid: {
                            display: false,
                        },
                        ticks: {
                            autoSkip: {$hasMonthGroupsJs} ? false : true,
                            maxRotation: 0,
                            padding: 6,
                            color: () => document.documentElement.classList.contains('dark') ? '#9AA8BD' : '#475569',
                        },
                    },
                    y: {
                        min: 0,
                        max: 100,
                        border: {
                            display: false,
                        },
                        grid: {
                            display: true,
                            color: () => document.documentElement.classList.contains('dark') ? 'rgba(148, 163, 184, 0.12)' : 'rgba(148, 163, 184, 0.24)',
                        },
                        ticks: {
                            stepSize: 20,
                            color: () => document.documentElement.classList.contains('dark') ? '#9AA8BD' : '#475569',
                            callback: (value) => value + '%',
                        },
                    },
                },
            }
        JS);
    }

    private function jsSingleQuote(string $value): string
    {
        $escaped = str_replace(
            ['\\', "'", '"', "\r", "\n"],
            ['\\\\', "\\'", '\\u0022', '', ''],
            $value,
        );

        return "'{$escaped}'";
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $breakdown = $this->viewMode === 'dimensions' ? $this->getBreakdown() : null;
        $periodBreakdown = $this->viewMode === 'period' ? $this->getPeriodBreakdown() : null;
        $activeData = $this->viewMode === 'period' ? $periodBreakdown : $breakdown;

        $availableYears = app(QuestionnaireMonthlyMatrixService::class)->availableYears();
        foreach ([$this->weekYear, $this->selectedYear] as $yr) {
            if (! in_array($yr, $availableYears, true)) {
                $availableYears[] = $yr;
            }
        }
        rsort($availableYears);

        $dayWindow = QuestionnaireAnalyticsService::normalizeDayWindow($this->dayWeeks, $this->dayMonths);
        $activePreset = $this->dayOnlyToday
            ? 'today'
            : match (true) {
                $dayWindow['weeks'] === 1 && $dayWindow['months'] === 0 => '7d',
                $dayWindow['weeks'] === 2 && $dayWindow['months'] === 0 => '14d',
                $dayWindow['weeks'] === 0 && $dayWindow['months'] === 1 => '30d',
                default => null,
            };

        $unitOptions = QuestionnaireAnalyticsService::unitOptions();
        $dimensionOptions = QuestionnaireAnalyticsService::dimensionOptions($this->unit);
        $activeDimensionLabel = $this->dimension !== 'all'
            ? (string) (($periodBreakdown['dimension_label'] ?? null) ?: $dimensionOptions['all_label'])
            : (string) $dimensionOptions['all_label'];

        return [
            'viewMode' => $this->viewMode,
            'activeData' => $activeData,
            'breakdown' => $breakdown,
            'periodBreakdown' => $periodBreakdown,
            'periodOptions' => QuestionnaireAnalyticsService::categoryPeriodOptions(),
            'unitOptions' => $unitOptions,
            'sortOptions' => QuestionnaireAnalyticsService::categorySortOptions(),
            'viewModeOptions' => QuestionnaireAnalyticsService::viewModeOptions(),
            'monthOptions' => QuestionnaireAnalyticsService::monthOptions(),
            'availableYears' => $availableYears,
            'dimensionOptions' => $dimensionOptions,
            'activeUnitLabel' => $unitOptions[$this->unit] ?? __('Semua Layanan'),
            'activeDimensionLabel' => $activeDimensionLabel,
            'dayOnlyToday' => $this->dayOnlyToday,
            'showSubFilterBar' => $this->shouldShowSubFilterBar(),
            'activeDayPreset' => $activePreset,
            'canvasHeight' => $this->getCanvasHeight(),
            'chartMinWidth' => $this->getChartMinWidth(),
            'maxLikertLabel' => app()->getLocale() === 'en' ? '4.00' : '4,00',
            'unitDotColors' => [
                'rawat-jalan' => '#0D9488',
                'rawat-inap' => '#2563EB',
                'igd' => '#B45309',
            ],
        ];
    }
}
