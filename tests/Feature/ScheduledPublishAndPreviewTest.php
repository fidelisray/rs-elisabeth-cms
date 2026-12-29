<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Resources\Articles\Pages\EditArticle;
use App\Filament\Resources\News\Pages\EditNews;
use App\Jobs\SendCacheInvalidationWebhookJob;
use App\Models\Article;
use App\Models\AuditLog;
use App\Models\FacilityService;
use App\Models\News;
use App\Models\Promotion;
use App\Models\RoomFacility;
use App\Models\User;
use App\Services\ContentPreviewService;
use App\Services\DashboardKpiService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\Concerns\SeedsTestRolesAndUsers;
use Tests\TestCase;
use Tests\Traits\GeneratesHmacHeaders;

class ScheduledPublishAndPreviewTest extends TestCase
{
    use GeneratesHmacHeaders;
    use RefreshDatabase;
    use SeedsTestRolesAndUsers;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedDefaultTestUsersAndRoles();
        $this->artisan('app:super-admin:init', ['--email' => 'admin@rs-elisabeth.com'])->assertExitCode(0);
        $this->superAdmin = User::where('email', 'admin@rs-elisabeth.com')->firstOrFail();
        $this->superAdmin->update(['must_change_password' => false]);

        Config::set('cms_api.clients.TESTING-APP', 'TESTING-SECRET-12345');
        Config::set('web_frontend.public_url', 'https://rs-elisabeth.test');
        Config::set('web_frontend.preview_secret', 'preview-hmac-secret-test-key');
        Config::set('web_frontend.preview_ttl_minutes', 15);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_scheduled_publish_enforces_two_layer_semantics_and_orders_by_effective_publish_date(): void
    {
        $now = Carbon::parse('2026-12-01 10:00:00', 'Asia/Jakarta');
        Carbon::setTestNow($now);

        try {
            // 1. Konten lama tanpa published_at (toggle ON) -> tayang (100% backward-compatible)
            $legacyNews = News::factory()->create([
                'title' => ['id' => 'Berita Lama', 'en' => 'Legacy News'],
                'slug' => ['id' => 'berita-lama', 'en' => 'legacy-news'],
                'is_published' => true,
                'published_at' => null,
                'created_at' => $now->copy()->subDays(2),
            ]);

            // 2. Konten terjadwal sudah lewat waktu tayang (toggle ON) -> tayang & urutan teratas via COALESCE
            $dueNews = News::factory()->create([
                'title' => ['id' => 'Berita Jadwal Tayang', 'en' => 'Scheduled Live News'],
                'slug' => ['id' => 'berita-jadwal-tayang', 'en' => 'scheduled-live-news'],
                'is_published' => true,
                'published_at' => $now->copy()->subHour(),
                'created_at' => $now->copy()->subDays(5),
            ]);

            // 3. Konten terjadwal masa depan (toggle ON) -> disembunyikan dari API publik
            $futureNews = News::factory()->create([
                'title' => ['id' => 'Berita Masa Depan', 'en' => 'Future Scheduled News'],
                'slug' => ['id' => 'berita-masa-depan', 'en' => 'future-scheduled-news'],
                'is_published' => true,
                'published_at' => $now->copy()->addHours(3),
            ]);

            // 4. Draf dengan tanggal lampau (toggle OFF) -> tetap Draf dan tidak pernah tayang
            $draftNews = News::factory()->create([
                'title' => ['id' => 'Berita Draf', 'en' => 'Draft News'],
                'slug' => ['id' => 'berita-draf', 'en' => 'draft-news'],
                'is_published' => false,
                'published_at' => $now->copy()->subHours(2),
            ]);

            $this->assertSame('published', $legacyNews->publicationState($now));
            $this->assertSame('published', $dueNews->publicationState($now));
            $this->assertSame('scheduled', $futureNews->publicationState($now));
            $this->assertSame('draft', $draftNews->publicationState($now));

            $listResponse = $this->withHmac()->getJson('/cms/api/v1/news?lang=id');
            $listResponse->assertOk();
            $returnedIds = collect($listResponse->json('data'))->pluck('id')->all();
            $this->assertSame([$dueNews->id, $legacyNews->id], $returnedIds);
            $this->assertArrayHasKey('published_at', $listResponse->json('data.0'));

            // Detail untuk konten terjadwal & draf wajib 404 di endpoint publik biasa
            $this->withHmac()->getJson('/cms/api/v1/news/berita-masa-depan?lang=id')->assertNotFound();
            $this->withHmac()->getJson('/cms/api/v1/news/berita-draf?lang=id')->assertNotFound();

            // Artikel terjadwal juga terhitung secara halus pada kartu Konten Dasbor
            Article::factory()->create([
                'title' => ['id' => 'Artikel Terjadwal', 'en' => 'Scheduled Article'],
                'slug' => ['id' => 'artikel-terjadwal', 'en' => 'scheduled-article'],
                'is_active' => true,
                'published_at' => $now->copy()->addHours(2),
            ]);

            $kpiItems = app(DashboardKpiService::class)->buildForUser($this->superAdmin);
            $contentCard = collect($kpiItems)->firstWhere('key', 'content_overview');
            $this->assertNotNull($contentCard);
            $this->assertStringContainsString('2 terjadwal', (string) $contentCard['secondary']);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_scheduled_publish_command_invalidates_cache_and_dispatches_webhook_exactly_once(): void
    {
        Queue::fake();
        $base = Carbon::parse('2026-12-01 08:00:00', 'Asia/Jakarta');
        Carbon::setTestNow($base);

        try {
            $news = News::factory()->create([
                'title' => ['id' => 'Berita Otomatis', 'en' => 'Auto News'],
                'slug' => ['id' => 'berita-otomatis', 'en' => 'auto-news'],
                'is_published' => true,
                'published_at' => $base->copy()->addMinutes(5),
            ]);

            $article = Article::factory()->create([
                'title' => ['id' => 'Artikel Otomatis', 'en' => 'Auto Article'],
                'slug' => ['id' => 'artikel-otomatis', 'en' => 'auto-article'],
                'is_active' => true,
                'published_at' => $base->copy()->addMinutes(5),
            ]);

            // Warm cache sebelum jatuh tempo (hasil harus kosong)
            $this->withHmac()->getJson('/cms/api/v1/news?lang=id')->assertOk()->assertJsonCount(0, 'data');
            $this->withHmac()->getJson('/cms/api/v1/articles?lang=id')->assertOk()->assertJsonCount(0, 'data');

            Queue::fake();

            // Lompat melewati waktu tayang + jalankan scheduler command
            Carbon::setTestNow($base->copy()->addMinutes(6));
            $this->artisan('app:content:publish-scheduled')->assertExitCode(0);

            Queue::assertPushed(SendCacheInvalidationWebhookJob::class, 2);
            $this->assertNotNull($news->fresh()->scheduled_notified_at);
            $this->assertNotNull($article->fresh()->scheduled_notified_at);

            // Cache lokal sudah terinvalidasi -> API langsung mengembalikan kedua konten
            $this->withHmac()->getJson('/cms/api/v1/news?lang=id')->assertOk()->assertJsonCount(1, 'data');
            $this->withHmac()->getJson('/cms/api/v1/articles?lang=id')->assertOk()->assertJsonCount(1, 'data');

            // Jalankan ulang command -> idempoten, TIDAK boleh kirim webhook ulang
            Queue::fake();
            $this->artisan('app:content:publish-scheduled')->assertExitCode(0);
            Queue::assertNothingPushed();

            $this->assertSame(2, AuditLog::query()->where('action', 'content.scheduled_published')->count());
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_web_frontend_live_preview_supports_live_urls_and_stateless_hmac_draft_tokens_across_five_modules(): void
    {
        $now = Carbon::parse('2026-12-01 10:00:00', 'Asia/Jakarta');
        Carbon::setTestNow($now);

        try {
            $publishedNews = News::factory()->create([
                'slug' => ['id' => 'berita-live', 'en' => 'live-news'],
                'is_published' => true,
                'published_at' => null,
            ]);
            $draftArticle = Article::factory()->create([
                'slug' => ['id' => 'artikel-draf', 'en' => 'draft-article'],
                'is_active' => false,
            ]);
            $draftPromo = Promotion::factory()->create([
                'slug' => ['id' => 'promo-draf', 'en' => 'draft-promo'],
                'is_active' => false,
            ]);
            $draftFacility = FacilityService::factory()->create([
                'slug' => ['id' => 'layanan-draf', 'en' => 'draft-facility'],
                'is_active' => false,
            ]);
            $draftRoom = RoomFacility::factory()->create([
                'slug' => ['id' => 'kamar-draf', 'en' => 'draft-room'],
                'is_active' => false,
            ]);

            $service = app(ContentPreviewService::class);

            // Live URL untuk konten published (selaras rute aktual rs-elisabeth-web tanpa prefix /en)
            $liveLinkId = $service->buildPreviewLink('news', $publishedNews, 'id', $now);
            $liveLinkEn = $service->buildPreviewLink('news', $publishedNews, 'en', $now);
            $this->assertFalse($liveLinkId['is_draft']);
            $this->assertSame('https://rs-elisabeth.test/news/berita-live', $liveLinkId['url']);
            $this->assertSame('https://rs-elisabeth.test/news/live-news?lang=en', $liveLinkEn['url']);

            $publishedArticle = Article::factory()->create([
                'slug' => ['id' => 'artikel-live', 'en' => 'live-article'],
                'is_active' => true,
                'published_at' => null,
            ]);
            $publishedPromo = Promotion::factory()->create([
                'slug' => ['id' => 'promo-live', 'en' => 'live-promo'],
                'is_active' => true,
                'start_date' => $now->copy()->subDay()->toDateString(),
                'end_date' => $now->copy()->addDays(5)->toDateString(),
            ]);
            $publishedFacility = FacilityService::factory()->create([
                'slug' => ['id' => 'igd-24-jam', 'en' => '24h-emergency'],
                'is_active' => true,
            ]);
            $publishedRoom = RoomFacility::factory()->create([
                'slug' => ['id' => 'vip-anggrek', 'en' => 'vip-orchid'],
                'is_active' => true,
            ]);

            $this->assertSame(
                'https://rs-elisabeth.test/articles/artikel-live',
                $service->buildPreviewLink('articles', $publishedArticle, 'id', $now)['url']
            );
            $this->assertSame(
                'https://rs-elisabeth.test/articles/live-article?lang=en',
                $service->buildPreviewLink('articles', $publishedArticle, 'en', $now)['url']
            );
            $this->assertSame(
                'https://rs-elisabeth.test/promotions?promo=promo-live',
                $service->buildPreviewLink('promotions', $publishedPromo, 'id', $now)['url']
            );
            $this->assertSame(
                'https://rs-elisabeth.test/promotions?promo=live-promo&lang=en',
                $service->buildPreviewLink('promotions', $publishedPromo, 'en', $now)['url']
            );
            $this->assertSame(
                'https://rs-elisabeth.test/fasilitas?facility=igd-24-jam',
                $service->buildPreviewLink('facility_services', $publishedFacility, 'id', $now)['url']
            );
            $this->assertSame(
                'https://rs-elisabeth.test/fasilitas?facility=24h-emergency&lang=en',
                $service->buildPreviewLink('facility_services', $publishedFacility, 'en', $now)['url']
            );
            $this->assertSame(
                'https://rs-elisabeth.test/ruang-perawatan/vip-anggrek',
                $service->buildPreviewLink('room_facilities', $publishedRoom, 'id', $now)['url']
            );
            $this->assertSame(
                'https://rs-elisabeth.test/ruang-perawatan/vip-orchid?lang=en',
                $service->buildPreviewLink('room_facilities', $publishedRoom, 'en', $now)['url']
            );

            // Draft token URL & verifikasi endpoint GET /cms/api/v1/preview/{module}/{id} pada 4 modul draf
            $draftCases = [
                'articles' => $draftArticle,
                'promotions' => $draftPromo,
                'facility_services' => $draftFacility,
                'room_facilities' => $draftRoom,
            ];

            foreach ($draftCases as $module => $record) {
                $previewLink = $service->buildPreviewLink($module, $record, 'id', $now);
                $this->assertTrue($previewLink['is_draft']);
                $this->assertStringContainsString('/preview?', (string) $previewLink['url']);

                parse_str((string) parse_url((string) $previewLink['url'], PHP_URL_QUERY), $queryParams);
                $token = (string) ($queryParams['token'] ?? '');
                $this->assertNotSame('', $token);

                $resp = $this->withHmac()
                    ->getJson("/cms/api/v1/preview/{$module}/{$record->id}?token=".urlencode($token).'&lang=id');

                $resp->assertOk()
                    ->assertJsonPath('data.id', $record->id)
                    ->assertJsonPath('meta.is_preview', true)
                    ->assertJsonPath('meta.module', $module)
                    ->assertJsonPath('meta.publication_state', 'draft');
            }

            // Failure modes: token palsu, salah modul, kedaluwarsa, tanpa HMAC header
            $articleSigned = $service->signDraftToken('articles', $draftArticle->id, 'id', $now);
            $this->assertNotNull($articleSigned);

            $this->withHmac()
                ->getJson("/cms/api/v1/preview/articles/{$draftArticle->id}?token=tampered.token")
                ->assertStatus(403);

            $this->withHmac()
                ->getJson("/cms/api/v1/preview/news/{$publishedNews->id}?token=".urlencode($articleSigned['token']))
                ->assertStatus(403);

            $this->flushHeaders()
                ->getJson("/cms/api/v1/preview/articles/{$draftArticle->id}?token=".urlencode($articleSigned['token']))
                ->assertStatus(401);

            Carbon::setTestNow($now->copy()->addMinutes(16));
            $this->withHmac()
                ->getJson("/cms/api/v1/preview/articles/{$draftArticle->id}?token=".urlencode($articleSigned['token']))
                ->assertStatus(403);

            // Verifikasi tombol Pratinjau di Web tampil di halaman Edit
            $this->actingAs($this->superAdmin);
            Livewire::test(EditNews::class, ['record' => $publishedNews->getRouteKey()])
                ->assertActionVisible('previewOnWeb');
            Livewire::test(EditArticle::class, ['record' => $draftArticle->getRouteKey()])
                ->assertActionVisible('previewOnWeb');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_draft_preview_syncs_content_language_from_signed_token_and_sets_noindex_header(): void
    {
        $now = Carbon::parse('2026-12-01 10:00:00', 'Asia/Jakarta');
        Carbon::setTestNow($now);

        try {
            $draftNews = News::factory()->create([
                'title' => ['id' => 'Berita Draf ID', 'en' => 'Draft News EN'],
                'slug' => ['id' => 'berita-draf-id', 'en' => 'draft-news-en'],
                'is_published' => false,
            ]);

            $service = app(ContentPreviewService::class);
            $signed = $service->signDraftToken('news', $draftNews->id, 'en', $now);
            $this->assertNotNull($signed);

            // Tanpa query ?lang= -> Content-Language harus mengikuti locale token ('en').
            $response = $this->withHmac()
                ->getJson("/cms/api/v1/preview/news/{$draftNews->id}?token=".urlencode($signed['token']));

            $response->assertOk()
                ->assertHeader('Content-Language', 'en')
                ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
                ->assertJsonPath('success', true)
                ->assertJsonPath('status_code', 200)
                ->assertJsonPath('message', 'Data retrieved successfully.')
                ->assertJsonPath('meta.locale', 'en')
                ->assertJsonPath('data.title', 'Draft News EN');

            $cacheControl = (string) $response->headers->get('Cache-Control');
            $this->assertStringContainsString('no-store', $cacheControl);
            $this->assertStringContainsString('private', $cacheControl);
        } finally {
            Carbon::setTestNow();
        }
    }
}
