<x-filament-widgets::widget>
    @php
        $tabKeys = array_values(array_map(static fn (array $t): string => $t['key'], $tabs));
        $defaultUnit = $questionnaireData['units'][0]['type'] ?? 'igd';
    @endphp

    <style>
        .rse-ws-root {
            --rse-surface: var(--rse-slate-surface, #ffffff);
            --rse-surface-muted: var(--rse-slate-muted, #f8fafc);
            --rse-border: var(--rse-slate-border, #cbd5e1);
            --rse-border-subtle: var(--rse-slate-divider, #e2e8f0);
            --rse-text: var(--rse-slate-text, #0f172a);
            --rse-text-secondary: var(--rse-slate-text-secondary, #475569);
            --rse-accent: var(--rse-brand-600, #095988);
            --rse-accent-hover: var(--rse-brand-700, #07476e);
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
            .rse-ws-root {
                padding: 1.25rem 1.375rem;
            }
        }

        .dark .rse-ws-root {
            --rse-surface: var(--rse-slate-surface, #0f172a);
            --rse-surface-muted: var(--rse-slate-muted, #1e293b);
            --rse-border: var(--rse-slate-border, #334155);
            --rse-border-subtle: var(--rse-slate-divider, #233044);
            --rse-text: var(--rse-slate-text, #f8fafc);
            --rse-text-secondary: var(--rse-slate-text-secondary, #cbd5e1);
            --rse-accent: var(--rse-brand-400, #1997e6);
            --rse-accent-hover: var(--rse-brand-300, #52b5f7);
            --rse-accent-text: #0b0f19;
            --rse-link: var(--rse-brand-300, #52b5f7);
            --rse-focus: var(--rse-brand-400, #1997e6);
        }

        .rse-ws-header {
            display: flex;
            flex-wrap: wrap;
            align-items: flex-start;
            justify-content: space-between;
            gap: 0.75rem;
            margin-bottom: 1rem;
        }

        .rse-ws-title {
            font-size: 1.0625rem;
            font-weight: 700;
            margin: 0;
            color: var(--rse-text);
        }

        .rse-ws-subtitle {
            font-size: 0.8125rem;
            color: var(--rse-text-secondary);
            margin: 0.25rem 0 0;
            line-height: 1.45;
        }

        .rse-ws-tablist {
            display: flex;
            flex-wrap: wrap;
            gap: 0.25rem 1.25rem;
            border-bottom: 1px solid var(--rse-border-subtle);
            margin-bottom: 1.125rem;
        }

        .rse-ws-tab {
            display: inline-flex;
            align-items: center;
            gap: 0.4375rem;
            min-height: 44px;
            padding: 0.5rem 0.125rem;
            border: none;
            border-bottom: 2px solid transparent;
            margin-bottom: -1px;
            background: transparent;
            color: var(--rse-text-secondary);
            font-size: 0.875rem;
            font-weight: 600;
            cursor: pointer;
            transition: color 150ms ease, border-color 150ms ease;
        }

        .rse-ws-tab:hover {
            color: var(--rse-text);
        }

        .rse-ws-tab:active {
            color: var(--rse-link);
            transform: translateY(1px);
        }

        .rse-ws-tab:disabled,
        .rse-ws-btn:disabled,
        .rse-ws-btn-secondary:disabled,
        .rse-ws-unit-btn:disabled {
            opacity: 0.55;
            cursor: not-allowed;
        }

        .rse-ws-tab[aria-selected="true"] {
            color: var(--rse-link);
            border-bottom-color: var(--rse-link);
        }

        .rse-ws-tab-count {
            font-size: 0.75rem;
            font-weight: 600;
            color: var(--rse-text-secondary);
        }

        .rse-ws-tab[aria-selected="true"] .rse-ws-tab-count {
            color: var(--rse-link);
        }

        .rse-ws-tab:focus-visible,
        .rse-ws-btn:focus-visible,
        .rse-ws-btn-secondary:focus-visible,
        .rse-ws-link:focus-visible,
        .rse-ws-unit-btn:focus-visible {
            outline: 2px solid var(--rse-focus);
            outline-offset: 2px;
        }

        .rse-ws-bar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.875rem;
            padding-bottom: 0.875rem;
            margin-bottom: 1rem;
            border-bottom: 1px solid var(--rse-border-subtle);
        }

        .rse-ws-metrics {
            display: flex;
            flex-wrap: wrap;
            gap: 0.75rem 1.5rem;
        }

        .rse-ws-metric {
            display: flex;
            flex-direction: column;
            gap: 0.125rem;
        }

        .rse-ws-metric-label {
            font-size: 0.75rem;
            color: var(--rse-text-secondary);
        }

        .rse-ws-metric-val {
            font-size: 1.125rem;
            font-weight: 700;
            color: var(--rse-text);
            line-height: 1.2;
        }

        .rse-ws-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
        }

        .rse-ws-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 44px;
            padding: 0.5rem 0.9375rem;
            border-radius: 0.5rem;
            background-color: var(--rse-accent);
            color: var(--rse-accent-text);
            font-size: 0.8125rem;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            transition: background-color 150ms ease;
        }

        .rse-ws-btn:hover {
            background-color: var(--rse-accent-hover);
        }

        .rse-ws-btn:active {
            background-color: var(--rse-accent-hover);
            transform: translateY(1px);
        }

        .rse-ws-btn-secondary {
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

        .rse-ws-btn-secondary:hover {
            background-color: var(--rse-surface-muted);
            border-color: var(--rse-link);
        }

        .rse-ws-btn-secondary:active {
            background-color: var(--rse-surface-muted);
            border-color: var(--rse-link);
            transform: translateY(1px);
        }

        .rse-ws-two-col {
            display: grid;
            grid-template-columns: 1fr;
            gap: 1.25rem;
        }

        @media (min-width: 1024px) {
            .rse-ws-two-col {
                grid-template-columns: minmax(0, 1fr) minmax(0, 1.15fr);
                gap: 1.5rem;
            }
        }

        .rse-ws-col-title {
            font-size: 0.8125rem;
            font-weight: 700;
            color: var(--rse-text-secondary);
            margin: 0 0 0.625rem;
        }

        .rse-ws-list {
            display: flex;
            flex-direction: column;
            border-top: 1px solid var(--rse-border-subtle);
        }

        .rse-ws-row {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.5rem 1rem;
            padding: 0.75rem 0;
            border-bottom: 1px solid var(--rse-border-subtle);
        }

        .rse-ws-row-main {
            min-width: 0;
            flex: 1 1 200px;
        }

        .rse-ws-row-title {
            font-size: 0.875rem;
            font-weight: 600;
            color: var(--rse-text);
            margin: 0;
        }

        .rse-ws-row-meta {
            font-size: 0.78125rem;
            color: var(--rse-text-secondary);
            margin: 0.1875rem 0 0;
            line-height: 1.4;
        }

        .rse-ws-row-actions {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.75rem;
        }

        .rse-ws-link {
            display: inline-flex;
            align-items: center;
            min-height: 44px;
            font-size: 0.8125rem;
            font-weight: 600;
            color: var(--rse-link);
            text-decoration: none;
            cursor: pointer;
            white-space: nowrap;
        }

        .rse-ws-link:hover {
            text-decoration: underline;
            text-underline-offset: 2px;
        }

        .rse-ws-link-muted {
            color: var(--rse-text-secondary);
        }

        .rse-ws-link-muted:hover {
            color: var(--rse-text);
        }

        .rse-ws-status {
            display: inline-flex;
            align-items: center;
            padding: 0.125rem 0.5rem;
            border-radius: 0.375rem;
            font-size: 0.75rem;
            font-weight: 600;
            white-space: nowrap;
        }

        .rse-ws-status--baru,
        .rse-ws-status--new,
        .rse-ws-status--draft,
        .rse-ws-status--high,
        .rse-ws-status--approaching {
            background-color: #fef3c7;
            color: #92400e;
        }

        .dark .rse-ws-status--baru,
        .dark .rse-ws-status--new,
        .dark .rse-ws-status--draft,
        .dark .rse-ws-status--high,
        .dark .rse-ws-status--approaching {
            background-color: #451a03;
            color: #fde68a;
        }

        .rse-ws-status--critical,
        .rse-ws-status--breached,
        .rse-ws-status--resolved_late {
            background-color: #ffe4e6;
            color: #9f1239;
        }

        .dark .rse-ws-status--critical,
        .dark .rse-ws-status--breached,
        .dark .rse-ws-status--resolved_late {
            background-color: #4c0519;
            color: #fecdd3;
        }

        .rse-ws-status--diproses,
        .rse-ws-status--contacted,
        .rse-ws-status--qualified,
        .rse-ws-status--medium,
        .rse-ws-status--on_track {
            background-color: #e0f2fe;
            color: #075985;
        }

        .dark .rse-ws-status--diproses,
        .dark .rse-ws-status--contacted,
        .dark .rse-ws-status--qualified,
        .dark .rse-ws-status--medium,
        .dark .rse-ws-status--on_track {
            background-color: #082f49;
            color: #bae6fd;
        }

        .rse-ws-status--low,
        .rse-ws-status--closed,
        .rse-ws-status--unscheduled {
            background-color: #e2e8f0;
            color: #334155;
        }

        .dark .rse-ws-status--low,
        .dark .rse-ws-status--closed,
        .dark .rse-ws-status--unscheduled {
            background-color: #1e293b;
            color: #cbd5e1;
        }

        .rse-ws-status--selesai,
        .rse-ws-status--converted,
        .rse-ws-status--published,
        .rse-ws-status--resolved_on_time {
            background-color: #d1fae5;
            color: #065f46;
        }

        .dark .rse-ws-status--selesai,
        .dark .rse-ws-status--converted,
        .dark .rse-ws-status--published,
        .dark .rse-ws-status--resolved_on_time {
            background-color: #064e3b;
            color: #a7f3d0;
        }

        .rse-ws-sla-alert {
            display: inline-flex;
            align-items: center;
            min-height: 44px;
            padding: 0.4375rem 0.75rem;
            border-radius: 0.5rem;
            font-size: 0.8125rem;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            transition: opacity 150ms ease;
        }

        .rse-ws-sla-alert:hover {
            text-decoration: underline;
            text-underline-offset: 2px;
        }

        .rse-ws-sla-alert:focus-visible {
            outline: 2px solid var(--rse-focus);
            outline-offset: 2px;
        }

        .rse-ws-sla-alert--danger {
            background-color: #ffe4e6;
            color: #9f1239;
        }

        .dark .rse-ws-sla-alert--danger {
            background-color: #4c0519;
            color: #fecdd3;
        }

        .rse-ws-sla-alert--warning {
            background-color: #fef3c7;
            color: #92400e;
        }

        .dark .rse-ws-sla-alert--warning {
            background-color: #451a03;
            color: #fde68a;
        }

        .rse-ws-empty {
            padding: 1.5rem 1.25rem;
            border-radius: 0.5rem;
            border: 1px dashed var(--rse-border);
            background-color: var(--rse-surface-muted);
            text-align: left;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 0.875rem;
        }

        .rse-ws-empty-title {
            margin: 0;
            font-size: 0.875rem;
            font-weight: 600;
            color: var(--rse-text);
        }

        .rse-ws-empty-body {
            margin: 0.25rem 0 0;
            font-size: 0.8125rem;
            color: var(--rse-text-secondary);
            line-height: 1.45;
        }

        .rse-ws-table-wrap {
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }

        .rse-ws-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.8125rem;
        }

        .rse-ws-table th {
            text-align: left;
            padding: 0.5625rem 0.75rem;
            font-size: 0.75rem;
            font-weight: 600;
            color: var(--rse-text-secondary);
            border-bottom: 1px solid var(--rse-border);
            white-space: nowrap;
        }

        .rse-ws-table td {
            padding: 0.625rem 0.75rem;
            border-bottom: 1px solid var(--rse-border-subtle);
            vertical-align: middle;
        }

        .rse-ws-table tr:last-child td {
            border-bottom: none;
        }

        .rse-ws-mono {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 0.78125rem;
            font-weight: 600;
        }

        .rse-ws-unit-tabs {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
        }

        .rse-ws-unit-btn {
            min-height: 44px;
            padding: 0.4375rem 0.875rem;
            border-radius: 0.5rem;
            border: 1px solid var(--rse-border);
            background-color: transparent;
            color: var(--rse-text);
            font-size: 0.8125rem;
            font-weight: 600;
            cursor: pointer;
            transition: background-color 150ms ease, border-color 150ms ease, color 150ms ease;
        }

        .rse-ws-unit-btn:hover {
            background-color: var(--rse-surface-muted);
        }

        .rse-ws-unit-btn:active {
            background-color: var(--rse-surface-muted);
            transform: translateY(1px);
        }

        .rse-ws-unit-btn[aria-pressed="true"] {
            border-color: var(--rse-link);
            color: var(--rse-link);
            background-color: var(--rse-surface-muted);
        }

        .rse-ws-aspects {
            display: grid;
            grid-template-columns: 1fr;
            gap: 0.875rem;
            margin-bottom: 1rem;
        }

        @media (min-width: 768px) {
            .rse-ws-aspects {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        .rse-ws-aspect-box {
            border: 1px solid var(--rse-border-subtle);
            border-radius: 0.5rem;
            padding: 0.875rem 1rem;
            background-color: var(--rse-surface-muted);
        }

        .rse-ws-aspect-list {
            list-style: none;
            margin: 0;
            padding: 0;
            display: flex;
            flex-direction: column;
            gap: 0.4375rem;
            font-size: 0.8125rem;
        }

        .rse-ws-aspect-item {
            display: flex;
            justify-content: space-between;
            gap: 0.75rem;
        }

        @media (prefers-reduced-motion: reduce) {
            .rse-ws-tab,
            .rse-ws-btn,
            .rse-ws-btn-secondary,
            .rse-ws-unit-btn,
            .rse-ws-sla-alert {
                transition: none;
            }

            .rse-ws-tab:active,
            .rse-ws-btn:active,
            .rse-ws-btn-secondary:active,
            .rse-ws-unit-btn:active {
                transform: none;
            }
        }
    </style>

    <section
        class="rse-ws-root"
        data-rse-patient-voice-workspace
        x-data="{
            tab: @js($defaultTab),
            unit: @js($defaultUnit),
            tabKeys: @js($tabKeys),
            selectTab(nextKey) {
                if (! nextKey) return;
                this.tab = nextKey;
                this.$nextTick(() => {
                    this.$el.querySelector('[data-rse-pv-tab=&quot;' + this.tab + '&quot;]')?.focus();
                });
            },
            moveTab(step) {
                const idx = this.tabKeys.indexOf(this.tab);
                if (idx === -1 || this.tabKeys.length < 2) return;
                const next = (idx + step + this.tabKeys.length) % this.tabKeys.length;
                this.selectTab(this.tabKeys[next]);
            }
        }"
    >
        <div class="rse-ws-header">
            <div>
                <h2 class="rse-ws-title">{{ $workspaceTitle }}</h2>
                @if ($workspaceSubtitle !== '')
                    <p class="rse-ws-subtitle">{{ $workspaceSubtitle }}</p>
                @endif
            </div>
        </div>

        @if (! $singleMode && count($tabs) > 1)
            <div class="rse-ws-tablist" role="tablist" aria-label="{{ __('Area Kerja Dasbor') }}">
                @foreach ($tabs as $item)
                    <button
                        type="button"
                        role="tab"
                        id="rse-ws-tab-{{ $item['key'] }}"
                        aria-controls="rse-ws-panel-{{ $item['key'] }}"
                        x-bind:aria-selected="(tab === @js($item['key'])).toString()"
                        x-bind:tabindex="tab === @js($item['key']) ? 0 : -1"
                        x-on:click="tab = @js($item['key'])"
                        x-on:keydown.arrow-right.prevent="moveTab(1)"
                        x-on:keydown.arrow-left.prevent="moveTab(-1)"
                        x-on:keydown.home.prevent="selectTab(tabKeys[0])"
                        x-on:keydown.end.prevent="selectTab(tabKeys[tabKeys.length - 1])"
                        class="rse-ws-tab"
                        data-rse-pv-tab="{{ $item['key'] }}"
                    >
                        <span>{{ $item['label'] }}</span>
                        <span class="rse-ws-tab-count">{{ $item['count_text'] }}</span>
                    </button>
                @endforeach
            </div>
        @endif

        @if ($contentData !== null)
            <div
                id="rse-ws-panel-content"
                @if (! $singleMode)
                    role="tabpanel"
                    aria-labelledby="rse-ws-tab-content"
                    x-show="tab === 'content'"
                    x-cloak
                @endif
                data-rse-pv-panel="content"
            >
                <div class="rse-ws-two-col">
                    <div>
                        <h3 class="rse-ws-col-title">{{ __('Modul yang Dikelola') }}</h3>
                        <div class="rse-ws-list">
                            @foreach ($contentData['modules'] as $mod)
                                <div class="rse-ws-row">
                                    <div class="rse-ws-row-main">
                                        <p class="rse-ws-row-title">{{ $mod['label'] }}</p>
                                        <p class="rse-ws-row-meta">
                                            {{ __(':published tayang, :draft draf', ['published' => $mod['published'], 'draft' => $mod['draft']]) }}
                                        </p>
                                    </div>
                                    <div class="rse-ws-row-actions">
                                        @if ($mod['draft_url'])
                                            <a href="{{ $mod['draft_url'] }}" class="rse-ws-link">
                                                {{ __('Tinjau Draf') }}
                                            </a>
                                        @endif
                                        @if ($mod['create_url'])
                                            <a href="{{ $mod['create_url'] }}" class="rse-ws-link">
                                                {{ __('Buat') }}
                                            </a>
                                        @endif
                                        <a href="{{ $mod['index_url'] }}" class="rse-ws-link rse-ws-link-muted">
                                            {{ __('Buka') }}
                                        </a>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <div>
                        <h3 class="rse-ws-col-title">{{ __('Draf & Pembaruan Terbaru') }}</h3>
                        @if ($contentData['recent_items'] === [])
                            <div class="rse-ws-empty">
                                <div>
                                    <p class="rse-ws-empty-title">{{ __('Belum ada konten tersimpan.') }}</p>
                                    <p class="rse-ws-empty-body">
                                        {{ __('Buat konten pertama pada salah satu modul yang Anda kelola untuk mulai menerbitkan informasi rumah sakit.') }}
                                    </p>
                                </div>
                                @if ($contentData['first_create_url'])
                                    <a href="{{ $contentData['first_create_url'] }}" class="rse-ws-btn">
                                        {{ $contentData['first_create_label'] }}
                                    </a>
                                @endif
                            </div>
                        @else
                            <div class="rse-ws-list">
                                @foreach ($contentData['recent_items'] as $entry)
                                    <div class="rse-ws-row">
                                        <div class="rse-ws-row-main">
                                            <p class="rse-ws-row-title">{{ $entry['title'] }}</p>
                                            <p class="rse-ws-row-meta">
                                                {{ $entry['module_label'] }} · {{ $entry['updated_label'] }}
                                            </p>
                                        </div>
                                        <div class="rse-ws-row-actions">
                                            <span class="rse-ws-status rse-ws-status--{{ $entry['is_draft'] ? 'draft' : 'published' }}">
                                                {{ $entry['status_label'] }}
                                            </span>
                                            <a href="{{ $entry['edit_url'] }}" class="rse-ws-link">
                                                {{ __('Buka') }}
                                            </a>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        @endif

        @if ($feedbackData !== null)
            <div
                id="rse-ws-panel-feedback"
                @if (! $singleMode)
                    role="tabpanel"
                    aria-labelledby="rse-ws-tab-feedback"
                    x-show="tab === 'feedback'"
                    x-cloak
                @endif
                data-rse-pv-panel="feedback"
            >
                <div class="rse-ws-bar">
                    <div class="rse-ws-metrics">
                        <div class="rse-ws-metric">
                            <span class="rse-ws-metric-label">{{ __('Total') }}</span>
                            <span class="rse-ws-metric-val">{{ $feedbackData['summary']['total'] }}</span>
                        </div>
                        <div class="rse-ws-metric">
                            <span class="rse-ws-metric-label">{{ __('Baru') }}</span>
                            <span class="rse-ws-metric-val">{{ $feedbackData['summary']['baru'] }}</span>
                        </div>
                        <div class="rse-ws-metric">
                            <span class="rse-ws-metric-label">{{ __('Diproses') }}</span>
                            <span class="rse-ws-metric-val">{{ $feedbackData['summary']['diproses'] }}</span>
                        </div>
                        <div class="rse-ws-metric">
                            <span class="rse-ws-metric-label">{{ __('Selesai') }}</span>
                            <span class="rse-ws-metric-val">{{ $feedbackData['summary']['selesai'] }}</span>
                        </div>
                    </div>
                    <div class="rse-ws-actions">
                        @if ($feedbackData['sla_breached_url'])
                            <a
                                href="{{ $feedbackData['sla_breached_url'] }}"
                                class="rse-ws-sla-alert rse-ws-sla-alert--danger"
                                data-rse-sla-alert="breached"
                            >
                                {{ __(':count Lewat SLA', ['count' => $feedbackData['summary']['sla_breached']]) }}
                            </a>
                        @endif
                        @if ($feedbackData['sla_approaching_url'])
                            <a
                                href="{{ $feedbackData['sla_approaching_url'] }}"
                                class="rse-ws-sla-alert rse-ws-sla-alert--warning"
                                data-rse-sla-alert="approaching"
                            >
                                {{ __(':count Mendekati SLA', ['count' => $feedbackData['summary']['sla_approaching']]) }}
                            </a>
                        @endif
                        <a href="{{ $feedbackData['index_url'] }}" class="rse-ws-btn-secondary">
                            {{ __('Lihat Semua') }}
                        </a>
                    </div>
                </div>

                @if ($feedbackData['latest'] === [])
                    <div class="rse-ws-empty">
                        <div>
                            <p class="rse-ws-empty-title">{{ __('Belum ada kritik dan saran masuk.') }}</p>
                            <p class="rse-ws-empty-body">
                                {{ __('Laporan yang dikirim pasien melalui situs web rumah sakit akan tampil otomatis di sini.') }}
                            </p>
                        </div>
                    </div>
                @else
                    <div class="rse-ws-table-wrap">
                        <table class="rse-ws-table">
                            <thead>
                                <tr>
                                    <th>{{ __('Tiket') }}</th>
                                    <th>{{ __('Prioritas') }}</th>
                                    <th>{{ __('Unit Tujuan') }}</th>
                                    <th>{{ __('Ringkasan Keluhan') }}</th>
                                    <th>{{ __('Status') }}</th>
                                    <th>{{ __('Status SLA') }}</th>
                                    <th>{{ __('Dikirim') }}</th>
                                    <th>{{ __('Aksi') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($feedbackData['latest'] as $row)
                                    <tr>
                                        <td class="rse-ws-mono">{{ $row['ticket'] }}</td>
                                        <td>
                                            <span class="rse-ws-status rse-ws-status--{{ $row['priority'] }}">
                                                {{ $row['priority_label'] }}
                                            </span>
                                        </td>
                                        <td>{{ $row['unit'] }}</td>
                                        <td>{{ $row['detail'] }}</td>
                                        <td>
                                            <span class="rse-ws-status rse-ws-status--{{ $row['status'] }}">
                                                {{ $row['status_label'] }}
                                            </span>
                                        </td>
                                        <td>
                                            <span class="rse-ws-status rse-ws-status--{{ $row['sla_status'] }}">
                                                {{ $row['sla_label'] }}
                                            </span>
                                        </td>
                                        <td>{{ $row['submitted'] }}</td>
                                        <td>
                                            <a href="{{ $row['url'] }}" class="rse-ws-link">{{ __('Lihat') }}</a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        @endif

        @if ($questionnaireData !== null)
            <div
                id="rse-ws-panel-questionnaires"
                @if (! $singleMode)
                    role="tabpanel"
                    aria-labelledby="rse-ws-tab-questionnaires"
                    x-show="tab === 'questionnaires'"
                    x-cloak
                @endif
                data-rse-pv-panel="questionnaires"
            >
                <div class="rse-ws-bar">
                    <div class="rse-ws-unit-tabs" role="group" aria-label="{{ __('Layanan') }}">
                        @foreach ($questionnaireData['units'] as $unitItem)
                            <button
                                type="button"
                                class="rse-ws-unit-btn"
                                x-bind:aria-pressed="(unit === @js($unitItem['type'])).toString()"
                                x-on:click="unit = @js($unitItem['type'])"
                            >
                                {{ $unitItem['label'] }} ({{ $unitItem['total'] }})
                            </button>
                        @endforeach
                    </div>
                    <a href="{{ $questionnaireData['index_url'] }}" class="rse-ws-btn-secondary">
                        {{ __('Lihat Semua') }}
                    </a>
                </div>

                @foreach ($questionnaireData['units'] as $unitItem)
                    <div x-show="unit === @js($unitItem['type'])" x-cloak>
                        @if ($unitItem['total'] === 0)
                            <div class="rse-ws-empty">
                                <div>
                                    <p class="rse-ws-empty-title">
                                        {{ __('Belum ada respons kuesioner untuk unit :unit.', ['unit' => $unitItem['label']]) }}
                                    </p>
                                    <p class="rse-ws-empty-body">
                                        {{ __('Hasil survei yang diisi pasien melalui situs web atau kode QR akan direkap otomatis di sini.') }}
                                    </p>
                                </div>
                            </div>
                        @else
                            <div class="rse-ws-bar">
                                <div class="rse-ws-metrics">
                                    <div class="rse-ws-metric">
                                        <span class="rse-ws-metric-label">{{ __('Skor Positif') }}</span>
                                        <span class="rse-ws-metric-val">{{ $unitItem['satisfaction'] }}%</span>
                                    </div>
                                    <div class="rse-ws-metric">
                                        <span class="rse-ws-metric-label">{{ __('Total Respons') }}</span>
                                        <span class="rse-ws-metric-val">{{ $unitItem['total'] }}</span>
                                    </div>
                                </div>
                            </div>

                            <div class="rse-ws-aspects">
                                <div class="rse-ws-aspect-box">
                                    <h3 class="rse-ws-col-title">{{ __('3 Aspek Tertinggi') }}</h3>
                                    <ul class="rse-ws-aspect-list">
                                        @foreach ($unitItem['highest'] as $aspect)
                                            <li class="rse-ws-aspect-item">
                                                <span>{{ $aspect['label'] }}</span>
                                                <strong>{{ $aspect['percent'] }}%</strong>
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>
                                <div class="rse-ws-aspect-box">
                                    <h3 class="rse-ws-col-title">{{ __('3 Aspek Perlu Perhatian') }}</h3>
                                    <ul class="rse-ws-aspect-list">
                                        @foreach ($unitItem['lowest'] as $aspect)
                                            <li class="rse-ws-aspect-item">
                                                <span>{{ $aspect['label'] }}</span>
                                                <strong>{{ $aspect['percent'] }}%</strong>
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>
                            </div>

                            <div class="rse-ws-table-wrap">
                                <table class="rse-ws-table">
                                    <thead>
                                        <tr>
                                            <th>{{ __('Skor Positif') }}</th>
                                            <th>{{ __('Cara Bayar') }}</th>
                                            <th>{{ __('Kelompok Usia') }}</th>
                                            <th>{{ __('Saran') }}</th>
                                            <th>{{ __('Dikirim') }}</th>
                                            <th>{{ __('Aksi') }}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($unitItem['latest'] as $row)
                                            <tr>
                                                <td><strong>{{ $row['score_percent'] }}%</strong></td>
                                                <td>{{ $row['payment'] }}</td>
                                                <td>{{ $row['age'] }}</td>
                                                <td>{{ $row['suggestions'] }}</td>
                                                <td>{{ $row['submitted'] }}</td>
                                                <td>
                                                    <a href="{{ $row['url'] }}" class="rse-ws-link">{{ __('Lihat') }}</a>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif

        @if ($dynamicData !== null)
            <div
                id="rse-ws-panel-dynamic_forms"
                @if (! $singleMode)
                    role="tabpanel"
                    aria-labelledby="rse-ws-tab-dynamic_forms"
                    x-show="tab === 'dynamic_forms'"
                    x-cloak
                @endif
                data-rse-pv-panel="dynamic_forms"
            >
                <div class="rse-ws-bar">
                    <div class="rse-ws-metrics">
                        @if ($dynamicData['can_view_forms'])
                            <div class="rse-ws-metric">
                                <span class="rse-ws-metric-label">{{ __('Formulir Terpublikasi') }}</span>
                                <span class="rse-ws-metric-val">{{ $dynamicData['active_forms_count'] }}</span>
                            </div>
                        @endif
                        @if ($dynamicData['can_view_submissions'])
                            <div class="rse-ws-metric">
                                <span class="rse-ws-metric-label">{{ __('Total Respons Masuk') }}</span>
                                <span class="rse-ws-metric-val">{{ $dynamicData['total_submissions_count'] }}</span>
                            </div>
                        @endif
                    </div>
                    <div class="rse-ws-actions">
                        @if ($dynamicData['create_form_url'])
                            <a href="{{ $dynamicData['create_form_url'] }}" class="rse-ws-btn">
                                {{ __('Buat Formulir') }}
                            </a>
                        @endif
                        @if ($dynamicData['forms_index_url'])
                            <a href="{{ $dynamicData['forms_index_url'] }}" class="rse-ws-btn-secondary">
                                {{ __('Kelola Formulir') }}
                            </a>
                        @endif
                        @if ($dynamicData['submissions_index_url'])
                            <a href="{{ $dynamicData['submissions_index_url'] }}" class="rse-ws-btn-secondary">
                                {{ __('Lihat Semua') }}
                            </a>
                        @endif
                    </div>
                </div>

                <div class="rse-ws-two-col">
                    @if ($dynamicData['can_view_forms'])
                        <div>
                            <h3 class="rse-ws-col-title">{{ __('Formulir Aktif Terbaru') }}</h3>
                            @if ($dynamicData['active_forms'] === [])
                                <div class="rse-ws-empty">
                                    <div>
                                        <p class="rse-ws-empty-title">{{ __('Belum ada formulir kustom yang dipublikasikan.') }}</p>
                                        <p class="rse-ws-empty-body">
                                            {{ __('Publikasikan formulir survei atau pendaftaran baru untuk mulai mengumpulkan respons pasien.') }}
                                        </p>
                                    </div>
                                </div>
                            @else
                                <div class="rse-ws-list">
                                    @foreach ($dynamicData['active_forms'] as $formItem)
                                        <div class="rse-ws-row">
                                            <div class="rse-ws-row-main">
                                                <p class="rse-ws-row-title">{{ $formItem['title'] }}</p>
                                                <p class="rse-ws-row-meta">
                                                    {{ $formItem['mode'] }} · {{ __(':count respons', ['count' => $formItem['submissions_count']]) }}
                                                </p>
                                            </div>
                                            <a href="{{ $formItem['analytics_url'] }}" class="rse-ws-link">
                                                {{ __('Analitik') }}
                                            </a>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endif

                    @if ($dynamicData['can_view_submissions'])
                        <div>
                            <h3 class="rse-ws-col-title">{{ __('Respons Formulir Terbaru') }}</h3>
                            @if ($dynamicData['latest_submissions'] === [])
                                <div class="rse-ws-empty">
                                    <div>
                                        <p class="rse-ws-empty-title">{{ __('Belum ada respons formulir kustom masuk.') }}</p>
                                        <p class="rse-ws-empty-body">
                                            {{ __('Respons yang masuk melalui tautan formulir atau kode QR akan tampil di sini.') }}
                                        </p>
                                    </div>
                                </div>
                            @else
                                <div class="rse-ws-list">
                                    @foreach ($dynamicData['latest_submissions'] as $subItem)
                                        <div class="rse-ws-row">
                                            <div class="rse-ws-row-main">
                                                <p class="rse-ws-row-title">{{ $subItem['response_label'] }} · {{ $subItem['form_title'] }}</p>
                                                <p class="rse-ws-row-meta">{{ $subItem['mode_label'] }} · {{ $subItem['submitted_at'] }}</p>
                                            </div>
                                            <a href="{{ $subItem['view_url'] }}" class="rse-ws-link">
                                                {{ __('Lihat') }}
                                            </a>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endif
                </div>
            </div>
        @endif

        @if ($crmLeadsData !== null)
            <div
                id="rse-ws-panel-crm_leads"
                @if (! $singleMode)
                    role="tabpanel"
                    aria-labelledby="rse-ws-tab-crm_leads"
                    x-show="tab === 'crm_leads'"
                    x-cloak
                @endif
                data-rse-pv-panel="crm_leads"
            >
                <div class="rse-ws-bar">
                    <div class="rse-ws-metrics">
                        <div class="rse-ws-metric">
                            <span class="rse-ws-metric-label">{{ __('Baru') }}</span>
                            <span class="rse-ws-metric-val">{{ $crmLeadsData['summary']['new'] }}</span>
                        </div>
                        <div class="rse-ws-metric">
                            <span class="rse-ws-metric-label">{{ __('Sedang Ditindaklanjuti') }}</span>
                            <span class="rse-ws-metric-val">{{ $crmLeadsData['summary']['in_follow_up'] }}</span>
                        </div>
                        <div class="rse-ws-metric">
                            <span class="rse-ws-metric-label">{{ __('Terkonversi') }}</span>
                            <span class="rse-ws-metric-val">{{ $crmLeadsData['summary']['converted'] }}</span>
                        </div>
                        <div class="rse-ws-metric">
                            <span class="rse-ws-metric-label">{{ __('Total') }}</span>
                            <span class="rse-ws-metric-val">{{ $crmLeadsData['summary']['total'] }}</span>
                        </div>
                    </div>
                    <div class="rse-ws-actions">
                        @if ($crmLeadsData['new_filter_url'])
                            <a href="{{ $crmLeadsData['new_filter_url'] }}" class="rse-ws-btn">
                                {{ __('Lihat :count Baru', ['count' => $crmLeadsData['summary']['new']]) }}
                            </a>
                        @endif
                        <a href="{{ $crmLeadsData['index_url'] }}" class="rse-ws-btn-secondary">
                            {{ __('Buka Prospek Pasien') }}
                        </a>
                    </div>
                </div>

                <h3 class="rse-ws-col-title">{{ __('Prospek Pasien Terbaru') }}</h3>
                @if ($crmLeadsData['latest'] === [])
                    <div class="rse-ws-empty">
                        <div>
                            <p class="rse-ws-empty-title">{{ __('Belum ada prospek pasien masuk.') }}</p>
                            <p class="rse-ws-empty-body">
                                {{ __('Permintaan informasi dari halaman promo, fasilitas, dan ruang perawatan akan tampil di sini.') }}
                            </p>
                        </div>
                    </div>
                @else
                    <div class="rse-ws-list">
                        @foreach ($crmLeadsData['latest'] as $leadItem)
                            <div class="rse-ws-row">
                                <div class="rse-ws-row-main">
                                    <p class="rse-ws-row-title">{{ $leadItem['lead_code'] }} · {{ $leadItem['topic'] }}</p>
                                    <p class="rse-ws-row-meta">{{ $leadItem['source_label'] }} · {{ $leadItem['submitted_at'] }}</p>
                                </div>
                                <div class="rse-ws-row-actions">
                                    <span class="rse-ws-status rse-ws-status--{{ $leadItem['status'] }}">
                                        {{ $leadItem['status_label'] }}
                                    </span>
                                    <a href="{{ $leadItem['view_url'] }}" class="rse-ws-link">
                                        {{ __('Lihat') }}
                                    </a>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        @endif
    </section>
</x-filament-widgets::widget>
