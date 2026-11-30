<?php

namespace App\Filament\Resources\Promotions\Pages;

use App\Filament\Actions\ContentPreviewAction;
use App\Filament\Concerns\EditsTranslatedContent;
use App\Filament\Resources\Promotions\PromotionResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditPromotion extends EditRecord
{
    use EditsTranslatedContent;

    protected static string $resource = PromotionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ContentPreviewAction::make('promotions'),
            DeleteAction::make(),
        ];
    }

    protected function getRedirectUrl(): ?string
    {
        return $this->getResource()::getUrl('index');
    }
}
