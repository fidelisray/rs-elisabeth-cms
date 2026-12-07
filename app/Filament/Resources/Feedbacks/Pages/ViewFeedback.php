<?php

declare(strict_types=1);

namespace App\Filament\Resources\Feedbacks\Pages;

use App\Filament\Resources\Feedbacks\FeedbackResource;
use App\Models\Feedback;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;

class ViewFeedback extends ViewRecord
{
    protected static string $resource = FeedbackResource::class;

    protected function resolveRecord(int|string $key): Model
    {
        $record = parent::resolveRecord($key);
        $record->load(['categoryItems', 'followups']);

        return $record;
    }

    public function getTitle(): string
    {
        /** @var Feedback $record */
        $record = $this->getRecord();

        return trim((string) $record->reporter_name) !== ''
            ? (string) $record->reporter_name
            : (string) $record->ticket_number;
    }

    /**
     * @return array<int|string, string>
     */
    public function getBreadcrumbs(): array
    {
        /** @var Feedback $record */
        $record = $this->getRecord();

        return [
            FeedbackResource::getUrl('index') => FeedbackResource::getPluralModelLabel(),
            (string) $record->ticket_number,
            __('Lihat'),
        ];
    }

    public function getHeader(): ?View
    {
        return view('filament.resources.feedbacks.components.view-header', [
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
                ->url(fn (Feedback $record): ?string => $record->whatsappUrl())
                ->openUrlInNewTab()
                ->visible(fn (Feedback $record): bool => $record->whatsappUrl() !== null),

            FeedbackResource::makeFollowUpAction()
                ->extraAttributes([
                    'class' => 'rse-lead-pipeline-btn',
                ]),
        ];
    }
}
