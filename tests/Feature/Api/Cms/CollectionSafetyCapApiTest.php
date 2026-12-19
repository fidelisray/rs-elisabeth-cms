<?php

declare(strict_types=1);

namespace Tests\Feature\Api\Cms;

use App\Models\BannerPromotion;
use App\Models\FacilityService;
use App\Models\RoomFacility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use Tests\Traits\GeneratesHmacHeaders;

class CollectionSafetyCapApiTest extends TestCase
{
    use GeneratesHmacHeaders;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['filesystems.media_disk' => 'media-test']);
        Storage::fake('media-test');
        Cache::flush();
    }

    public function test_banner_promotions_api_enforces_configured_safety_cap_and_sort_order(): void
    {
        config(['cms_api.collection_limits.banner_promotions' => 5]);

        for ($i = 1; $i <= 8; $i++) {
            BannerPromotion::create([
                'title' => ['id' => "Banner {$i}", 'en' => "Banner EN {$i}"],
                'slug' => ['id' => "banner-{$i}", 'en' => "banner-en-{$i}"],
                'image_path' => 'banners/sample.webp',
                'is_active' => true,
                'sort_order' => $i,
            ]);
        }

        $response = $this->withHmac()->getJson('/api/v1/cms/banner-promotions?lang=id');
        $response->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('data.0.title', 'Banner 1')
            ->assertJsonPath('data.4.title', 'Banner 5');
    }

    public function test_facilities_api_enforces_configured_safety_cap_and_sort_order(): void
    {
        config(['cms_api.collection_limits.facilities' => 4]);

        for ($i = 1; $i <= 7; $i++) {
            FacilityService::create([
                'name' => ['id' => "Fasilitas {$i}", 'en' => "Facility {$i}"],
                'slug' => ['id' => "fasilitas-{$i}", 'en' => "facility-{$i}"],
                'description' => ['id' => '<p>Deskripsi ID</p>', 'en' => '<p>Description EN</p>'],
                'is_active' => true,
                'sort_order' => $i,
            ]);
        }

        $response = $this->withHmac()->getJson('/api/v1/cms/facilities?lang=id');
        $response->assertOk()
            ->assertJsonCount(4, 'data')
            ->assertJsonPath('data.0.name', 'Fasilitas 1')
            ->assertJsonPath('data.3.name', 'Fasilitas 4');
    }

    public function test_room_facilities_api_enforces_configured_safety_cap_and_sort_order(): void
    {
        config(['cms_api.collection_limits.room_facilities' => 3]);

        for ($i = 1; $i <= 6; $i++) {
            RoomFacility::create([
                'name' => ['id' => "Kamar {$i}", 'en' => "Room {$i}"],
                'slug' => ['id' => "kamar-{$i}", 'en' => "room-{$i}"],
                'tagline' => ['id' => "Tagline {$i}", 'en' => "Tagline EN {$i}"],
                'description' => ['id' => '<p>Deskripsi kamar</p>', 'en' => '<p>Room description</p>'],
                'is_active' => true,
                'sort_order' => $i,
            ]);
        }

        $response = $this->withHmac()->getJson('/api/v1/cms/room-facilities?lang=id');
        $response->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.name', 'Kamar 1')
            ->assertJsonPath('data.2.name', 'Kamar 3');
    }
}
