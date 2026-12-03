<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\Cms;

use App\Models\SiteTheme;
use Illuminate\Http\Request;

/**
 * @mixin SiteTheme
 */
class SiteThemeResource extends BaseCmsResource
{
    /**
     * Transform the resource into an array matching rs-elisabeth-web SiteThemeDto contract.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $timezone = SiteTheme::appTimezone();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'theme_key' => $this->theme_key,
            'campaign_version' => $this->campaign_version,
            'is_active' => (bool) $this->is_active,
            'starts_at' => $this->starts_at?->copy()->setTimezone($timezone)->toIso8601String(),
            'ends_at' => $this->ends_at?->copy()->setTimezone($timezone)->toIso8601String(),
            'features' => [
                'snow_enabled' => (bool) $this->snow_enabled,
                'ornaments_enabled' => (bool) $this->ornaments_enabled,
                'greeting_modal_enabled' => (bool) $this->greeting_modal_enabled,
            ],
            'greeting_modal' => [
                'badge' => $this->localizedPair('greeting_badge'),
                'title' => $this->localizedPair('greeting_title'),
                'message' => $this->localizedPair('greeting_message'),
                'cta_label' => $this->localizedPair('greeting_cta_label'),
                'cta_url' => $this->greeting_cta_url,
                'artwork_url' => $this->generateImageUrl($this->greeting_artwork_path),
                'artwork_alt' => $this->localizedPair('greeting_artwork_alt'),
                'frequency_hours' => (int) $this->greeting_frequency_hours,
            ],
        ];
    }
}
