<?php

declare(strict_types=1);

namespace App\Filament\Resources\PromotionCategories\Pages;

use App\Filament\Concerns\EditsTranslatedContent;
use App\Filament\Resources\PromotionCategories\PromotionCategoryResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditPromotionCategory extends EditRecord
{
    use EditsTranslatedContent;

    protected static string $resource = PromotionCategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    /**
     * PromotionCategory hanya mewajibkan name.id; name.en bersifat opsional dengan fallback ID.
     *
     * @return array<int, string>
     */
    protected function getRequiredTranslatableAttributes(): array
    {
        return [];
    }
}
