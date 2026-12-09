<?php

namespace App\Http\Resources\Api\Cms;

use App\Models\Doctor;
use App\Support\DoctorProfileContent;
use App\Support\TranslatedContentOrder;
use Illuminate\Http\Request;

/**
 * @mixin Doctor
 */
class DoctorResource extends BaseCmsResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray(Request $request): array
    {
        $locale = TranslatedContentOrder::locale(app()->getLocale());
        $bio = $this->getTranslation('bio', $locale, false);
        $bioText = is_string($bio) && trim($bio) !== '' ? $bio : null;

        return [
            'id' => $this->id,
            'paramedic_code' => $this->paramedic_code,
            'name' => $this->name,
            'specialty_code' => $this->specialty_code,
            'specialty_name' => $this->specialty_name,
            'service_unit_name' => $this->service_unit_name,
            'bio' => $bioText,
            'specializations' => DoctorProfileContent::projectSpecializations($this->specializations, $locale),
            'education' => DoctorProfileContent::projectEducation($this->education, $locale),
            'certifications' => DoctorProfileContent::projectCertifications($this->certifications, $locale),
            'is_profile_complete' => $this->is_profile_complete,
            'is_active' => $this->is_active,
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
