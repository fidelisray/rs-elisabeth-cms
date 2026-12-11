<?php

declare(strict_types=1);

namespace App\Filament\Resources\PromotionCategories\Pages;

use App\Filament\Concerns\CreatesTranslatedContent;
use App\Filament\Resources\PromotionCategories\PromotionCategoryResource;
use Filament\Resources\Pages\CreateRecord;

class CreatePromotionCategory extends CreateRecord
{
    use CreatesTranslatedContent;

    protected static string $resource = PromotionCategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [];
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
