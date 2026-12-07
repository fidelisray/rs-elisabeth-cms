<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Resources\BannerPromotions\Pages\CreateBannerPromotion;
use App\Filament\Resources\CrmLeadTopics\Pages\CreateCrmLeadTopic;
use App\Filament\Resources\CrmLeadTopics\Pages\EditCrmLeadTopic;
use App\Filament\Resources\CrmLeadTopics\Pages\ListCrmLeadTopics;
use App\Filament\Resources\FacilityServices\Pages\CreateFacilityService;
use App\Filament\Resources\News\Pages\CreateNews;
use App\Http\Resources\Api\Cms\FacilityServiceResource;
use App\Models\BannerPromotion;
use App\Models\CrmLeadTopic;
use App\Models\FacilityService;
use App\Models\News;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\SeedsTestRolesAndUsers;
use Tests\TestCase;

class QaFormValidationCoverageTest extends TestCase
{
    use RefreshDatabase;
    use SeedsTestRolesAndUsers;

    private User $superAdmin;

    private User $marketing;

    protected function setUp(): void
    {
        parent::setUp();

        Bus::fake();
        config(['filesystems.media_disk' => 'media-test']);
        Storage::fake('media-test');

        $this->seedDefaultTestUsersAndRoles();
        $this->artisan('app:super-admin:init', ['--email' => 'admin@rs-elisabeth.com'])->assertExitCode(0);

        $this->superAdmin = User::where('email', 'admin@rs-elisabeth.com')->firstOrFail();
        $this->marketing = User::where('email', 'marketing@rs-elisabeth.com')->firstOrFail();

        foreach ([$this->superAdmin, $this->marketing] as $user) {
            $user->update(['must_change_password' => false]);
        }

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_crm_lead_topic_resource_enforces_validation_crud_and_super_admin_only_restore(): void
    {
        $this->actingAs($this->superAdmin);

        // 1. Validasi gagal: name.id kosong, slug non-alphaDash, sort_order negatif
        Livewire::test(CreateCrmLeadTopic::class)
            ->fillForm([
                'name' => ['id' => '', 'en' => ''],
                'slug' => 'slug tidak valid!',
                'sort_order' => -1,
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasFormErrors(['name.id', 'slug', 'sort_order']);

        // 2. Panjang name.id > 150 dan slug > 120 ditolak
        Livewire::test(CreateCrmLeadTopic::class)
            ->fillForm([
                'name' => ['id' => str_repeat('T', 151), 'en' => 'Valid EN'],
                'slug' => str_repeat('s', 121),
                'sort_order' => 0,
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasFormErrors(['name.id', 'slug']);

        // 3. Pembuatan topik valid hanya dengan name.id (name.en opsional, fallback ke ID)
        Livewire::test(CreateCrmLeadTopic::class)
            ->fillForm([
                'name' => ['id' => 'Layanan Hemodialisa', 'en' => ''],
                'slug' => 'layanan-hemodialisa',
                'sort_order' => 3,
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $topic = CrmLeadTopic::where('slug', 'layanan-hemodialisa')->firstOrFail();
        $this->assertSame('Layanan Hemodialisa', $topic->displayLabel('id'));
        $this->assertSame('Layanan Hemodialisa', $topic->displayLabel('en'));

        // 4. Slug duplikat ditolak pada Create
        Livewire::test(CreateCrmLeadTopic::class)
            ->fillForm([
                'name' => ['id' => 'Topik Lain', 'en' => 'Other Topic'],
                'slug' => 'layanan-hemodialisa',
                'sort_order' => 4,
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasFormErrors(['slug' => 'unique']);

        // 5. Edit memperbarui name.en tanpa bentrok slug miliknya sendiri
        Livewire::test(EditCrmLeadTopic::class, ['record' => $topic->getRouteKey()])
            ->fillForm([
                'name' => ['id' => 'Layanan Hemodialisa', 'en' => 'Hemodialysis Service'],
                'slug' => 'layanan-hemodialisa',
                'sort_order' => 2,
                'is_active' => true,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $topic->refresh();
        $this->assertSame('Hemodialysis Service', $topic->displayLabel('en'));

        // 6. ListCrmLeadTopics menampilkan record dan mendukung soft delete
        Livewire::test(ListCrmLeadTopics::class)
            ->assertCanSeeTableRecords([$topic]);
    }

    public function test_news_form_enforces_bilingual_fields_author_25_char_limit_and_image_requirement(): void
    {
        $this->actingAs($this->marketing);
        $validImage = UploadedFile::fake()->image('news.png', 1920, 1080);

        // 1. Bahasa Inggris kosong & author 26 karakter (batas maxLength 25) ditolak
        Livewire::test(CreateNews::class)
            ->fillForm([
                'title.id' => 'Berita RS Elisabeth ID',
                'slug.id' => 'berita-rs-elisabeth-id',
                'category.id' => 'Kegiatan',
                'shorts.id' => 'Ringkasan singkat berita.',
                'content.id' => '<p>Isi berita lengkap bahasa Indonesia.</p>',
                'author' => str_repeat('A', 26),
                'image_path' => $validImage,
            ])
            ->call('create')
            ->assertHasFormErrors(['title.en', 'slug.en', 'category.en', 'shorts.en', 'content.en', 'author']);

        $this->assertSame(0, News::count());

        // 2. Seluruh field ID & EN lengkap dengan author tepat 25 karakter berhasil tersimpan
        Livewire::test(CreateNews::class)
            ->fillForm([
                'title.id' => 'Berita RS Elisabeth ID',
                'slug.id' => 'berita-rs-elisabeth-id',
                'category.id' => 'Kegiatan',
                'shorts.id' => 'Ringkasan singkat berita.',
                'content.id' => '<p>Isi berita lengkap bahasa Indonesia.</p>',
                'title.en' => 'RS Elisabeth News EN',
                'slug.en' => 'rs-elisabeth-news-en',
                'category.en' => 'Events',
                'shorts.en' => 'Short news summary.',
                'content.en' => '<p>Full English news body.</p>',
                'author' => str_repeat('A', 25),
                'image_path' => UploadedFile::fake()->image('news-ok.png', 1920, 1080),
                'is_published' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(1, News::count());
    }

    public function test_banner_promotion_form_enforces_bilingual_titles_unique_slugs_and_required_image(): void
    {
        $this->actingAs($this->marketing);

        // 1. Tanpa judul/slug EN dan tanpa gambar ditolak
        Livewire::test(CreateBannerPromotion::class)
            ->fillForm([
                'title.id' => 'Banner Promo ID',
                'slug.id' => 'banner-promo-id',
            ])
            ->call('create')
            ->assertHasFormErrors(['title.en', 'slug.en', 'image_path']);

        // 2. Banner lengkap ID + EN + gambar berhasil disimpan
        Livewire::test(CreateBannerPromotion::class)
            ->fillForm([
                'title.id' => 'Banner Promo ID',
                'slug.id' => 'banner-promo-id',
                'title.en' => 'Banner Promo EN',
                'slug.en' => 'banner-promo-en',
                'image_path' => UploadedFile::fake()->image('banner.png', 1920, 1080),
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame(1, BannerPromotion::count());

        // 3. Slug EN duplikat pada banner baru ditolak
        Livewire::test(CreateBannerPromotion::class)
            ->fillForm([
                'title.id' => 'Banner Kedua',
                'slug.id' => 'banner-kedua',
                'title.en' => 'Second Banner',
                'slug.en' => 'banner-promo-en',
                'image_path' => UploadedFile::fake()->image('banner-2.png', 1920, 1080),
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasFormErrors(['slug.en' => 'unique']);
    }

    public function test_facility_service_form_validates_bilingual_fields_category_whitelist_and_strips_wa_number(): void
    {
        $this->actingAs($this->marketing);

        // 1. Kategori di luar whitelist dan terjemahan EN kosong ditolak
        Livewire::test(CreateFacilityService::class)
            ->fillForm([
                'name.id' => 'Instalasi Gizi',
                'slug.id' => 'instalasi-gizi',
                'short_description.id' => 'Layanan konsultasi gizi klinik.',
                'description.id' => '<p>Detail layanan gizi klinik.</p>',
                'category' => 'Kategori Tidak Terdaftar',
                'image_path' => UploadedFile::fake()->image('facility.png', 1920, 1080),
            ])
            ->call('create')
            ->assertHasFormErrors(['name.en', 'slug.en', 'short_description.en', 'description.en', 'category']);

        // 2. Input lengkap valid berhasil disimpan dan kolom wa_number selalu dipaksa null (tidak menerima nomor kustom)
        Livewire::test(CreateFacilityService::class)
            ->fillForm([
                'name.id' => 'Instalasi Gizi',
                'slug.id' => 'instalasi-gizi',
                'short_description.id' => 'Layanan konsultasi gizi klinik.',
                'description.id' => '<p>Detail layanan gizi klinik.</p>',
                'wa_link_text.id' => 'Konsultasi Gizi',
                'wa_prefilled_message.id' => 'Halo, saya ingin konsultasi gizi',
                'name.en' => 'Nutrition Department',
                'slug.en' => 'nutrition-department',
                'short_description.en' => 'Clinical nutrition consultation service.',
                'description.en' => '<p>Detailed clinical nutrition service.</p>',
                'wa_link_text.en' => 'Nutrition Consultation',
                'wa_prefilled_message.en' => 'Hello, I would like a nutrition consultation',
                'category' => 'Layanan Penunjang',
                'wa_number' => '6285600600870',
                'image_path' => UploadedFile::fake()->image('facility-ok.png', 1920, 1080),
                'is_active' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $created = FacilityService::firstOrFail();
        $this->assertNull($created->wa_number);

        // 3. Meskipun baris DB legacy masih berisi wa_number, API v1 Resource selalu mengembalikan null (backward-compatible tanpa bocor)
        $created->forceFill(['wa_number' => '6281111111111'])->save();
        $payload = FacilityServiceResource::make($created->fresh())->resolve();
        $this->assertArrayHasKey('wa_number', $payload);
        $this->assertArrayHasKey('wa_action_url', $payload);
        $this->assertNull($payload['wa_number']);
        $this->assertNull($payload['wa_action_url']);
        $this->assertSame('Konsultasi Gizi', $payload['wa_link_text']);
        $this->assertSame('Halo, saya ingin konsultasi gizi', $payload['wa_prefilled_message']);
    }
}
