<x-filament-widgets::widget>
    @php
        $cardCount = max(1, count($cards));
    @endphp

    <style>
        .rse-action-grid {
            display: grid;
            grid-template-columns: minmax(0, 1fr);
            gap: 14px;
            font-variant-numeric: tabular-nums;
        }

        @media (min-width: 768px) {
            .rse-action-grid[data-rse-action-cols="2"] {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .rse-action-grid[data-rse-action-cols="3"] {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (min-width: 1024px) {
            .rse-action-grid[data-rse-action-cols="3"] {
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }
        }

        .rse-action-card {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            min-width: 0;
            padding: 14px 18px;
            border-radius: 14px;
            border: 1px solid var(--rse-slate-border);
            background-color: var(--rse-slate-surface);
            transition: border-color 150ms ease, background-color 150ms ease;
        }

        .rse-action-card--warning {
            background-color: var(--rse-warning-bg);
            border-color: var(--rse-warning-border);
        }

        .rse-action-card--info {
            background-color: var(--rse-info-bg);
            border-color: var(--rse-info-border);
        }

        .rse-action-card--success {
            background-color: var(--rse-success-bg);
            border-color: var(--rse-success-border);
        }

        .rse-action-card--danger {
            background-color: var(--rse-danger-bg);
            border-color: var(--rse-danger-border);
        }

        .rse-action-copy {
            min-width: 0;
            flex: 1 1 auto;
        }

        .rse-action-title {
            margin: 0;
            font-size: 0.875rem;
            font-weight: 700;
            line-height: 1.35;
            color: var(--rse-slate-text);
        }

        .rse-action-sub {
            margin: 3px 0 0;
            font-size: 0.78125rem;
            line-height: 1.4;
            color: var(--rse-slate-text-secondary);
        }

        .rse-action-link {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 44px;
            padding-inline: 6px;
            border-radius: 8px;
            font-size: 0.8125rem;
            font-weight: 700;
            text-decoration: none;
            white-space: nowrap;
            flex-shrink: 0;
            transition: opacity 150ms ease;
        }

        .rse-action-link:hover {
            text-decoration: underline;
            text-underline-offset: 3px;
        }

        .rse-action-link:focus-visible {
            outline: 2px solid var(--rse-brand-focus);
            outline-offset: 2px;
        }

        .rse-action-card--warning .rse-action-link {
            color: var(--rse-warning-text);
        }

        .rse-action-card--info .rse-action-link {
            color: var(--rse-info-text);
        }

        .rse-action-card--success .rse-action-link {
            color: var(--rse-success-text);
        }

        .rse-action-card--danger .rse-action-link {
            color: var(--rse-danger-text);
        }

        .rse-action-skeleton-card {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            padding: 16px 18px;
            border-radius: 14px;
            border: 1px solid var(--rse-slate-border);
            background-color: var(--rse-slate-surface);
        }

        @media (prefers-reduced-motion: reduce) {
            .rse-action-card,
            .rse-action-link {
                transition: none;
            }
        }
    </style>

    <section
        aria-label="{{ __('Perlu tindakan') }}"
        data-rse-action-strip
        @if ($pollingInterval)
            wire:poll.{{ $pollingInterval }}="$refresh"
        @endif
    >
        <div
            wire:loading.grid
            wire:target="handleDashboardRefresh"
            class="rse-action-grid"
            data-rse-action-cols="{{ min($cardCount, 3) }}"
            aria-hidden="true"
        >
            @for ($i = 0; $i < min($cardCount, 3); $i++)
                <div class="rse-action-skeleton-card">
                    <div style="flex: 1 1 auto; display: flex; flex-direction: column; gap: 8px;">
                        <div class="rse-skeleton" style="height: 16px; width: 68%;"></div>
                        <div class="rse-skeleton" style="height: 12px; width: 48%;"></div>
                    </div>
                    <div class="rse-skeleton" style="height: 16px; width: 88px;"></div>
                </div>
            @endfor
        </div>

        <div
            wire:loading.remove
            wire:target="handleDashboardRefresh"
            class="rse-action-grid"
            data-rse-action-cols="{{ min($cardCount, 3) }}"
        >
            @foreach ($cards as $card)
                <article
                    class="rse-action-card rse-action-card--{{ $card['tone'] }}"
                    data-rse-action-card="{{ $card['key'] }}"
                    data-rse-action-tone="{{ $card['tone'] }}"
                >
                    <div class="rse-action-copy">
                        <p class="rse-action-title">{{ $card['title'] }}</p>
                        <p class="rse-action-sub">{{ $card['subtitle'] }}</p>
                    </div>

                    <a
                        href="{{ $card['url'] }}"
                        class="rse-action-link"
                        data-rse-action-link="{{ $card['key'] }}"
                    >
                        {{ $card['cta'] }}
                    </a>
                </article>
            @endforeach
        </div>
    </section>
</x-filament-widgets::widget>
