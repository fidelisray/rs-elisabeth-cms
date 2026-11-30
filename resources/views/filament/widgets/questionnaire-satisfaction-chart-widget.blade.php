@php
    use Filament\Support\Facades\FilamentAsset;
    use Filament\Support\View\ComponentAttributeBag as FilamentComponentAttributeBag;
    use Filament\Widgets\View\Components\ChartWidgetComponent;

    $heading = $this->getHeading();
    $description = $this->getDescription();
    $type = $this->getType();
    $maxHeight = $this->getMaxHeight() ?? '260px';
    $isEmpty = $this->isEmpty();
    $pollingInterval = $this->getPollingInterval();
    $summary = $trend['summary'];
    $seriesList = $trend['series'];
    $targetPercent = $trend['target_percent'];
    $canvasModeKey = $context
        .'-'.($isSingleUnit ? 'single-'.$this->unit : 'multi')
        .'-'.($isEmpty ? 'empty' : 'filled')
        .'-'.($targetPercent === null ? 'notarget' : (string) $targetPercent);
    $chartAccessibleLabel = trim($heading.'. '.$summary['period_label'].'. '.(
        $summary['overall_percent'] !== null
            ? __('Skor Positif :percent% dari :count respons.', ['percent' => $summary['overall_percent'], 'count' => $summary['total_responses']])
            : __('Belum ada respons kuesioner pada periode ini.')
    ));
@endphp

