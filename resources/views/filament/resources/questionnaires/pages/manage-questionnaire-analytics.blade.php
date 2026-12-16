@php
    use App\Filament\Resources\Questionnaires\QuestionnaireResource;
    use App\Models\QuestionnaireResponse;

    $summary = $report['summary'];
    $months = $report['months'];
    $units = $report['units'];
    $demographics = $report['demographics'];
@endphp

<x-filament-panels::page>
    <style>
        .rse-ma-root {
            display: flex;
            flex-direction: column;
            gap: 18px;
            color: var(--rse-slate-text);
            font-variant-numeric: tabular-nums;
            min-width: 0;
        }

        .rse-ma-card {
            background-color: var(--rse-slate-surface);
            border: 1px solid var(--rse-slate-border);
            border-radius: 16px;
            padding: 18px 20px;
            min-width: 0;
        }

        .rse-ma-toolbar {
            display: flex;
            flex-wrap: wrap;
            align-items: flex-end;
            gap: 12px 16px;
        }

        .rse-ma-field {
            display: flex;
            flex-direction: column;
            gap: 6px;
            min-width: 148px;
            flex: 1 1 160px;
        }

        .rse-ma-field--toggle {
            flex: 1 1 240px;
            justify-content: flex-end;
        }

        .rse-ma-label {
            font-size: 0.75rem;
            font-weight: 600;
            color: var(--rse-slate-text-secondary);
        }

        .rse-ma-select,
        .rse-ma-input {
            min-height: 44px;
            padding: 8px 12px;
            border-radius: 10px;
            border: 1px solid var(--rse-input-border);
            background-color: var(--rse-page-bg);
            color: var(--rse-slate-text);
            font-size: 0.875rem;
            line-height: 1.3;
            width: 100%;
        }

        .rse-ma-select:focus-visible,
        .rse-ma-input:focus-visible,
        .rse-ma-tab-btn:focus-visible,
        .rse-ma-checkbox-label input:focus-visible {
            outline: 2px solid var(--rse-brand-focus);
            outline-offset: 2px;
        }

        .rse-ma-checkbox-label {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            min-height: 44px;
            padding: 6px 12px;
            border-radius: 10px;
            border: 1px solid var(--rse-slate-border);
            background-color: var(--rse-page-bg);
            color: var(--rse-slate-text);
            font-size: 0.8125rem;
            font-weight: 500;
            cursor: pointer;
        }

        .rse-ma-checkbox-label input[type="checkbox"] {
            width: 18px;
            height: 18px;
            accent-color: var(--rse-brand-accent);
            flex-shrink: 0;
        }

        .rse-ma-kpis {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(190px, 1fr));
            gap: 12px;
        }

        .rse-ma-kpi {
            background-color: var(--rse-slate-surface);
            border: 1px solid var(--rse-slate-border);
            border-radius: 14px;
            padding: 14px 16px;
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .rse-ma-kpi-label {
            font-size: 0.75rem;
            font-weight: 600;
            color: var(--rse-slate-text-secondary);
        }

        .rse-ma-kpi-value {
            font-size: 1.375rem;
            font-weight: 800;
            color: var(--rse-slate-text);
            line-height: 1.2;
        }

        .rse-ma-kpi-sub {
            font-size: 0.75rem;
            color: var(--rse-slate-text-secondary);
            line-height: 1.4;
        }

        .rse-ma-tablist {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            padding: 4px;
            border-radius: 12px;
            background-color: var(--rse-slate-surface);
            border: 1px solid var(--rse-slate-border);
        }

        .rse-ma-tab-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 44px;
            padding: 8px 16px;
            border-radius: 9px;
            border: 1px solid transparent;
            background: transparent;
            color: var(--rse-slate-text-secondary);
            font-size: 0.875rem;
            font-weight: 600;
            transition: background-color 150ms ease, color 150ms ease, border-color 150ms ease;
        }

        .rse-ma-tab-btn:hover {
            color: var(--rse-slate-text);
            background-color: var(--rse-slate-muted);
        }

        .rse-ma-tab-btn[aria-selected="true"] {
            background-color: var(--rse-brand-accent);
            color: var(--rse-brand-accent-text);
            border-color: var(--rse-brand-accent);
        }

        .rse-ma-unit-card {
            background-color: var(--rse-slate-surface);
            border: 1px solid var(--rse-slate-border);
            border-radius: 16px;
            overflow: hidden;
            min-width: 0;
        }

        .rse-ma-unit-head {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 8px 12px;
            padding: 14px 18px;
            border-bottom: 1px solid var(--rse-slate-border);
            background-color: var(--rse-slate-muted);
        }

        .rse-ma-unit-title {
            margin: 0;
            font-size: 0.9375rem;
            font-weight: 700;
            color: var(--rse-slate-text);
        }

        .rse-ma-unit-meta {
            font-size: 0.8125rem;
            color: var(--rse-slate-text-secondary);
        }

        .rse-ma-scroll {
            width: 100%;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }

        .rse-ma-scroll:focus-visible {
            outline: 2px solid var(--rse-brand-focus);
            outline-offset: -2px;
        }

        /* Matriks Bulanan Monokrom Institusional (0 warna kondisional per sel) */
        .rse-ma-table {
            width: 100%;
            min-width: 980px;
            border-collapse: collapse;
            font-size: 0.8125rem;
        }

        .rse-ma-table th,
        .rse-ma-table td {
            padding: 9px 10px;
            border-bottom: 1px solid var(--rse-slate-divider);
            border-right: 1px solid var(--rse-slate-divider);
            vertical-align: middle;
        }

        .rse-ma-table th:last-child,
        .rse-ma-table td:last-child {
            border-right: none;
        }

        .rse-ma-table thead th {
            background-color: var(--rse-slate-muted);
            color: var(--rse-slate-text);
            font-weight: 700;
            text-align: center;
            white-space: nowrap;
        }

        .rse-ma-table thead th:first-child {
            text-align: left;
            min-width: 310px;
        }

        .rse-ma-n-row td {
            background-color: var(--rse-page-bg);
            color: var(--rse-slate-text-secondary);
            font-weight: 700;
            text-align: center;
        }

        .rse-ma-n-row td:first-child {
            text-align: left;
        }

        .rse-ma-dim-row td {
            background-color: var(--rse-slate-muted);
            color: var(--rse-slate-text);
            font-weight: 700;
            font-size: 0.78125rem;
            letter-spacing: 0.01em;
        }

        .rse-ma-num {
            text-align: right;
            white-space: nowrap;
            color: var(--rse-slate-text);
        }

        .rse-ma-empty-cell {
            text-align: center;
            color: var(--rse-slate-text-secondary);
        }

        .rse-ma-avg-row td {
            background-color: var(--rse-slate-muted);
            color: var(--rse-slate-text);
            font-weight: 800;
            border-top: 2px solid var(--rse-slate-border);
        }

        .rse-ma-origin-tag {
            display: inline-block;
            margin-top: 2px;
            padding: 1px 5px;
            border-radius: 999px;
            border: 1px solid var(--rse-input-border);
            font-size: 0.625rem;
            font-weight: 600;
            color: var(--rse-slate-text-secondary);
            background-color: var(--rse-page-bg);
        }

        .rse-ma-footnote {
            padding: 10px 18px;
            font-size: 0.78125rem;
            color: var(--rse-slate-text-secondary);
            border-top: 1px solid var(--rse-slate-divider);
            background-color: var(--rse-page-bg);
        }

        .rse-ma-demo-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 14px;
        }

        .rse-ma-mini-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.8125rem;
        }

        .rse-ma-mini-table th,
        .rse-ma-mini-table td {
            padding: 8px 10px;
            border-bottom: 1px solid var(--rse-slate-divider);
            text-align: left;
        }

        .rse-ma-mini-table th:last-child,
        .rse-ma-mini-table td:last-child {
            text-align: right;
            white-space: nowrap;
        }

        .rse-ma-mini-table th {
            color: var(--rse-slate-text-secondary);
            font-weight: 700;
            font-size: 0.75rem;
        }

        .rse-ma-suggestion-list {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        .rse-ma-suggestion-item {
            padding: 14px 16px;
            border-radius: 12px;
            border: 1px solid var(--rse-slate-border);
            background-color: var(--rse-page-bg);
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .rse-ma-suggestion-meta {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 8px 12px;
            font-size: 0.78125rem;
            color: var(--rse-slate-text-secondary);
        }

        .rse-ma-suggestion-badges {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 6px;
        }

        .rse-ma-chip {
            display: inline-flex;
            align-items: center;
            padding: 2px 8px;
            border-radius: 999px;
            border: 1px solid var(--rse-input-border);
            background-color: var(--rse-slate-surface);
            color: var(--rse-slate-text);
            font-size: 0.75rem;
            font-weight: 600;
        }

        .rse-ma-suggestion-body {
            margin: 0;
            font-size: 0.875rem;
            line-height: 1.55;
            color: var(--rse-slate-text);
            white-space: pre-line;
            word-break: break-word;
        }

        .rse-ma-link {
            display: inline-flex;
            align-items: center;
            min-height: 44px;
            padding: 0 8px;
            color: var(--rse-brand-link-teal);
            font-weight: 600;
            text-decoration: none;
        }

        .rse-ma-link:hover {
            text-decoration: underline;
        }

        .rse-ma-empty {
            text-align: center;
            padding: 36px 20px;
            border-radius: 14px;
            border: 1px dashed var(--rse-input-border);
            background-color: var(--rse-page-bg);
        }

        .rse-ma-empty-title {
            margin: 0 0 6px;
            font-size: 0.9375rem;
            font-weight: 700;
            color: var(--rse-slate-text);
        }

        .rse-ma-empty-sub {
            margin: 0;
            font-size: 0.8125rem;
            color: var(--rse-slate-text-secondary);
        }

        .rse-ma-skeleton {
            min-height: 220px;
            width: 100%;
            border-radius: 14px;
        }

        @media (prefers-reduced-motion: reduce) {
            .rse-ma-tab-btn {
                transition: none;
            }
        }
    </style>

    <div class="rse-ma-root" data-rse-questionnaire-analytics>
        {{-- Filter Toolbar --}}
        <section class="rse-ma-card" aria-label="{{ __('Filter Analisa Bulanan') }}">
            <div class="rse-ma-toolbar">
                <div class="rse-ma-field">
                    <label for="rse-ma-year" class="rse-ma-label">{{ __('Tahun') }}</label>
                    <select id="rse-ma-year" wire:model.live="year" class="rse-ma-select" data-rse-analytics-year>
                        @foreach ($availableYears as $yr)
                            <option value="{{ $yr }}">{{ $yr }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="rse-ma-field">
                    <label for="rse-ma-unit" class="rse-ma-label">{{ __('Unit Layanan') }}</label>
                    <select id="rse-ma-unit" wire:model.live="unit" class="rse-ma-select" data-rse-analytics-unit>
                        @foreach ($unitOptions as $unitKey => $unitLabel)
                            <option value="{{ $unitKey }}">{{ $unitLabel }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="rse-ma-field">
                    <label for="rse-ma-source" class="rse-ma-label">{{ __('Kanal Pengisian') }}</label>
                    <select id="rse-ma-source" wire:model.live="source" class="rse-ma-select" data-rse-analytics-source>
                        @foreach ($sourceOptions as $srcKey => $srcLabel)
                            <option value="{{ $srcKey }}">{{ $srcLabel }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="rse-ma-field rse-ma-field--toggle">
                    <label class="rse-ma-checkbox-label">
                        <input
                            type="checkbox"
                            wire:model.live="includeBaseline"
                            @disabled($source !== 'all')
                            data-rse-analytics-baseline
                        >
                        <span>{{ __('Sertakan baseline historis') }}</span>
                    </label>
                </div>
            </div>
        </section>

        {{-- KPI Summary Cards --}}
        <section class="rse-ma-kpis" aria-label="{{ __('Ringkasan Capaian Tahunan') }}">
            <div class="rse-ma-kpi">
                <span class="rse-ma-kpi-label">{{ __('Total Responden Tercatat') }}</span>
                <span class="rse-ma-kpi-value">{{ number_format((int) $summary['total_respondents']) }}</span>
                <span class="rse-ma-kpi-sub">
                    {{ __('Live sistem: :count responden', ['count' => number_format((int) $summary['total_live_responses'])]) }}
                </span>
            </div>

            <div class="rse-ma-kpi">
                <span class="rse-ma-kpi-label">{{ __('Skor Positif Tahunan') }}</span>
                <span class="rse-ma-kpi-value">
                    {{ $summary['overall_positive_percent'] !== null ? number_format((float) $summary['overall_positive_percent'], 1, ',', '').'%' : '-' }}
                </span>
                <span class="rse-ma-kpi-sub">{{ __('Agregasi tertimbang seluruh unit terlihat') }}</span>
            </div>

            <div class="rse-ma-kpi">
                <span class="rse-ma-kpi-label">{{ __('Rata-rata Likert (Live)') }}</span>
                <span class="rse-ma-kpi-value">
                    {{ ! empty($summary['overall_average_label']) ? $summary['overall_average_label'].' / 4,00' : '-' }}
                </span>
                <span class="rse-ma-kpi-sub">{{ __('Skala 1 s.d. 4 dari respons digital') }}</span>
            </div>

            <div class="rse-ma-kpi">
                <span class="rse-ma-kpi-label">{{ __('Distribusi Kanal (Live)') }}</span>
                <span class="rse-ma-kpi-value">
                    {{ __('QR :qr / Web :web', ['qr' => number_format((int) $summary['by_source']['qr_barcode']), 'web' => number_format((int) $summary['by_source']['web_public'])]) }}
                </span>
                <span class="rse-ma-kpi-sub">
                    @if (! empty($summary['has_baseline_data']))
                        {{ __('Menyertakan baseline historis pada bulan berlabel Baseline') }}
                    @else
                        {{ __('Seluruh angka berasal dari respons live') }}
                    @endif
                </span>
            </div>
        </section>

        {{-- Tabs --}}
        <div class="rse-ma-tablist" role="tablist" aria-label="{{ __('Tampilan Analisa Kuesioner') }}">
            <button
                type="button"
                role="tab"
                id="rse-tab-matrix"
                aria-controls="rse-panel-matrix"
                aria-selected="{{ $activeTab === 'matrix' ? 'true' : 'false' }}"
                wire:click="setActiveTab('matrix')"
                class="rse-ma-tab-btn"
                data-rse-analytics-tab="matrix"
            >
                {{ __('Matriks Bulanan (Jan-Des)') }}
            </button>

            <button
                type="button"
                role="tab"
                id="rse-tab-demographics"
                aria-controls="rse-panel-demographics"
                aria-selected="{{ $activeTab === 'demographics' ? 'true' : 'false' }}"
                wire:click="setActiveTab('demographics')"
                class="rse-ma-tab-btn"
                data-rse-analytics-tab="demographics"
            >
                {{ __('Demografi & Skor Likert (1-4)') }}
            </button>

            <button
                type="button"
                role="tab"
                id="rse-tab-suggestions"
                aria-controls="rse-panel-suggestions"
                aria-selected="{{ $activeTab === 'suggestions' ? 'true' : 'false' }}"
                wire:click="setActiveTab('suggestions')"
                class="rse-ma-tab-btn"
                data-rse-analytics-tab="suggestions"
            >
                {{ __('Tinjauan Saran Pasien') }}
            </button>
        </div>

        {{-- Loading Skeleton --}}
        <div
            wire:loading.block
            wire:target="year,unit,source,includeBaseline,activeTab,setActiveTab,suggestionMonth,suggestionSearch"
            class="rse-skeleton rse-ma-skeleton"
            aria-hidden="true"
        ></div>

        <div
            wire:loading.remove
            wire:target="year,unit,source,includeBaseline,activeTab,setActiveTab,suggestionMonth,suggestionSearch"
            style="display: flex; flex-direction: column; gap: 16px;"
        >
            {{-- Tab 1: Matriks Bulanan (Jan-Des) --}}
            @if ($activeTab === 'matrix')
                <div role="tabpanel" id="rse-panel-matrix" aria-labelledby="rse-tab-matrix" style="display: flex; flex-direction: column; gap: 16px;">
                    @if (! $summary['has_any_data'])
                        <div class="rse-ma-empty" data-rse-analytics-empty>
                            <p class="rse-ma-empty-title">{{ __('Belum ada data kuesioner untuk tahun :year', ['year' => $year]) }}</p>
                            <p class="rse-ma-empty-sub">{{ __('Matriks bulanan terisi otomatis saat respons masuk atau setelah Super Admin mengimpor baseline historis.') }}</p>
                        </div>
                    @endif

                    @foreach ($units as $unitBlock)
                        <section class="rse-ma-unit-card" data-rse-matrix-unit="{{ $unitBlock['key'] }}">
                            <div class="rse-ma-unit-head">
                                <h3 class="rse-ma-unit-title">
                                    {{ $unitBlock['report_header'] }} ({{ $unitBlock['question_count'] }})
                                </h3>
                                <span class="rse-ma-unit-meta">
                                    {{ __('Responden: :count', ['count' => number_format((int) $unitBlock['total_respondents'])]) }}
                                    &middot;
                                    {{ __('Rata-rata Tahunan') }}:
                                    <strong>{{ $unitBlock['annual_average'] !== null ? number_format((float) $unitBlock['annual_average'], 1, ',', '').'%' : '-' }}</strong>
                                </span>
                            </div>

                            <div class="rse-ma-scroll" tabindex="0" role="region" aria-label="{{ $unitBlock['report_header'] }}">
                                <table class="rse-ma-table">
                                    <thead>
                                        <tr>
                                            <th scope="col">PERNYATAAN</th>
                                            @for ($m = 1; $m <= 12; $m++)
                                                <th scope="col">
                                                    <div>{{ $months[$m] }}</div>
                                                    @if (($unitBlock['month_origins'][$m] ?? 'empty') === 'baseline')
                                                        <span class="rse-ma-origin-tag">{{ __('Baseline') }}</span>
                                                    @endif
                                                </th>
                                            @endfor
                                            <th scope="col">RATA-RATA</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr class="rse-ma-n-row">
                                            <td>Jumlah Responden (n)</td>
                                            @for ($m = 1; $m <= 12; $m++)
                                                @php
                                                    $nVal = $unitBlock['month_respondent_counts'][$m] ?? null;
                                                @endphp
                                                <td>{{ $nVal !== null ? number_format((int) $nVal) : '-' }}</td>
                                            @endfor
                                            <td>{{ $unitBlock['total_respondents'] > 0 ? number_format((int) $unitBlock['total_respondents']) : '-' }}</td>
                                        </tr>

                                        @foreach ($unitBlock['dimensions'] as $dimension)
                                            <tr class="rse-ma-dim-row">
                                                <td colspan="14">{{ $dimension['label'] }}</td>
                                            </tr>
                                            @foreach ($dimension['items'] as $item)
                                                <tr>
                                                    <td>{{ $item['number'] }}. {{ $item['statement'] }}</td>
                                                    @for ($m = 1; $m <= 12; $m++)
                                                        @php
                                                            $pct = $item['months'][$m] ?? null;
                                                        @endphp
                                                        @if ($pct !== null)
                                                            <td class="rse-ma-num">{{ number_format((float) $pct, 1, ',', '') }}%</td>
                                                        @else
                                                            <td class="rse-ma-empty-cell">-</td>
                                                        @endif
                                                    @endfor
                                                    @if ($item['annual_percent'] !== null)
                                                        <td class="rse-ma-num"><strong>{{ number_format((float) $item['annual_percent'], 1, ',', '') }}%</strong></td>
                                                    @else
                                                        <td class="rse-ma-empty-cell">-</td>
                                                    @endif
                                                </tr>
                                            @endforeach
                                        @endforeach

                                        <tr class="rse-ma-avg-row">
                                            <td>Rata-rata</td>
                                            @for ($m = 1; $m <= 12; $m++)
                                                @php
                                                    $mAvg = $unitBlock['monthly_averages'][$m] ?? null;
                                                @endphp
                                                @if ($mAvg !== null)
                                                    <td class="rse-ma-num">{{ number_format((float) $mAvg, 1, ',', '') }}%</td>
                                                @else
                                                    <td class="rse-ma-empty-cell">-</td>
                                                @endif
                                            @endfor
                                            @if ($unitBlock['annual_average'] !== null)
                                                <td class="rse-ma-num">{{ number_format((float) $unitBlock['annual_average'], 1, ',', '') }}%</td>
                                            @else
                                                <td class="rse-ma-empty-cell">-</td>
                                            @endif
                                        </tr>
                                    </tbody>
                                </table>
                            </div>

                            @if (! empty($unitBlock['has_baseline_data']))
                                <div class="rse-ma-footnote">
                                    {{ __('Bulan berlabel Baseline bersumber dari impor historis Marketing. Data live pasien otomatis memprioritaskan bulan yang sama tanpa penghitungan ganda.') }}
                                </div>
                            @endif
                        </section>
                    @endforeach
                </div>
            @endif

            {{-- Tab 2: Demografi & Skor Likert (1-4) --}}
            @if ($activeTab === 'demographics')
                <div role="tabpanel" id="rse-panel-demographics" aria-labelledby="rse-tab-demographics" style="display: flex; flex-direction: column; gap: 16px;">
                    @if ((int) $summary['total_live_responses'] === 0)
                        <div class="rse-ma-empty">
                            <p class="rse-ma-empty-title">{{ __('Belum ada respons live pada tahun :year', ['year' => $year]) }}</p>
                            <p class="rse-ma-empty-sub">{{ __('Rincian demografi dan distribusi skala Likert 1-4 hanya dihitung dari respons digital live pasien.') }}</p>
                        </div>
                    @else
                        @php
                            $demoSections = [
                                'payment' => __('Cara bayar'),
                                'age' => __('Kelompok Usia'),
                                'gender' => __('Jenis kelamin'),
                                'source' => __('Kanal Pengisian'),
                            ];
                        @endphp
                        <div class="rse-ma-demo-grid">
                            @foreach ($demoSections as $demoKey => $demoTitle)
                                <section class="rse-ma-card">
                                    <h3 class="rse-ma-unit-title" style="margin-bottom: 10px;">{{ $demoTitle }}</h3>
                                    <table class="rse-ma-mini-table">
                                        <thead>
                                            <tr>
                                                <th scope="col">{{ __('Kategori') }}</th>
                                                <th scope="col">n (%)</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @forelse ($demographics[$demoKey] as $demoRow)
                                                <tr>
                                                    <td>{{ $demoRow['label'] }}</td>
                                                    <td>{{ number_format((int) $demoRow['count']) }} ({{ number_format((float) $demoRow['percent'], 1, ',', '') }}%)</td>
                                                </tr>
                                            @empty
                                                <tr>
                                                    <td colspan="2" class="rse-ma-empty-cell">-</td>
                                                </tr>
                                            @endforelse
                                        </tbody>
                                    </table>
                                </section>
                            @endforeach
                        </div>

                        @foreach ($units as $unitBlock)
                            <section class="rse-ma-unit-card">
                                <div class="rse-ma-unit-head">
                                    <h3 class="rse-ma-unit-title">{{ $unitBlock['label'] }}</h3>
                                    <span class="rse-ma-unit-meta">
                                        {{ __('Live: :count responden', ['count' => number_format((int) $unitBlock['live_respondents'])]) }}
                                        &middot;
                                        {{ __('Rata-rata Likert') }}: <strong>{{ $unitBlock['likert_summary']['average_label'] }} / 4,00</strong>
                                    </span>
                                </div>

                                <div class="rse-ma-scroll" tabindex="0" role="region" aria-label="{{ $unitBlock['label'] }}">
                                    <table class="rse-ma-table" style="min-width: 780px;">
                                        <thead>
                                            <tr>
                                                <th scope="col">{{ __('Pernyataan') }}</th>
                                                <th scope="col">{{ __('Skor 1') }}</th>
                                                <th scope="col">{{ __('Skor 2') }}</th>
                                                <th scope="col">{{ __('Skor 3') }}</th>
                                                <th scope="col">{{ __('Skor 4') }}</th>
                                                <th scope="col">{{ __('Rata-rata') }}</th>
                                                <th scope="col">{{ __('Positif') }}</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($unitBlock['dimensions'] as $dimension)
                                                <tr class="rse-ma-dim-row">
                                                    <td colspan="7">{{ $dimension['label'] }}</td>
                                                </tr>
                                                @foreach ($dimension['items'] as $item)
                                                    @php
                                                        $likert = $item['likert'];
                                                    @endphp
                                                    <tr>
                                                        <td>{{ $item['number'] }}. {{ $item['statement'] }}</td>
                                                        @for ($s = 1; $s <= 4; $s++)
                                                            <td class="rse-ma-num">
                                                                {{ $likert['counts'][$s]['count'] }} ({{ $likert['counts'][$s]['percent'] }}%)
                                                            </td>
                                                        @endfor
                                                        <td class="rse-ma-num"><strong>{{ $likert['average_label'] }}</strong></td>
                                                        <td class="rse-ma-num">
                                                            {{ $likert['positive_percent'] !== null ? $likert['positive_percent'].'%' : '-' }}
                                                        </td>
                                                    </tr>
                                                @endforeach
                                            @endforeach
                                            @php
                                                $uLikert = $unitBlock['likert_summary'];
                                            @endphp
                                            <tr class="rse-ma-avg-row">
                                                <td>{{ __('Total / Rata-rata Unit') }}</td>
                                                @for ($s = 1; $s <= 4; $s++)
                                                    <td class="rse-ma-num">
                                                        {{ $uLikert['counts'][$s]['count'] }} ({{ $uLikert['counts'][$s]['percent'] }}%)
                                                    </td>
                                                @endfor
                                                <td class="rse-ma-num">{{ $uLikert['average_label'] }}</td>
                                                <td class="rse-ma-num">
                                                    {{ $uLikert['positive_percent'] !== null ? $uLikert['positive_percent'].'%' : '-' }}
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </section>
                        @endforeach
                    @endif
                </div>
            @endif

            {{-- Tab 3: Tinjauan Saran Pasien (Eksklusif Panel CMS, nol di PDF/Dasbor) --}}
            @if ($activeTab === 'suggestions')
                <div role="tabpanel" id="rse-panel-suggestions" aria-labelledby="rse-tab-suggestions" style="display: flex; flex-direction: column; gap: 16px;">
                    <section class="rse-ma-card">
                        <div class="rse-ma-toolbar">
                            <div class="rse-ma-field" style="max-width: 220px;">
                                <label for="rse-ma-sugg-month" class="rse-ma-label">{{ __('Bulan') }}</label>
                                <select id="rse-ma-sugg-month" wire:model.live="suggestionMonth" class="rse-ma-select">
                                    <option value="all">{{ __('Semua Bulan') }}</option>
                                    @foreach ($monthOptions as $mNum => $mLabel)
                                        <option value="{{ $mNum }}">{{ $mLabel }} {{ $year }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="rse-ma-field">
                                <label for="rse-ma-sugg-search" class="rse-ma-label">{{ __('Cari Kata Kunci Saran') }}</label>
                                <input
                                    id="rse-ma-sugg-search"
                                    type="search"
                                    wire:model.live.debounce.300ms="suggestionSearch"
                                    placeholder="{{ __('Ketik kata kunci saran pasien...') }}"
                                    class="rse-ma-input"
                                >
                            </div>
                        </div>
                    </section>

                    <section class="rse-ma-card">
                        @if ($suggestionsPaginator && $suggestionsPaginator->count() > 0)
                            <div class="rse-ma-suggestion-list" data-rse-suggestions-list>
                                @foreach ($suggestionsPaginator as $resp)
                                    @php
                                        $unitLabel = QuestionnaireResponse::TYPES[$resp->questionnaire_type] ?? $resp->questionnaire_type;
                                        $srcLabel = $resp->source === 'web_public' ? __('Website') : __('Kode QR');
                                        $posPct = $resp->total_answers_count > 0
                                            ? (int) round(($resp->positive_answers_count / $resp->total_answers_count) * 100)
                                            : null;
                                        $submittedText = ($resp->submitted_at ?? $resp->created_at)?->timezone((string) config('app.timezone', 'Asia/Jakarta'))->format('d M Y H:i').' WIB';
                                    @endphp
                                    <article class="rse-ma-suggestion-item">
                                        <div class="rse-ma-suggestion-meta">
                                            <div class="rse-ma-suggestion-badges">
                                                <span class="rse-ma-chip">{{ $unitLabel }}</span>
                                                <span class="rse-ma-chip">{{ $srcLabel }}</span>
                                                @if ($posPct !== null)
                                                    <span class="rse-ma-chip">{{ __('Skor Positif') }}: {{ $posPct }}%</span>
                                                @endif
                                                <span>{{ $submittedText }}</span>
                                            </div>
                                            <a
                                                href="{{ QuestionnaireResource::getUrl('view', ['record' => $resp]) }}"
                                                class="rse-ma-link"
                                            >
                                                {{ __('Lihat Detail') }}
                                            </a>
                                        </div>
                                        <p class="rse-ma-suggestion-body">{{ $resp->suggestions }}</p>
                                    </article>
                                @endforeach
                            </div>

                            <div style="margin-top: 16px;">
                                {{ $suggestionsPaginator->links() }}
                            </div>
                        @else
                            <div class="rse-ma-empty">
                                <p class="rse-ma-empty-title">{{ __('Belum ada saran pasien sesuai filter aktif') }}</p>
                                <p class="rse-ma-empty-sub">{{ __('Ubah filter bulan, unit layanan, kanal, atau kata kunci pencarian untuk melihat saran lainnya.') }}</p>
                            </div>
                        @endif
                    </section>
                </div>
            @endif
        </div>
    </div>
</x-filament-panels::page>
