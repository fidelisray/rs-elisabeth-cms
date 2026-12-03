<?php

declare(strict_types=1);

namespace App\Filament\Resources\SiteThemes\Pages;

use App\Filament\Resources\SiteThemes\SiteThemeResource;
use Filament\Resources\Pages\CreateRecord;

class CreateSiteTheme extends CreateRecord
{
    protected static string $resource = SiteThemeResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
