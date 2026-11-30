<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

/**
 * Grafik analitik kepuasan pasien versi lengkap pada header halaman Kuesioner Kepuasan,
 * mendukung filter unit layanan dengan tampilan kombinasi persentase dan volume responden.
 */
class QuestionnaireSatisfactionChartWidget extends BaseQuestionnaireSatisfactionChartWidget
{
    protected ?string $maxHeight = '300px';

    public function getHeading(): ?string
    {
        return __('Analitik Tren Kepuasan Pasien');
    }

    public function getDescription(): ?string
    {
        return __('Pilih periode dan unit layanan untuk memantau tren skor positif beserta jumlah responden secara langsung.');
    }

    protected function analyticsContext(): string
    {
        return 'resource';
    }

    protected function supportsUnitFilter(): bool
    {
        return true;
    }
}
