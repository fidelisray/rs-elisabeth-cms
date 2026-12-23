<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Filament\Resources\Questionnaires\QuestionnaireResource;
use App\Models\QuestionnaireResponse;
use App\Services\QuestionnaireAnalyticsService;
use App\Services\SurveyQrCodeService;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\On;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Base ChartWidget for patient satisfaction trends (Chart.js local) with visibility-aware
 * live polling, Day/Week/Month/Year + service unit filters, QR code modal, and strict RBAC.
 */
abstract class BaseQuestionnaireSatisfactionChartWidget extends ChartWidget
{
    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.questionnaire-satisfaction-chart-widget';

    public string $period = 'day';

    public string $unit = 'all';

    public bool $showQrModal = false;

    public string $qrUnit = 'rawat-jalan';

    /**
     * @var array<string, mixed>|null
     */
    protected ?array $trendCache = null;

    abstract protected function analyticsContext(): string;

    abstract protected function supportsUnitFilter(): bool;

    protected function showFullAnalyticsLink(): bool
    {
        return false;
    }

    protected function showHeaderRefreshButton(): bool
    {
        return true;
    }

    protected function showQrCta(): bool
    {
        return true;
    }

    public static function canView(): bool
    {
        $user = Auth::user();
        if (! $user) {
            return false;
        }

        return Gate::forUser($user)->allows('viewAny', QuestionnaireResponse::class);
    }

    public function getPollingInterval(): ?string
    {
        $interval = trim((string) config('questionnaire_analytics.polling_interval', '30s.visible'));

        return $interval !== '' ? $interval : null;
    }

    #[On('rse-dashboard-refresh')]
    public function handleDashboardRefresh(): void
    {
        $this->refreshNow();
    }

    public function setPeriod(string $period): void
    {
        $this->period = QuestionnaireAnalyticsService::normalizePeriod($period);
        $this->cachedData = null;
        $this->trendCache = null;

        if ($this->analyticsContext() === 'resource') {
            $this->dispatch('rse-questionnaire-analytics-filter-changed', period: $this->period, unit: $this->unit);
        }
    }

    public function setUnit(string $unit): void
    {
        if (! $this->supportsUnitFilter()) {
            return;
        }

        $this->unit = QuestionnaireAnalyticsService::normalizeUnit($unit);
        $this->cachedData = null;
        $this->trendCache = null;

        if ($this->analyticsContext() === 'resource') {
            $this->dispatch('rse-questionnaire-analytics-filter-changed', period: $this->period, unit: $this->unit);
        }
    }

    public function refreshNow(): void
    {
        QuestionnaireAnalyticsService::invalidateCache();
        $this->cachedData = null;
        $this->trendCache = null;
        $this->dataChecksum = null;

        if ($this->analyticsContext() === 'resource') {
            $this->dispatch('rse-questionnaire-analytics-refresh');
        }
    }

    public function openQrModal(): void
    {
        if (in_array($this->unit, SurveyQrCodeService::UNITS, true)) {
            $this->qrUnit = $this->unit;
        }

        $this->showQrModal = true;
    }

    public function closeQrModal(): void
    {
        $this->showQrModal = false;
    }

    public function selectQrUnit(string $unit): void
    {
        if (in_array($unit, SurveyQrCodeService::UNITS, true)) {
            $this->qrUnit = $unit;
        }
    }

    public function downloadQrPng(string $unit): ?StreamedResponse
    {
        if (! in_array($unit, SurveyQrCodeService::UNITS, true)) {
            return null;
        }

        $binary = app(SurveyQrCodeService::class)->renderPngForUnit($unit);
        if ($binary === null) {
            return null;
        }

        $filename = "qr-survei-{$unit}.png";

        return response()->streamDownload(static function () use ($binary): void {
            echo $binary;
        }, $filename, [
            'Content-Type' => 'image/png',
        ]);
    }

