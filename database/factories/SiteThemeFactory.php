<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\SiteThemePreset;
use App\Models\SiteTheme;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<SiteTheme>
 */
class SiteThemeFactory extends Factory
{
    protected $model = SiteTheme::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Natal 2026 - '.$this->faker->words(2, true),
            'theme_key' => SiteThemePreset::Christmas->value,
            'campaign_version' => 'christmas-2026-v1',
            'is_active' => false,
            'starts_at' => null,
            'ends_at' => null,
            'snow_enabled' => true,
            'ornaments_enabled' => true,
            'greeting_modal_enabled' => true,
            'greeting_badge' => null,
            'greeting_title' => null,
            'greeting_message' => null,
            'greeting_cta_label' => null,
            'greeting_cta_url' => '/promotions',
            'greeting_artwork_path' => null,
            'greeting_artwork_alt' => null,
            'greeting_frequency_hours' => 24,
        ];
    }

    public function active(?Carbon $startsAt = null, ?Carbon $endsAt = null): static
    {
        return $this->state(fn (): array => [
            'is_active' => true,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
        ]);
    }

    public function scheduled(?Carbon $startsAt = null, ?Carbon $endsAt = null): static
    {
        $tz = SiteTheme::appTimezone();
        $start = $startsAt ?? now($tz)->addDays(5);

        return $this->state(fn (): array => [
            'is_active' => true,
            'starts_at' => $start,
            'ends_at' => $endsAt ?? $start->copy()->addDays(14),
        ]);
    }

    public function ended(?Carbon $endsAt = null): static
    {
        $tz = SiteTheme::appTimezone();
        $end = $endsAt ?? now($tz)->subDay();

        return $this->state(fn (): array => [
            'is_active' => true,
            'starts_at' => $end->copy()->subDays(14),
            'ends_at' => $end,
        ]);
    }

    public function withCustomGreeting(): static
    {
        return $this->state(fn (): array => [
            'greeting_badge' => [
                'id' => 'Ucapan Natal RS Elisabeth',
                'en' => 'RS Elisabeth Christmas Greeting',
            ],
            'greeting_title' => [
                'id' => 'Selamat Hari Natal 2026',
                'en' => 'Merry Christmas 2026',
            ],
            'greeting_message' => [
                'id' => 'Semoga damai dan sukacita Natal senantiasa menyertai keluarga Anda.',
                'en' => 'May the peace and joy of Christmas always be with your family.',
            ],
            'greeting_cta_label' => [
                'id' => 'Lihat Promo Natal',
                'en' => 'Explore Christmas Promos',
            ],
            'greeting_cta_url' => '/promotions',
            'greeting_artwork_alt' => [
                'id' => 'Ilustrasi kartu ucapan Natal RS Elisabeth',
                'en' => 'RS Elisabeth Christmas greeting artwork',
            ],
        ]);
    }
}
