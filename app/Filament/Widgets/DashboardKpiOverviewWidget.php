<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Services\DashboardKpiService;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;

/**
 * Four operational KPI cards on the Dashboard adapted strictly to role policies.
 */
class DashboardKpiOverviewWidget extends Widget
{
    protected static bool $isLazy = false;

    protected string $view = 'filament.widgets.dashboard-kpi-overview-widget';

    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        $user = Auth::user();
        if (! $user) {
            return false;
        }

        return app(DashboardKpiService::class)->buildForUser($user) !== [];
    }

    #[On('rse-dashboard-refresh')]
    public function handleDashboardRefresh(): void {}

    public function getPollingInterval(): ?string
    {
        $interval = trim((string) config('dashboard.polling_interval', '60s.visible'));

        return $interval !== '' ? $interval : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function getViewData(): array
    {
        return [
            'cards' => app(DashboardKpiService::class)->buildForUser(Auth::user()),
            'pollingInterval' => $this->getPollingInterval(),
        ];
    }
}
