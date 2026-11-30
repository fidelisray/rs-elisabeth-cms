<x-filament-widgets::widget>
    @php
        $itemCount = max(1, count($cards));
    @endphp

    <style>
        .rse-ops-strip {
            --rse-surface: var(--rse-slate-surface, #ffffff);
            --rse-surface-hover: var(--rse-slate-muted, #f8fafc);
            --rse-border: var(--rse-slate-border, #cbd5e1);
            --rse-divider: var(--rse-slate-divider, #e2e8f0);
            --rse-text: var(--rse-slate-text, #0f172a);
            --rse-text-secondary: var(--rse-slate-text-secondary, #475569);
            --rse-link: var(--rse-brand-600, #095988);
            --rse-focus: var(--rse-brand-focus, #095988);

            display: grid;
            grid-template-columns: 1fr;
            background-color: var(--rse-surface);
            border: 1px solid var(--rse-border);
            border-radius: 0.75rem;
            overflow: hidden;
            font-variant-numeric: tabular-nums;
        }

        .dark .rse-ops-strip {
            --rse-surface: var(--rse-slate-surface, #0f172a);
            --rse-surface-hover: var(--rse-slate-muted, #1e293b);
            --rse-border: var(--rse-slate-border, #334155);
            --rse-divider: var(--rse-slate-divider, #233044);
            --rse-text: var(--rse-slate-text, #f8fafc);
            --rse-text-secondary: var(--rse-slate-text-secondary, #cbd5e1);
            --rse-link: var(--rse-brand-300, #52b5f7);
            --rse-focus: var(--rse-brand-400, #1997e6);
        }

        @media (min-width: 640px) {
            .rse-ops-strip[data-rse-strip-cols="2"],
            .rse-ops-strip[data-rse-strip-cols="3"],
            .rse-ops-strip[data-rse-strip-cols="4"] {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (min-width: 1024px) {
            .rse-ops-strip[data-rse-strip-cols="2"] {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .rse-ops-strip[data-rse-strip-cols="3"] {
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }

            .rse-ops-strip[data-rse-strip-cols="4"] {
                grid-template-columns: repeat(4, minmax(0, 1fr));
            }
        }

        .rse-ops-cell {
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 0.5rem;
            min-width: 0;
            min-height: 44px;
            padding: 0.9375rem 1rem;
            text-decoration: none;
            color: var(--rse-text);
            cursor: pointer;
            border-top: 1px solid var(--rse-divider);
            transition: background-color 150ms ease;
        }

        .rse-ops-cell:first-child {
            border-top: none;
        }

        @media (min-width: 640px) {
            .rse-ops-strip[data-rse-strip-cols="2"] .rse-ops-cell,
            .rse-ops-strip[data-rse-strip-cols="3"] .rse-ops-cell,
            .rse-ops-strip[data-rse-strip-cols="4"] .rse-ops-cell {
                padding: 1rem 1.125rem;
            }

            .rse-ops-strip[data-rse-strip-cols="2"] .rse-ops-cell:nth-child(2),
            .rse-ops-strip[data-rse-strip-cols="3"] .rse-ops-cell:nth-child(2),
            .rse-ops-strip[data-rse-strip-cols="4"] .rse-ops-cell:nth-child(2) {
                border-top: none;
            }

            .rse-ops-strip[data-rse-strip-cols="2"] .rse-ops-cell:nth-child(even),
            .rse-ops-strip[data-rse-strip-cols="3"] .rse-ops-cell:nth-child(even),
            .rse-ops-strip[data-rse-strip-cols="4"] .rse-ops-cell:nth-child(even) {
                border-left: 1px solid var(--rse-divider);
            }
        }

        @media (min-width: 1024px) {
            .rse-ops-cell {
                padding: 1.0625rem 1.25rem;
                border-top: none !important;
                border-left: 1px solid var(--rse-divider);
            }

            .rse-ops-cell:first-child {
                border-left: none;
            }
        }

        .rse-ops-cell:hover {
            background-color: var(--rse-surface-hover);
        }

        .rse-ops-cell:active {
            background-color: var(--rse-surface-hover);
            box-shadow: inset 0 1px 3px rgba(15, 23, 42, 0.14);
        }

        .dark .rse-ops-cell:active {
            box-shadow: inset 0 1px 3px rgba(0, 0, 0, 0.45);
        }

        .rse-ops-cell:focus-visible {
            outline: 2px solid var(--rse-focus);
            outline-offset: -2px;
        }

        .rse-ops-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem;
        }

        .rse-ops-label {
            font-size: 0.8125rem;
            font-weight: 600;
            color: var(--rse-text-secondary);
            line-height: 1.3;
        }

        .rse-ops-status {
            display: inline-flex;
            align-items: center;
            padding: 0.125rem 0.5rem;
            border-radius: 0.375rem;
            font-size: 0.6875rem;
            font-weight: 600;
            white-space: nowrap;
        }

        .rse-ops-status--success {
            background-color: #d1fae5;
            color: #065f46;
        }

        .dark .rse-ops-status--success {
            background-color: #064e3b;
            color: #a7f3d0;
        }

        .rse-ops-status--warning {
            background-color: #fef3c7;
            color: #92400e;
        }

        .dark .rse-ops-status--warning {
            background-color: #451a03;
            color: #fde68a;
        }

        .rse-ops-status--danger {
            background-color: #ffe4e6;
            color: #9f1239;
        }

        .dark .rse-ops-status--danger {
            background-color: #4c0519;
            color: #fecdd3;
        }

        .rse-ops-value {
            font-size: 1.5rem;
            font-weight: 700;
            line-height: 1.2;
            color: var(--rse-text);
            letter-spacing: -0.015em;
        }

        .rse-ops-foot {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.375rem 0.75rem;
            font-size: 0.78125rem;
            line-height: 1.35;
        }

        .rse-ops-secondary {
            color: var(--rse-text-secondary);
        }

        .rse-ops-cta {
            color: var(--rse-link);
            font-weight: 600;
            white-space: nowrap;
        }

        .rse-ops-cell:hover .rse-ops-cta {
            text-decoration: underline;
            text-underline-offset: 2px;
        }

        @media (prefers-reduced-motion: reduce) {
            .rse-ops-cell {
                transition: none;
            }
        }
    </style>

    <section aria-label="{{ __('Ringkasan KPI Operasional') }}" data-rse-dashboard-kpi-strip>
        <div class="rse-ops-strip" data-rse-strip-cols="{{ min($itemCount, 4) }}">
            @foreach ($cards as $card)
                <a
                    href="{{ $card['url'] }}"
                    class="rse-ops-cell"
                    data-rse-kpi-card="{{ $card['key'] }}"
                >
                    <div class="rse-ops-head">
                        <span class="rse-ops-label">{{ $card['label'] }}</span>
                        @if (filled($card['badge']))
                            <span class="rse-ops-status rse-ops-status--{{ $card['tone'] }}">
                                {{ $card['badge'] }}
                            </span>
                        @endif
                    </div>

                    <div class="rse-ops-value">{{ $card['value'] }}</div>

                    <div class="rse-ops-foot">
                        <span class="rse-ops-secondary">{{ $card['secondary'] }}</span>
                        <span class="rse-ops-cta">{{ $card['cta'] }}</span>
                    </div>
                </a>
            @endforeach
        </div>
    </section>
</x-filament-widgets::widget>
