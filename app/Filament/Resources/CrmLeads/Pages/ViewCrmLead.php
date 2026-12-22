<?php

declare(strict_types=1);

namespace App\Filament\Resources\CrmLeads\Pages;

use App\Filament\Resources\CrmLeads\CrmLeadResource;
use App\Models\CrmLead;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;

class ViewCrmLead extends ViewRecord
{
    protected static string $resource = CrmLeadResource::class;

    protected function resolveRecord(int|string $key): Model
    {
        $record = parent::resolveRecord($key);
        $record->load([
            'assignedUser:id,name,email',
            'leadTopic:id,name,slug',
            'activities.user:id,name',
        ]);

        return $record;
    }

    public function getTitle(): string
    {
        /** @var CrmLead $record */
        $record = $this->getRecord();

        return trim((string) $record->full_name) !== '' ? (string) $record->full_name : (string) $record->lead_code;
    }

    /**
     * @return array<int|string, string>
     */
    public function getBreadcrumbs(): array
    {
        /** @var CrmLead $record */
        $record = $this->getRecord();

        return [
            CrmLeadResource::getUrl('index') => CrmLeadResource::getPluralModelLabel(),
            (string) $record->lead_code,
            __('Lihat'),
        ];
    }

    public function getHeader(): ?View
    {
        return view('filament.resources.crm-leads.components.view-header', [
            'record' => $this->getRecord(),
            'breadcrumbs' => $this->getBreadcrumbs(),
            'actions' => $this->getCachedHeaderActions(),
        ]);
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('whatsapp')
                ->label(__('Hubungi via WhatsApp'))
                ->color('primary')
                ->outlined()
                ->extraAttributes([
                    'class' => 'rse-lead-wa-btn',
                    'rel' => 'noopener noreferrer',
                ])
                ->url(fn (CrmLead $record): ?string => $record->whatsappUrl())
                ->openUrlInNewTab()
                ->visible(fn (CrmLead $record): bool => $record->whatsappUrl() !== null),

            CrmLeadResource::makePipelineAction()
                ->icon(null)
                ->extraAttributes([
                    'class' => 'rse-lead-pipeline-btn',
                ]),

            DeleteAction::make(),
        ];
    }
}
