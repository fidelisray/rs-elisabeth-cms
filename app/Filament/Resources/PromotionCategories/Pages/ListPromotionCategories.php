<?php

declare(strict_types=1);

namespace App\Filament\Resources\PromotionCategories\Pages;

use App\Filament\Resources\PromotionCategories\PromotionCategoryResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use LaraZeus\SpatieTranslatable\Resources\Pages\ListRecords\Concerns\Translatable;

class ListPromotionCategories extends ListRecords
{
    use Translatable;

    protected static string $resource = PromotionCategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
