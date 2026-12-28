<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\PoliReference;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PoliReference>
 */
class PoliReferenceFactory extends Factory
{
    protected $model = PoliReference::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'PL-'.str_pad((string) fake()->unique()->numberBetween(1, 999), 3, '0', STR_PAD_LEFT),
            'name' => 'KLINIK '.strtoupper(fake()->unique()->words(2, true)),
            'is_active' => true,
            'source' => 'dbo.ref_poli_online',
            'synced_at' => now(),
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => [
            'is_active' => false,
        ]);
    }
}
