<?php

declare(strict_types=1);

namespace App\Filament\Resources\DynamicForms\Pages;

use App\Filament\Resources\DynamicForms\Actions\DynamicFormGovernanceActions;
use App\Filament\Resources\DynamicForms\Actions\DynamicFormShareAction;
use App\Filament\Resources\DynamicForms\DynamicFormResource;
use App\Livewire\DynamicFormLivePreview;
use App\Models\DynamicForm;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use Livewire\Livewire;

class ViewDynamicForm extends ViewRecord
{
    protected static string $resource = DynamicFormResource::class;

    protected function resolveRecord(int|string $key): Model
    {
        $record = parent::resolveRecord($key);
        $record->load(['publishedVersion', 'creator']);
        $record->loadCount('submissions');

        return $record;
    }

    public function getTitle(): string
    {
        /** @var DynamicForm $record */
        $record = $this->getRecord();

        return (string) $record->title;
    }

    /**
     * @return array<int|string, string>
     */
    public function getBreadcrumbs(): array
    {
        /** @var DynamicForm $record */
        $record = $this->getRecord();

        return [
            DynamicFormResource::getUrl('index') => DynamicFormResource::getPluralModelLabel(),
            (string) $record->title,
            __('Lihat'),
        ];
    }

    public function getHeader(): ?View
    {
        return view('filament.resources.dynamic-forms.components.view-header', [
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
            DynamicFormShareAction::make()
                ->record(fn (): DynamicForm => $this->getRecord())
                ->color('gray')
                ->outlined(),

            Action::make('analytics')
                ->label(__('Ringkasan & Analitik'))
                ->icon(Heroicon::OutlinedChartBar)
                ->color('gray')
                ->url(fn (): string => DynamicFormResource::getUrl('analytics', ['record' => $this->getRecord()])),

            Action::make('preview')
                ->label(__('Pratinjau Interaktif'))
                ->icon(Heroicon::OutlinedEye)
                ->color('primary')
                ->outlined()
                ->extraAttributes(['class' => 'rse-lead-wa-btn'])
                ->visible(fn (): bool => ! $this->getRecord()->trashed())
                ->modalHeading(fn (): string => __('Pratinjau: :title', ['title' => $this->getRecord()->title]))
                ->modalSubmitAction(false)
                ->modalCancelActionLabel(__('Tutup Pratinjau'))
                ->modalContent(fn (): HtmlString => new HtmlString(
                    Livewire::mount(DynamicFormLivePreview::class, ['formId' => $this->getRecord()->id])
                )),

            EditAction::make()
                ->visible(fn (): bool => ! $this->getRecord()->trashed()),

            ActionGroup::make([
                DynamicFormGovernanceActions::regenerateLinkAction()
                    ->record(fn (): DynamicForm => $this->getRecord()),
                DynamicFormGovernanceActions::transferOwnershipAction()
                    ->record(fn (): DynamicForm => $this->getRecord()),
            ])
                ->label(__('Aksi lainnya'))
                ->tooltip(__('Aksi lainnya'))
                ->color('gray'),
        ];
    }
}
