<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Promotion;
use App\Models\PromotionCategory;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\PromotionCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PromotionCatalogAndCategoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'cms_api.clients' => [
                'WEB-TEST' => 'TEST-SECRET-KEY-123456',
            ],
            'cms_api.tolerance_minutes' => 5,
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function hmacHeaders(string $body = ''): array
    {
        $timestamp = (string) now()->timestamp;
        $consId = 'WEB-TEST';
        $secret = 'TEST-SECRET-KEY-123456';
        $signature = base64_encode(hash_hmac('sha256', $timestamp.$consId.$body, $secret, true));

        return [
            'X-Cons-ID' => $consId,
            'X-Timestamp' => $timestamp,
            'X-Signature' => $signature,
            'Accept' => 'application/json',
        ];
    }

    public function test_seeder_populates_five_bilingual_promotion_categories_idempotently(): void
    {
        $this->seed(PromotionCategorySeeder::class);
        $this->seed(PromotionCategorySeeder::class);

        $this->assertSame(5, PromotionCategory::query()->count());
        $this->assertSame(
            ['vaksinasi', 'laboratorium', 'rehabilitasi', 'medical-check-up', 'jantung'],
            PromotionCategory::query()->activeOrdered()->pluck('slug')->all(),
        );
    }

    public function test_setting_is_featured_exclusively_unsets_previous_featured_promotion(): void
    {
        $first = Promotion::factory()->create([
            'is_active' => true,
            'is_featured' => true,
        ]);

        $second = Promotion::factory()->create([
            'is_active' => true,
            'is_featured' => true,
        ]);

        $this->assertFalse($first->fresh()->is_featured);
        $this->assertTrue($second->fresh()->is_featured);
    }

    public function test_promotions_api_returns_category_is_featured_and_localized_price_items_and_filters_expired(): void
    {
        $vaksin = PromotionCategory::factory()->create([
            'slug' => 'vaksinasi',
            'name' => ['id' => 'Vaksinasi', 'en' => 'Vaccination'],
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $lab = PromotionCategory::factory()->create([
            'slug' => 'laboratorium',
            'name' => ['id' => 'Laboratorium', 'en' => 'Laboratory'],
            'sort_order' => 2,
            'is_active' => true,
        ]);

        $featured = Promotion::factory()->create([
            'promotion_category_id' => $vaksin->id,
            'title' => ['id' => 'Program Vaksinasi Influenza', 'en' => 'Influenza Vaccination Program'],
            'slug' => ['id' => 'program-vaksinasi-influenza', 'en' => 'influenza-vaccination-program'],
            'price_items' => [
                ['label_id' => 'Influenza 4-Strain', 'label_en' => 'Influenza 4-Strain', 'price' => 'Rp350.000'],
                ['label_id' => 'Pneumonia PCV20', 'label_en' => '', 'price' => 'Rp1.150.000'],
            ],
            'start_date' => Carbon::yesterday()->toDateString(),
            'end_date' => Carbon::tomorrow()->toDateString(),
            'is_active' => true,
            'is_featured' => true,
        ]);

        Promotion::factory()->create([
            'promotion_category_id' => $lab->id,
            'title' => ['id' => 'Paket Lab Metabolik', 'en' => 'Metabolic Lab Package'],
            'slug' => ['id' => 'paket-lab-metabolik', 'en' => 'metabolic-lab-package'],
            'start_date' => Carbon::yesterday()->toDateString(),
            'end_date' => Carbon::tomorrow()->toDateString(),
            'is_active' => true,
            'is_featured' => false,
        ]);

        // Expired promotion must not be returned
        Promotion::factory()->create([
            'promotion_category_id' => $lab->id,
            'title' => ['id' => 'Promo Kadaluarsa', 'en' => 'Expired Promo'],
            'slug' => ['id' => 'promo-kadaluarsa', 'en' => 'expired-promo'],
            'start_date' => Carbon::now()->subMonth()->toDateString(),
            'end_date' => Carbon::yesterday()->toDateString(),
            'is_active' => true,
            'is_featured' => false,
        ]);

        $idResponse = $this->withHeaders($this->hmacHeaders())
            ->getJson('/api/v1/cms/promotions?lang=id&per_page=50');

        $idResponse->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $featured->id)
            ->assertJsonPath('data.0.is_featured', true)
            ->assertJsonPath('data.0.category.slug', 'vaksinasi')
            ->assertJsonPath('data.0.category.name', 'Vaksinasi')
            ->assertJsonPath('data.0.price_items.0.label', 'Influenza 4-Strain')
            ->assertJsonPath('data.0.price_items.0.price', 'Rp350.000')
            ->assertJsonPath('data.0.price_items.1.label', 'Pneumonia PCV20');

        $enResponse = $this->withHeaders($this->hmacHeaders())
            ->getJson('/api/v1/cms/promotions/influenza-vaccination-program?lang=en');

        $enResponse->assertOk()
            ->assertJsonPath('data.id', $featured->id)
            ->assertJsonPath('data.category.name', 'Vaccination')
            ->assertJsonPath('data.price_items.1.label', 'Pneumonia PCV20');
    }

    public function test_promotion_category_policy_restricts_restore_and_force_delete_to_super_admin(): void
    {
        $this->seed(PermissionSeeder::class);

        $category = PromotionCategory::factory()->create();

        $superAdmin = User::factory()->create(['is_active' => true]);
        $superRole = Role::findOrCreate(Role::SUPER_ADMIN, 'web');
        $superAdmin->assignRole($superRole);
        $this->seed(PermissionSeeder::class);

        $staff = User::factory()->create(['is_active' => true]);
        $staffRole = Role::findOrCreate('marketing_promo_test', 'web');
        $staffRole->syncPermissions([
            'ViewAny:PromotionCategory',
            'Create:PromotionCategory',
            'Update:PromotionCategory',
            'Delete:PromotionCategory',
            'Restore:PromotionCategory',
            'ForceDelete:PromotionCategory',
        ]);
        $staff->assignRole($staffRole);

        $this->assertTrue($superAdmin->can('viewAny', PromotionCategory::class));
        $this->assertTrue($superAdmin->can('restore', $category));
        $this->assertTrue($staff->can('create', PromotionCategory::class));
        $this->assertFalse($staff->can('restore', $category));
        $this->assertFalse($staff->can('forceDelete', $category));
    }
}
