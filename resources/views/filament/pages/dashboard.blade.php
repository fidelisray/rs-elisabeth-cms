<x-filament-panels::page>
    <div class="rse-dash-stack" data-rse-dashboard-root>
        <header class="rse-dash-header">
            <div class="min-w-0">
                <h1 class="rse-dash-greeting" data-rse-dashboard-greeting>
                    {{ $greetingText }}
                </h1>
                <p class="rse-dash-subtext">
                    <span>{{ $formattedDate }}</span>
                    <span aria-hidden="true"> · </span>
                    <span>{{ __('Ringkasan operasional konten dan layanan hari ini') }}</span>
                </p>
            </div>

            <div class="rse-dash-header-actions">
                <button
                    type="button"
                    wire:click="refreshDashboard"
                    wire:loading.attr="disabled"
                    wire:target="refreshDashboard"
                    class="rse-btn-secondary"
                    data-rse-dashboard-refresh
                >
                    <span wire:loading.remove wire:target="refreshDashboard">{{ __('Segarkan') }}</span>
                    <span wire:loading wire:target="refreshDashboard">{{ __('Menyegarkan...') }}</span>
                </button>

                @if ($createContentOptions !== [])
                    <div
                        class="rse-create-dropdown"
                        x-data="{
                            open: false,
                            toggle() {
                                this.open = ! this.open;
                            },
                            close() {
                                this.open = false;
                            }
                        }"
                        x-on:keydown.escape.window="close()"
                        x-on:click.outside="close()"
                    >
                        <button
                            type="button"
                            class="rse-btn-primary"
                            x-on:click="toggle()"
                            x-on:keydown.arrow-down.prevent="open = true"
                            x-bind:aria-expanded="open.toString()"
                            aria-haspopup="menu"
                            aria-controls="rse-create-content-menu"
                            data-rse-create-content-trigger
                        >
                            <span aria-hidden="true">+</span>
                            <span>{{ __('Buat Konten') }}</span>
                        </button>

                        <div
                            id="rse-create-content-menu"
                            role="menu"
                            aria-label="{{ __('Pilih modul konten') }}"
                            x-show="open"
                            x-cloak
                            class="rse-create-menu"
                            data-rse-create-content-menu
                        >
                            @foreach ($createContentOptions as $option)
                                <a
                                    href="{{ $option['url'] }}"
                                    role="menuitem"
                                    class="rse-create-menu-item"
                                    x-on:click="close()"
                                    data-rse-create-option="{{ $option['key'] }}"
                                >
                                    {{ $option['label'] }}
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
        </header>

        @if ($showActionStrip)
            @livewire(\App\Filament\Widgets\DashboardActionStripWidget::class, key('dashboard-action-strip'))
        @endif

        @if ($showKpiOverview)
            @livewire(\App\Filament\Widgets\DashboardKpiOverviewWidget::class, key('dashboard-kpi-overview'))
        @endif

        @if ($showSatisfactionChart || $showRecentActivity)
            <div
                class="rse-dash-two-col {{ ($showSatisfactionChart && $showRecentActivity) ? 'rse-dash-two-col--split' : '' }}"
                data-rse-dashboard-middle-row
            >
                @if ($showSatisfactionChart)
                    <div class="rse-dash-col">
                        @livewire(\App\Filament\Widgets\DashboardQuestionnaireSatisfactionChartWidget::class, key('dashboard-satisfaction-chart'))
                    </div>
                @endif

                @if ($showRecentActivity)
                    <div class="rse-dash-col">
                        @livewire(\App\Filament\Widgets\DashboardRecentActivityWidget::class, key('dashboard-recent-activity'))
                    </div>
                @endif
            </div>
        @endif

        @if ($showWorkOverview)
            @livewire(\App\Filament\Widgets\PatientVoiceWorkspaceWidget::class, key('dashboard-work-overview'))
        @endif

        @if (! $hasAnyWidget)
            <section class="rse-card" style="padding: 24px;" data-rse-dashboard-empty-role>
                <h2 style="margin: 0; font-size: 1rem; font-weight: 700; color: var(--rse-slate-text);">
                    {{ __('Belum ada modul aktif untuk akun Anda') }}
                </h2>
                <p style="margin: 6px 0 0; font-size: 0.875rem; color: var(--rse-slate-text-secondary); line-height: 1.5;">
                    {{ __('Hubungi Super Admin apabila Anda memerlukan akses ke modul konten, dokter, atau masukan pasien.') }}
                </p>
            </section>
        @endif
    </div>
</x-filament-panels::page>
