<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\DynamicFormMode;
use App\Enums\DynamicFormStatus;
use App\Enums\FeedbackTicketStatus;
use App\Models\Article;
use App\Models\BannerPromotion;
use App\Models\CrmLead;
use App\Models\DynamicForm;
use App\Models\DynamicFormSubmission;
use App\Models\DynamicFormSubmissionAnswer;
use App\Models\FacilityService;
use App\Models\Feedback;
use App\Models\News;
use App\Models\OnlineLibrary;
use App\Models\Promotion;
use App\Models\QuestionnaireResponse;
use App\Models\RoomFacility;
use App\Services\DynamicForm\DynamicFormAnalyticsService;
use App\Support\PresentationMediaFactory;
use Database\Seeders\CmsContentDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use Tests\Traits\GeneratesHmacHeaders;

class CmsContentDemoSeederTest extends TestCase
{
    use GeneratesHmacHeaders;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'filesystems.media_disk' => 'media-test',
            'web_frontend.webhook_url' => null,
            'web_frontend.cons_id' => null,
            'web_frontend.secret_key' => null,
        ]);

        Storage::fake('media-test');
    }

    public function test_cms_content_demo_seeder_populates_all_8_modules_valid_media_analytics_and_public_api(): void
    {
        $this->artisan('demo:cms-content-seed', ['--no-webhook' => true])
            ->assertSuccessful();

        // 1. Verifikasi kuota & komposisi status pada 8 modul CMS
        $this->assertSame(4, BannerPromotion::query()->where('created_by', CmsContentDemoSeeder::DEMO_MARKER)->count());
        $this->assertSame(8, Article::query()->where('created_by', CmsContentDemoSeeder::DEMO_MARKER)->count());
        $this->assertSame(6, Article::query()->publishedLive()->count());
        $this->assertSame(1, Article::query()->scheduledPending()->count());
        $this->assertSame(8, News::query()->where('created_by', CmsContentDemoSeeder::DEMO_MARKER)->count());
        $this->assertSame(6, News::query()->publishedLive()->count());
        $this->assertSame(1, News::query()->scheduledPending()->count());
        $this->assertSame(7, Promotion::query()->where('created_by', CmsContentDemoSeeder::DEMO_MARKER)->count());
        $this->assertSame(5, Promotion::query()->activeOn()->count());
        $this->assertSame(6, FacilityService::query()->where('created_by', CmsContentDemoSeeder::DEMO_MARKER)->count());
        $this->assertSame(6, RoomFacility::query()->where('created_by', CmsContentDemoSeeder::DEMO_MARKER)->count());
        $this->assertSame(6, OnlineLibrary::query()->where('created_by', CmsContentDemoSeeder::DEMO_MARKER)->count());
        $this->assertSame(5, OnlineLibrary::query()->where('is_published', true)->count());
        $this->assertSame(2, DynamicForm::query()->where('created_by', CmsContentDemoSeeder::DEMO_MARKER)->count());
        $this->assertSame(36, DynamicFormSubmission::query()->where('created_by', CmsContentDemoSeeder::DEMO_MARKER)->count());
        $this->assertGreaterThan(100, DynamicFormSubmissionAnswer::query()->count());

        // 2. Verifikasi seluruh media gambar adalah WebP valid terisolasi di {modul}/demo-presentation/* (lolos MinIO Bucket Policy)
        $disk = Storage::disk('media-test');
        $imagePaths = collect([
            BannerPromotion::query()->pluck('image_path'),
            Article::query()->pluck('image_path'),
            News::query()->pluck('image_path'),
            Promotion::query()->pluck('image_path'),
            FacilityService::query()->pluck('image_path'),
            RoomFacility::query()->pluck('image_path'),
        ])->flatten()->filter()->values();

        $this->assertSame(39, $imagePaths->count());

        foreach ($imagePaths as $path) {
            $this->assertTrue(
                PresentationMediaFactory::isPresentationMediaPath($path),
                "Path media demo harus berada di bawah allow-list publik {modul}/demo-presentation/*: {$path}"
            );
            $this->assertTrue($disk->exists($path), "Media WebP tidak ditemukan di disk: {$path}");

            $bytes = (string) $disk->get($path);
            $this->assertSame('RIFF', substr($bytes, 0, 4), "Header RIFF tidak valid untuk {$path}");
            $this->assertSame('WEBP', substr($bytes, 8, 4), "Header WEBP tidak valid untuk {$path}");
        }

        // Pastikan kamar rawat inap memakai prefix resmi room_facilities (garis bawah), bukan room-facilities
        foreach (RoomFacility::query()->pluck('image_path') as $roomPath) {
            $this->assertStringStartsWith('room_facilities/'.PresentationMediaFactory::STORAGE_PREFIX.'/', (string) $roomPath);
        }

        // 3. Verifikasi seluruh berkas Online Library adalah PDF asli DomPDF (%PDF-) di online-libraries/demo-presentation/*
        foreach (OnlineLibrary::query()->get() as $library) {
            $this->assertStringStartsWith('online-libraries/'.PresentationMediaFactory::STORAGE_PREFIX.'/', (string) $library->file_path);
            $this->assertTrue($disk->exists((string) $library->file_path));
            $pdfBytes = (string) $disk->get((string) $library->file_path);
            $this->assertStringStartsWith('%PDF-', $pdfBytes);
            $this->assertGreaterThan(1000, (int) $library->file_size);
        }

        // 4. Verifikasi Analitik Dynamic Forms (Questionnaire 24 + Feedback 12 lintas 3 status tiket)
        $analytics = app(DynamicFormAnalyticsService::class);

        $questionnaireForm = DynamicForm::query()->where('mode', DynamicFormMode::Questionnaire->value)->firstOrFail();
        $questionnaireSummary = $analytics->summarize($questionnaireForm);
        $this->assertSame(24, $questionnaireSummary['summary']['total_submissions']);
        $this->assertNotEmpty($questionnaireSummary['questions']);

        $feedbackForm = DynamicForm::query()->where('mode', DynamicFormMode::Feedback->value)->firstOrFail();
        $feedbackSummary = $analytics->summarize($feedbackForm);
        $this->assertSame(12, $feedbackSummary['summary']['total_submissions']);
        $this->assertSame(3, $feedbackSummary['summary']['status_counts'][FeedbackTicketStatus::Baru->value]);
        $this->assertSame(4, $feedbackSummary['summary']['status_counts'][FeedbackTicketStatus::Diproses->value]);
        $this->assertSame(5, $feedbackSummary['summary']['status_counts'][FeedbackTicketStatus::Selesai->value]);

        // 5. Verifikasi kontrak publik /api/v1/cms/* (hanya konten aktif/live yang muncul pada ID dan EN)
        foreach (['id', 'en'] as $locale) {
            $this->withHmac()->getJson("/api/v1/cms/banner-promotions?lang={$locale}")
                ->assertOk()
                ->assertJsonCount(4, 'data');

            $this->withHmac()->getJson("/api/v1/cms/articles?lang={$locale}&per_page=20")
                ->assertOk()
                ->assertJsonCount(6, 'data');

            $this->withHmac()->getJson("/api/v1/cms/news?lang={$locale}&per_page=20")
                ->assertOk()
                ->assertJsonCount(6, 'data');

            $this->withHmac()->getJson("/api/v1/cms/promotions?lang={$locale}&per_page=20")
                ->assertOk()
                ->assertJsonCount(5, 'data');

            $this->withHmac()->getJson("/api/v1/cms/facilities?lang={$locale}")
                ->assertOk()
                ->assertJsonCount(6, 'data');

            $this->withHmac()->getJson("/api/v1/cms/room-facilities?lang={$locale}")
                ->assertOk()
                ->assertJsonCount(6, 'data');

            $this->withHmac()->getJson("/api/v1/cms/online-libraries?lang={$locale}&per_page=20")
                ->assertOk()
                ->assertJsonCount(5, 'data');
        }

        $this->withHmac()->getJson('/api/v1/cms/forms?lang=id')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_cms_content_demo_seeder_is_idempotent_on_repeated_runs(): void
    {
        $this->artisan('demo:cms-content-seed', ['--no-webhook' => true])->assertSuccessful();
        $firstMediaCount = $this->countAllDemoMediaFiles();

        $this->artisan('demo:cms-content-seed', ['--no-webhook' => true])->assertSuccessful();
        $secondMediaCount = $this->countAllDemoMediaFiles();

        $this->assertSame(45, $firstMediaCount);
        $this->assertSame($firstMediaCount, $secondMediaCount);
        $this->assertSame(4, BannerPromotion::query()->count());
        $this->assertSame(8, Article::query()->count());
        $this->assertSame(8, News::query()->count());
        $this->assertSame(7, Promotion::query()->count());
        $this->assertSame(6, FacilityService::query()->count());
        $this->assertSame(6, RoomFacility::query()->count());
        $this->assertSame(6, OnlineLibrary::query()->count());
        $this->assertSame(2, DynamicForm::query()->count());
        $this->assertSame(36, DynamicFormSubmission::query()->count());
    }

    public function test_clear_preserves_real_records_handles_slug_collisions_reseed_refresh_and_purge_media(): void
    {
        $disk = Storage::disk('media-test');
        $disk->put('articles/real-upload.webp', 'RIFF0000WEBP');
        // Simulasikan sisa folder legacy top-level demo-presentation/* dari versi sebelumnya
        $disk->put('demo-presentation/banners/legacy-banner.webp', 'RIFF0000WEBP');

        $realArticle = Article::factory()->create([
            'slug' => [
                'id' => 'mengenali-gejala-awal-stroke-dan-pendampingan-lansia',
                'en' => 'recognizing-early-stroke-symptoms-and-elderly-care',
            ],
            'image_path' => 'articles/real-upload.webp',
            'created_by' => 'admin@rs-elisabeth.com',
        ]);

        $realForm = DynamicForm::create([
            'title' => 'Formulir Real Non-Demo',
            'slug' => 'survei-kepuasan-unit-layanan-demo',
            'mode' => DynamicFormMode::Questionnaire,
            'locale' => 'id',
            'status' => DynamicFormStatus::Draft,
            'created_by' => 'admin@rs-elisabeth.com',
        ]);

        // Seed saat slug dasar sudah terpakai data non-demo: otomatis beri sufiks tanpa merusak data asli
        $this->artisan('demo:cms-content-seed', ['--no-webhook' => true])->assertSuccessful();

        $this->assertSame(9, Article::query()->count());
        $this->assertSame(3, DynamicForm::query()->count());
        $this->assertTrue(
            Article::query()
                ->where('created_by', CmsContentDemoSeeder::DEMO_MARKER)
                ->get()
                ->contains(fn (Article $a): bool => $a->getTranslation('slug', 'id') === 'mengenali-gejala-awal-stroke-dan-pendampingan-lansia-demo')
        );
        $this->assertTrue(
            DynamicForm::query()
                ->where('created_by', CmsContentDemoSeeder::DEMO_MARKER)
                ->where('slug', 'survei-kepuasan-unit-layanan-demo-v2')
                ->exists()
        );

        // Clear default: soft-delete khusus data demo, pertahankan data asli dan media demo-presentation/*
        $this->artisan('demo:cms-content-clear', ['--no-webhook' => true])->assertSuccessful();

        $this->assertSame(1, Article::query()->count());
        $this->assertSame(1, DynamicForm::query()->count());
        $this->assertSame(0, BannerPromotion::query()->count());
        $this->assertSame(0, DynamicFormSubmission::query()->count());
        $this->assertNotSoftDeleted($realArticle);
        $this->assertNotSoftDeleted($realForm);
        $this->assertSame(45, $this->countAllDemoMediaFiles());
        $this->assertTrue($disk->exists('articles/real-upload.webp'));

        // Re-seed pasca-clear memulihkan baris demo lama tanpa duplikasi trashed ataupun bentrok unique slug
        $this->artisan('demo:cms-content-seed', ['--no-webhook' => true])->assertSuccessful();
        $this->assertSame(9, Article::withTrashed()->count());
        $this->assertSame(3, DynamicForm::withTrashed()->count());
        $this->assertSame(36, DynamicFormSubmission::withTrashed()->count());

        // Mode --refresh berjalan mulus tanpa error slug atau menumpuk baris sampah
        $this->artisan('demo:cms-content-seed', ['--refresh' => true, '--no-webhook' => true])->assertSuccessful();
        $this->assertSame(9, Article::withTrashed()->count());
        $this->assertSame(36, DynamicFormSubmission::withTrashed()->count());

        // Clear dengan --purge-media menghapus sub-prefix {modul}/demo-presentation/* + sisa legacy, mempertahankan unggahan asli
        $this->artisan('demo:cms-content-clear', ['--purge-media' => true, '--no-webhook' => true])->assertSuccessful();
        $this->assertSame(0, $this->countAllDemoMediaFiles());
        $this->assertSame([], $disk->allFiles(PresentationMediaFactory::STORAGE_PREFIX));
        $this->assertTrue($disk->exists('articles/real-upload.webp'));
    }

    public function test_cms_content_demo_commands_enforce_production_guard_and_allow_explicit_opt_in(): void
    {
        $originalEnv = $this->app['env'];
        $this->app['env'] = 'production';

        try {
            $this->artisan('demo:cms-content-seed', ['--no-webhook' => true])->assertFailed();
            $this->assertSame(0, BannerPromotion::query()->count());

            $this->artisan('demo:cms-content-seed', ['--allow-production' => true, '--no-webhook' => true])->assertSuccessful();
            $this->assertSame(4, BannerPromotion::query()->count());

            $this->artisan('demo:cms-content-clear', ['--no-webhook' => true])->assertFailed();
            $this->assertSame(4, BannerPromotion::query()->count());

            $this->artisan('demo:cms-content-clear', ['--allow-production' => true, '--no-webhook' => true])->assertSuccessful();
            $this->assertSame(0, BannerPromotion::query()->count());
        } finally {
            $this->app['env'] = $originalEnv;
        }
    }

    public function test_cms_content_demo_dispatches_single_collective_webhook_unless_opted_out(): void
    {
        config([
            'web_frontend.webhook_url' => 'https://web.rs-elisabeth.test/api/webhooks/cms-cache',
            'web_frontend.cons_id' => 'test-cons-id',
            'web_frontend.secret_key' => 'test-secret-key',
        ]);

        Http::fake([
            'https://web.rs-elisabeth.test/*' => Http::response(['ok' => true], 200),
        ]);

        $this->artisan('demo:cms-content-seed')->assertSuccessful();

        Http::assertSentCount(1);
        Http::assertSent(function (HttpClientRequest $request): bool {
            $payload = json_decode($request->body(), true);

            return $request->url() === 'https://web.rs-elisabeth.test/api/webhooks/cms-cache'
                && is_array($payload)
                && ($payload['module'] ?? null) === 'all'
                && ($payload['event'] ?? null) === 'content.updated';
        });

        // Clear dengan --no-webhook tidak menambah request HTTP baru
        $this->artisan('demo:cms-content-clear', ['--no-webhook' => true])->assertSuccessful();
        Http::assertSentCount(1);
    }

    public function test_unified_presentation_all_commands_seed_and_clear_both_crm_and_cms_modules(): void
    {
        $this->artisan('demo:presentation-seed', ['--all' => true, '--no-webhook' => true])
            ->assertSuccessful();

        $this->assertSame(240, QuestionnaireResponse::query()->count());
        $this->assertSame(40, Feedback::query()->count());
        $this->assertSame(24, CrmLead::query()->count());
        $this->assertSame(4, BannerPromotion::query()->count());
        $this->assertSame(8, Article::query()->count());
        $this->assertSame(6, RoomFacility::query()->count());
        $this->assertSame(6, OnlineLibrary::query()->count());
        $this->assertSame(2, DynamicForm::query()->count());
        $this->assertSame(36, DynamicFormSubmission::query()->count());

        $this->artisan('demo:presentation-clear', [
            '--all' => true,
            '--purge-media' => true,
            '--no-webhook' => true,
        ])->assertSuccessful();

        $this->assertSame(0, QuestionnaireResponse::query()->count());
        $this->assertSame(0, Feedback::query()->count());
        $this->assertSame(0, CrmLead::query()->count());
        $this->assertSame(0, BannerPromotion::query()->count());
        $this->assertSame(0, Article::query()->count());
        $this->assertSame(0, OnlineLibrary::query()->count());
        $this->assertSame(0, DynamicForm::query()->count());
        $this->assertSame(0, DynamicFormSubmission::query()->count());
        $this->assertSame(0, $this->countAllDemoMediaFiles());
    }

    public function test_media_factory_rejects_folders_outside_minio_public_allow_list(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        app(PresentationMediaFactory::class)->ensureWebpAsset(
            moduleFolder: 'room-facilities',
            fileName: 'invalid.webp',
        );
    }

    private function countAllDemoMediaFiles(): int
    {
        $disk = Storage::disk('media-test');
        $total = 0;

        foreach (PresentationMediaFactory::allPresentationPrefixes() as $prefix) {
            $total += count($disk->allFiles($prefix));
        }

        return $total;
    }
}
