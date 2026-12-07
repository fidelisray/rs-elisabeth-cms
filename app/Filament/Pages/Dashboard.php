<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Filament\Widgets\DashboardActionStripWidget;
use App\Filament\Widgets\DashboardKpiOverviewWidget;
use App\Filament\Widgets\DashboardQuestionnaireSatisfactionChartWidget;
use App\Filament\Widgets\DashboardRecentActivityWidget;
use App\Filament\Widgets\PatientVoiceWorkspaceWidget;
use App\Services\DashboardKpiService;
use App\Services\QuestionnaireAnalyticsService;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Widgets\Widget;
use Filament\Widgets\WidgetConfiguration;
use Illuminate\Support\Facades\Auth;

/**
 * Custom RS Elisabeth CMS Dashboard with time-based greeting, policy-filtered quick create,
 * cache refresh dispatch, and modular 5-section operational layout.
 */
class Dashboard extends BaseDashboard
{
    protected string $view = 'filament.pages.dashboard';

    public function getHeading(): string
    {
        return '';
    }

    /**
     * @return array<string>
     */
    public function getBreadcrumbs(): array
    {
        return [];
    }

    /**
     * Widgets are composed directly inside the custom Dashboard layout view to prevent duplicates.
     *
     * @return array<class-string<Widget> | WidgetConfiguration>
     */
    public function getWidgets(): array
    {
        return [];
    }

    public function refreshDashboard(): void
    {
        DashboardKpiService::invalidateCache();
        QuestionnaireAnalyticsService::invalidateCache();

        $this->dispatch('rse-dashboard-refresh');
    }

    public function getGreetingText(): string
    {
        $userName = trim((string) (Auth::user()?->name ?? __('Pengguna')));
        $hour = now((string) config('app.timezone', 'Asia/Jakarta'))->hour;

        if ($hour >= 5 && $hour <= 10) {
            return __('Selamat pagi, :name', ['name' => $userName]);
        }

        if ($hour >= 11 && $hour <= 14) {
            return __('Selamat siang, :name', ['name' => $userName]);
        }

        if ($hour >= 15 && $hour <= 17) {
            return __('Selamat sore, :name', ['name' => $userName]);
        }

        return __('Selamat malam, :name', ['name' => $userName]);
    }

    public function getFormattedDate(): string
    {
        $locale = app()->getLocale();
        $now = now((string) config('app.timezone', 'Asia/Jakarta'))->locale($locale);

        return $locale === 'en'
            ? $now->translatedFormat('l, F j, Y')
            : $now->translatedFormat('l, j F Y');
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $user = Auth::user();
        $showActionStrip = DashboardActionStripWidget::canView();
        $showKpiOverview = DashboardKpiOverviewWidget::canView();
        $showSatisfactionChart = DashboardQuestionnaireSatisfactionChartWidget::canView();
        $showRecentActivity = DashboardRecentActivityWidget::canView();
        $showWorkOverview = PatientVoiceWorkspaceWidget::canView();

        return [
            'greetingText' => $this->getGreetingText(),
            'formattedDate' => $this->getFormattedDate(),
            'createContentOptions' => app(DashboardKpiService::class)->buildCreateContentOptionsForUser($user),
            'showActionStrip' => $showActionStrip,
            'showKpiOverview' => $showKpiOverview,
            'showSatisfactionChart' => $showSatisfactionChart,
            'showRecentActivity' => $showRecentActivity,
            'showWorkOverview' => $showWorkOverview,
            'hasAnyWidget' => $showActionStrip || $showKpiOverview || $showSatisfactionChart || $showRecentActivity || $showWorkOverview,
        ];
    }
}
