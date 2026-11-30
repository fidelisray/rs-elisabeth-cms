<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Filament\Resources\Questionnaires\QuestionnaireResource;
use App\Models\QuestionnaireResponse;
use App\Services\QuestionnaireAnalyticsService;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * Kelas dasar grafik tren kepuasan pasien berbasis Filament ChartWidget (Chart.js lokal)
 * dengan live polling jeda-otomatis, filter Hari/Minggu/Bulan/Tahun, dan otorisasi ketat.
 */
abstract class BaseQuestionnaireSatisfactionChartWidget extends ChartWidget
{
    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    protected string $view = 'filament.widgets.questionnaire-satisfaction-chart-widget';

    public string $period = 'day';

    public string $unit = 'all';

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

    public function setPeriod(string $period): void
    {
        $this->period = QuestionnaireAnalyticsService::normalizePeriod($period);
        $this->cachedData = null;
        $this->trendCache = null;
    }

    public function setUnit(string $unit): void
    {
        if (! $this->supportsUnitFilter()) {
            return;
        }

        $this->unit = QuestionnaireAnalyticsService::normalizeUnit($unit);
        $this->cachedData = null;
        $this->trendCache = null;
    }

    public function refreshNow(): void
    {
        QuestionnaireAnalyticsService::invalidateCache();
        $this->cachedData = null;
        $this->trendCache = null;
        $this->dataChecksum = null;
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

        // Palet terbatas 3 warna inti (R-29) terkalibrasi >= 3:1 pada Light (#ffffff) & Dark (#0f172a).
        $palette = [
            'rawat-jalan' => ['stroke' => '#0d74b0', 'point' => '#0d74b0'],
            'rawat-inap' => ['stroke' => '#159E74', 'point' => '#159E74'],
            'igd' => ['stroke' => '#D97706', 'point' => '#D97706'],
        ];

        $datasets = [];

        if ($isSingleUnit) {
            $unitSeries = $seriesMap[$this->unit] ?? reset($seriesMap);
            if (is_array($unitSeries)) {
                $colors = $palette[$unitSeries['key']] ?? ['stroke' => '#095988', 'point' => '#095988'];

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
                    'backgroundColor' => 'rgba(100, 116, 139, 0.24)',
                    'borderColor' => 'rgba(100, 116, 139, 0.45)',
                    'borderWidth' => 1,
                    'borderRadius' => 4,
                    'maxBarThickness' => 28,
                    'yAxisID' => 'y1',
                    'order' => 2,
                ];
            }
        } else {
            foreach ($seriesMap as $unitKey => $unitSeries) {
                $colors = $palette[$unitKey] ?? ['stroke' => '#095988', 'point' => '#095988'];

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

        // Garis Target Mutu bersifat dormant: hanya tampil bila diaktifkan melalui .env (QUESTIONNAIRE_SATISFACTION_TARGET).
        if (is_int($targetPercent) && $targetPercent > 0 && count($labels) > 0) {
            $datasets[] = [
                'type' => 'line',
                'label' => __('Target Mutu (:target%)', ['target' => $targetPercent]),
                'data' => array_fill(0, count($labels), $targetPercent),
                'borderColor' => '#64748b',
                'backgroundColor' => '#64748b',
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
        // Hindari tanda kutip ganda (") di dalam RawJs karena dirender di dalam atribut HTML x-data="...".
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
            'periodOptions' => QuestionnaireAnalyticsService::periodOptions(),
            'unitOptions' => QuestionnaireAnalyticsService::unitOptions(),
            'trend' => $trend,
            'isSingleUnit' => $this->supportsUnitFilter() && $this->unit !== 'all',
        ];
    }
}
