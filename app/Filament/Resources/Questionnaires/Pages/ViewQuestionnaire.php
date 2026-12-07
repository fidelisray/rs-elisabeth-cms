<?php

declare(strict_types=1);

namespace App\Filament\Resources\Questionnaires\Pages;

use App\Filament\Resources\Questionnaires\QuestionnaireResource;
use App\Filament\Resources\Questionnaires\Support\QuestionnaireResponsePresenter;
use App\Models\QuestionnaireResponse;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\View\View;

class ViewQuestionnaire extends ViewRecord
{
    protected static string $resource = QuestionnaireResource::class;

    public function getTitle(): string
    {
        /** @var QuestionnaireResponse $record */
        $record = $this->getRecord();

        return QuestionnaireResponsePresenter::serviceLabel($record);
    }

    /**
     * @return array<int|string, string>
     */
    public function getBreadcrumbs(): array
    {
        /** @var QuestionnaireResponse $record */
        $record = $this->getRecord();

        return [
            QuestionnaireResource::getUrl('index') => QuestionnaireResource::getPluralModelLabel(),
            __('Respons #:id', ['id' => $record->id]),
            __('Lihat'),
        ];
    }

    public function getHeader(): ?View
    {
        return view('filament.resources.questionnaires.components.view-header', [
            'record' => $this->getRecord(),
            'breadcrumbs' => $this->getBreadcrumbs(),
            'actions' => $this->getCachedHeaderActions(),
        ]);
    }
}
