<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class PromotionFactory extends Factory
{
    public function definition(): array
    {
        $title = 'Promo '.$this->faker->words(3, true);

        return [
            'promotion_category_id' => null,
            'title' => ['id' => $title, 'en' => $title.' (EN)'],
            'slug' => ['id' => Str::slug($title), 'en' => Str::slug($title.' en')],
            'shorts' => ['id' => $this->faker->text(200), 'en' => $this->faker->text(200)],
            'description' => ['id' => '<p>'.implode('</p><p>', $this->faker->paragraphs(3)).'</p>', 'en' => '<p>'.implode('</p><p>', $this->faker->paragraphs(3)).'</p>'],
            'price_items' => null,
            'image_path' => null,
            'start_date' => $this->faker->dateTimeBetween('-1 month', 'now')->format('Y-m-d'),
            'end_date' => $this->faker->dateTimeBetween('+1 week', '+3 months')->format('Y-m-d'),
            'is_active' => $this->faker->boolean(90),
            'is_featured' => false,
        ];
    }
}
