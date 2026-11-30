<?php

declare(strict_types=1);

namespace App\Filament\Resources\CrmLeads\Widgets;

use App\Enums\CrmLeadSourceType;
use App\Enums\CrmLeadStatus;
use App\Models\CrmLead;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Ringkasan konversi prospek non-PII yang tampil eksklusif di header halaman Prospek Pasien
 * (tidak pernah tampil di Dasbor utama).
 */
class CrmLeadConversionStatsWidget extends StatsOverviewWidget
{
    protected ?string $pollingInterval = null;

    protected function getStats(): array
    {
        $statusCounts = CrmLead::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $total = (int) $statusCounts->sum();
        $newCount = (int) ($statusCounts[CrmLeadStatus::New->value] ?? 0);
        $inProgressCount = (int) ($statusCounts[CrmLeadStatus::Contacted->value] ?? 0)
            + (int) ($statusCounts[CrmLeadStatus::Qualified->value] ?? 0);
        $convertedCount = (int) ($statusCounts[CrmLeadStatus::Converted->value] ?? 0);

        $conversionRate = $total > 0 ? round(($convertedCount / $total) * 100, 1) : 0.0;

        $topSourceRow = CrmLead::query()
            ->selectRaw('source_type, count(*) as total')
            ->groupBy('source_type')
            ->orderByDesc('total')
            ->first();

        $topSourceLabel = '-';
        $topSourceDesc = __('Belum ada prospek masuk');
        if ($topSourceRow !== null) {
            $sourceEnum = CrmLeadSourceType::tryFrom((string) $topSourceRow->source_type);
            $topSourceLabel = $sourceEnum ? $sourceEnum->label() : (string) $topSourceRow->source_type;
            $topSourceDesc = __(':count prospek dari sumber ini', ['count' => (int) $topSourceRow->total]);
        }

        return [
            Stat::make(__('Total Prospek'), number_format($total))
                ->description(__(':active sedang ditindaklanjuti', ['active' => $inProgressCount]))
                ->color('primary'),

            Stat::make(__('Prospek Baru'), number_format($newCount))
                ->description($newCount > 0 ? __('Menunggu respons Marketing') : __('Semua prospek baru telah direspons'))
                ->color($newCount > 0 ? 'info' : 'success'),

            Stat::make(__('Rasio Konversi'), $conversionRate.'%')
                ->description(__(':converted dari :total prospek terkonversi', ['converted' => $convertedCount, 'total' => $total]))
                ->color('success'),

            Stat::make(__('Sumber Teratas'), $topSourceLabel)
                ->description($topSourceDesc)
                ->color('warning'),
        ];
    }
}
