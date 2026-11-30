<?php

declare(strict_types=1);

namespace App\Filament\Resources\CrmLeads\Pages;

use App\Filament\Resources\CrmLeads\CrmLeadResource;
use App\Models\CrmLead;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewCrmLead extends ViewRecord
{
    protected static string $resource = CrmLeadResource::class;

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            CrmLeadResource::makePipelineAction(),
            Action::make('whatsapp')
                ->label(__('Hubungi via WhatsApp'))
                ->icon(Heroicon::OutlinedPhone)
                ->color('success')
                ->outlined()
                ->url(fn (CrmLead $record): ?string => $record->whatsappUrl())
                ->openUrlInNewTab()
                ->visible(fn (CrmLead $record): bool => $record->whatsappUrl() !== null),
        ];
    }
}
