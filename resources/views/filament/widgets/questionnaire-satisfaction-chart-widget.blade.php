@php
    use Filament\Support\Facades\FilamentAsset;
    use Filament\Support\View\ComponentAttributeBag as FilamentComponentAttributeBag;
    use Filament\Widgets\View\Components\ChartWidgetComponent;

    $heading = $this->getHeading();
    $description = $this->getDescription();
    $type = $this->getType();
    $maxHeight = $this->getMaxHeight() ?? '232px';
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
            : __('Belum ada respons kuesioner pada periode ini')
    ));
    $activeQrUnit = null;
    if (is_array($qrModalData)) {
        foreach ($qrModalData['units'] as $unitCandidate) {
            if ($unitCandidate['key'] === $this->qrUnit) {
                $activeQrUnit = $unitCandidate;
                break;
            }
        }
        $activeQrUnit ??= $qrModalData['units'][0] ?? null;
    }
@endphp

<x-filament-widgets::widget class="fi-wi-chart" style="height: 100%;">
    <style>
        .rse-sc-root {
            display: flex;
            flex-direction: column;
            height: 100%;
            background-color: var(--rse-slate-surface);
            border: 1px solid var(--rse-slate-border);
            border-radius: 16px;
            padding: 20px 22px;
            color: var(--rse-slate-text);
            font-variant-numeric: tabular-nums;
        }

        .rse-sc-head {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px 14px;
            margin-bottom: 16px;
        }

        .rse-sc-title-wrap {
            min-width: 0;
        }

        .rse-sc-title {
            margin: 0;
            font-size: 1rem;
            font-weight: 700;
            line-height: 1.3;
            color: var(--rse-slate-text);
        }

        .rse-sc-desc {
            margin: 4px 0 0;
            font-size: 0.8125rem;
            color: var(--rse-slate-text-secondary);
            line-height: 1.45;
        }

        .rse-sc-controls-wrap {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
        }

        .rse-sc-seg-track {
            display: inline-flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 2px;
            padding: 3px;
            border-radius: 10px;
            background-color: var(--rse-page-bg);
            border: 1px solid var(--rse-slate-border);
        }

        .rse-sc-seg-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 44px;
            padding: 4px 9px;
            border-radius: 7px;
            border: 1px solid transparent;
            background-color: transparent;
            color: var(--rse-slate-text-secondary);
            font-size: 0.75rem;
            font-weight: 600;
            line-height: 1.15;
            white-space: nowrap;
            transition: background-color 150ms ease, border-color 150ms ease, color 150ms ease;
        }

        .rse-sc-seg-btn:hover {
            color: var(--rse-slate-text);
            background-color: var(--rse-slate-muted);
        }

        .rse-sc-seg-btn[aria-pressed="true"] {
            background-color: var(--rse-slate-surface);
            border-color: var(--rse-input-border);
            color: var(--rse-brand-link-teal);
        }

        .dark .rse-sc-seg-btn[aria-pressed="true"] {
            background-color: #16233a;
            border-color: var(--rse-input-border);
            color: var(--rse-slate-text);
        }

        .rse-sc-seg-btn:focus-visible,
        .rse-sc-btn-secondary:focus-visible,
        .rse-qr-close-btn:focus-visible,
        .rse-qr-tab-btn:focus-visible {
            outline: 2px solid var(--rse-brand-focus);
            outline-offset: 2px;
        }

        .rse-sc-metrics-row {
            display: flex;
            flex-wrap: wrap;
            align-items: baseline;
            justify-content: space-between;
            gap: 10px 20px;
            margin-bottom: 16px;
        }

        .rse-sc-metrics {
            display: flex;
            flex-wrap: wrap;
            gap: 10px 22px;
        }

        .rse-sc-metric {
            display: flex;
            flex-direction: column;
            gap: 3px;
            min-width: 68px;
        }

        .rse-sc-metric-label {
            font-size: 0.75rem;
            font-weight: 500;
            color: var(--rse-slate-text-secondary);
        }

        .rse-sc-metric-val {
            font-size: 1.125rem;
            font-weight: 800;
            color: var(--rse-slate-text);
            line-height: 1.2;
        }

        .rse-sc-metric-val--muted {
            color: var(--rse-slate-text-muted);
            font-weight: 600;
        }

        .rse-sc-meta {
            font-size: 0.75rem;
            color: var(--rse-slate-text-secondary);
        }

        .rse-sc-body {
            flex: 1 1 auto;
            display: flex;
            flex-direction: column;
        }

        .rse-sc-canvas-wrap {
            position: relative;
            width: 100%;
            height: {{ $maxHeight }};
        }

        .rse-sc-empty {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            min-height: 232px;
            flex: 1 1 auto;
            padding: 24px 20px;
            border-radius: 12px;
            border: 1px dashed var(--rse-input-border);
            background-color: var(--rse-slate-muted);
        }

        .dark .rse-sc-empty {
            background-color: var(--rse-page-bg);
        }

        .rse-sc-empty-svg {
            margin-bottom: 12px;
            color: var(--rse-slate-text-muted);
        }

        .rse-sc-empty-title {
            margin: 0;
            font-size: 0.875rem;
            font-weight: 700;
            color: var(--rse-slate-text);
        }

        .rse-sc-empty-body {
            margin: 6px 0 0;
            max-width: 440px;
            font-size: 0.8125rem;
            color: var(--rse-slate-text-secondary);
            line-height: 1.45;
        }

        .rse-sc-qr-trigger {
            margin-top: 16px;
        }

        .rse-sc-skeleton {
            min-height: 232px;
            width: 100%;
            border-radius: 12px;
        }

        /* Survey QR Modal */
        .rse-qr-backdrop {
            position: fixed;
            inset: 0;
            z-index: 60;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 16px;
            background-color: rgba(5, 10, 20, 0.72);
        }

        .rse-qr-modal {
            width: 100%;
            max-width: 520px;
            max-height: min(88vh, 680px);
            display: flex;
            flex-direction: column;
            border-radius: 16px;
            border: 1px solid var(--rse-slate-border);
            background-color: var(--rse-slate-surface);
            color: var(--rse-slate-text);
            overflow: hidden;
        }

        .rse-qr-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 16px 20px;
            border-bottom: 1px solid var(--rse-slate-divider);
        }

        .rse-qr-close-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 44px;
            min-height: 44px;
            border-radius: 10px;
            border: 1px solid var(--rse-input-border);
            background: transparent;
            color: var(--rse-slate-text);
            font-size: 1.125rem;
            line-height: 1;
        }

        .rse-qr-close-btn:hover {
            background-color: var(--rse-slate-muted);
        }

        .rse-qr-body {
            padding: 18px 20px 20px;
            overflow-y: auto;
            display: flex;
            flex-direction: column;
            gap: 16px;
        }

        .rse-qr-tabs {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }

        .rse-qr-tab-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 44px;
            padding: 0 14px;
            border-radius: 10px;
            border: 1px solid var(--rse-input-border);
            background: transparent;
            color: var(--rse-slate-text-secondary);
            font-size: 0.8125rem;
            font-weight: 600;
        }

        .rse-qr-tab-btn[aria-pressed="true"] {
            border-color: var(--rse-brand-accent);
            background-color: var(--rse-brand-accent);
            color: var(--rse-brand-accent-text);
        }

        .rse-qr-frame {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 12px;
            padding: 18px;
            border-radius: 14px;
            border: 1px solid var(--rse-slate-border);
            background-color: var(--rse-page-bg);
        }

        .rse-qr-canvas-box {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 14px;
            border-radius: 12px;
            background-color: #ffffff;
        }

        .rse-qr-url-box {
            width: 100%;
            padding: 10px 12px;
            border-radius: 10px;
            border: 1px solid var(--rse-input-border);
            background-color: var(--rse-slate-surface);
            color: var(--rse-slate-text-secondary);
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 0.75rem;
            word-break: break-all;
        }

        .rse-qr-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            justify-content: center;
        }

        .rse-qr-notice {
            padding: 14px 16px;
            border-radius: 12px;
            border: 1px solid var(--rse-warning-border);
            background-color: var(--rse-warning-bg);
            color: var(--rse-slate-text);
            font-size: 0.8125rem;
            line-height: 1.5;
        }

        @media (prefers-reduced-motion: reduce) {
            .rse-sc-seg-btn,
            .rse-qr-tab-btn {
                transition: none;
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
            <div class="rse-sc-title-wrap">
                <h2 class="rse-sc-title">{{ $heading }}</h2>
                @if (filled($description))
                    <p class="rse-sc-desc">{{ $description }}</p>
                @endif
            </div>

            <div class="rse-sc-controls-wrap">
                <div class="rse-sc-seg-track" role="group" aria-label="{{ __('Periode Grafik') }}">
                    @foreach ($periodOptions as $periodKey => $periodLabel)
                        <button
                            type="button"
                            wire:click="setPeriod('{{ $periodKey }}')"
                            aria-pressed="{{ $this->period === $periodKey ? 'true' : 'false' }}"
                            class="rse-sc-seg-btn"
                            data-rse-chart-period="{{ $periodKey }}"
                        >
                            {{ $periodLabel }}
                        </button>
                    @endforeach
                </div>

                @if ($supportsUnitFilter)
                    <div class="rse-sc-seg-track" role="group" aria-label="{{ __('Filter Unit Layanan') }}">
                        @foreach ($unitOptions as $unitKey => $unitLabel)
                            <button
                                type="button"
                                wire:click="setUnit('{{ $unitKey }}')"
                                aria-pressed="{{ $this->unit === $unitKey ? 'true' : 'false' }}"
                                class="rse-sc-seg-btn"
                                data-rse-chart-unit="{{ $unitKey }}"
                            >
                                {{ ($context === 'dashboard' && $unitKey === 'all') ? __('Semua') : $unitLabel }}
                            </button>
                        @endforeach
                    </div>
                @endif

                @if ($showHeaderRefreshButton)
                    <button
                        type="button"
                        wire:click="refreshNow"
                        wire:loading.attr="disabled"
                        wire:target="refreshNow"
                        class="rse-btn-secondary"
                        data-rse-chart-refresh
                    >
                        {{ __('Segarkan') }}
                    </button>
                @endif

                @if ($fullAnalyticsUrl)
                    <a href="{{ $fullAnalyticsUrl }}" class="rse-btn-secondary" data-rse-chart-full-link>
                        {{ __('Analitik Lengkap') }}
                    </a>
                @endif
            </div>
        </div>

        <div class="rse-sc-metrics-row">
            <div class="rse-sc-metrics">
                <div class="rse-sc-metric">
                    <span class="rse-sc-metric-label">{{ __('Skor Positif') }}</span>
                    <span class="rse-sc-metric-val {{ $summary['overall_percent'] === null ? 'rse-sc-metric-val--muted' : '' }}">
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
                            <span class="rse-sc-metric-val {{ $unitItem['average_percent'] === null ? 'rse-sc-metric-val--muted' : '' }}">
                                {{ $unitItem['average_percent'] !== null ? $unitItem['average_percent'].'%' : '-' }}
                            </span>
                        </div>
                    @endforeach
                @endif
            </div>

            @if ($context === 'resource')
                <div class="rse-sc-meta">
                    {{ $summary['period_label'] }} · {{ __('Pembaruan otomatis :time', ['time' => $summary['updated_at_label']]) }}
                </div>
            @endif
        </div>

        <div class="rse-sc-body">
            <div
                wire:loading.block
                wire:target="setPeriod,setUnit,refreshNow,handleDashboardRefresh"
                class="rse-skeleton rse-sc-skeleton"
                aria-hidden="true"
            ></div>

            <div
                wire:loading.remove
                wire:target="setPeriod,setUnit,refreshNow,handleDashboardRefresh"
                style="display: flex; flex-direction: column; flex: 1 1 auto;"
            >
                @if ($isEmpty)
                    <div class="rse-sc-empty" data-rse-chart-empty>
                        <svg
                            class="rse-sc-empty-svg"
                            width="184"
                            height="44"
                            viewBox="0 0 184 44"
                            fill="none"
                            aria-hidden="true"
                        >
                            <line x1="0" y1="10" x2="184" y2="10" stroke="currentColor" stroke-opacity="0.18" stroke-width="1" />
                            <line x1="0" y1="22" x2="184" y2="22" stroke="currentColor" stroke-opacity="0.18" stroke-width="1" />
                            <line x1="0" y1="34" x2="184" y2="34" stroke="currentColor" stroke-opacity="0.18" stroke-width="1" />
                            <path
                                d="M4 34 L36 28 L70 30 L106 20 L142 18 L180 8"
                                stroke="currentColor"
                                stroke-opacity="0.65"
                                stroke-width="1.75"
                                stroke-dasharray="4 4"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                            />
                        </svg>

                        <p class="rse-sc-empty-title">{{ __('Belum ada respons kuesioner pada periode ini') }}</p>
                        <p class="rse-sc-empty-body">
                            {{ __('Grafik terisi otomatis saat pasien mengisi survei lewat situs web atau QR Code.') }}
                        </p>

                        @if ($showQrCta)
                            <button
                                type="button"
                                wire:click="openQrModal"
                                class="rse-btn-secondary rse-sc-qr-trigger"
                                data-rse-open-qr-modal
                            >
                                {{ __('Lihat QR Code Survei') }}
                            </button>
                        @endif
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
            </div>
        </div>

        @if ($showQrModal && is_array($qrModalData))
            <div
                class="rse-qr-backdrop"
                role="dialog"
                aria-modal="true"
                aria-labelledby="rse-qr-modal-title"
                x-data="{
                    copied: false,
                    copyUrl(text) {
                        if (!text) return;
                        if (navigator.clipboard && navigator.clipboard.writeText) {
                            navigator.clipboard.writeText(text).then(() => {
                                this.copied = true;
                                setTimeout(() => { this.copied = false; }, 2000);
                            });
                        }
                    }
                }"
                x-on:keydown.escape.window="$wire.closeQrModal()"
                x-on:click.self="$wire.closeQrModal()"
                data-rse-survey-qr-modal
            >
                <div class="rse-qr-modal">
                    <div class="rse-qr-head">
                        <h3 id="rse-qr-modal-title" class="rse-sc-title">
                            {{ __('QR Code Survei Kepuasan Pasien') }}
                        </h3>
                        <button
                            type="button"
                            wire:click="closeQrModal"
                            class="rse-qr-close-btn"
                            aria-label="{{ __('Tutup') }}"
                        >
                            &times;
                        </button>
                    </div>

                    <div class="rse-qr-body">
                        <div class="rse-qr-tabs" role="group" aria-label="{{ __('Pilih Unit Layanan') }}">
                            @foreach ($qrModalData['units'] as $unitEntry)
                                <button
                                    type="button"
                                    wire:click="selectQrUnit('{{ $unitEntry['key'] }}')"
                                    aria-pressed="{{ ($activeQrUnit['key'] ?? '') === $unitEntry['key'] ? 'true' : 'false' }}"
                                    class="rse-qr-tab-btn"
                                    data-rse-qr-unit="{{ $unitEntry['key'] }}"
                                >
                                    {{ $unitEntry['label'] }}
                                </button>
                            @endforeach
                        </div>

                        @if ($activeQrUnit !== null)
                            @if ($qrModalData['is_configured'] && $activeQrUnit['qr_preview_data_uri'])
                                <div class="rse-qr-frame">
                                    <div class="rse-qr-canvas-box">
                                        <img
                                            src="{{ $activeQrUnit['qr_preview_data_uri'] }}"
                                            alt="{{ __('QR Code Survei :unit', ['unit' => $activeQrUnit['label']]) }}"
                                            width="200"
                                            height="200"
                                            style="display: block; width: 200px; height: 200px;"
                                        />
                                    </div>

                                    <div class="rse-qr-url-box">{{ $activeQrUnit['qr_url'] }}</div>

                                    <div class="rse-qr-actions">
                                        <button
                                            type="button"
                                            class="rse-btn-secondary"
                                            x-on:click="copyUrl(@js($activeQrUnit['qr_url']))"
                                        >
                                            <span x-show="!copied">{{ __('Salin Tautan') }}</span>
                                            <span x-show="copied" x-cloak>{{ __('Tautan Disalin') }}</span>
                                        </button>

                                        <button
                                            type="button"
                                            wire:click="downloadQrPng('{{ $activeQrUnit['key'] }}')"
                                            class="rse-btn-primary"
                                        >
                                            {{ __('Unduh PNG') }}
                                        </button>

                                        <button
                                            type="button"
                                            wire:click="downloadQrSvg('{{ $activeQrUnit['key'] }}')"
                                            class="rse-btn-secondary"
                                        >
                                            {{ __('Unduh SVG') }}
                                        </button>
                                    </div>
                                </div>
                            @else
                                <div class="rse-qr-notice" data-rse-qr-unconfigured>
                                    <strong>{{ __('Domain website publik belum dikonfigurasi.') }}</strong>
                                    <p style="margin: 6px 0 0;">
                                        {{ __('Alamat website publik belum diaktifkan. Hubungi Tim IT agar tautan dan QR Code siap cetak dapat dibuat otomatis.') }}
                                    </p>
                                    <p style="margin: 8px 0 0; font-family: ui-monospace, monospace; font-size: 0.75rem;">
                                        {{ __('Jalur survei unit') }}: {{ $activeQrUnit['relative_path'] }}?source=qr_barcode
                                    </p>
                                </div>
                            @endif
                        @endif
                    </div>
                </div>
            </div>
        @endif
    </section>
</x-filament-widgets::widget>
