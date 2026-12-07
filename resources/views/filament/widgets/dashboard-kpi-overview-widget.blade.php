<x-filament-widgets::widget>
    @php
        $itemCount = max(1, count($cards));
    @endphp

    <style>
        .rse-kpi-grid {
            display: grid;
            grid-template-columns: minmax(0, 1fr);
            gap: 16px;
            font-variant-numeric: tabular-nums;
        }

        @media (min-width: 640px) {
            .rse-kpi-grid[data-rse-strip-cols="2"],
            .rse-kpi-grid[data-rse-strip-cols="3"],
            .rse-kpi-grid[data-rse-strip-cols="4"] {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (min-width: 1280px) {
            .rse-kpi-grid[data-rse-strip-cols="2"] {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .rse-kpi-grid[data-rse-strip-cols="3"] {
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }

            .rse-kpi-grid[data-rse-strip-cols="4"] {
                grid-template-columns: repeat(4, minmax(0, 1fr));
            }
        }

        .rse-kpi-card {
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 12px;
            min-width: 0;
            min-height: 136px;
            padding: 18px 20px;
            border-radius: 16px;
            border: 1px solid var(--rse-slate-border);
            background-color: var(--rse-slate-surface);
            color: var(--rse-slate-text);
            text-decoration: none;
            transition: border-color 150ms ease, background-color 150ms ease;
        }

        .rse-kpi-card:hover {
            border-color: var(--rse-input-border);
            background-color: var(--rse-slate-muted);
        }

        .dark .rse-kpi-card:hover {
            border-color: var(--rse-input-border);
            background-color: #131f34;
        }

        .rse-kpi-card:focus-visible {
            outline: 2px solid var(--rse-brand-focus);
            outline-offset: 2px;
        }

        .rse-kpi-label {
            display: block;
            font-size: 0.8125rem;
            font-weight: 500;
            line-height: 1.3;
            color: var(--rse-slate-text-secondary);
        }

        .rse-kpi-main {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        .rse-kpi-number {
            font-size: 2.125rem;
            font-weight: 800;
            line-height: 1.08;
            letter-spacing: -0.025em;
            color: var(--rse-slate-text);
        }

        .rse-kpi-number--text {
            font-size: 1.375rem;
            font-weight: 700;
            line-height: 1.25;
            letter-spacing: -0.015em;
        }

        .rse-kpi-status-value {
            display: inline-flex;
            align-items: center;
            gap: 9px;
            font-size: 1.5rem;
            font-weight: 800;
            line-height: 1.2;
            letter-spacing: -0.02em;
            color: var(--rse-slate-text);
        }

        .rse-kpi-status-value--success {
            color: var(--rse-success-text);
        }

        .rse-kpi-status-value--warning {
            color: var(--rse-warning-text);
        }

        .rse-kpi-status-value--danger {
            color: var(--rse-danger-text);
        }

        .rse-kpi-dot {
            width: 9px;
            height: 9px;
            border-radius: 9999px;
            flex-shrink: 0;
            background-color: var(--rse-slate-text-muted);
        }

        .rse-kpi-dot--success {
            background-color: var(--rse-success-text);
        }

        .rse-kpi-dot--warning {
            background-color: var(--rse-warning-text);
        }

        .rse-kpi-dot--danger {
            background-color: var(--rse-danger-text);
        }

        .rse-kpi-progress {
            width: 100%;
            height: 6px;
            border-radius: 9999px;
            background-color: var(--rse-slate-track);
            overflow: hidden;
        }

        .rse-kpi-progress-fill {
            display: block;
            height: 100%;
            min-width: 4px;
            border-radius: 9999px;
            background-color: var(--rse-warning-text);
            transition: width 220ms ease;
        }

        .rse-kpi-progress-fill--success {
            background-color: var(--rse-success-text);
        }

        .rse-kpi-sub {
            margin: 0;
            font-size: 0.78125rem;
            line-height: 1.4;
            color: var(--rse-slate-text-secondary);
        }

        .rse-kpi-inline-cta {
            color: var(--rse-brand-link-teal);
            font-weight: 700;
        }

        .rse-kpi-card:hover .rse-kpi-inline-cta {
            text-decoration: underline;
            text-underline-offset: 2px;
        }

        .rse-kpi-skeleton-card {
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 14px;
            min-height: 136px;
            padding: 18px 20px;
            border-radius: 16px;
            border: 1px solid var(--rse-slate-border);
            background-color: var(--rse-slate-surface);
        }

        @media (prefers-reduced-motion: reduce) {
            .rse-kpi-card,
            .rse-kpi-progress-fill {
                transition: none;
            }
        }
    </style>

    <section
        aria-label="{{ __('Ringkasan KPI Operasional') }}"
        data-rse-dashboard-kpi-strip
        @if ($pollingInterval)
            wire:poll.{{ $pollingInterval }}="$refresh"
        @endif
    >
        <div
            wire:loading.grid
            wire:target="handleDashboardRefresh"
            class="rse-kpi-grid"
            data-rse-strip-cols="{{ min($itemCount, 4) }}"
            aria-hidden="true"
        >
            @for ($i = 0; $i < min($itemCount, 4); $i++)
                <div class="rse-kpi-skeleton-card">
                    <div class="rse-skeleton" style="height: 13px; width: 46%;"></div>
                    <div class="rse-skeleton" style="height: 34px; width: 38%;"></div>
                    <div class="rse-skeleton" style="height: 13px; width: 72%;"></div>
                </div>
            @endfor
        </div>

        <div
            wire:loading.remove
            wire:target="handleDashboardRefresh"
            class="rse-kpi-grid"
            data-rse-strip-cols="{{ min($itemCount, 4) }}"
        >
            @foreach ($cards as $card)
                @php
                    $hasStatusDot = ! empty($card['status_dot']);
                    $hasProgress = isset($card['progress_percent']) && $card['progress_percent'] !== null;
                    $isNumericValue = preg_match('/^[0-9.,%]+$/', (string) $card['value']) === 1;
                @endphp

                <a
                    href="{{ $card['url'] }}"
                    class="rse-kpi-card"
                    data-rse-kpi-card="{{ $card['key'] }}"
                >
                    <span class="rse-kpi-label">{{ $card['label'] }}</span>

                    <div class="rse-kpi-main">
                        @if ($hasStatusDot)
                            <div class="rse-kpi-status-value rse-kpi-status-value--{{ $card['tone'] }}">
                                <span class="rse-kpi-dot rse-kpi-dot--{{ $card['status_dot'] }}" aria-hidden="true"></span>
                                <span>{{ $card['value'] }}</span>
                            </div>
                        @else
                            <div class="rse-kpi-number {{ $isNumericValue ? '' : 'rse-kpi-number--text' }}">
                                {{ $card['value'] }}
                            </div>
                        @endif

                        @if ($hasProgress)
                            <div
                                class="rse-kpi-progress"
                                role="progressbar"
                                aria-valuenow="{{ $card['progress_percent'] }}"
                                aria-valuemin="0"
                                aria-valuemax="100"
                                aria-label="{{ $card['label'] }}"
                            >
                                <span
                                    class="rse-kpi-progress-fill {{ $card['progress_percent'] >= 100 ? 'rse-kpi-progress-fill--success' : '' }}"
                                    style="width: {{ min(100, max(0, (int) $card['progress_percent'])) }}%;"
                                ></span>
                            </div>
                        @endif
                    </div>

                    <p class="rse-kpi-sub">
                        <span>{{ $card['secondary'] }}</span>
                        @if (! empty($card['inline_cta_label']))
                            <span aria-hidden="true"> · </span>
                            <span class="rse-kpi-inline-cta">{{ $card['inline_cta_label'] }}</span>
                        @endif
                    </p>
                </a>
            @endforeach
        </div>
    </section>
</x-filament-widgets::widget>
