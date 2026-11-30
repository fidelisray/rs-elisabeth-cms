<?php

namespace App\Filament\Resources\FacilityServices\Pages;

use App\Filament\Actions\ContentPreviewAction;
use App\Filament\Concerns\EditsTranslatedContent;
use App\Filament\Resources\FacilityServices\FacilityServiceResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditFacilityService extends EditRecord
{
    use EditsTranslatedContent;

    protected static string $resource = FacilityServiceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ContentPreviewAction::make('facility_services'),
            DeleteAction::make(),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
