<?php

namespace App\Http\Resources\Api\Cms;

use App\Models\Promotion;
use Illuminate\Http\Request;

/**
 * @mixin Promotion
 */
class PromotionResource extends BaseCmsResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray(Request $request): array
    {
        $locale = app()->getLocale();
        $category = $this->relationLoaded('category') ? $this->category : null;
        $categoryPayload = ($category !== null && $category->is_active)
            ? [
                'id' => $category->id,
                'slug' => $category->slug,
                'name' => $category->displayLabel($locale),
            ]
            : null;

        return [
            'id' => $this->id,
            'title' => $this->title,
            'slug' => $this->slug,
            'alternate_slugs' => $this->getAlternateSlugs(),
            'excerpt' => $this->shorts,
            'description' => $this->description,
            'image_path' => $this->image_path,
            'image_url' => $this->generateImageUrl($this->image_path),
            'start_date' => $this->start_date,
            'end_date' => $this->end_date,
            'is_active' => (bool) $this->is_active,
            'is_featured' => (bool) $this->is_featured,
            'category' => $categoryPayload,
            'price_items' => $this->localizedPriceItems($locale),
        ];
    }
}
