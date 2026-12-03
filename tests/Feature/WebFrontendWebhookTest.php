<?php

namespace Tests\Feature;

use App\Enums\DynamicFormMode;
use App\Filament\Resources\DynamicForms\Pages\CreateDynamicForm;
use App\Filament\Resources\DynamicForms\Pages\EditDynamicForm;
use App\Jobs\SendCacheInvalidationWebhookJob;
use App\Models\Article;
use App\Models\BannerPromotion;
use App\Models\Doctor;
use App\Models\DynamicForm;
use App\Models\FacilityService;
use App\Models\News;
use App\Models\Promotion;
use App\Models\RoomFacility;
use App\Models\User;
use App\Services\DoctorApiService;
use App\Services\DoctorSyncService;
use App\Services\DynamicForm\DynamicFormVersionService;
use App\Services\WebFrontendWebhookService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Concerns\SeedsTestRolesAndUsers;
use Tests\TestCase;

class WebFrontendWebhookTest extends TestCase
{
    use RefreshDatabase;
    use SeedsTestRolesAndUsers;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('web_frontend.webhook_url', 'http://172.17.12.17:2301/api/internal/webhook/cache-invalidate');
        Config::set('web_frontend.cons_id', 'WEB-FRONTEND');
        Config::set('web_frontend.secret_key', 'test-secret-key-12345');
        Config::set('web_frontend.timeout', 5);
    }

    public function test_send_cache_invalidation_webhook_job_dispatches_http_request(): void
    {
        Http::fake([
            '*' => Http::response(['success' => true], 200),
        ]);

        $job = new SendCacheInvalidationWebhookJob('news', 'content.updated', 'berita-populer');
        dispatch($job);

        Http::assertSent(function (Request $request) {
            $body = json_decode($request->body(), true);

            return $body['module'] === 'news'
                && $body['event'] === 'content.updated'
                && $body['slug'] === 'berita-populer';
        });
    }

    public function test_news_lifecycle_dispatches_webhook(): void
    {
        Http::fake([
            '*' => Http::response(['success' => true], 200),
        ]);

        $news = News::create([
            'title' => ['id' => 'Judul Berita Baru', 'en' => 'New News Title'],
            'slug' => ['id' => 'judul-berita-baru', 'en' => 'new-news-title'],
            'content' => ['id' => 'Konten Berita Baru', 'en' => 'New news content'],
        ]);

        Http::assertSent(function (Request $request) {
            $body = json_decode($request->body(), true);

            return $body['module'] === 'news'
                && $body['slug'] === 'judul-berita-baru';
        });

        // Test delete
        Http::fake([
            '*' => Http::response(['success' => true], 200),
        ]);

        $news->delete();

        Http::assertSent(function (Request $request) {
            $body = json_decode($request->body(), true);

            return $body['module'] === 'news'
                && $body['event'] === 'content.deleted'
                && $body['slug'] === 'judul-berita-baru';
        });
    }

    public function test_article_lifecycle_dispatches_webhook(): void
    {
        Http::fake([
            '*' => Http::response(['success' => true], 200),
        ]);

        $article = Article::create([
            'title' => ['id' => 'Artikel Kesehatan Jantung', 'en' => 'Heart Health Article'],
            'slug' => ['id' => 'artikel-kesehatan-jantung', 'en' => 'heart-health-article'],
            'content' => ['id' => 'Konten Artikel Kesehatan Jantung', 'en' => 'Heart health article content'],
        ]);

        Http::assertSent(function (Request $request) {
            $body = json_decode($request->body(), true);

            return $body['module'] === 'articles'
                && $body['slug'] === 'artikel-kesehatan-jantung';
        });

        Http::fake([
            '*' => Http::response(['success' => true], 200),
        ]);

        $article->delete();

        Http::assertSent(function (Request $request) {
            $body = json_decode($request->body(), true);

            return $body['module'] === 'articles'
                && $body['event'] === 'content.deleted'
                && $body['slug'] === 'artikel-kesehatan-jantung';
        });
    }

    public function test_promotion_lifecycle_dispatches_webhook(): void
    {
        Http::fake([
            '*' => Http::response(['success' => true], 200),
        ]);

        $promo = Promotion::create([
            'title' => ['id' => 'Promo Medical Check Up', 'en' => 'Medical Check Up Promo'],
            'slug' => ['id' => 'promo-medical-check-up', 'en' => 'medical-check-up-promo'],
            'description' => ['id' => 'Deskripsi Promo MCU', 'en' => 'MCU promo description'],
        ]);

        Http::assertSent(function (Request $request) {
            $body = json_decode($request->body(), true);

            return $body['module'] === 'promotions'
                && $body['slug'] === 'promo-medical-check-up';
        });

        Http::fake([
            '*' => Http::response(['success' => true], 200),
        ]);

        $promo->delete();

        Http::assertSent(function (Request $request) {
            $body = json_decode($request->body(), true);

            return $body['module'] === 'promotions'
                && $body['event'] === 'content.deleted'
                && $body['slug'] === 'promo-medical-check-up';
        });
    }

    public function test_facility_service_lifecycle_dispatches_webhook(): void
    {
        Http::fake([
            '*' => Http::response(['success' => true], 200),
        ]);

        $facility = FacilityService::create([
            'name' => ['id' => 'Layanan IGD 24 Jam', 'en' => 'ER 24 Hours Service'],
            'slug' => ['id' => 'layanan-igd-24-jam', 'en' => 'er-24-hours-service'],
            'description' => ['id' => 'Deskripsi Layanan IGD', 'en' => 'ER service description'],
        ]);

        Http::assertSent(function (Request $request) {
            $body = json_decode($request->body(), true);

            return $body['module'] === 'facilities'
                && $body['slug'] === 'layanan-igd-24-jam';
        });

        Http::fake([
            '*' => Http::response(['success' => true], 200),
        ]);

        $facility->delete();

        Http::assertSent(function (Request $request) {
            $body = json_decode($request->body(), true);

            return $body['module'] === 'facilities'
                && $body['event'] === 'content.deleted'
                && $body['slug'] === 'layanan-igd-24-jam';
        });
    }

    public function test_room_facility_lifecycle_dispatches_webhook(): void
    {
        Http::fake([
            '*' => Http::response(['success' => true], 200),
        ]);

        $room = RoomFacility::create([
            'name' => ['id' => 'Kamar VIP Elisabeth', 'en' => 'Elisabeth VIP Room'],
            'slug' => ['id' => 'kamar-vip-elisabeth', 'en' => 'elisabeth-vip-room'],
            'description' => ['id' => 'Deskripsi Kamar VIP', 'en' => 'VIP room description'], 'tagline' => ['id' => 'Tag VIP', 'en' => 'VIP tag'],
        ]);

        Http::assertSent(function (Request $request) {
            $body = json_decode($request->body(), true);

            return $body['module'] === 'room_facilities'
                && $body['slug'] === 'kamar-vip-elisabeth';
        });

        Http::fake([
            '*' => Http::response(['success' => true], 200),
        ]);

        $room->delete();

        Http::assertSent(function (Request $request) {
            $body = json_decode($request->body(), true);

            return $body['module'] === 'room_facilities'
                && $body['event'] === 'content.deleted'
                && $body['slug'] === 'kamar-vip-elisabeth';
        });
    }

    public function test_banner_promotion_lifecycle_dispatches_webhook(): void
    {
        Http::fake([
            '*' => Http::response(['success' => true], 200),
        ]);

        $banner = BannerPromotion::create([
            'title' => ['id' => 'Banner Hari Kesehatan', 'en' => 'Health Day Banner'],
            'slug' => ['id' => 'banner-hari-kesehatan', 'en' => 'health-day-banner'],
            'image_path' => 'banners/banner.webp',
        ]);

        Http::assertSent(function (Request $request) {
            $body = json_decode($request->body(), true);

            return $body['module'] === 'banner_promotions'
                && $body['slug'] === 'banner-hari-kesehatan';
        });

        Http::fake([
            '*' => Http::response(['success' => true], 200),
        ]);

        $banner->delete();

        Http::assertSent(function (Request $request) {
            $body = json_decode($request->body(), true);

            return $body['module'] === 'banner_promotions'
                && $body['event'] === 'content.deleted'
                && $body['slug'] === 'banner-hari-kesehatan';
        });
    }

    public function test_sync_connection_does_not_break_model_save_when_webhook_endpoint_fails(): void
    {
        Http::fake(['*' => Http::response(['error' => 'down'], 500)]);

        $news = News::create([
            'title' => ['id' => 'Berita Saat Web Mati', 'en' => 'News While Web Down'],
            'slug' => ['id' => 'berita-saat-web-mati', 'en' => 'news-while-web-down'],
            'content' => ['id' => 'Konten', 'en' => 'Content'],
        ]);

        $this->assertDatabaseHas('news', ['id' => $news->id]);
        Http::assertSentCount(1);
    }

    public function test_queued_job_rethrows_webhook_failure_so_retry_still_works(): void
    {
        Http::fake(['*' => Http::response(['error' => 'down'], 500)]);
        config(['web_frontend.fail_silently_on_sync' => false]);

        $this->expectException(\RuntimeException::class);

        (new SendCacheInvalidationWebhookJob('news'))->handle(app(WebFrontendWebhookService::class));
    }

    public function test_older_duplicate_jobs_are_skipped_but_newer_changes_still_send(): void
    {
        Http::fake(['*' => Http::response(['success' => true], 200)]);
        $service = app(WebFrontendWebhookService::class);
        $beforeFirstSend = microtime(true) - 1;

        (new SendCacheInvalidationWebhookJob('doctors', 'content.updated', null, $beforeFirstSend))->handle($service);
        (new SendCacheInvalidationWebhookJob('doctors', 'content.updated', null, $beforeFirstSend))->handle($service);
        (new SendCacheInvalidationWebhookJob('doctors', 'content.updated', null, $beforeFirstSend))->handle($service);

        Http::assertSentCount(1);

        (new SendCacheInvalidationWebhookJob('doctors', 'content.updated', null, microtime(true) + 1))->handle($service);

        Http::assertSentCount(2);
    }

    public function test_doctor_sync_sends_a_single_webhook_while_keeping_audit_fields(): void
    {
        Http::fake(['*' => Http::response(['success' => true], 200)]);
        config(['rsapi.enabled' => true]);

        $api = $this->createMock(DoctorApiService::class);
        $api->method('getDaftarSpesialisasi')->willReturn([(object) ['Code' => 'SP-1', 'Name' => 'Bedah']]);
        $api->method('getDokterBySpesialisasi')->willReturn([
            'Success' => true,
            'ScheduleRoutine' => array_map(
                static fn (int $i): object => (object) ['ParamedicCode' => "BULK-{$i}", 'ParamedicName' => "Dokter {$i}"],
                range(1, 12)
            ),
        ]);

        $result = (new DoctorSyncService($api))->syncFromMedInfras();

        $this->assertSame(12, $result['created']);
        $this->assertSame('system', Doctor::where('paramedic_code', 'BULK-1')->firstOrFail()->created_by);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => json_decode($request->body(), true)['module'] === 'doctors');
    }

    public function test_artisan_command_cache_invalidate(): void
    {
        Http::fake([
            '*' => Http::response(['success' => true], 200),
        ]);

        $this->artisan('webhook:cache-invalidate', [
            'module' => 'all',
            '--event' => 'content.updated',
        ])
            ->expectsOutputToContain('Berhasil')
            ->assertExitCode(0);

        Http::assertSent(function (Request $request) {
            $body = json_decode($request->body(), true);

            return $body['module'] === 'all'
                && $body['event'] === 'content.updated'
                && $body['slug'] === null;
        });

        Http::fake([
            '*' => Http::response(['success' => true], 200),
        ]);

        $this->artisan('webhook:cache-invalidate', [
            'module' => 'dynamic_forms',
            '--event' => 'content.updated',
            '--slug' => 'survei-igd',
        ])
            ->expectsOutputToContain('Berhasil')
            ->assertExitCode(0);

        Http::assertSent(function (Request $request) {
            $body = json_decode($request->body(), true);

            return $body['module'] === 'dynamic_forms'
                && $body['event'] === 'content.updated'
                && $body['slug'] === 'survei-igd';
        });
    }

    public function test_dynamic_form_draft_saves_send_zero_webhooks_and_publish_sends_single_webhook(): void
    {
        $this->seedDefaultTestUsersAndRoles();
        $marketing = User::where('email', 'marketing@rs-elisabeth.com')->firstOrFail();
        $marketing->update(['must_change_password' => false]);
        $this->actingAs($marketing);

        // 1. Membuat Dynamic Form berstatus Draft tidak mengirim webhook ke Web Frontend (0 HTTP call)
        Http::fake(['*' => Http::response(['success' => true], 200)]);

        Livewire::test(CreateDynamicForm::class)
            ->fillForm([
                'title' => 'Form Draft Tanpa Webhook',
                'slug' => 'form-draft-tanpa-webhook',
                'mode' => DynamicFormMode::Questionnaire->value,
                'locale' => 'id',
                'sections' => [[
                    'section_key' => 'sec_1',
                    'title' => 'Bagian 1',
                    'fields' => [[
                        'field_key' => 'nama',
                        'type' => 'short_text',
                        'label' => 'Nama',
                    ]],
                ]],
                'publish_now' => false,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        Http::assertNothingSent();

        // 2. Mengedit & menduplikasi Draft yang tetap Draft tetap mengirim 0 webhook
        $draftForm = DynamicForm::where('slug', 'form-draft-tanpa-webhook')->firstOrFail();
        Livewire::test(EditDynamicForm::class, ['record' => $draftForm->getRouteKey()])
            ->set('data.title', 'Form Draft Revisi')
            ->call('save')
            ->assertHasNoFormErrors();

        app(DynamicFormVersionService::class)->duplicateForm($draftForm, 'Salinan Draft');
        Http::assertNothingSent();

        // 3. Membuat sekaligus mempublikasikan Dynamic Form mengirim tepat 1 webhook (bukan 2 duplikat)
        Http::fake(['*' => Http::response(['success' => true], 200)]);

        Livewire::test(CreateDynamicForm::class)
            ->fillForm([
                'title' => 'Form Publish Tunggal',
                'slug' => 'form-publish-tunggal',
                'mode' => DynamicFormMode::Questionnaire->value,
                'locale' => 'id',
                'sections' => [[
                    'section_key' => 'sec_1',
                    'title' => 'Bagian 1',
                    'fields' => [[
                        'field_key' => 'skor',
                        'type' => 'rating',
                        'label' => 'Skor',
                    ]],
                ]],
                'publish_now' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        Http::assertSentCount(1);
        Http::assertSent(static function (Request $request): bool {
            $body = json_decode($request->body(), true);

            return $body['module'] === 'dynamic_forms'
                && $body['event'] === 'content.created'
                && $body['slug'] === 'form-publish-tunggal';
        });

        // 4. Mengedit Dynamic Form terpublikasi & menekan tombol header Publikasikan Versi masing-masing mengirim tepat 1 webhook
        $publishedForm = DynamicForm::where('slug', 'form-publish-tunggal')->firstOrFail();

        Http::fake(['*' => Http::response(['success' => true], 200)]);
        Livewire::test(EditDynamicForm::class, ['record' => $publishedForm->getRouteKey()])
            ->set('data.title', 'Form Publish Tunggal Revisi')
            ->call('save')
            ->assertHasNoFormErrors();

        Http::assertSentCount(1);

        Http::fake(['*' => Http::response(['success' => true], 200)]);
        Livewire::test(EditDynamicForm::class, ['record' => $publishedForm->getRouteKey()])
            ->callAction('publish')
            ->assertHasNoErrors();

        Http::assertSentCount(1);
    }
}
