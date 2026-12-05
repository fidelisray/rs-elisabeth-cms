<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\CrmLeadTopic;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<CrmLeadTopic>
 */
class CrmLeadTopicFactory extends Factory
{
    protected $model = CrmLeadTopic::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = $this->faker->unique()->words(3, true);

        return [
            'name' => [
                'id' => 'Layanan '.Str::title($title),
                'en' => Str::title($title).' Service',
            ],
            'slug' => Str::slug($title.'-'.$this->faker->unique()->numberBetween(10, 9999)),
            'sort_order' => $this->faker->numberBetween(1, 20),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => [
            'is_active' => false,
        ]);
    }
}
