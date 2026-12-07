<x-filament-widgets::widget>
    @php
        $tabKeys = array_values(array_map(static fn (array $t): string => $t['key'], $tabs));
        $activeUnitData = null;
        if (is_array($questionnaireData)) {
            foreach ($questionnaireData['units'] as $unitCandidate) {
                if ($unitCandidate['type'] === $activeUnit) {
                    $activeUnitData = $unitCandidate;
                    break;
                }
            }
            $activeUnitData ??= $questionnaireData['units'][0] ?? null;
        }
    @endphp

    <style>
        .rse-ws-root {
            background-color: var(--rse-slate-surface);
            border: 1px solid var(--rse-slate-border);
            border-radius: 16px;
            padding: 20px 22px;
            color: var(--rse-slate-text);
            font-variant-numeric: tabular-nums;
        }

        .rse-ws-header {
            display: flex;
            flex-wrap: wrap;
            align-items: flex-start;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 10px;
        }

        .rse-ws-title {
            font-size: 1rem;
            font-weight: 700;
            line-height: 1.3;
            margin: 0;
            color: var(--rse-slate-text);
        }

        .rse-ws-subtitle {
            font-size: 0.8125rem;
            color: var(--rse-slate-text-secondary);
            margin: 4px 0 0;
            line-height: 1.45;
        }

        .rse-ws-tablist {
            display: flex;
            flex-wrap: nowrap;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
            gap: 20px;
            border-bottom: 1px solid var(--rse-slate-divider);
            margin-bottom: 12px;
        }

        .rse-ws-tab {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            min-height: 44px;
            padding: 6px 2px;
            border: 0;
            border-bottom: 2px solid transparent;
            margin-bottom: -1px;
            background: transparent;
            color: var(--rse-slate-text-secondary);
            font-size: 0.84375rem;
            font-weight: 600;
            white-space: nowrap;
            flex-shrink: 0;
            transition: color 150ms ease, border-color 150ms ease;
        }

        .rse-ws-tab:hover {
            color: var(--rse-slate-text);
        }

        .rse-ws-tab[aria-selected="true"] {
            color: var(--rse-brand-link-teal);
            border-bottom-color: var(--rse-brand-link-teal);
        }

        .rse-ws-tab:focus-visible,
        .rse-ws-action-open:focus-visible,
        .rse-ws-action-create:focus-visible,
        .rse-ws-draft-link:focus-visible,
        .rse-ws-link:focus-visible,
        .rse-ws-unit-btn:focus-visible,
        .rse-ws-sla-alert:focus-visible {
            outline: 2px solid var(--rse-brand-focus);
            outline-offset: 2px;
        }

        .rse-ws-table-wrap {
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }

        .rse-ws-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.84375rem;
        }

        .rse-ws-table th {
            text-align: left;
            padding: 10px 12px;
            font-size: 0.75rem;
            font-weight: 600;
            color: var(--rse-slate-text-secondary);
            border-bottom: 1px solid var(--rse-slate-border);
            white-space: nowrap;
        }

        .rse-ws-table td {
            padding: 10px 12px;
            border-bottom: 1px solid var(--rse-slate-divider);
            vertical-align: middle;
        }

        .rse-ws-table tbody tr:last-child td {
            border-bottom: none;
        }

        .rse-ws-content-table {
            min-width: 520px;
        }

        .rse-ws-content-table td {
            height: 46px;
            padding: 0 10px;
        }

        .rse-ws-content-table td:first-child {
            padding-left: 0;
            font-weight: 600;
            color: var(--rse-slate-text);
            width: 36%;
        }

        .rse-ws-content-table td:nth-child(2),
        .rse-ws-content-table td:nth-child(3) {
            width: 22%;
            white-space: nowrap;
        }

        .rse-ws-content-table td:last-child {
            padding-right: 0;
            text-align: right;
            white-space: nowrap;
        }

        .rse-ws-count--active {
            color: var(--rse-slate-text);
            font-weight: 600;
        }

        .rse-ws-count--zero {
            color: var(--rse-slate-text-muted);
            font-weight: 500;
        }

        .rse-ws-draft-link {
            display: inline-flex;
            align-items: center;
            min-height: 44px;
            color: var(--rse-warning-text);
            font-weight: 600;
            text-decoration: none;
            border-radius: 6px;
        }

        .rse-ws-draft-link:hover {
            text-decoration: underline;
            text-underline-offset: 2px;
        }

        .rse-ws-row-actions-inline {
            display: inline-flex;
            align-items: center;
            justify-content: flex-end;
            gap: 14px;
        }

        .rse-ws-action-open {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 44px;
            padding-inline: 4px;
            border-radius: 6px;
            color: var(--rse-brand-link);
            font-size: 0.8125rem;
            font-weight: 600;
            text-decoration: none;
        }

        .rse-ws-action-create {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 44px;
            padding-inline: 4px;
            border-radius: 6px;
            color: var(--rse-brand-link-teal);
            font-size: 0.8125rem;
            font-weight: 600;
            text-decoration: none;
        }

        .rse-ws-action-open:hover,
        .rse-ws-action-create:hover,
        .rse-ws-link:hover {
            text-decoration: underline;
            text-underline-offset: 2px;
        }

        .rse-ws-bar {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding-bottom: 14px;
            margin-bottom: 14px;
            border-bottom: 1px solid var(--rse-slate-divider);
        }

        .rse-ws-metrics {
            display: flex;
            flex-wrap: wrap;
            gap: 12px 24px;
        }

        .rse-ws-metric {
            display: flex;
            flex-direction: column;
            gap: 2px;
        }

        .rse-ws-metric-label {
            font-size: 0.75rem;
            color: var(--rse-slate-text-secondary);
        }

        .rse-ws-metric-val {
            font-size: 1.125rem;
            font-weight: 700;
            color: var(--rse-slate-text);
            line-height: 1.2;
        }

        .rse-ws-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }

        .rse-ws-two-col {
            display: grid;
            grid-template-columns: minmax(0, 1fr);
            gap: 20px;
        }

        @media (min-width: 1024px) {
            .rse-ws-two-col {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 24px;
            }
        }

        .rse-ws-col-title {
            font-size: 0.8125rem;
            font-weight: 700;
            color: var(--rse-slate-text-secondary);
            margin: 0 0 10px;
        }

        .rse-ws-list {
            display: flex;
            flex-direction: column;
            border-top: 1px solid var(--rse-slate-divider);
        }

        .rse-ws-row {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 8px 14px;
            padding: 10px 0;
            border-bottom: 1px solid var(--rse-slate-divider);
        }

        .rse-ws-row-main {
            min-width: 0;
            flex: 1 1 200px;
        }

        .rse-ws-row-title {
            font-size: 0.875rem;
            font-weight: 600;
            color: var(--rse-slate-text);
            margin: 0;
        }

        .rse-ws-row-meta {
            font-size: 0.78125rem;
            color: var(--rse-slate-text-secondary);
            margin: 3px 0 0;
            line-height: 1.4;
        }

        .rse-ws-row-actions {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 10px;
        }

        .rse-ws-link {
            display: inline-flex;
            align-items: center;
            min-height: 44px;
            font-size: 0.8125rem;
            font-weight: 600;
            color: var(--rse-brand-link);
            text-decoration: none;
            white-space: nowrap;
        }

        .rse-ws-status {
            display: inline-flex;
            align-items: center;
            padding: 3px 9px;
            border-radius: 9999px;
            border: 1px solid transparent;
            font-size: 0.72rem;
            font-weight: 700;
            white-space: nowrap;
        }

        .rse-ws-status--baru,
        .rse-ws-status--new,
        .rse-ws-status--draft,
        .rse-ws-status--high,
        .rse-ws-status--approaching {
            background-color: var(--rse-warning-bg);
            color: var(--rse-warning-text);
            border-color: var(--rse-warning-border);
        }

        .rse-ws-status--critical,
        .rse-ws-status--breached,
        .rse-ws-status--resolved_late {
            background-color: var(--rse-danger-bg);
            color: var(--rse-danger-text);
            border-color: var(--rse-danger-border);
        }

        .rse-ws-status--diproses,
        .rse-ws-status--contacted,
        .rse-ws-status--qualified,
        .rse-ws-status--medium,
        .rse-ws-status--on_track {
            background-color: var(--rse-info-bg);
            color: var(--rse-info-text);
            border-color: var(--rse-info-border);
        }

        .rse-ws-status--low,
        .rse-ws-status--closed,
        .rse-ws-status--unscheduled {
            background-color: var(--rse-slate-muted);
            color: var(--rse-slate-text-secondary);
            border-color: var(--rse-slate-border);
        }

        .rse-ws-status--selesai,
        .rse-ws-status--converted,
        .rse-ws-status--published,
        .rse-ws-status--resolved_on_time {
            background-color: var(--rse-success-bg);
            color: var(--rse-success-text);
            border-color: var(--rse-success-border);
        }

        .rse-ws-sla-alert {
            display: inline-flex;
            align-items: center;
            min-height: 44px;
            padding: 0 12px;
            border-radius: 10px;
            border: 1px solid transparent;
            font-size: 0.8125rem;
            font-weight: 700;
            text-decoration: none;
        }

        .rse-ws-sla-alert--danger {
            background-color: var(--rse-danger-bg);
            color: var(--rse-danger-text);
            border-color: var(--rse-danger-border);
        }

        .rse-ws-sla-alert--warning {
            background-color: var(--rse-warning-bg);
            color: var(--rse-warning-text);
            border-color: var(--rse-warning-border);
        }

        .rse-ws-empty {
            padding: 20px 18px;
            border-radius: 12px;
            border: 1px dashed var(--rse-input-border);
            background-color: var(--rse-slate-muted);
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }

        .dark .rse-ws-empty {
            background-color: var(--rse-page-bg);
        }

        .rse-ws-empty-title {
            margin: 0;
            font-size: 0.875rem;
            font-weight: 600;
            color: var(--rse-slate-text);
        }

        .rse-ws-empty-body {
            margin: 4px 0 0;
            font-size: 0.8125rem;
            color: var(--rse-slate-text-secondary);
            line-height: 1.45;
        }

        .rse-ws-mono {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 0.78125rem;
            font-weight: 600;
        }

        .rse-ws-unit-tabs {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }

        .rse-ws-unit-btn {
            min-height: 44px;
            padding: 0 14px;
            border-radius: 10px;
            border: 1px solid var(--rse-input-border);
            background-color: transparent;
            color: var(--rse-slate-text-secondary);
            font-size: 0.8125rem;
            font-weight: 600;
            transition: background-color 150ms ease, border-color 150ms ease, color 150ms ease;
        }

        .rse-ws-unit-btn:hover {
            background-color: var(--rse-slate-muted);
            color: var(--rse-slate-text);
        }

        .rse-ws-unit-btn[aria-pressed="true"] {
            border-color: var(--rse-brand-link-teal);
            color: var(--rse-brand-link-teal);
            background-color: var(--rse-brand-soft-bg);
        }

        .rse-ws-aspects {
            display: grid;
            grid-template-columns: minmax(0, 1fr);
            gap: 14px;
            margin-bottom: 14px;
        }

        @media (min-width: 768px) {
            .rse-ws-aspects {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        .rse-ws-aspect-box {
            border: 1px solid var(--rse-slate-border);
            border-radius: 12px;
            padding: 14px 16px;
            background-color: var(--rse-slate-muted);
        }

        .dark .rse-ws-aspect-box {
            background-color: var(--rse-page-bg);
        }

        .rse-ws-aspect-list {
            list-style: none;
            margin: 0;
            padding: 0;
            display: flex;
            flex-direction: column;
            gap: 7px;
            font-size: 0.8125rem;
        }

        .rse-ws-aspect-item {
            display: flex;
            justify-content: space-between;
            gap: 12px;
        }

        .rse-ws-skeleton-stack {
            flex-direction: column;
            gap: 12px;
            padding-top: 6px;
        }

        @media (prefers-reduced-motion: reduce) {
            .rse-ws-tab,
            .rse-ws-unit-btn {
                transition: none;
            }
        }
    </style>

    <section
        class="rse-ws-root"
        data-rse-patient-voice-workspace
        @if ($pollingInterval)
            wire:poll.{{ $pollingInterval }}="$refresh"
        @endif
        x-data="{
            tabKeys: @js($tabKeys),
            moveTab(currentKey, step) {
                const idx = this.tabKeys.indexOf(currentKey);
                if (idx === -1 || this.tabKeys.length < 2) return;
                const next = (idx + step + this.tabKeys.length) % this.tabKeys.length;
                const nextKey = this.tabKeys[next];
                $wire.setActiveTab(nextKey).then(() => {
                    this.$el.querySelector('[data-rse-pv-tab=&quot;' + nextKey + '&quot;]')?.focus();
                });
            },
            jumpTab(nextKey) {
                if (!nextKey) return;
                $wire.setActiveTab(nextKey).then(() => {
                    this.$el.querySelector('[data-rse-pv-tab=&quot;' + nextKey + '&quot;]')?.focus();
                });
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
                    @php
                        $isSelected = $currentTab === $item['key'];
                    @endphp
                    <button
                        type="button"
                        role="tab"
                        id="rse-ws-tab-{{ $item['key'] }}"
                        aria-controls="rse-ws-panel-{{ $item['key'] }}"
                        aria-selected="{{ $isSelected ? 'true' : 'false' }}"
                        tabindex="{{ $isSelected ? '0' : '-1' }}"
                        wire:click="setActiveTab('{{ $item['key'] }}')"
                        x-on:keydown.arrow-right.prevent="moveTab(@js($item['key']), 1)"
                        x-on:keydown.arrow-left.prevent="moveTab(@js($item['key']), -1)"
                        x-on:keydown.home.prevent="jumpTab(tabKeys[0])"
                        x-on:keydown.end.prevent="jumpTab(tabKeys[tabKeys.length - 1])"
                        class="rse-ws-tab"
                        data-rse-pv-tab="{{ $item['key'] }}"
                    >
                        <span>{{ $item['label'] }} ({{ $item['count'] }})</span>
                    </button>
                @endforeach
            </div>
        @endif

        <div
            wire:loading.flex
            wire:target="setActiveTab,setActiveUnit,handleDashboardRefresh"
            class="rse-ws-skeleton-stack"
            aria-hidden="true"
        >
            @for ($i = 0; $i < 4; $i++)
                <div style="display: grid; grid-template-columns: 2fr 1fr 1fr 1fr; gap: 16px; align-items: center; height: 42px;">
                    <div class="rse-skeleton" style="height: 14px; width: 65%;"></div>
                    <div class="rse-skeleton" style="height: 14px; width: 55%;"></div>
                    <div class="rse-skeleton" style="height: 14px; width: 45%;"></div>
                    <div class="rse-skeleton" style="height: 14px; width: 60%; justify-self: end;"></div>
                </div>
            @endfor
        </div>

        <div wire:loading.remove wire:target="setActiveTab,setActiveUnit,handleDashboardRefresh">
            @if ($currentTab === 'content' && $contentData !== null)
                <div
                    id="rse-ws-panel-content"
                    @if (! $singleMode)
                        role="tabpanel"
                        aria-labelledby="rse-ws-tab-content"
                    @endif
                    data-rse-pv-panel="content"
                >
                    <div class="rse-ws-table-wrap">
                        <table class="rse-ws-table rse-ws-content-table">
                            <thead class="sr-only">
                                <tr>
                                    <th scope="col">{{ __('Modul') }}</th>
                                    <th scope="col">{{ __('Tayang') }}</th>
                                    <th scope="col">{{ __('Draf') }}</th>
                                    <th scope="col">{{ __('Aksi') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($contentData['modules'] as $mod)
                                    <tr data-rse-content-row="{{ $mod['key'] }}">
                                        <td>{{ $mod['label'] }}</td>
                                        <td>
                                            <span class="{{ $mod['published'] > 0 ? 'rse-ws-count--active' : 'rse-ws-count--zero' }}">
                                                {{ __(':count tayang', ['count' => $mod['published']]) }}
                                            </span>
                                        </td>
                                        <td>
                                            @if ($mod['draft'] > 0 && $mod['draft_url'])
                                                <a href="{{ $mod['draft_url'] }}" class="rse-ws-draft-link">
                                                    {{ __(':count draf', ['count' => $mod['draft']]) }}
                                                </a>
                                            @else
                                                <span class="rse-ws-count--zero">
                                                    {{ __(':count draf', ['count' => $mod['draft']]) }}
                                                </span>
                                            @endif
                                        </td>
                                        <td>
                                            <div class="rse-ws-row-actions-inline">
                                                <a href="{{ $mod['index_url'] }}" class="rse-ws-action-open">
                                                    {{ __('Buka') }}
                                                </a>
                                                @if ($mod['create_url'])
                                                    <a href="{{ $mod['create_url'] }}" class="rse-ws-action-create">
                                                        + {{ __('Buat') }}
                                                    </a>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

            @if ($currentTab === 'feedback' && $feedbackData !== null)
                <div
                    id="rse-ws-panel-feedback"
                    @if (! $singleMode)
                        role="tabpanel"
                        aria-labelledby="rse-ws-tab-feedback"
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
                            <a href="{{ $feedbackData['index_url'] }}" class="rse-btn-secondary">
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

            @if ($currentTab === 'questionnaires' && $questionnaireData !== null)
                <div
                    id="rse-ws-panel-questionnaires"
                    @if (! $singleMode)
                        role="tabpanel"
                        aria-labelledby="rse-ws-tab-questionnaires"
                    @endif
                    data-rse-pv-panel="questionnaires"
                >
                    <div class="rse-ws-bar">
                        <div class="rse-ws-unit-tabs" role="group" aria-label="{{ __('Layanan') }}">
                            @foreach ($questionnaireData['units'] as $unitItem)
                                <button
                                    type="button"
                                    class="rse-ws-unit-btn"
                                    aria-pressed="{{ ($activeUnitData['type'] ?? '') === $unitItem['type'] ? 'true' : 'false' }}"
                                    wire:click="setActiveUnit('{{ $unitItem['type'] }}')"
                                >
                                    {{ $unitItem['label'] }} ({{ $unitItem['total'] }})
                                </button>
                            @endforeach
                        </div>
                        <a href="{{ $questionnaireData['index_url'] }}" class="rse-btn-secondary">
                            {{ __('Lihat Semua') }}
                        </a>
                    </div>

                    @if ($activeUnitData !== null)
                        @if ($activeUnitData['total'] === 0)
                            <div class="rse-ws-empty">
                                <div>
                                    <p class="rse-ws-empty-title">
                                        {{ __('Belum ada respons kuesioner untuk unit :unit.', ['unit' => $activeUnitData['label']]) }}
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
                                        <span class="rse-ws-metric-val">{{ $activeUnitData['satisfaction'] }}%</span>
                                    </div>
                                    <div class="rse-ws-metric">
                                        <span class="rse-ws-metric-label">{{ __('Total Respons') }}</span>
                                        <span class="rse-ws-metric-val">{{ $activeUnitData['total'] }}</span>
                                    </div>
                                </div>
                            </div>

                            <div class="rse-ws-aspects">
                                <div class="rse-ws-aspect-box">
                                    <h3 class="rse-ws-col-title">{{ __('3 Aspek Tertinggi') }}</h3>
                                    <ul class="rse-ws-aspect-list">
                                        @foreach ($activeUnitData['highest'] as $aspect)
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
                                        @foreach ($activeUnitData['lowest'] as $aspect)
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
                                        @foreach ($activeUnitData['latest'] as $row)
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
                    @endif
                </div>
            @endif

            @if ($currentTab === 'dynamic_forms' && $dynamicData !== null)
                <div
                    id="rse-ws-panel-dynamic_forms"
                    @if (! $singleMode)
                        role="tabpanel"
                        aria-labelledby="rse-ws-tab-dynamic_forms"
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
                                <a href="{{ $dynamicData['create_form_url'] }}" class="rse-btn-primary">
                                    {{ __('Buat Formulir') }}
                                </a>
                            @endif
                            @if ($dynamicData['forms_index_url'])
                                <a href="{{ $dynamicData['forms_index_url'] }}" class="rse-btn-secondary">
                                    {{ __('Kelola Formulir') }}
                                </a>
                            @endif
                            @if ($dynamicData['submissions_index_url'])
                                <a href="{{ $dynamicData['submissions_index_url'] }}" class="rse-btn-secondary">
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

            @if ($currentTab === 'crm_leads' && $crmLeadsData !== null)
                <div
                    id="rse-ws-panel-crm_leads"
                    @if (! $singleMode)
                        role="tabpanel"
                        aria-labelledby="rse-ws-tab-crm_leads"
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
                                <a href="{{ $crmLeadsData['new_filter_url'] }}" class="rse-btn-primary">
                                    {{ __('Lihat :count Baru', ['count' => $crmLeadsData['summary']['new']]) }}
                                </a>
                            @endif
                            <a href="{{ $crmLeadsData['index_url'] }}" class="rse-btn-secondary">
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
        </div>
    </section>
</x-filament-widgets::widget>
