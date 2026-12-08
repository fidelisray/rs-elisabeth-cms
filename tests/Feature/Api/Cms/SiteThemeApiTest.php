<?php

declare(strict_types=1);

namespace Tests\Feature\Api\Cms;

use App\Enums\SiteThemePreset;
use App\Models\SiteTheme;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use Tests\Traits\GeneratesHmacHeaders;

class SiteThemeApiTest extends TestCase
{
    use GeneratesHmacHeaders;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('cms_api.clients.TESTING-APP', 'TESTING-SECRET-12345');
        Config::set('filesystems.media_disk', 'media-test');
        Storage::fake('media-test');
    }

    public function test_site_theme_endpoint_requires_valid_hmac_signature(): void
    {
        $this->getJson('/api/v1/cms/site-theme')
            ->assertUnauthorized();
    }

    public function test_site_theme_endpoint_returns_null_and_next_transition_when_no_theme_is_currently_active(): void
    {
        $now = Carbon::parse('2026-12-01 09:00:00', 'Asia/Jakarta');
        $this->travelTo($now);

        SiteTheme::factory()->create([
            'name' => 'Draf Natal',
            'is_active' => false,
        ]);

        $upcomingStart = Carbon::parse('2026-12-10 00:00:00', 'Asia/Jakarta');
        SiteTheme::factory()->scheduled($upcomingStart, $upcomingStart->copy()->addDays(25))->create([
            'name' => 'Natal 2026 Terjadwal',
        ]);

        $response = $this->withHmac()->getJson('/api/v1/cms/site-theme');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data', null)
            ->assertJsonPath('meta.timezone', 'Asia/Jakarta')
            ->assertJsonPath('meta.next_transition_at', $upcomingStart->toIso8601String());
    }

    public function test_site_theme_endpoint_returns_full_dto_contract_for_active_campaign(): void
    {
        $now = Carbon::parse('2026-12-15 10:00:00', 'Asia/Jakarta');
        $this->travelTo($now);

        $startsAt = Carbon::parse('2026-12-01 00:00:00', 'Asia/Jakarta');
        $endsAt = Carbon::parse('2027-01-05 23:59:00', 'Asia/Jakarta');

        $theme = SiteTheme::factory()
            ->active($startsAt, $endsAt)
            ->withCustomGreeting()
            ->create([
                'name' => 'Natal 2026 - Classic Festive',
                'theme_key' => SiteThemePreset::Christmas->value,
                'campaign_version' => 'christmas-2026-v3',
                'snow_enabled' => true,
                'ornaments_enabled' => true,
                'greeting_modal_enabled' => true,
                'greeting_artwork_path' => 'site-themes/christmas-card.webp',
                'greeting_frequency_hours' => 48,
            ]);

        $response = $this->withHmac()->getJson('/api/v1/cms/site-theme');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', $theme->id)
            ->assertJsonPath('data.name', 'Natal 2026 - Classic Festive')
            ->assertJsonPath('data.theme_key', 'christmas')
            ->assertJsonPath('data.campaign_version', 'christmas-2026-v3')
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.starts_at', $startsAt->toIso8601String())
            ->assertJsonPath('data.ends_at', $endsAt->toIso8601String())
            ->assertJsonPath('data.features.snow_enabled', true)
            ->assertJsonPath('data.features.ornaments_enabled', true)
            ->assertJsonPath('data.features.greeting_modal_enabled', true)
            ->assertJsonPath('data.greeting_modal.badge.id', 'Ucapan Natal RS Elisabeth')
            ->assertJsonPath('data.greeting_modal.badge.en', 'RS Elisabeth Christmas Greeting')
            ->assertJsonPath('data.greeting_modal.title.id', 'Selamat Hari Natal 2026')
            ->assertJsonPath('data.greeting_modal.title.en', 'Merry Christmas 2026')
            ->assertJsonPath('data.greeting_modal.frequency_hours', 48)
            ->assertJsonMissingPath('data.greeting_modal.cta_label')
            ->assertJsonMissingPath('data.greeting_modal.cta_url')
            ->assertJsonPath('meta.timezone', 'Asia/Jakarta')
            ->assertJsonPath('meta.next_transition_at', $endsAt->toIso8601String());

        $this->assertStringContainsString(
            'site-themes/christmas-card.webp',
            (string) $response->json('data.greeting_modal.artwork_url')
        );
    }

    public function test_site_theme_local_cache_invalidates_on_mutation_and_respects_schedule_transition(): void
    {
        $now = Carbon::parse('2026-12-20 23:55:00', 'Asia/Jakarta');
        $this->travelTo($now);

        $endsAt = Carbon::parse('2026-12-21 00:00:00', 'Asia/Jakarta');
        $theme = SiteTheme::factory()->active($now->copy()->subDay(), $endsAt)->create([
            'name' => 'Natal Berakhir Tengah Malam',
            'campaign_version' => 'christmas-2026-v1',
        ]);

        // Warm cache while active
        $this->withHmac()
            ->getJson('/api/v1/cms/site-theme')
            ->assertOk()
            ->assertJsonPath('data.campaign_version', 'christmas-2026-v1');

        // Mutating model immediately invalidates CMS local cache
        $theme->update(['campaign_version' => 'christmas-2026-v2']);

        $this->withHmac()
            ->getJson('/api/v1/cms/site-theme')
            ->assertOk()
            ->assertJsonPath('data.campaign_version', 'christmas-2026-v2');

        // Crossing ends_at expires cached response automatically without manual intervention
        $this->travelTo($endsAt->copy()->addSecond());

        $this->withHmac()
            ->getJson('/api/v1/cms/site-theme')
            ->assertOk()
            ->assertJsonPath('data', null)
            ->assertJsonPath('meta.next_transition_at', null);
    }

    public function test_ended_and_draft_themes_never_leak_to_public_api(): void
    {
        $now = Carbon::parse('2026-12-15 10:00:00', 'Asia/Jakarta');
        $this->travelTo($now);

        SiteTheme::factory()->ended($now->copy()->subHour())->create();
        SiteTheme::factory()->create(['is_active' => false]);

        $this->withHmac()
            ->getJson('/api/v1/cms/site-theme')
            ->assertOk()
            ->assertJsonPath('data', null)
            ->assertJsonPath('meta.next_transition_at', null);
    }
}