    public function downloadQrSvg(string $unit): ?StreamedResponse
    {
        if (! in_array($unit, SurveyQrCodeService::UNITS, true)) {
            return null;
        }

        $svg = app(SurveyQrCodeService::class)->renderSvgForUnit($unit);
        if ($svg === null) {
            return null;
        }

        $filename = "qr-survei-{$unit}.svg";

        return response()->streamDownload(static function () use ($svg): void {
            echo $svg;
        }, $filename, [
            'Content-Type' => 'image/svg+xml',
        ]);
    }

    protected function getType(): string
    {
        return 'line';
    }

    public function isEmpty(): bool
    {
        return (int) ($this->getTrend()['summary']['total_responses'] ?? 0) === 0;
    }

    /**
     * @return array<string, mixed>
     */
    public function getTrend(): array
    {
        if ($this->trendCache !== null) {
            return $this->trendCache;
        }

        $unit = $this->supportsUnitFilter() ? $this->unit : 'all';

        return $this->trendCache = app(QuestionnaireAnalyticsService::class)->buildTrend(
            period: $this->period,
            unit: $unit,
            context: $this->analyticsContext(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function getData(): array
    {
        $trend = $this->getTrend();
        $labels = $trend['labels'];
        $seriesMap = $trend['series'];
        $targetPercent = $trend['target_percent'];
        $isSingleUnit = $this->supportsUnitFilter() && $this->unit !== 'all';

        // 3-color palette calibrated >= 3:1 against both Dark (#0F1829) and Light (#FFFFFF) card surfaces.
        $palette = [
            'rawat-jalan' => ['stroke' => '#0D9488', 'point' => '#0D9488'],
            'rawat-inap' => ['stroke' => '#3B82F6', 'point' => '#3B82F6'],
            'igd' => ['stroke' => '#D97706', 'point' => '#D97706'],
        ];

        $datasets = [];

        if ($isSingleUnit) {
            $unitSeries = $seriesMap[$this->unit] ?? reset($seriesMap);
            if (is_array($unitSeries)) {
                $colors = $palette[$unitSeries['key']] ?? ['stroke' => '#0D9488', 'point' => '#0D9488'];

                $datasets[] = [
                    'type' => 'line',
                    'label' => __('Skor Positif (%)').' - '.$unitSeries['label'],
                    'data' => $unitSeries['percentages'],
                    'counts' => $unitSeries['counts'],
                    'borderColor' => $colors['stroke'],
                    'backgroundColor' => $colors['point'],
                    'borderWidth' => 2.25,
                    'pointRadius' => 3.5,
                    'pointHoverRadius' => 5.5,
                    'tension' => 0.25,
                    'fill' => false,
                    'spanGaps' => false,
                    'yAxisID' => 'y',
                    'order' => 1,
                ];

                $datasets[] = [
                    'type' => 'bar',
                    'label' => __('Volume Responden'),
                    'data' => $unitSeries['counts'],
                    'backgroundColor' => 'rgba(148, 163, 184, 0.26)',
                    'borderColor' => 'rgba(148, 163, 184, 0.48)',
                    'borderWidth' => 1,
                    'borderRadius' => 4,
                    'maxBarThickness' => 28,
                    'yAxisID' => 'y1',
                    'order' => 2,
                ];
            }
        } else {
            foreach ($seriesMap as $unitKey => $unitSeries) {
                $colors = $palette[$unitKey] ?? ['stroke' => '#0D9488', 'point' => '#0D9488'];

                $datasets[] = [
                    'type' => 'line',
                    'label' => $unitSeries['label'],
                    'data' => $unitSeries['percentages'],
                    'counts' => $unitSeries['counts'],
                    'borderColor' => $colors['stroke'],
                    'backgroundColor' => $colors['point'],
                    'borderWidth' => 2.25,
                    'pointRadius' => 3,
                    'pointHoverRadius' => 5,
                    'tension' => 0.25,
                    'fill' => false,
                    'spanGaps' => false,
                    'yAxisID' => 'y',
                ];
            }
        }

        if (is_int($targetPercent) && $targetPercent > 0 && count($labels) > 0) {
            $datasets[] = [
                'type' => 'line',
                'label' => __('Target Mutu (:target%)', ['target' => $targetPercent]),
                'data' => array_fill(0, count($labels), $targetPercent),
                'borderColor' => '#94a3b8',
                'backgroundColor' => '#94a3b8',
                'borderWidth' => 1.5,
                'borderDash' => [6, 4],
                'pointRadius' => 0,
                'pointHoverRadius' => 0,
                'fill' => false,
                'yAxisID' => 'y',
                'isReferenceLine' => true,
                'order' => 0,
            ];
        }

        return [
            'labels' => $labels,
            'datasets' => $datasets,
        ];
    }

    protected function getOptions(): RawJs
    {
        $isSingleUnit = $this->supportsUnitFilter() && $this->unit !== 'all';
        // Avoid double quotes inside RawJs since Filament embeds this inside x-data="...".
        $responsesWord = $this->jsSingleQuote(__('respons'));
        $volumeAxisTitle = $this->jsSingleQuote(__('Responden'));

        $y1Scale = $isSingleUnit
            ? <<<JS
                y1: {
                    type: 'linear',
                    position: 'right',
                    beginAtZero: true,
                    grid: {
                        drawOnChartArea: false,
                    },
                    ticks: {
                        precision: 0,
                    },
                    title: {
                        display: true,
                        text: {$volumeAxisTitle},
                    },
                },
            JS
            : '';

        return RawJs::make(<<<JS
            {
                responsive: true,
                maintainAspectRatio: false,
                animation: (typeof window !== 'undefined' && window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches)
                    ? false
                    : { duration: 220 },
                interaction: {
                    mode: 'index',
                    intersect: false,
                },
                plugins: {
                    legend: {
                        display: true,
                        position: 'bottom',
                        labels: {
                            boxWidth: 12,
                            usePointStyle: true,
                            padding: 14,
                        },
                    },
                    tooltip: {
                        callbacks: {
                            label: (ctx) => {
                                const ds = ctx.dataset || {};
                                const val = ctx.parsed ? ctx.parsed.y : null;
                                if (val === null || typeof val === 'undefined') {
                                    return null;
                                }
                                if (ds.isReferenceLine) {
                                    return ds.label;
                                }
                                if (ds.yAxisID === 'y1') {
                                    return ds.label + ': ' + val + ' ' + {$responsesWord};
                                }
                                const counts = Array.isArray(ds.counts) ? ds.counts : null;
                                const count = counts ? counts[ctx.dataIndex] : null;
                                if (typeof count === 'number') {
                                    return ds.label + ': ' + val + '% (' + count + ' ' + {$responsesWord} + ')';
                                }
                                return ds.label + ': ' + val + '%';
                            },
                        },
                    },
                },
                scales: {
                    x: {
                        grid: {
                            display: false,
                        },
                        ticks: {
                            maxRotation: 0,
                            autoSkip: true,
                            maxTicksLimit: 10,
                        },
                    },
                    y: {
                        min: 0,
                        max: 100,
                        ticks: {
                            stepSize: 20,
                            callback: (value) => value + '%',
                        },
                    },
                    {$y1Scale}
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
        $trend = $this->getTrend();

        return [
            'context' => $this->analyticsContext(),
            'supportsUnitFilter' => $this->supportsUnitFilter(),
            'fullAnalyticsUrl' => $this->showFullAnalyticsLink() ? QuestionnaireResource::getUrl('index') : null,
            'showHeaderRefreshButton' => $this->showHeaderRefreshButton(),
            'showQrCta' => $this->showQrCta(),
            'periodOptions' => QuestionnaireAnalyticsService::periodOptions(),
            'unitOptions' => QuestionnaireAnalyticsService::unitOptions(),
            'trend' => $trend,
            'isSingleUnit' => $this->supportsUnitFilter() && $this->unit !== 'all',
            'qrModalData' => $this->showQrModal ? app(SurveyQrCodeService::class)->buildUnitsModalData() : null,
        ];
    }
}
