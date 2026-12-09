<?php

namespace App\Filament\Resources\Doctors\Pages;

use App\Filament\Concerns\EditsTranslatedContent;
use App\Filament\Resources\Doctors\DoctorResource;
use App\Support\DoctorProfileContent;
use Filament\Resources\Pages\EditRecord;

class EditDoctor extends EditRecord
{
    use EditsTranslatedContent;

    protected static string $resource = DoctorResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['specializations'] = is_array($data['specializations'] ?? null) ? $data['specializations'] : [];
        $data['education'] = is_array($data['education'] ?? null) ? $data['education'] : [];
        $data['certifications'] = is_array($data['certifications'] ?? null) ? $data['certifications'] : [];

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $prepared = DoctorProfileContent::prepare([
            'specializations' => $data['specializations'] ?? null,
            'education' => $data['education'] ?? null,
            'certifications' => $data['certifications'] ?? null,
        ]);

        $data['specializations'] = $prepared['specializations'];
        $data['education'] = $prepared['education'];
        $data['certifications'] = $prepared['certifications'];

        return $data;
    }

    protected function getHeaderActions(): array
    {
        return [];
    }

    protected function getRedirectUrl(): ?string
    {
        return $this->getResource()::getUrl('index');
    }
}
