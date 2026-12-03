<?php

declare(strict_types=1);

namespace App\Filament\Resources\SiteThemes\Pages;

use App\Filament\Actions\ContentPreviewAction;
use App\Filament\Resources\SiteThemes\SiteThemeResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditSiteTheme extends EditRecord
{
    protected static string $resource = SiteThemeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ContentPreviewAction::make('site_themes'),
            SiteThemeResource::makeBumpVersionAction(),
            DeleteAction::make(),
        ];
    }

    protected function getRedirectUrl(): ?string
    {
        return $this->getResource()::getUrl('index');
    }
}
