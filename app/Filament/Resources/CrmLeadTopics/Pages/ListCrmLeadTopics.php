<?php

declare(strict_types=1);

namespace App\Filament\Resources\CrmLeadTopics\Pages;

use App\Filament\Resources\CrmLeadTopics\CrmLeadTopicResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use LaraZeus\SpatieTranslatable\Resources\Pages\ListRecords\Concerns\Translatable;

class ListCrmLeadTopics extends ListRecords
{
    use Translatable;

    protected static string $resource = CrmLeadTopicResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
