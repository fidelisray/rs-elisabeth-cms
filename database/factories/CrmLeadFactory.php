<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\CrmLeadSourceType;
use App\Enums\CrmLeadStatus;
use App\Models\CrmLead;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CrmLead>
 */
class CrmLeadFactory extends Factory
{
    protected $model = CrmLead::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'full_name' => $this->faker->name(),
            'phone_number' => '0812'.$this->faker->numerify('########'),
            'email' => $this->faker->optional()->safeEmail(),
            'message' => 'Mohon informasi lebih lanjut mengenai paket pemeriksaan dan jadwal pendaftaran.',
            'source_type' => CrmLeadSourceType::General->value,
            'source_id' => null,
            'source_title_snapshot' => null,
            'utm_source' => null,
            'utm_campaign' => null,
            'locale' => 'id',
            'source_channel' => 'web_public',
            'status' => CrmLeadStatus::New->value,
            'submitted_at' => now((string) config('app.timezone', 'Asia/Jakarta')),
        ];
    }
}
