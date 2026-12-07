<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Filament\Pages\AuditLogsPage;
use App\Services\DashboardKpiService;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;

/**
 * Vertical editorial activity timeline across permitted content modules (non-PII).
 * Links to Audit Logs for super_admin and opens a 20-item modal for non-super_admin roles.
 */
class DashboardRecentActivityWidget extends Widget
{
    protected static bool $isLazy = false;

    protected string $view = 'filament.widgets.dashboard-recent-activity-widget';

    protected static ?int $sort = 16;

    protected int|string|array $columnSpan = 'full';

    public bool $showAllModal = false;

    public static function canView(): bool
    {
        $user = Auth::user();
        if (! $user) {
            return false;
        }

        return app(DashboardKpiService::class)->canViewAnyContentModule($user)
            || $user->isSuperAdmin();
    }

    #[On('rse-dashboard-refresh')]
    public function handleDashboardRefresh(): void {}

    public function openAllActivityModal(): void
    {
        $this->showAllModal = true;
    }

    public function closeAllActivityModal(): void
    {
        $this->showAllModal = false;
    }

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
        $user = Auth::user();
        $service = app(DashboardKpiService::class);

        return [
            'items' => $service->buildRecentActivityForUser($user, 5),
            'allItems' => $this->showAllModal ? $service->buildRecentActivityForUser($user, 20) : [],
            'auditLogsUrl' => $user?->isSuperAdmin() ? AuditLogsPage::getUrl() : null,
            'pollingInterval' => $this->getPollingInterval(),
        ];
    }
}
