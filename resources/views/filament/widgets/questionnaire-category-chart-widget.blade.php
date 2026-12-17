@php
    use Filament\Support\Facades\FilamentAsset;
    use Filament\Support\View\ComponentAttributeBag as FilamentComponentAttributeBag;
    use Filament\Widgets\View\Components\ChartWidgetComponent;

    $heading = $this->getHeading();
    $description = $this->getDescription();
    $type = $this->getType();
    $isEmpty = $this->isEmpty();
    $pollingInterval = $this->getPollingInterval();
    $summary = $activeData['summary'];
    $targetPercent = $activeData['target_percent'];
    $barMode = $viewMode === 'period' ? (string) ($periodBreakdown['bar_mode'] ?? 'combined') : 'dimensions';

    $canvasModeKey = implode('-', [
        $this->viewMode,
        $this->period,
        $this->unit,
        $this->sortOrder,
        $this->dimension,
        (string) $this->dayWeeks,
        (string) $this->dayMonths,
        $this->dayOnlyToday ? 'today' : 'range',
        (string) $this->weekYear,
        (string) $this->weekStartMonth,
        (string) $this->weekEndMonth,
        (string) $this->selectedYear,
        $isEmpty ? 'empty' : 'filled',
        app()->getLocale(),
        $targetPercent === null ? 'notarget' : (string) $targetPercent,
    ]);

    $dateRangeLabel = (string) ($summary['date_range_label'] ?? $summary['period_label']);
    $scopeDurationLabel = (string) ($summary['scope_duration_label'] ?? $summary['period_label']);
    $statusPeriodText = ($this->period === 'day' && $dayOnlyToday)
        ? $dateRangeLabel.' ('.__('Hari ini').')'
        : $dateRangeLabel;
    $thousandsSep = app()->getLocale() === 'en' ? ',' : '.';
    $formattedTotalAnswers = number_format((int) ($summary['total_answers'] ?? 0), 0, ',', $thousandsSep);
    $formattedTotalResponses = number_format((int) $summary['total_responses'], 0, ',', $thousandsSep);

    $chartAccessibleLabel = trim($heading.'. '.$dateRangeLabel.'. '.(
        $summary['overall_percent'] !== null
            ? __('Skor Positif :percent% dari :count respons.', ['percent' => $summary['overall_percent'], 'count' => $summary['total_responses']])
            : __('Belum ada respons kuesioner pada periode ini')
    ));

    $highestItem = $viewMode === 'period' ? ($summary['highest_period'] ?? null) : ($summary['highest_category'] ?? null);
    $lowestItem = $viewMode === 'period' ? ($summary['lowest_period'] ?? null) : ($summary['lowest_category'] ?? null);
    $isLowestBelowTarget = $lowestItem !== null && is_int($targetPercent) && (int) $lowestItem['percent'] < $targetPercent;
    $lowestGap = $isLowestBelowTarget ? ($targetPercent - (int) $lowestItem['percent']) : null;
    $activeUnitsCount = (int) ($summary['active_units_count'] ?? 0);

    $wireTargets = 'setViewMode,setPeriod,setUnit,setSortOrder,applyDayToday,applyDayPreset,dayWeeks,dayMonths,weekYear,weekStartMonth,weekEndMonth,selectedYear,dimension,refreshNow,syncFromTrendFilters,handleTrendRefresh';
@endphp

