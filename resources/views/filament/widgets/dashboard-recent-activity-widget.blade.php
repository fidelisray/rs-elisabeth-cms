<x-filament-widgets::widget>
    <style>
        .rse-ra-card {
            display: flex;
            flex-direction: column;
            height: 100%;
            padding: 20px 22px;
            border-radius: 16px;
            border: 1px solid var(--rse-slate-border);
            background-color: var(--rse-slate-surface);
            color: var(--rse-slate-text);
            font-variant-numeric: tabular-nums;
        }

        .rse-ra-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 16px;
        }

        .rse-ra-title {
            margin: 0;
            font-size: 1rem;
            font-weight: 700;
            line-height: 1.3;
            color: var(--rse-slate-text);
        }

        .rse-ra-see-all {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 44px;
            padding-inline: 4px;
            border: 0;
            border-radius: 8px;
            background: transparent;
            color: var(--rse-brand-link);
            font-size: 0.8125rem;
            font-weight: 600;
            text-decoration: none;
            white-space: nowrap;
            transition: opacity 150ms ease;
        }

        .rse-ra-see-all:hover {
            text-decoration: underline;
            text-underline-offset: 3px;
        }

        .rse-ra-see-all:focus-visible {
            outline: 2px solid var(--rse-brand-focus);
            outline-offset: 2px;
        }

        .rse-ra-list {
            list-style: none;
            margin: 0;
            padding: 0;
            display: flex;
            flex-direction: column;
            gap: 0;
            flex: 1 1 auto;
        }

        .rse-ra-item {
            position: relative;
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 12px;
            padding: 10px 0 14px 20px;
        }

        .rse-ra-item:first-child {
            padding-top: 2px;
        }

        .rse-ra-item:last-child {
            padding-bottom: 2px;
        }

        .rse-ra-item::before {
            content: '';
            position: absolute;
            left: 3px;
            top: 20px;
            bottom: -4px;
            width: 1px;
            background-color: var(--rse-slate-divider);
        }

        .rse-ra-item:first-child::before {
            top: 12px;
        }

        .rse-ra-item:last-child::before {
            display: none;
        }

        .rse-ra-dot {
            position: absolute;
            left: 0;
            top: 15px;
            width: 7px;
            height: 7px;
            border-radius: 9999px;
            background-color: var(--rse-brand-accent);
        }

        .rse-ra-item:first-child .rse-ra-dot {
            top: 7px;
        }

        .rse-ra-item-copy {
            min-width: 0;
            flex: 1 1 auto;
        }

        .rse-ra-item-link {
            display: inline-block;
            max-width: 100%;
            font-size: 0.875rem;
            font-weight: 600;
            line-height: 1.35;
            color: var(--rse-slate-text);
            text-decoration: none;
            border-radius: 4px;
            transition: color 150ms ease;
        }

        .rse-ra-item-link:hover {
            color: var(--rse-brand-link-teal);
            text-decoration: underline;
            text-underline-offset: 2px;
        }

        .rse-ra-item-link:focus-visible {
            outline: 2px solid var(--rse-brand-focus);
            outline-offset: 2px;
        }

        .rse-ra-item-meta {
            margin: 3px 0 0;
            font-size: 0.75rem;
            line-height: 1.4;
            color: var(--rse-slate-text-secondary);
        }

        .rse-ra-badge {
            display: inline-flex;
            align-items: center;
            padding: 3px 10px;
            border-radius: 9999px;
            border: 1px solid transparent;
            font-size: 0.6875rem;
            font-weight: 700;
            white-space: nowrap;
            flex-shrink: 0;
        }

        .rse-ra-badge--published {
            background-color: var(--rse-success-bg);
            color: var(--rse-success-text);
            border-color: var(--rse-success-border);
        }

        .rse-ra-badge--draft {
            background-color: var(--rse-warning-bg);
            color: var(--rse-warning-text);
            border-color: var(--rse-warning-border);
        }

        .rse-ra-badge--scheduled {
            background-color: var(--rse-info-bg);
            color: var(--rse-info-text);
            border-color: var(--rse-info-border);
        }

        .rse-ra-empty {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            flex: 1 1 auto;
            min-height: 220px;
            padding: 20px;
            border-radius: 12px;
            border: 1px dashed var(--rse-input-border);
            background-color: var(--rse-slate-muted);
        }

        .rse-ra-empty-title {
            margin: 0;
            font-size: 0.875rem;
            font-weight: 600;
            color: var(--rse-slate-text);
        }

        .rse-ra-empty-body {
            margin: 4px 0 0;
            font-size: 0.78125rem;
            color: var(--rse-slate-text-secondary);
            line-height: 1.45;
        }

        .rse-ra-modal-backdrop {
            position: fixed;
            inset: 0;
            z-index: 60;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 16px;
            background-color: rgba(5, 10, 20, 0.72);
        }

        .rse-ra-modal {
            width: 100%;
            max-width: 580px;
            max-height: min(82vh, 640px);
            display: flex;
            flex-direction: column;
            border-radius: 16px;
            border: 1px solid var(--rse-slate-border);
            background-color: var(--rse-slate-surface);
            color: var(--rse-slate-text);
            overflow: hidden;
        }

        .rse-ra-modal-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 16px 20px;
            border-bottom: 1px solid var(--rse-slate-divider);
        }

        .rse-ra-modal-close {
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
            font-weight: 600;
            line-height: 1;
        }

        .rse-ra-modal-close:hover {
            background-color: var(--rse-slate-muted);
        }

        .rse-ra-modal-close:focus-visible {
            outline: 2px solid var(--rse-brand-focus);
            outline-offset: 2px;
        }

        .rse-ra-modal-body {
            padding: 16px 20px 20px;
            overflow-y: auto;
        }

        @media (prefers-reduced-motion: reduce) {
            .rse-ra-see-all,
            .rse-ra-item-link {
                transition: none;
            }
        }
    </style>

    <section
        class="rse-ra-card"
        aria-label="{{ __('Aktivitas Terbaru') }}"
        data-rse-recent-activity
        @if ($pollingInterval)
            wire:poll.{{ $pollingInterval }}="$refresh"
        @endif
    >
        <div class="rse-ra-head">
            <h2 class="rse-ra-title">{{ __('Aktivitas Terbaru') }}</h2>

            @if ($auditLogsUrl)
                <a href="{{ $auditLogsUrl }}" class="rse-ra-see-all" data-rse-recent-see-all>
                    {{ __('Lihat semua') }}
                </a>
            @else
                <button
                    type="button"
                    wire:click="openAllActivityModal"
                    class="rse-ra-see-all"
                    data-rse-recent-see-all
                >
                    {{ __('Lihat semua') }}
                </button>
            @endif
        </div>

        <div wire:loading.flex wire:target="handleDashboardRefresh" style="flex-direction: column; gap: 14px;" aria-hidden="true">
            @for ($i = 0; $i < 4; $i++)
                <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px;">
                    <div style="flex: 1 1 auto; display: flex; flex-direction: column; gap: 6px;">
                        <div class="rse-skeleton" style="height: 14px; width: 72%;"></div>
                        <div class="rse-skeleton" style="height: 11px; width: 52%;"></div>
                    </div>
                    <div class="rse-skeleton" style="height: 22px; width: 84px; border-radius: 9999px;"></div>
                </div>
            @endfor
        </div>

        <div wire:loading.remove wire:target="handleDashboardRefresh" style="display: flex; flex-direction: column; flex: 1 1 auto;">
            @if ($items === [])
                <div class="rse-ra-empty" data-rse-recent-activity-empty>
                    <p class="rse-ra-empty-title">{{ __('Belum ada aktivitas konten terbaru.') }}</p>
                    <p class="rse-ra-empty-body">
                        {{ __('Pembaruan berita, artikel, promosi, dan layanan akan tampil di sini.') }}
                    </p>
                </div>
            @else
                <ol class="rse-ra-list">
                    @foreach ($items as $item)
                        <li class="rse-ra-item" data-rse-activity-item>
                            <span class="rse-ra-dot" aria-hidden="true"></span>
                            <div class="rse-ra-item-copy">
                                <a href="{{ $item['edit_url'] }}" class="rse-ra-item-link">
                                    {{ $item['title'] }}
                                </a>
                                <p class="rse-ra-item-meta">
                                    {{ $item['module_label'] }} · {{ $item['updated_label'] }}
                                </p>
                            </div>
                            <span class="rse-ra-badge rse-ra-badge--{{ $item['status_key'] }}">
                                {{ $item['status_label'] }}
                            </span>
                        </li>
                    @endforeach
                </ol>
            @endif
        </div>

        @if ($showAllModal)
            <div
                class="rse-ra-modal-backdrop"
                role="dialog"
                aria-modal="true"
                aria-labelledby="rse-ra-modal-title"
                x-data
                x-on:keydown.escape.window="$wire.closeAllActivityModal()"
                x-on:click.self="$wire.closeAllActivityModal()"
                data-rse-recent-activity-modal
            >
                <div class="rse-ra-modal">
                    <div class="rse-ra-modal-head">
                        <h3 id="rse-ra-modal-title" class="rse-ra-title">
                            {{ __('Semua Aktivitas Konten Terbaru') }}
                        </h3>
                        <button
                            type="button"
                            wire:click="closeAllActivityModal"
                            class="rse-ra-modal-close"
                            aria-label="{{ __('Tutup') }}"
                        >
                            &times;
                        </button>
                    </div>
                    <div class="rse-ra-modal-body">
                        @if ($allItems === [])
                            <div class="rse-ra-empty">
                                <p class="rse-ra-empty-title">{{ __('Belum ada aktivitas konten terbaru.') }}</p>
                            </div>
                        @else
                            <ol class="rse-ra-list">
                                @foreach ($allItems as $item)
                                    <li class="rse-ra-item">
                                        <span class="rse-ra-dot" aria-hidden="true"></span>
                                        <div class="rse-ra-item-copy">
                                            <a href="{{ $item['edit_url'] }}" class="rse-ra-item-link">
                                                {{ $item['title'] }}
                                            </a>
                                            <p class="rse-ra-item-meta">
                                                {{ $item['module_label'] }} · {{ $item['updated_label'] }}
                                            </p>
                                        </div>
                                        <span class="rse-ra-badge rse-ra-badge--{{ $item['status_key'] }}">
                                            {{ $item['status_label'] }}
                                        </span>
                                    </li>
                                @endforeach
                            </ol>
                        @endif
                    </div>
                </div>
            </div>
        @endif
    </section>
</x-filament-widgets::widget>
