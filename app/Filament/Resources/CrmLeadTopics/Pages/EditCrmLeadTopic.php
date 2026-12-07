<?php

declare(strict_types=1);

namespace App\Filament\Resources\CrmLeadTopics\Pages;

use App\Filament\Concerns\EditsTranslatedContent;
use App\Filament\Resources\CrmLeadTopics\CrmLeadTopicResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditCrmLeadTopic extends EditRecord
{
    use EditsTranslatedContent;

    protected static string $resource = CrmLeadTopicResource::class;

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
     * CrmLeadTopic hanya mewajibkan name.id; name.en bersifat opsional dengan fallback ID.
     *
     * @return array<int, string>
     */
    protected function getRequiredTranslatableAttributes(): array
    {
        return [];
    }
}
