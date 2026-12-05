<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\Cms;

use App\Models\CrmLeadTopic;
use Illuminate\Http\Request;

/**
 * @mixin CrmLeadTopic
 */
class CrmLeadTopicResource extends BaseCmsResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $locale = app()->getLocale();

        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->displayLabel($locale),
            'sort_order' => $this->sort_order,
        ];
    }
}
