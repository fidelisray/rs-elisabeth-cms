<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

/**
 * Dashboard patient satisfaction chart card with 60s visibility-aware polling,
 * period & service unit segmented filters, and interactive survey QR modal.
 */
class DashboardQuestionnaireSatisfactionChartWidget extends BaseQuestionnaireSatisfactionChartWidget
{
    protected static ?int $sort = 15;

    protected ?string $maxHeight = '232px';

    public function getHeading(): ?string
    {
        return __('Tren Kepuasan Pasien');
    }

    public function getDescription(): ?string
    {
        return null;
    }

    public function getPollingInterval(): ?string
    {
        $interval = trim((string) config('questionnaire_analytics.dashboard_polling_interval', '60s.visible'));

        return $interval !== '' ? $interval : null;
    }

    protected function analyticsContext(): string
    {
        return 'dashboard';
    }

    protected function supportsUnitFilter(): bool
    {
        return true;
    }

    protected function showFullAnalyticsLink(): bool
    {
        return false;
    }

    protected function showHeaderRefreshButton(): bool
    {
        return false;
    }
}
