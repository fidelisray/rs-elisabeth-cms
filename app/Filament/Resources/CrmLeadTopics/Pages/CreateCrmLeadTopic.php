<?php

declare(strict_types=1);

namespace App\Filament\Resources\CrmLeadTopics\Pages;

use App\Filament\Concerns\CreatesTranslatedContent;
use App\Filament\Resources\CrmLeadTopics\CrmLeadTopicResource;
use Filament\Resources\Pages\CreateRecord;

class CreateCrmLeadTopic extends CreateRecord
{
    use CreatesTranslatedContent;

    protected static string $resource = CrmLeadTopicResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    /**
     * CrmLeadTopic hanya mewajibkan name.id; name.en bersifat opsional dengan fallback ID.
     *
     * @return array<int, string>
     */
    protected function getRequiredTranslatableAttributes(): array
    {
        return [];
    }
}