<x-filament-widgets::widget class="fi-wi-chart" style="height: 100%;">
    <style>
        .rse-cc-root {
            display: flex;
            flex-direction: column;
            gap: 14px;
            height: 100%;
            background-color: var(--rse-slate-surface);
            border: 1px solid var(--rse-slate-border);
            border-radius: 16px;
            padding: 20px 22px;
            color: var(--rse-slate-text);
            font-variant-numeric: tabular-nums;
            min-width: 0;
        }

        /* Tier 1A: Header Bar */
        .rse-cc-header {
            display: flex;
            flex-wrap: wrap;
            align-items: flex-start;
            justify-content: space-between;
            gap: 12px 16px;
        }

        .rse-cc-title-wrap {
            min-width: 0;
            flex: 1 1 280px;
        }

        .rse-cc-title {
            margin: 0;
            font-size: 1rem;
            font-weight: 700;
            line-height: 1.3;
            color: var(--rse-slate-text);
        }

        .rse-cc-desc {
            margin: 4px 0 0;
            font-size: 0.8125rem;
            color: var(--rse-slate-text-secondary);
            line-height: 1.45;
        }

        .rse-cc-header-right {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
        }

        .rse-cc-status-pill {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            min-height: 36px;
            padding: 6px 12px;
            border-radius: 9999px;
            border: 1px solid #a7f3d0;
            background-color: #ecfdf5;
            color: #065f46;
            font-size: 0.75rem;
            font-weight: 600;
            line-height: 1.2;
        }

        .dark .rse-cc-status-pill {
            border-color: #14504b;
            background-color: #0b1a1b;
            color: #5eead4;
        }

        .rse-cc-status-dot {
            width: 7px;
            height: 7px;
            border-radius: 9999px;
            background-color: #14b8a6;
            flex-shrink: 0;
        }

        .rse-cc-refresh-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            min-height: 44px;
            padding: 0 14px;
            border-radius: 10px;
            border: 1px solid var(--rse-input-border);
            background-color: var(--rse-slate-surface);
            color: var(--rse-slate-text);
            font-size: 0.8125rem;
            font-weight: 600;
            transition: background-color 150ms ease, border-color 150ms ease;
        }

        .rse-cc-refresh-btn:hover {
            background-color: var(--rse-slate-muted);
        }

        .rse-cc-refresh-btn:focus-visible,
        .rse-cc-seg-btn:focus-visible,
        .rse-cc-mode-btn:focus-visible,
        .rse-cc-preset-btn:focus-visible,
        .rse-cc-select:focus-visible,
        .rse-cc-scroll:focus-visible {
            outline: 2px solid var(--rse-brand-focus);
            outline-offset: 2px;
        }

        /* Tier 1B: Primary Control Strip */
        .rse-cc-control-strip {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            padding: 6px 8px;
            border-radius: 12px;
            border: 1px solid var(--rse-slate-border);
            background-color: var(--rse-page-bg);
        }

        .rse-cc-control-group {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 6px;
            min-width: 0;
        }

        .rse-cc-seg-track {
            display: inline-flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 2px;
            padding: 3px;
            border-radius: 10px;
            background-color: var(--rse-slate-surface);
            border: 1px solid var(--rse-slate-divider);
            max-width: 100%;
        }

        .dark .rse-cc-seg-track {
            background-color: var(--rse-slate-muted);
            border-color: var(--rse-slate-border);
        }

        .rse-cc-seg-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            min-height: 44px;
            padding: 4px 8.5px;
            border-radius: 8px;
            border: 1px solid transparent;
            background-color: transparent;
            color: var(--rse-slate-text-secondary);
            font-size: 0.75rem;
            font-weight: 600;
            line-height: 1.15;
            white-space: nowrap;
            transition: background-color 150ms ease, border-color 150ms ease, color 150ms ease;
        }

        .rse-cc-seg-btn:hover:not([aria-pressed="true"]) {
            color: var(--rse-slate-text);
            background-color: var(--rse-slate-muted);
        }

        .dark .rse-cc-seg-btn:hover:not([aria-pressed="true"]) {
            background-color: #16233a;
            color: var(--rse-slate-text);
        }

        .rse-cc-seg-btn[aria-pressed="true"],
        .dark .rse-cc-seg-btn[aria-pressed="true"] {
            background-color: var(--rse-brand-accent);
            border-color: var(--rse-brand-accent);
            color: var(--rse-brand-accent-text);
        }

        .rse-cc-seg-btn[aria-pressed="true"]:hover,
        .dark .rse-cc-seg-btn[aria-pressed="true"]:hover {
            background-color: var(--rse-brand-accent-hover);
            border-color: var(--rse-brand-accent-hover);
            color: var(--rse-brand-accent-text);
        }

        .rse-cc-unit-dot {
            width: 7px;
            height: 7px;
            border-radius: 9999px;
            flex-shrink: 0;
        }

        .rse-cc-seg-btn[aria-pressed="true"] .rse-cc-unit-dot {
            box-shadow: 0 0 0 1.5px var(--rse-brand-accent-text);
        }

        /* Secondary Segmented Track (View Mode & Sort) */
        .rse-cc-mode-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 44px;
            padding: 4px 9px;
            border-radius: 8px;
            border: 1px solid transparent;
            background-color: transparent;
            color: var(--rse-slate-text-secondary);
            font-size: 0.75rem;
            font-weight: 600;
            line-height: 1.15;
            white-space: nowrap;
            transition: background-color 150ms ease, border-color 150ms ease, color 150ms ease;
        }

        .rse-cc-mode-btn:hover:not([aria-pressed="true"]) {
            color: var(--rse-slate-text);
            background-color: var(--rse-page-bg);
        }

        .rse-cc-mode-btn[aria-pressed="true"] {
            background-color: var(--rse-slate-surface);
            border-color: var(--rse-slate-border);
            color: #0f766e;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.06);
        }

        .dark .rse-cc-mode-btn[aria-pressed="true"] {
            background-color: #16233a;
            border-color: var(--rse-input-border);
            color: #e8eef7;
            box-shadow: none;
        }

        /* Tier 1C: Adaptive Sub-Filter Strip */
        .rse-cc-subfilter {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px 16px;
            padding: 10px 14px;
            border-radius: 10px;
            border: 1px solid var(--rse-slate-divider);
            background-color: var(--rse-slate-surface);
        }

        .dark .rse-cc-subfilter {
            background-color: var(--rse-slate-muted);
            border-color: var(--rse-slate-border);
        }

        .rse-cc-subfilter-group {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 10px 14px;
            min-width: 0;
        }

        .rse-cc-inline-field {
            display: inline-flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px;
            min-width: 0;
        }

        .rse-cc-field-label {
            font-size: 0.78125rem;
            font-weight: 600;
            color: var(--rse-slate-text-secondary);
            white-space: nowrap;
        }

        .rse-cc-select {
            min-height: 44px;
            padding: 6px 32px 6px 12px;
            border-radius: 9px;
            border: 1px solid var(--rse-slate-border);
            background-color: var(--rse-page-bg);
            color: var(--rse-slate-text);
            font-size: 0.8125rem;
            font-weight: 600;
            max-width: 100%;
        }

        .dark .rse-cc-select {
            border-color: var(--rse-input-border);
            background-color: var(--rse-slate-surface);
        }

        .rse-cc-preset-row {
            display: inline-flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 4px;
        }

        .rse-cc-preset-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 44px;
            min-width: 44px;
            padding: 0 10px;
            border-radius: 8px;
            border: 1px solid var(--rse-slate-border);
            background-color: var(--rse-page-bg);
            color: var(--rse-slate-text-secondary);
            font-size: 0.75rem;
            font-weight: 700;
            transition: background-color 150ms ease, color 150ms ease, border-color 150ms ease;
        }

        .rse-cc-preset-btn[aria-pressed="true"] {
            background-color: var(--rse-brand-accent);
            border-color: var(--rse-brand-accent);
            color: var(--rse-brand-accent-text);
        }

        .rse-cc-year-note {
            display: inline-flex;
            align-items: center;
            min-height: 44px;
            padding: 0 12px;
            border-radius: 9px;
            border: 1px solid var(--rse-slate-divider);
            background-color: var(--rse-page-bg);
            color: var(--rse-slate-text);
            font-size: 0.8125rem;
            font-weight: 600;
        }

        /* Tier 1D: Data Scope & Formula Info Callout */
        .rse-cc-scope-banner {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            padding: 10px 14px;
            border-radius: 10px;
            background-color: var(--rse-page-bg);
            border: 1px solid var(--rse-slate-border);
            border-left: 3.5px solid var(--rse-brand-accent);
            min-width: 0;
        }

        .dark .rse-cc-scope-banner {
            background-color: #0f1a2d;
            border-color: var(--rse-slate-border);
            border-left-color: var(--rse-brand-accent);
        }

        .rse-cc-scope-icon {
            color: var(--rse-brand-link-teal);
            flex-shrink: 0;
            margin-top: 2px;
        }

        .rse-cc-scope-body {
            display: flex;
            flex-direction: column;
            gap: 3px;
            min-width: 0;
        }

        .rse-cc-scope-line1 {
            margin: 0;
            font-size: 0.8125rem;
            font-weight: 600;
            line-height: 1.45;
            color: var(--rse-slate-text);
            word-break: break-word;
        }

        .rse-cc-scope-tag {
            color: var(--rse-brand-link-teal);
            font-weight: 700;
        }

        .rse-cc-scope-line2 {
            margin: 0;
            font-size: 0.75rem;
            font-weight: 500;
            line-height: 1.45;
            color: var(--rse-slate-text-secondary);
            word-break: break-word;
        }

        /* Tier 2: 4 Hierarchical KPI Insight Cards */
        .rse-cc-kpis {
            display: grid;
            grid-template-columns: 1fr;
            gap: 12px;
        }

        @media (min-width: 640px) {
            .rse-cc-kpis {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (min-width: 1280px) {
            .rse-cc-kpis {
                grid-template-columns: minmax(0, 1.1fr) minmax(0, 1.3fr) minmax(0, 0.8fr) minmax(0, 0.8fr);
            }
        }

        .rse-cc-kpi {
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 6px;
            padding: 13px 15px;
            border-radius: 12px;
            border: 1px solid var(--rse-slate-border);
            background-color: var(--rse-slate-surface);
            min-width: 0;
        }

        .rse-cc-kpi--emerald {
            background-color: #ecfdf5;
            border-color: #a7f3d0;
        }

        .dark .rse-cc-kpi--emerald {
            background-color: #0b1a1b;
            border-color: #14504b;
        }

        .rse-cc-kpi--amber {
            background-color: #fffbeb;
            border-color: #fcd34d;
        }

        .dark .rse-cc-kpi--amber {
            background-color: #171409;
            border-color: #4a3512;
        }

        .rse-cc-kpi-top {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 6px;
        }

        .rse-cc-kpi-eyebrow {
            font-size: 0.6875rem;
            font-weight: 700;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            color: var(--rse-slate-text-secondary);
        }

        .rse-cc-kpi--emerald .rse-cc-kpi-eyebrow {
            color: #065f46;
        }

        .dark .rse-cc-kpi--emerald .rse-cc-kpi-eyebrow {
            color: #34d399;
        }

        .rse-cc-kpi--amber .rse-cc-kpi-eyebrow {
            color: #92400e;
        }

        .dark .rse-cc-kpi--amber .rse-cc-kpi-eyebrow {
            color: #fbbf24;
        }

        .rse-cc-kpi-badges {
            display: inline-flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 4px;
        }

        .rse-cc-badge {
            display: inline-flex;
            align-items: center;
            padding: 2px 7px;
            border-radius: 9999px;
            font-size: 0.6875rem;
            font-weight: 700;
            line-height: 1.3;
        }

        .rse-cc-badge--emerald {
            background-color: #d1fae5;
            color: #065f46;
        }

        .dark .rse-cc-badge--emerald {
            background-color: #0f3a3a;
            color: #5eead4;
        }

        .rse-cc-badge--amber {
            background-color: #fef3c7;
            color: #92400e;
        }

        .dark .rse-cc-badge--amber {
            background-color: #2f230a;
            color: #fbbf24;
        }

        .rse-cc-kpi-name {
            margin: 0;
            font-size: 0.875rem;
            font-weight: 700;
            line-height: 1.35;
            color: var(--rse-slate-text);
            word-break: break-word;
        }

        .rse-cc-kpi-metric-line {
            display: flex;
            flex-wrap: wrap;
            align-items: baseline;
            gap: 4px 8px;
        }

        .rse-cc-kpi-big {
            font-size: 1.5rem;
            font-weight: 800;
            line-height: 1.15;
            color: var(--rse-slate-text);
        }

        .rse-cc-kpi--emerald .rse-cc-kpi-big {
            color: #065f46;
        }

        .dark .rse-cc-kpi--emerald .rse-cc-kpi-big {
            color: #34d399;
        }

        .rse-cc-kpi--amber .rse-cc-kpi-big {
            color: #92400e;
        }

        .dark .rse-cc-kpi--amber .rse-cc-kpi-big {
            color: #fbbf24;
        }

        .rse-cc-kpi-sub {
            font-size: 0.78125rem;
            font-weight: 500;
            color: var(--rse-slate-text-secondary);
            line-height: 1.35;
        }

        .rse-cc-kpi--emerald .rse-cc-kpi-sub {
            color: #065f46;
        }

        .dark .rse-cc-kpi--emerald .rse-cc-kpi-sub {
            color: #a7f3d0;
        }

        .rse-cc-kpi--amber .rse-cc-kpi-sub {
            color: #92400e;
        }

        .dark .rse-cc-kpi--amber .rse-cc-kpi-sub {
            color: #fde68a;
        }

        /* Tier 3: Legend Bar + Chart Canvas */
        .rse-cc-legend-bar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 8px 16px;
            padding: 2px 2px 0;
            font-size: 0.78125rem;
            color: var(--rse-slate-text-secondary);
        }

        .rse-cc-legend-group {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 8px 16px;
        }

        .rse-cc-legend-item {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-weight: 600;
            color: var(--rse-slate-text);
        }

        .rse-cc-legend-swatch {
            width: 10px;
            height: 10px;
            border-radius: 3px;
            flex-shrink: 0;
        }

        .rse-cc-legend-swatch--combined {
            background-color: #6d28d9;
        }

        .dark .rse-cc-legend-swatch--combined {
            background-color: #a78bfa;
        }

        .rse-cc-legend-dash-marker {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 14px;
            height: 14px;
            border-radius: 4px;
            border: 1px dashed var(--rse-input-border);
            color: var(--rse-slate-text-muted);
            font-size: 0.75rem;
            font-weight: 800;
            line-height: 1;
            flex-shrink: 0;
        }

        .rse-cc-legend-swatch--rj {
            background-color: #0d9488;
        }

        .dark .rse-cc-legend-swatch--rj {
            background-color: #14b8a6;
        }

        .rse-cc-legend-swatch--ri {
            background-color: #2563eb;
        }

        .dark .rse-cc-legend-swatch--ri {
            background-color: #60a5fa;
        }

        .rse-cc-legend-swatch--igd {
            background-color: #b45309;
        }

        .dark .rse-cc-legend-swatch--igd {
            background-color: #f59e0b;
        }

        .rse-cc-target-legend {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            font-weight: 600;
            color: var(--rse-slate-text-secondary);
        }

        .rse-cc-target-dash {
            width: 18px;
            border-top: 2px dashed #64748b;
            display: inline-block;
        }

        .rse-cc-body {
            flex: 1 1 auto;
            display: flex;
            flex-direction: column;
            min-width: 0;
        }

        .rse-cc-scroll {
            width: 100%;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }

        .rse-cc-canvas-wrap {
            position: relative;
            width: 100%;
            height: {{ $canvasHeight }};
            min-width: 0;
        }

        .rse-cc-empty {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            min-height: 220px;
            flex: 1 1 auto;
            padding: 24px 20px;
            border-radius: 12px;
            border: 1px dashed var(--rse-input-border);
            background-color: var(--rse-slate-muted);
        }

        .dark .rse-cc-empty {
            background-color: var(--rse-page-bg);
        }

        .rse-cc-empty-title {
            margin: 0;
            font-size: 0.875rem;
            font-weight: 700;
            color: var(--rse-slate-text);
        }

        .rse-cc-empty-body {
            margin: 6px 0 0;
            max-width: 440px;
            font-size: 0.8125rem;
            color: var(--rse-slate-text-secondary);
            line-height: 1.45;
        }

        .rse-cc-skeleton {
            min-height: 280px;
            width: 100%;
            border-radius: 12px;
        }

        @media (prefers-reduced-motion: reduce) {
            .rse-cc-seg-btn,
            .rse-cc-mode-btn,
            .rse-cc-preset-btn,
            .rse-cc-refresh-btn {
                transition: none;
            }
        }
    </style>

    {{-- Idempotent Chart.js plugin registered on window.filamentChartJsPlugins --}}
    <script>
        (function () {
            window.filamentChartJsPlugins = window.filamentChartJsPlugins || [];
            if (window.filamentChartJsPlugins.some(function (p) { return p && p.id === 'rseCategoryEnhancer'; })) {
                return;
            }

            function drawRoundedRect(ctx, x, y, width, height, radius) {
                var r = Math.max(0, Math.min(radius, width / 2, height / 2));
                ctx.beginPath();
                ctx.moveTo(x + r, y);
                ctx.lineTo(x + width - r, y);
                ctx.quadraticCurveTo(x + width, y, x + width, y + r);
                ctx.lineTo(x + width, y + height - r);
                ctx.quadraticCurveTo(x + width, y + height, x + width - r, y + height);
                ctx.lineTo(x + r, y + height);
                ctx.quadraticCurveTo(x, y + height, x, y + height - r);
                ctx.lineTo(x, y + r);
                ctx.quadraticCurveTo(x, y, x + r, y);
                ctx.closePath();
            }

            function getUnitColor(unitKey, isDark) {
                if (unitKey === 'all') {
                    return isDark ? '#A78BFA' : '#6D28D9';
                }
                if (unitKey === 'rawat-jalan') {
                    return isDark ? '#14B8A6' : '#0D9488';
                }
                if (unitKey === 'rawat-inap') {
                    return isDark ? '#60A5FA' : '#2563EB';
                }
                if (unitKey === 'igd') {
                    return isDark ? '#F59E0B' : '#B45309';
                }
                return isDark ? '#A78BFA' : '#6D28D9';
            }

            function getGroupPillPalette(unitKey, isDark) {
                if (unitKey === 'rawat-inap') {
                    return isDark
                        ? { bg: '#172554', text: '#93C5FD' }
                        : { bg: '#DBEAFE', text: '#1D4ED8' };
                }
                if (unitKey === 'igd') {
                    return isDark
                        ? { bg: '#2E2009', text: '#FBBF24' }
                        : { bg: '#FEF3C7', text: '#92400E' };
                }
                return isDark
                    ? { bg: '#0F3A3A', text: '#5EEAD4' }
                    : { bg: '#CCFBF1', text: '#0F766E' };
            }

            var plugin = {
                id: 'rseCategoryEnhancer',

                beforeUpdate: function (chart) {
                    var cfg = chart.options && chart.options.plugins ? chart.options.plugins.rseCategoryEnhancer : null;
                    if (!cfg || !cfg.enabled) {
                        return;
                    }

                    var isDark = document.documentElement.classList.contains('dark');
                    var belowColor = isDark ? '#F59E0B' : '#B45309';

                    var datasets = chart.data && chart.data.datasets ? chart.data.datasets : [];
                    if (cfg.mode === 'dimensions' && datasets[0]) {
                        var ds = datasets[0];
                        var rowTypes = Array.isArray(ds._rseRowTypes) ? ds._rseRowTypes : [];
                        var units = Array.isArray(ds._rseUnits) ? ds._rseUnits : [];
                        var colors = [];
                        for (var i = 0; i < units.length; i++) {
                            colors.push(rowTypes[i] === 'group' ? 'rgba(0,0,0,0)' : getUnitColor(units[i], isDark));
                        }
                        ds.backgroundColor = colors;
                        ds.borderColor = colors;
                    } else if (cfg.mode === 'period') {
                        for (var d = 0; d < datasets.length; d++) {
                            var pds = datasets[d];
                            if (pds._rseRole === 'grouped_unit') {
                                var uc = getUnitColor(pds._rseUnitKey, isDark);
                                pds.backgroundColor = uc;
                                pds.borderColor = uc;
                            } else if (pds._rseRole === 'combined') {
                                var baseColor = getUnitColor(pds._rseUnitKey, isDark);
                                var flags = Array.isArray(pds._rseBelowFlags) ? pds._rseBelowFlags : [];
                                var arr = [];
                                for (var k = 0; k < (pds.data || []).length; k++) {
                                    arr.push(flags[k] ? belowColor : baseColor);
                                }
                                pds.backgroundColor = arr;
                                pds.borderColor = arr;
                            }
                        }
                    }
                },

                beforeDatasetsDraw: function (chart) {
                    var cfg = chart.options && chart.options.plugins ? chart.options.plugins.rseCategoryEnhancer : null;
                    if (!cfg || !cfg.enabled) {
                        return;
                    }

                    var ctx = chart.ctx;
                    var isDark = document.documentElement.classList.contains('dark');
                    var trackColor = isDark ? '#162238' : '#F1F5F9';
                    var dividerColor = isDark ? 'rgba(148, 163, 184, 0.16)' : 'rgba(203, 213, 225, 0.7)';
                    var area = chart.chartArea;
                    var xScale = chart.scales.x;
                    var yScale = chart.scales.y;
                    if (!area || !xScale || !yScale) {
                        return;
                    }

                    ctx.save();

                    if (cfg.mode === 'dimensions') {
                        var ds = chart.data.datasets[0] || {};
                        var rowTypes = Array.isArray(ds._rseRowTypes) ? ds._rseRowTypes : [];
                        var groupTitles = Array.isArray(ds._rseGroupTitles) ? ds._rseGroupTitles : [];
                        var units = Array.isArray(ds._rseUnits) ? ds._rseUnits : [];
                        var barH = typeof ds.barThickness === 'number' ? ds.barThickness : 16;

                        for (var i = 0; i < rowTypes.length; i++) {
                            var yCenter = yScale.getPixelForValue(i);
                            if (rowTypes[i] === 'group') {
                                if (i > 0) {
                                    ctx.strokeStyle = dividerColor;
                                    ctx.lineWidth = 1;
                                    ctx.beginPath();
                                    ctx.moveTo(6, yCenter - 12);
                                    ctx.lineTo(chart.width - 8, yCenter - 12);
                                    ctx.stroke();
                                }

                                var title = groupTitles[i] || '';
                                if (title) {
                                    var pal = getGroupPillPalette(units[i], isDark);
                                    ctx.font = '700 10px "Plus Jakarta Sans", system-ui, sans-serif';
                                    var tw = ctx.measureText(title).width;
                                    var pillW = tw + 14;
                                    var pillH = 20;
                                    var pillX = Math.max(6, Math.round(yScale.left));
                                    var pillY = yCenter - pillH / 2 + 2;

                                    ctx.fillStyle = pal.bg;
                                    drawRoundedRect(ctx, pillX, pillY, pillW, pillH, 6);
                                    ctx.fill();

                                    ctx.fillStyle = pal.text;
                                    ctx.textAlign = 'left';
                                    ctx.textBaseline = 'middle';
                                    ctx.fillText(title, pillX + 7, pillY + pillH / 2 + 0.5);
                                }
                                continue;
                            }

                            ctx.fillStyle = trackColor;
                            drawRoundedRect(ctx, area.left, yCenter - barH / 2, area.right - area.left, barH, 6);
                            ctx.fill();
                        }
                    } else if (cfg.mode === 'period') {
                        var labels = chart.data.labels || [];
                        var count = labels.length;
                        var datasets = chart.data.datasets || [];
                        var ds0 = datasets[0] || {};

                        for (var b = 0; b < count; b++) {
                            var cx = xScale.getPixelForValue(b);
                            var hasAny = false;
                            for (var d = 0; d < datasets.length; d++) {
                                var v = datasets[d].data ? datasets[d].data[b] : null;
                                if (v !== null && typeof v !== 'undefined') {
                                    hasAny = true;
                                    break;
                                }
                            }

                            if (!hasAny) {
                                ctx.fillStyle = isDark ? '#64748B' : '#94A3B8';
                                ctx.font = '700 13px "Plus Jakarta Sans", system-ui, sans-serif';
                                ctx.textAlign = 'center';
                                ctx.textBaseline = 'middle';
                                ctx.fillText('-', cx, area.bottom - 12);
                            }
                        }

                        var groups = Array.isArray(ds0._rseMonthGroups) ? ds0._rseMonthGroups : [];
                        if (cfg.hasMonthGroups && groups.length > 1) {
                            ctx.strokeStyle = dividerColor;
                            ctx.lineWidth = 1;
                            ctx.setLineDash([3, 3]);
                            for (var g = 0; g < groups.length - 1; g++) {
                                var endIdx = groups[g].end_index;
                                var nextIdx = groups[g + 1].start_index;
                                var divX = (xScale.getPixelForValue(endIdx) + xScale.getPixelForValue(nextIdx)) / 2;
                                ctx.beginPath();
                                ctx.moveTo(divX, area.top);
                                ctx.lineTo(divX, area.bottom + 24);
                                ctx.stroke();
                            }
                            ctx.setLineDash([]);
                        }
                    }

                    ctx.restore();
                },

                afterDatasetsDraw: function (chart) {
                    var cfg = chart.options && chart.options.plugins ? chart.options.plugins.rseCategoryEnhancer : null;
                    if (!cfg || !cfg.enabled) {
                        return;
                    }

                    var ctx = chart.ctx;
                    var isDark = document.documentElement.classList.contains('dark');
                    var area = chart.chartArea;
                    var xScale = chart.scales.x;
                    var yScale = chart.scales.y;
                    if (!area || !xScale || !yScale) {
                        return;
                    }

                    var targetLineColor = isDark ? 'rgba(148, 163, 184, 0.55)' : 'rgba(100, 116, 139, 0.65)';
                    var targetPillBg = isDark ? '#162238' : '#FFFFFF';
                    var targetPillBorder = isDark ? '#334155' : '#CBD5E1';
                    var targetPillText = isDark ? '#E8EEF7' : '#0F172A';
                    var warnPillBg = isDark ? '#2D210B' : '#FEF3C7';
                    var warnPillBorder = isDark ? '#5C3D12' : '#FCD34D';
                    var warnPillText = isDark ? '#FBBF24' : '#92400E';
                    var primaryText = isDark ? '#E8EEF7' : '#0F172A';
                    var mutedText = isDark ? '#9AA8BD' : '#475569';

                    ctx.save();

                    if (cfg.mode === 'dimensions') {
                        if (typeof cfg.targetPercent === 'number' && cfg.targetPercent > 0) {
                            var tx = xScale.getPixelForValue(cfg.targetPercent);
                            ctx.strokeStyle = targetLineColor;
                            ctx.lineWidth = 1.25;
                            ctx.setLineDash([4, 4]);
                            ctx.beginPath();
                            ctx.moveTo(tx, area.top - 4);
                            ctx.lineTo(tx, area.bottom);
                            ctx.stroke();
                            ctx.setLineDash([]);

                            var tLabel = cfg.targetLabel || ('Target ' + cfg.targetPercent + '%');
                            ctx.font = '700 10.5px "Plus Jakarta Sans", system-ui, sans-serif';
                            var tW = ctx.measureText(tLabel).width + 14;
                            var tH = 20;
                            var tX = Math.max(area.left, Math.min(tx - tW / 2, area.right - tW));
                            var tY = Math.max(2, area.top - tH - 6);

                            ctx.fillStyle = targetPillBg;
                            ctx.strokeStyle = targetPillBorder;
                            ctx.lineWidth = 1;
                            drawRoundedRect(ctx, tX, tY, tW, tH, 6);
                            ctx.fill();
                            ctx.stroke();

                            ctx.fillStyle = targetPillText;
                            ctx.textAlign = 'center';
                            ctx.textBaseline = 'middle';
                            ctx.fillText(tLabel, tX + tW / 2, tY + tH / 2 + 0.5);
                        }

                        var ds = chart.data.datasets[0] || {};
                        var rowTypes = Array.isArray(ds._rseRowTypes) ? ds._rseRowTypes : [];
                        var likerts = Array.isArray(ds._rseLikerts) ? ds._rseLikerts : [];
                        var dataVals = Array.isArray(ds.data) ? ds.data : [];
                        var readoutX = area.right + 12;

                        for (var i = 0; i < rowTypes.length; i++) {
                            if (rowTypes[i] === 'group') {
                                continue;
                            }
                            var yCenter = yScale.getPixelForValue(i);
                            var val = dataVals[i];

                            if (val === null || typeof val === 'undefined') {
                                ctx.font = '600 11.5px "Plus Jakarta Sans", system-ui, sans-serif';
                                ctx.fillStyle = mutedText;
                                ctx.textAlign = 'left';
                                ctx.textBaseline = 'middle';
                                ctx.fillText('-', readoutX + 4, yCenter);
                                continue;
                            }

                            var pctText = val + '%';
                            var sepText = ' · ';
                            var likertText = likerts[i] || '-';
                            var isBelow = typeof cfg.targetPercent === 'number' && val < cfg.targetPercent;

                            ctx.font = '700 11.5px "Plus Jakarta Sans", system-ui, sans-serif';
                            var pctW = ctx.measureText(pctText).width;
                            ctx.font = '500 11px "Plus Jakarta Sans", system-ui, sans-serif';
                            var restW = ctx.measureText(sepText + likertText).width;
                            var totalW = pctW + restW;

                            if (isBelow) {
                                ctx.fillStyle = warnPillBg;
                                ctx.strokeStyle = warnPillBorder;
                                ctx.lineWidth = 1;
                                drawRoundedRect(ctx, readoutX - 5, yCenter - 10, totalW + 10, 20, 6);
                                ctx.fill();
                                ctx.stroke();
                            }

                            ctx.textAlign = 'left';
                            ctx.textBaseline = 'middle';
                            ctx.font = '700 11.5px "Plus Jakarta Sans", system-ui, sans-serif';
                            ctx.fillStyle = isBelow ? warnPillText : primaryText;
                            ctx.fillText(pctText, readoutX, yCenter + 0.5);

                            ctx.font = '500 11px "Plus Jakarta Sans", system-ui, sans-serif';
                            ctx.fillStyle = isBelow ? warnPillText : mutedText;
                            ctx.fillText(sepText + likertText, readoutX + pctW, yCenter + 0.5);
                        }
                    } else if (cfg.mode === 'period') {
                        if (typeof cfg.targetPercent === 'number' && cfg.targetPercent > 0) {
                            var ty = yScale.getPixelForValue(cfg.targetPercent);
                            ctx.strokeStyle = targetLineColor;
                            ctx.lineWidth = 1.25;
                            ctx.setLineDash([4, 4]);
                            ctx.beginPath();
                            ctx.moveTo(area.left, ty);
                            ctx.lineTo(area.right, ty);
                            ctx.stroke();
                            ctx.setLineDash([]);

                            var pLabel = cfg.targetLabel || ('Target ' + cfg.targetPercent + '%');
                            ctx.font = '700 10.5px "Plus Jakarta Sans", system-ui, sans-serif';
                            var pW = ctx.measureText(pLabel).width + 14;
                            var pH = 20;
                            var pX = area.right - pW - 4;
                            var pY = ty - pH / 2;

                            ctx.fillStyle = targetPillBg;
                            ctx.strokeStyle = targetPillBorder;
                            ctx.lineWidth = 1;
                            drawRoundedRect(ctx, pX, pY, pW, pH, 6);
                            ctx.fill();
                            ctx.stroke();

                            ctx.fillStyle = targetPillText;
                            ctx.textAlign = 'center';
                            ctx.textBaseline = 'middle';
                            ctx.fillText(pLabel, pX + pW / 2, pY + pH / 2 + 0.5);
                        }

                        var datasets = chart.data.datasets || [];
                        for (var d = 0; d < datasets.length; d++) {
                            var meta = chart.getDatasetMeta(d);
                            if (!meta || meta.hidden) {
                                continue;
                            }
                            var pds = datasets[d];
                            var flags = Array.isArray(pds._rseBelowFlags) ? pds._rseBelowFlags : [];

                            for (var k = 0; k < meta.data.length; k++) {
                                var val = pds.data ? pds.data[k] : null;
                                if (val === null || typeof val === 'undefined') {
                                    continue;
                                }
                                var barEl = meta.data[k];
                                if (!barEl) {
                                    continue;
                                }
                                if (cfg.barMode === 'grouped' && (barEl.width || 0) < 13) {
                                    continue;
                                }

                                var labelText = val + '%';
                                var isBelow = cfg.barMode === 'combined' && !!flags[k];
                                ctx.font = cfg.barMode === 'grouped'
                                    ? '700 9.5px "Plus Jakarta Sans", system-ui, sans-serif'
                                    : '700 11.5px "Plus Jakarta Sans", system-ui, sans-serif';
                                var labelW = ctx.measureText(labelText).width;
                                var labelY = Math.max(area.top - 14, barEl.y - 12);

                                if (isBelow) {
                                    var bw = labelW + 10;
                                    var bh = 18;
                                    ctx.fillStyle = warnPillBg;
                                    ctx.strokeStyle = warnPillBorder;
                                    ctx.lineWidth = 1;
                                    drawRoundedRect(ctx, barEl.x - bw / 2, labelY - bh / 2, bw, bh, 5);
                                    ctx.fill();
                                    ctx.stroke();
                                }

                                ctx.fillStyle = isBelow ? warnPillText : primaryText;
                                ctx.textAlign = 'center';
                                ctx.textBaseline = 'middle';
                                ctx.fillText(labelText, barEl.x, labelY + 0.5);
                            }
                        }

                        var ds0 = datasets[0] || {};
                        var groups = Array.isArray(ds0._rseMonthGroups) ? ds0._rseMonthGroups : [];
                        if (cfg.hasMonthGroups && groups.length > 0) {
                            ctx.font = '700 10.5px "Plus Jakarta Sans", system-ui, sans-serif';
                            ctx.fillStyle = mutedText;
                            ctx.textAlign = 'center';
                            ctx.textBaseline = 'top';
                            var groupY = xScale.bottom + 4;
                            for (var g = 0; g < groups.length; g++) {
                                var startX = xScale.getPixelForValue(groups[g].start_index);
                                var endX = xScale.getPixelForValue(groups[g].end_index);
                                ctx.fillText(groups[g].label, (startX + endX) / 2, groupY);
                            }
                        }
                    }

                    ctx.restore();
                },
            };

            window.filamentChartJsPlugins.push(plugin);
        })();
    </script>

    <section
        class="rse-cc-root"
        data-rse-category-chart
        data-rse-cat-view-mode="{{ $this->viewMode }}"
        data-rse-cat-active-period="{{ $this->period }}"
        data-rse-cat-active-unit="{{ $this->unit }}"
        data-rse-cat-active-sort="{{ $this->sortOrder }}"
        @if ($pollingInterval)
            wire:poll.{{ $pollingInterval }}="updateChartData"
        @endif
    >
        {{-- Tier 1A: Header Bar --}}
        <div class="rse-cc-header">
            <div class="rse-cc-title-wrap">
                <h2 class="rse-cc-title">{{ $heading }}</h2>
                @if (filled($description))
                    <p class="rse-cc-desc">{{ $description }}</p>
                @endif
            </div>

            <div class="rse-cc-header-right">
                <span class="rse-cc-status-pill">
                    <span class="rse-cc-status-dot" aria-hidden="true"></span>
                    <span>{{ $statusPeriodText }} &middot; {{ __('Pembaruan :time', ['time' => $summary['updated_at_label']]) }}</span>
                </span>

                <button
                    type="button"
                    wire:click="refreshNow"
                    wire:loading.attr="disabled"
                    wire:target="refreshNow"
                    class="rse-cc-refresh-btn"
                    data-rse-cat-refresh
                >
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182" />
                    </svg>
                    <span>{{ __('Segarkan') }}</span>
                </button>
            </div>
        </div>

        {{-- Tier 1B: Primary Control Strip --}}
        <div class="rse-cc-control-strip">
            <div class="rse-cc-control-group">
                <div class="rse-cc-seg-track" role="group" aria-label="{{ __('Periode Grafik') }}">
                    @foreach ($periodOptions as $periodKey => $periodLabel)
                        <button
                            type="button"
                            wire:click="setPeriod('{{ $periodKey }}')"
                            aria-pressed="{{ $this->period === $periodKey ? 'true' : 'false' }}"
                            class="rse-cc-seg-btn"
                            data-rse-cat-period="{{ $periodKey }}"
                        >
                            {{ $periodLabel }}
                        </button>
                    @endforeach
                </div>

                <div class="rse-cc-seg-track" role="group" aria-label="{{ __('Filter Unit Layanan') }}">
                    @foreach ($unitOptions as $unitKey => $unitLabel)
                        <button
                            type="button"
                            wire:click="setUnit('{{ $unitKey }}')"
                            aria-pressed="{{ $this->unit === $unitKey ? 'true' : 'false' }}"
                            class="rse-cc-seg-btn"
                            data-rse-cat-unit="{{ $unitKey }}"
                        >
                            @if (isset($unitDotColors[$unitKey]))
                                <span class="rse-cc-unit-dot" style="background-color: {{ $unitDotColors[$unitKey] }};" aria-hidden="true"></span>
                            @endif
                            <span>{{ $unitLabel }}</span>
                        </button>
                    @endforeach
                </div>
            </div>

            <div class="rse-cc-control-group">
                <div class="rse-cc-seg-track" role="group" aria-label="{{ __('Mode Tampilan Grafik') }}">
                    @foreach ($viewModeOptions as $modeKey => $modeLabel)
                        <button
                            type="button"
                            wire:click="setViewMode('{{ $modeKey }}')"
                            aria-pressed="{{ $this->viewMode === $modeKey ? 'true' : 'false' }}"
                            class="rse-cc-mode-btn"
                            data-rse-cat-mode-btn="{{ $modeKey }}"
                        >
                            {{ $modeLabel }}
                        </button>
                    @endforeach
                </div>

                @if ($this->viewMode === 'dimensions')
                    <div class="rse-cc-seg-track" role="group" aria-label="{{ __('Urutan Kategori') }}">
                        @foreach ($sortOptions as $sortKey => $sortLabel)
                            <button
                                type="button"
                                wire:click="setSortOrder('{{ $sortKey }}')"
                                aria-pressed="{{ $this->sortOrder === $sortKey ? 'true' : 'false' }}"
                                class="rse-cc-mode-btn"
                                data-rse-cat-sort="{{ $sortKey }}"
                            >
                                {{ $sortLabel }}
                            </button>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        {{-- Tier 1C: Adaptive Sub-Filter Strip --}}
        @if ($showSubFilterBar)
            <div class="rse-cc-subfilter" data-rse-cat-subfilter>
                <div class="rse-cc-subfilter-group">
                    @if ($this->period === 'day')
                        <div class="rse-cc-inline-field">
                            <label for="rse-cat-day-weeks" class="rse-cc-field-label">{{ __('Minggu') }}:</label>
                            <select id="rse-cat-day-weeks" wire:model.live="dayWeeks" class="rse-cc-select">
                                @for ($w = 0; $w <= 8; $w++)
                                    <option value="{{ $w }}">{{ __(':count Minggu', ['count' => $w]) }}</option>
                                @endfor
                            </select>
                        </div>

                        <div class="rse-cc-inline-field">
                            <label for="rse-cat-day-months" class="rse-cc-field-label">{{ __('Bulan') }}:</label>
                            <select id="rse-cat-day-months" wire:model.live="dayMonths" class="rse-cc-select">
                                @for ($m = 0; $m <= 3; $m++)
                                    <option value="{{ $m }}">{{ __(':count Bulan', ['count' => $m]) }}</option>
                                @endfor
                            </select>
                        </div>

                        <div class="rse-cc-preset-row" role="group" aria-label="{{ __('Preset Rentang Hari') }}">
                            <button
                                type="button"
                                wire:click="applyDayToday"
                                aria-pressed="{{ $activeDayPreset === 'today' ? 'true' : 'false' }}"
                                class="rse-cc-preset-btn"
                                data-rse-cat-day-preset="today"
                            >
                                {{ __('Hari ini') }}
                            </button>
                            <button
                                type="button"
                                wire:click="applyDayPreset(1, 0)"
                                aria-pressed="{{ $activeDayPreset === '7d' ? 'true' : 'false' }}"
                                class="rse-cc-preset-btn"
                                data-rse-cat-day-preset="7d"
                            >
                                {{ __('7H') }}
                            </button>
                            <button
                                type="button"
                                wire:click="applyDayPreset(2, 0)"
                                aria-pressed="{{ $activeDayPreset === '14d' ? 'true' : 'false' }}"
                                class="rse-cc-preset-btn"
                                data-rse-cat-day-preset="14d"
                            >
                                {{ __('14H') }}
                            </button>
                            <button
                                type="button"
                                wire:click="applyDayPreset(0, 1)"
                                aria-pressed="{{ $activeDayPreset === '30d' ? 'true' : 'false' }}"
                                class="rse-cc-preset-btn"
                                data-rse-cat-day-preset="30d"
                            >
                                {{ __('30H') }}
                            </button>
                        </div>
                    @elseif ($this->period === 'week')
                        <div class="rse-cc-inline-field">
                            <label for="rse-cat-week-start" class="rse-cc-field-label">{{ __('Dari Bulan') }}:</label>
                            <select id="rse-cat-week-start" wire:model.live="weekStartMonth" class="rse-cc-select">
                                @foreach ($monthOptions as $mNum => $mName)
                                    <option value="{{ $mNum }}">{{ $mName }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="rse-cc-inline-field">
                            <label for="rse-cat-week-end" class="rse-cc-field-label">{{ __('Sampai Bulan') }}:</label>
                            <select id="rse-cat-week-end" wire:model.live="weekEndMonth" class="rse-cc-select">
                                @foreach ($monthOptions as $mNum => $mName)
                                    <option value="{{ $mNum }}" @disabled($mNum < $this->weekStartMonth)>{{ $mName }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="rse-cc-inline-field">
                            <label for="rse-cat-week-year" class="rse-cc-field-label">{{ __('Tahun') }}:</label>
                            <select id="rse-cat-week-year" wire:model.live="weekYear" class="rse-cc-select">
                                @foreach ($availableYears as $yr)
                                    <option value="{{ $yr }}">{{ $yr }}</option>
                                @endforeach
                            </select>
                        </div>
                    @elseif ($this->period === 'month')
                        <div class="rse-cc-inline-field">
                            <label for="rse-cat-month-year" class="rse-cc-field-label">{{ __('Tahun') }}:</label>
                            <select id="rse-cat-month-year" wire:model.live="selectedYear" class="rse-cc-select">
                                @foreach ($availableYears as $yr)
                                    <option value="{{ $yr }}">{{ $yr }}</option>
                                @endforeach
                            </select>
                        </div>
                        <span class="rse-cc-year-note">
                            {{ __('12 bulan penuh (:range)', ['range' => $summary['period_label']]) }}
                        </span>
                    @else
                        <span class="rse-cc-year-note">
                            {{ __('5 Tahun Terakhir') }} ({{ $summary['period_label'] }})
                        </span>
                    @endif
                </div>

                @if ($this->viewMode === 'period')
                    <div class="rse-cc-inline-field">
                        <label for="rse-cat-dimension" class="rse-cc-field-label">{{ __('Dimensi') }}:</label>
                        <select id="rse-cat-dimension" wire:model.live="dimension" class="rse-cc-select" data-rse-cat-dimension-select>
                            <option value="all">{{ $dimensionOptions['all_label'] }}</option>
                            @if (count($dimensionOptions['groups']) > 1)
                                @foreach ($dimensionOptions['groups'] as $group)
                                    <optgroup label="{{ $group['unit_label'] }}">
                                        @foreach ($group['items'] as $dimOpt)
                                            <option value="{{ $dimOpt['value'] }}">{{ $dimOpt['label'] }}</option>
                                        @endforeach
                                    </optgroup>
                                @endforeach
                            @elseif (isset($dimensionOptions['groups'][0]))
                                @foreach ($dimensionOptions['groups'][0]['items'] as $dimOpt)
                                    <option value="{{ $dimOpt['value'] }}">{{ $dimOpt['label'] }}</option>
                                @endforeach
                            @endif
                        </select>
                    </div>
                @endif
            </div>
        @endif

        {{-- Tier 1D: Dedicated Data Scope & Scoring Formula Info Callout --}}
        <div class="rse-cc-scope-banner" role="note" data-rse-cat-scope-banner>
            <svg class="rse-cc-scope-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="12" cy="12" r="10" />
                <path d="M12 16v-4" />
                <path d="M12 8h.01" />
            </svg>
            <div class="rse-cc-scope-body">
                <p class="rse-cc-scope-line1">
                    <span class="rse-cc-scope-tag">{{ __('Cakupan Data') }}:</span>
                    @if ($this->viewMode === 'period')
                        {{ __('Rincian per periode pada :range (:duration)', ['range' => $dateRangeLabel, 'duration' => $scopeDurationLabel]) }}
                        &middot; {{ $activeUnitLabel }}
                        &middot; {{ $activeDimensionLabel }}.
                    @else
                        {{ __('Akumulasi :range (:duration)', ['range' => $dateRangeLabel, 'duration' => $scopeDurationLabel]) }}
                        &middot; {{ $activeUnitLabel }}.
                    @endif
                </p>
                <p class="rse-cc-scope-line2">
                    {{ __('Skor Positif (%) adalah persentase jawaban positif (skala 3 & 4) dari total :answers butir jawaban (:responses respons) pada rentang waktu WIB di atas.', ['answers' => $formattedTotalAnswers, 'responses' => $formattedTotalResponses]) }}
                </p>
            </div>
        </div>

        {{-- Tier 2: 4 Hierarchical KPI Insight Cards --}}
        <div class="rse-cc-kpis">
            {{-- Card 1: Highest (Emerald Highlight) --}}
            <div class="rse-cc-kpi rse-cc-kpi--emerald">
                <div class="rse-cc-kpi-top">
                    <span class="rse-cc-kpi-eyebrow">
                        {{ $this->viewMode === 'period' ? __('Periode Tertinggi') : __('Kategori Tertinggi') }}
                    </span>
                    @if ($highestItem !== null)
                        <span class="rse-cc-badge rse-cc-badge--emerald">
                            {{ $this->viewMode === 'period' ? $highestItem['badge_label'] : $highestItem['unit_label'] }}
                        </span>
                    @endif
                </div>

                <p class="rse-cc-kpi-name">
                    @if ($highestItem !== null)
                        {{ $this->viewMode === 'period' ? $highestItem['range_label'] : $highestItem['label'] }}
                    @else
                        -
                    @endif
                </p>

                <div class="rse-cc-kpi-metric-line">
                    <span class="rse-cc-kpi-big">{{ $highestItem !== null ? $highestItem['percent'].'%' : '-' }}</span>
                    <span class="rse-cc-kpi-sub">
                        @if ($highestItem !== null)
                            {{ __('Likert :score / :max', ['score' => $highestItem['average_label'], 'max' => $maxLikertLabel]) }}
                        @else
                            {{ __('Belum ada data') }}
                        @endif
                    </span>
                </div>
            </div>

            {{-- Card 2: Attention Needed (Amber Highlight) --}}
            <div class="rse-cc-kpi rse-cc-kpi--amber">
                <div class="rse-cc-kpi-top">
                    <span class="rse-cc-kpi-eyebrow">{{ __('Perlu Perhatian') }}</span>
                    @if ($lowestItem !== null)
                        <span class="rse-cc-kpi-badges">
                            <span class="rse-cc-badge rse-cc-badge--amber">
                                {{ $this->viewMode === 'period' ? $lowestItem['badge_label'] : $lowestItem['unit_label'] }}
                            </span>
                            @if ($isLowestBelowTarget)
                                <span class="rse-cc-badge rse-cc-badge--amber">{{ __('Di bawah target') }}</span>
                            @endif
                        </span>
                    @endif
                </div>

                <p class="rse-cc-kpi-name">
                    @if ($lowestItem !== null)
                        {{ $this->viewMode === 'period' ? $lowestItem['range_label'] : $lowestItem['label'] }}
                    @else
                        -
                    @endif
                </p>

                <div class="rse-cc-kpi-metric-line">
                    <span class="rse-cc-kpi-big">{{ $lowestItem !== null ? $lowestItem['percent'].'%' : '-' }}</span>
                    <span class="rse-cc-kpi-sub">
                        @if ($lowestItem !== null)
                            @if ($isLowestBelowTarget && $lowestGap !== null)
                                {{ __('Likert :score', ['score' => $lowestItem['average_label']]) }} &middot; {{ __(':gap% di bawah target', ['gap' => $lowestGap]) }}
                            @else
                                {{ __('Likert :score', ['score' => $lowestItem['average_label']]) }} &middot; {{ __('Skor terendah') }}
                            @endif
                        @else
                            {{ __('Belum ada data') }}
                        @endif
                    </span>
                </div>
            </div>

            {{-- Card 3: Likert Average (Neutral) --}}
            <div class="rse-cc-kpi">
                <div class="rse-cc-kpi-top">
                    <span class="rse-cc-kpi-eyebrow">{{ __('Rata-rata Likert') }}</span>
                </div>

                <div class="rse-cc-kpi-metric-line">
                    <span class="rse-cc-kpi-big">{{ $summary['overall_average_label'] ?? '-' }}</span>
                    @if ($summary['overall_average_label'] !== null)
                        <span class="rse-cc-kpi-sub">/ {{ $maxLikertLabel }}</span>
                    @endif
                </div>

                <span class="rse-cc-kpi-sub">
                    @if ($this->viewMode === 'period')
                        {{ __('Skala 1-4') }} &middot; {{ $summary['filled_buckets_count'] }} {{ $summary['bucket_unit_word'] }}
                    @else
                        {{ __('Skala 1-4') }} &middot; {{ __(':count dimensi aktif', ['count' => (int) ($summary['active_categories_count'] ?? 0)]) }}
                    @endif
                </span>
            </div>

            {{-- Card 4: Total Responses (Neutral) --}}
            <div class="rse-cc-kpi">
                <div class="rse-cc-kpi-top">
                    <span class="rse-cc-kpi-eyebrow">{{ __('Total Respons') }}</span>
                </div>

                <div class="rse-cc-kpi-metric-line">
                    <span class="rse-cc-kpi-big">{{ number_format((int) $summary['total_responses']) }}</span>
                </div>

                <span class="rse-cc-kpi-sub">
                    {{ $dateRangeLabel }} &middot; {{ __(':count unit layanan', ['count' => $activeUnitsCount]) }}
                </span>
            </div>
        </div>

        {{-- Tier 3: Legend Bar + Dual-Mode Chart.js Canvas --}}
        @if (! $isEmpty)
            <div class="rse-cc-legend-bar">
                <div class="rse-cc-legend-group">
                    @if ($this->viewMode === 'dimensions' || $barMode === 'grouped')
                        @if ($this->unit === 'all' || $this->unit === 'rawat-jalan')
                            <span class="rse-cc-legend-item">
                                <span class="rse-cc-legend-swatch rse-cc-legend-swatch--rj" aria-hidden="true"></span>
                                <span>{{ __('Rawat Jalan') }}</span>
                            </span>
                        @endif
                        @if ($this->unit === 'all' || $this->unit === 'rawat-inap')
                            <span class="rse-cc-legend-item">
                                <span class="rse-cc-legend-swatch rse-cc-legend-swatch--ri" aria-hidden="true"></span>
                                <span>{{ __('Rawat Inap') }}</span>
                            </span>
                        @endif
                        @if ($this->unit === 'all' || $this->unit === 'igd')
                            <span class="rse-cc-legend-item">
                                <span class="rse-cc-legend-swatch rse-cc-legend-swatch--igd" aria-hidden="true"></span>
                                <span>{{ __('IGD') }}</span>
                            </span>
                        @endif
                        @if ($this->viewMode === 'period')
                            <span class="rse-cc-legend-item">
                                <span class="rse-cc-legend-dash-marker" aria-hidden="true">-</span>
                                <span>{{ __('Belum ada respons') }}</span>
                            </span>
                        @endif
                    @else
                        @php
                            $effectiveCombinedUnit = $this->unit !== 'all'
                                ? $this->unit
                                : ($this->dimension !== 'all' ? explode(':', $this->dimension, 2)[0] : 'all');
                            $combinedSwatchClass = match ($effectiveCombinedUnit) {
                                'rawat-jalan' => 'rse-cc-legend-swatch--rj',
                                'rawat-inap' => 'rse-cc-legend-swatch--ri',
                                'igd' => 'rse-cc-legend-swatch--igd',
                                default => 'rse-cc-legend-swatch--combined',
                            };
                            $combinedLegendLabel = $effectiveCombinedUnit === 'all'
                                ? __('Skor Gabungan (3 Unit)')
                                : ($unitOptions[$effectiveCombinedUnit] ?? __('Skor Positif'));
                        @endphp
                        <span class="rse-cc-legend-item">
                            <span class="rse-cc-legend-swatch {{ $combinedSwatchClass }}" aria-hidden="true"></span>
                            <span>{{ $combinedLegendLabel }}</span>
                        </span>

                        @if (is_int($targetPercent))
                            <span class="rse-cc-legend-item">
                                <span class="rse-cc-legend-swatch rse-cc-legend-swatch--igd" aria-hidden="true"></span>
                                <span>{{ __('Di bawah Target (< :target%)', ['target' => $targetPercent]) }}</span>
                            </span>
                        @endif

                        <span class="rse-cc-legend-item">
                            <span class="rse-cc-legend-dash-marker" aria-hidden="true">-</span>
                            <span>{{ __('Belum ada respons') }}</span>
                        </span>
                    @endif
                </div>

                @if (is_int($targetPercent))
                    <span class="rse-cc-target-legend">
                        <span class="rse-cc-target-dash" aria-hidden="true"></span>
                        <span>{{ __('Target Mutu SPM (:target%)', ['target' => $targetPercent]) }}</span>
                    </span>
                @endif
            </div>
        @endif

        <div class="rse-cc-body">
            <div
                wire:loading.block
                wire:target="{{ $wireTargets }}"
                class="rse-skeleton rse-cc-skeleton"
                aria-hidden="true"
            ></div>

            <div
                wire:loading.remove
                wire:target="{{ $wireTargets }}"
                style="display: flex; flex-direction: column; flex: 1 1 auto; min-width: 0;"
            >
                @if ($isEmpty)
                    <div class="rse-cc-empty" data-rse-cat-empty>
                        <p class="rse-cc-empty-title">{{ __('Belum ada respons kuesioner pada periode ini') }}</p>
                        <p class="rse-cc-empty-body">
                            {{ __('Grafik kategori terisi otomatis saat respons pasien masuk pada periode dan unit layanan terpilih.') }}
                        </p>
                    </div>
                @else
                    <div
                        class="{{ $chartMinWidth ? 'rse-cc-scroll' : '' }}"
                        @if ($chartMinWidth)
                            tabindex="0"
                            role="region"
                            aria-label="{{ $heading }}"
                        @endif
                    >
                        <div
                            wire:key="rse-cat-chart-{{ $canvasModeKey }}"
                            class="rse-cc-canvas-wrap"
                            @if ($chartMinWidth)
                                style="min-width: {{ $chartMinWidth }};"
                            @endif
                        >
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
                                    style="width: 100%; height: 100%; max-height: {{ $canvasHeight }};"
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
                    </div>
                @endif
            </div>
        </div>
    </section>
</x-filament-widgets::widget>
