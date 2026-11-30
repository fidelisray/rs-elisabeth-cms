<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

/**
 * Grafik tren kepuasan pasien versi ringkas untuk Dasbor utama (/admin),
 * tampil khusus bagi peran yang memiliki izin ViewAny:QuestionnaireResponse.
 */
class DashboardQuestionnaireSatisfactionChartWidget extends BaseQuestionnaireSatisfactionChartWidget
{
    protected static ?int $sort = 15;

    protected ?string $maxHeight = '240px';

    public function getHeading(): ?string
    {
        return __('Tren Kepuasan Pasien');
    }

    public function getDescription(): ?string
    {
        return __('Pantauan langsung persentase jawaban positif dari kuesioner IGD, Rawat Jalan, dan Rawat Inap.');
    }

    protected function analyticsContext(): string
    {
        return 'dashboard';
    }

    protected function supportsUnitFilter(): bool
    {
        return false;
    }

    protected function showFullAnalyticsLink(): bool
    {
        return true;
    }
}
