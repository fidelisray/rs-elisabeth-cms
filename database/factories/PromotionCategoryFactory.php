<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\PromotionCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<PromotionCategory>
 */
class PromotionCategoryFactory extends Factory
{
    protected $model = PromotionCategory::class;

    public function definition(): array
    {
        $nameId = 'Kategori '.$this->faker->unique()->words(2, true);

        return [
            'name' => [
                'id' => $nameId,
                'en' => $nameId.' (EN)',
            ],
            'slug' => Str::slug($nameId).'-'.$this->faker->unique()->numberBetween(10, 999),
            'sort_order' => $this->faker->numberBetween(1, 20),
            'is_active' => true,
        ];
    }
}