<x-filament-widgets::widget class="fi-wi-chart">
    <style>
        .rse-sc-root {
            --rse-surface: var(--rse-slate-surface, #ffffff);
            --rse-surface-muted: var(--rse-slate-muted, #f8fafc);
            --rse-border: var(--rse-slate-border, #cbd5e1);
            --rse-divider: var(--rse-slate-divider, #e2e8f0);
            --rse-text: var(--rse-slate-text, #0f172a);
            --rse-text-secondary: var(--rse-slate-text-secondary, #475569);
            --rse-accent: var(--rse-brand-600, #095988);
            --rse-accent-text: #ffffff;
            --rse-link: var(--rse-brand-600, #095988);
            --rse-focus: var(--rse-brand-600, #095988);

            background-color: var(--rse-surface);
            border: 1px solid var(--rse-border);
            border-radius: 0.75rem;
            padding: 1rem;
            color: var(--rse-text);
            font-variant-numeric: tabular-nums;
        }

        @media (min-width: 768px) {
            .rse-sc-root {
                padding: 1.25rem 1.375rem;
            }
        }

        .dark .rse-sc-root {
            --rse-surface: var(--rse-slate-surface, #0f172a);
            --rse-surface-muted: var(--rse-slate-muted, #1e293b);
            --rse-border: var(--rse-slate-border, #334155);
            --rse-divider: var(--rse-slate-divider, #233044);
            --rse-text: var(--rse-slate-text, #f8fafc);
            --rse-text-secondary: var(--rse-slate-text-secondary, #cbd5e1);
            --rse-accent: var(--rse-brand-400, #1997e6);
            --rse-accent-text: #0b0f19;
            --rse-link: var(--rse-brand-300, #89c9ea);
            --rse-focus: var(--rse-brand-400, #1997e6);
        }

        .rse-sc-head {
            display: flex;
            flex-wrap: wrap;
            align-items: flex-start;
            justify-content: space-between;
            gap: 0.75rem 1rem;
            margin-bottom: 0.875rem;
        }

        .rse-sc-title {
            margin: 0;
            font-size: 1.0625rem;
            font-weight: 700;
            color: var(--rse-text);
        }

        .rse-sc-desc {
            margin: 0.25rem 0 0;
            font-size: 0.8125rem;
            color: var(--rse-text-secondary);
            line-height: 1.45;
        }

        .rse-sc-head-actions {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.5rem;
        }

        .rse-sc-btn-secondary {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 44px;
            padding: 0.5rem 0.875rem;
            border-radius: 0.5rem;
            border: 1px solid var(--rse-border);
            background-color: transparent;
            color: var(--rse-text);
            font-size: 0.8125rem;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            transition: background-color 150ms ease, border-color 150ms ease;
        }

        .rse-sc-btn-secondary:hover {
            background-color: var(--rse-surface-muted);
            border-color: var(--rse-link);
        }

        .rse-sc-btn-secondary:active {
            background-color: var(--rse-surface-muted);
            transform: translateY(1px);
        }

        .rse-sc-btn-secondary:disabled {
            opacity: 0.55;
            cursor: not-allowed;
        }

        .rse-sc-controls {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem 1rem;
            padding-bottom: 0.875rem;
            margin-bottom: 0.875rem;
            border-bottom: 1px solid var(--rse-divider);
        }

        .rse-sc-group {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.375rem;
        }

        .rse-sc-seg-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 44px;
            padding: 0.4375rem 0.875rem;
            border-radius: 0.5rem;
            border: 1px solid var(--rse-border);
            background-color: transparent;
            color: var(--rse-text-secondary);
            font-size: 0.8125rem;
            font-weight: 600;
            cursor: pointer;
            transition: background-color 150ms ease, border-color 150ms ease, color 150ms ease;
        }

        .rse-sc-seg-btn:hover {
            color: var(--rse-text);
            background-color: var(--rse-surface-muted);
        }

        .rse-sc-seg-btn:active {
            transform: translateY(1px);
        }

        .rse-sc-seg-btn:disabled {
            opacity: 0.55;
            cursor: not-allowed;
        }

        .rse-sc-seg-btn[aria-pressed="true"] {
            border-color: var(--rse-link);
            color: var(--rse-link);
            background-color: var(--rse-surface-muted);
        }

        .rse-sc-seg-btn--primary[aria-pressed="true"] {
            border-color: var(--rse-accent);
            background-color: var(--rse-accent);
            color: var(--rse-accent-text);
        }

        .rse-sc-btn-secondary:focus-visible,
        .rse-sc-seg-btn:focus-visible {
            outline: 2px solid var(--rse-focus);
            outline-offset: 2px;
        }

        .rse-sc-summary {
            display: flex;
            flex-wrap: wrap;
            align-items: baseline;
            justify-content: space-between;
            gap: 0.75rem 1.5rem;
            margin-bottom: 1rem;
        }

        .rse-sc-metrics {
            display: flex;
            flex-wrap: wrap;
            gap: 0.75rem 1.5rem;
        }

        .rse-sc-metric {
            display: flex;
            flex-direction: column;
            gap: 0.125rem;
        }

        .rse-sc-metric-label {
            font-size: 0.75rem;
            color: var(--rse-text-secondary);
        }

        .rse-sc-metric-val {
            font-size: 1.0625rem;
            font-weight: 700;
            color: var(--rse-text);
            line-height: 1.2;
        }

        .rse-sc-meta {
            font-size: 0.75rem;
            color: var(--rse-text-secondary);
        }

        .rse-sc-canvas-wrap {
            position: relative;
            width: 100%;
            height: {{ $maxHeight }};
        }

        .rse-sc-empty {
            padding: 1.5rem 1.25rem;
            border-radius: 0.5rem;
            border: 1px dashed var(--rse-border);
            background-color: var(--rse-surface-muted);
        }

        .rse-sc-empty-title {
            margin: 0;
            font-size: 0.875rem;
            font-weight: 600;
            color: var(--rse-text);
        }

        .rse-sc-empty-body {
            margin: 0.25rem 0 0;
            font-size: 0.8125rem;
            color: var(--rse-text-secondary);
            line-height: 1.45;
        }

        @media (prefers-reduced-motion: reduce) {
            .rse-sc-btn-secondary,
            .rse-sc-seg-btn {
                transition: none;
            }

            .rse-sc-btn-secondary:active,
            .rse-sc-seg-btn:active {
                transform: none;
            }
        }
    </style>

    <section
        class="rse-sc-root"
        data-rse-satisfaction-chart="{{ $context }}"
        @if ($pollingInterval)
            wire:poll.{{ $pollingInterval }}="updateChartData"
        @endif
    >
        <div class="rse-sc-head">
            <div>
                <h2 class="rse-sc-title">{{ $heading }}</h2>
                @if (filled($description))
                    <p class="rse-sc-desc">{{ $description }}</p>
                @endif
            </div>
            <div class="rse-sc-head-actions">
                <button
                    type="button"
                    wire:click="refreshNow"
                    wire:loading.attr="disabled"
                    wire:target="refreshNow"
                    class="rse-sc-btn-secondary"
                    data-rse-chart-refresh
                >
                    {{ __('Segarkan') }}
                </button>
                @if ($fullAnalyticsUrl)
                    <a href="{{ $fullAnalyticsUrl }}" class="rse-sc-btn-secondary" data-rse-chart-full-link>
                        {{ __('Analitik Lengkap') }}
                    </a>
                @endif
            </div>
        </div>

        <div class="rse-sc-controls">
            <div class="rse-sc-group" role="group" aria-label="{{ __('Periode Grafik') }}">
                @foreach ($periodOptions as $periodKey => $periodLabel)
                    <button
                        type="button"
                        wire:click="setPeriod('{{ $periodKey }}')"
                        aria-pressed="{{ $this->period === $periodKey ? 'true' : 'false' }}"
                        class="rse-sc-seg-btn rse-sc-seg-btn--primary"
                        data-rse-chart-period="{{ $periodKey }}"
                    >
                        {{ $periodLabel }}
                    </button>
                @endforeach
            </div>

            @if ($supportsUnitFilter)
                <div class="rse-sc-group" role="group" aria-label="{{ __('Filter Unit Layanan') }}">
                    @foreach ($unitOptions as $unitKey => $unitLabel)
                        <button
                            type="button"
                            wire:click="setUnit('{{ $unitKey }}')"
                            aria-pressed="{{ $this->unit === $unitKey ? 'true' : 'false' }}"
                            class="rse-sc-seg-btn"
                            data-rse-chart-unit="{{ $unitKey }}"
                        >
                            {{ $unitLabel }}
                        </button>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="rse-sc-summary">
            <div class="rse-sc-metrics">
                <div class="rse-sc-metric">
                    <span class="rse-sc-metric-label">{{ __('Skor Positif') }}</span>
                    <span class="rse-sc-metric-val">
                        {{ $summary['overall_percent'] !== null ? $summary['overall_percent'].'%' : '-' }}
                    </span>
                </div>
                <div class="rse-sc-metric">
                    <span class="rse-sc-metric-label">{{ __('Total Respons') }}</span>
                    <span class="rse-sc-metric-val">{{ $summary['total_responses'] }}</span>
                </div>
                @if ($supportsUnitFilter && ! $isSingleUnit)
                    @foreach ($seriesList as $unitItem)
                        <div class="rse-sc-metric">
                            <span class="rse-sc-metric-label">{{ $unitItem['label'] }}</span>
                            <span class="rse-sc-metric-val">
                                {{ $unitItem['average_percent'] !== null ? $unitItem['average_percent'].'%' : '-' }}
                            </span>
                        </div>
                    @endforeach
                @endif
            </div>
            <div class="rse-sc-meta">
                {{ $summary['period_label'] }} · {{ __('Pembaruan otomatis :time', ['time' => $summary['updated_at_label']]) }}
            </div>
        </div>

        @if ($isEmpty)
            <div class="rse-sc-empty" data-rse-chart-empty>
                <p class="rse-sc-empty-title">{{ __('Belum ada respons kuesioner pada periode ini.') }}</p>
                <p class="rse-sc-empty-body">
                    {{ __('Grafik akan terisi otomatis begitu pasien mengirimkan survei kepuasan melalui situs web atau kode QR.') }}
                </p>
            </div>
        @else
            <div wire:key="rse-sat-chart-{{ $canvasModeKey }}" class="rse-sc-canvas-wrap">
                <div
                    x-load
                    x-load-src="{{ FilamentAsset::getAlpineComponentSrc('chart', 'filament/widgets') }}"
                    wire:ignore
                    data-chart-type="{{ $type }}"
                    x-data="chart({
                        cachedData: @js($this->getCachedData()),
                        options: @js($this->getOptions()),
                        type: @js($type),
                    })"
                    {{
                        (new FilamentComponentAttributeBag)
                            ->color(ChartWidgetComponent::class, 'primary')
                            ->class([
                                'fi-wi-chart-frame',
                                'fi-wi-chart-canvas-ctn',
                                'fi-wi-chart-frame-no-aspect-ratio',
                            ])
                    }}
                    style="width: 100%; height: 100%;"
                >
                    <canvas
                        x-ref="canvas"
                        role="img"
                        aria-label="{{ $chartAccessibleLabel }}"
                        style="width: 100%; height: 100%; max-height: {{ $maxHeight }};"
                    ></canvas>

                    <span aria-hidden="true" x-ref="backgroundColorElement" class="fi-wi-chart-bg-color"></span>
                    <span aria-hidden="true" x-ref="borderColorElement" class="fi-wi-chart-border-color"></span>
                    <span aria-hidden="true" x-ref="gridColorElement" class="fi-wi-chart-grid-color"></span>
                    <span aria-hidden="true" x-ref="textColorElement" class="fi-wi-chart-text-color"></span>
                    <span aria-hidden="true" x-ref="tooltipBackgroundColorElement" class="fi-wi-chart-tooltip-bg-color"></span>
                    <span aria-hidden="true" x-ref="tooltipTextColorElement" class="fi-wi-chart-tooltip-text-color"></span>
                    <span aria-hidden="true" x-ref="tooltipBorderColorElement" class="fi-wi-chart-tooltip-border-color"></span>
                </div>
            </div>
        @endif
    </section>
</x-filament-widgets::widget>
