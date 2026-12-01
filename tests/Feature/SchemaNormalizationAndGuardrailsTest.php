<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Resources\CrmLeads\CrmLeadResource;
use App\Models\Article;
use App\Models\CrmLead;
use App\Models\Feedback;
use App\Models\FeedbackCategory;
use App\Models\News;
use App\Models\Promotion;
use App\Models\User;
use App\Services\DashboardKpiService;
use App\Services\Export\FeedbackExecutivePdfService;
use Database\Seeders\PermissionSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\LazyLoadingViolationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\SeedsTestRolesAndUsers;
use Tests\TestCase;
use Tests\Traits\GeneratesHmacHeaders;

class SchemaNormalizationAndGuardrailsTest extends TestCase
{
    use GeneratesHmacHeaders;
    use RefreshDatabase;
    use SeedsTestRolesAndUsers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
        $this->createTestSuperAdminRole();
    }

    public function test_article_is_active_is_boolean_supports_extended_columns_and_preserves_api_contract(): void
    {
        $longPath = 'articles/'.str_repeat('a', 140).'.webp';
        $longAuthor = 'dr. '.str_repeat('Spesialis ', 8);

        $article = Article::factory()->create([
            'title' => ['id' => 'Artikel Normalisasi', 'en' => 'Normalized Article'],
            'slug' => ['id' => 'artikel-normalisasi', 'en' => 'normalized-article'],
            'image_path' => $longPath,
            'author' => trim($longAuthor),
            'is_active' => true,
            'views' => 42,
        ]);

        $rawValue = DB::table('articles')->where('id', $article->id)->value('is_active');
        $this->assertContains($rawValue, [1, true, '1'], 'articles.is_active harus tersimpan sebagai boolean, bukan string yes/no.');
        $this->assertTrue($article->fresh()->is_active);
        $this->assertSame($longPath, $article->fresh()->image_path);

        $response = $this->withHmac('GET')->getJson('/api/v1/cms/articles?lang=id');
        $response->assertOk();
        $item = collect($response->json('data'))->firstWhere('id', $article->id);
        $this->assertNotNull($item);
        $this->assertArrayNotHasKey('is_active', $item);
        $this->assertSame('Artikel Normalisasi', $item['title']);
    }

    public function test_tracks_audit_users_populates_hybrid_fk_and_preserves_snapshot_after_user_deletion(): void
    {
        $staff = User::factory()->create([
            'email' => 'editor.audit@rs-elisabeth.test',
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $this->actingAs($staff);

        $news = News::factory()->create([
            'title' => ['id' => 'Berita Audit Hybrid', 'en' => 'Hybrid Audit News'],
            'slug' => ['id' => 'berita-audit-hybrid', 'en' => 'hybrid-audit-news'],
        ]);

        $this->assertSame($staff->id, $news->created_by_user_id);
        $this->assertSame('editor.audit@rs-elisabeth.test', $news->created_by);
        $this->assertSame($staff->id, $news->creator()->first()?->id);

        $news->update(['author' => 'Humas RS']);
        $this->assertSame($staff->id, $news->fresh()->updated_by_user_id);
        $this->assertSame('editor.audit@rs-elisabeth.test', $news->fresh()->updated_by);

        $news->delete();
        $trashed = News::withTrashed()->findOrFail($news->id);
        $this->assertSame($staff->id, $trashed->deleted_by_user_id);
        $this->assertSame('editor.audit@rs-elisabeth.test', $trashed->deleted_by);

        // Hapus user: FK menjadi null (nullOnDelete), namun snapshot email tetap utuh.
        DB::table('users')->where('id', $staff->id)->delete();

        $afterUserDeleted = News::withTrashed()->findOrFail($news->id);
        $this->assertNull($afterUserDeleted->created_by_user_id);
        $this->assertNull($afterUserDeleted->updated_by_user_id);
        $this->assertNull($afterUserDeleted->deleted_by_user_id);
        $this->assertSame('editor.audit@rs-elisabeth.test', $afterUserDeleted->created_by);
        $this->assertSame('editor.audit@rs-elisabeth.test', $afterUserDeleted->deleted_by);

        // Aktor non-user (api_public) tidak terikat user_id namun snapshot tetap terjaga.
        auth()->logout();
        $lead = CrmLead::factory()->create(['created_by' => 'api_public']);
        $this->assertNull($lead->created_by_user_id);
        $this->assertSame('api_public', $lead->created_by);
    }

    public function test_feedback_categories_are_normalized_unique_and_used_by_executive_pdf(): void
    {
        $this->assertFalse(Schema::hasColumn('feedbacks', 'categories'));
        $this->assertTrue(Schema::hasTable('feedback_categories'));

        $payload = [
            'reporter_name' => 'Budi Santoso',
            'relation_to_patient' => 'Diri Sendiri',
            'patient_name' => 'Budi Santoso',
            'phone_number' => '081234567890',
            'categories' => [
                'Fasilitas & Sarana Prasarana',
                'Etika dan perilaku petugas',
            ],
            'complaint_detail' => 'Ruang tunggu poliklinik perlu tambahan tempat duduk untuk lansia.',
            'expected_solution' => 'Penambahan kursi prioritas di area pendaftaran.',
            'locale' => 'id',
        ];
        $rawBody = json_encode($payload, JSON_THROW_ON_ERROR);
        $headers = $this->makeHmacHeaders($rawBody);

        $response = $this->call(
            'POST',
            '/api/v1/cms/feedbacks',
            [],
            [],
            [],
            $this->transformHeadersToServerVars(array_merge($headers, [
                'CONTENT_TYPE' => 'application/json',
                'ACCEPT' => 'application/json',
            ])),
            $rawBody,
        );

        $response->assertCreated();

        $feedback = Feedback::query()->where('ticket_number', $response->json('ticket_number'))->firstOrFail();
        $this->assertNull($feedback->created_by_user_id);
        $this->assertSame('api_public', $feedback->created_by);
        $this->assertSame([
            'Fasilitas & Sarana Prasarana',
            'Etika dan perilaku petugas',
        ], $feedback->categories);
        $this->assertSame(2, FeedbackCategory::query()->where('feedback_id', $feedback->id)->count());

        // Constraint UNIQUE(feedback_id, category) menolak duplikat (pakai savepoint agar transaksi PG tetap sehat).
        try {
            DB::transaction(static function () use ($feedback): void {
                FeedbackCategory::query()->insert([
                    'feedback_id' => $feedback->id,
                    'category' => 'Fasilitas & Sarana Prasarana',
                ]);
            });
            $this->fail('Duplikat (feedback_id, category) seharusnya ditolak constraint unique.');
        } catch (QueryException) {
            $this->assertTrue(true);
        }

        // Laporan PDF tetap menghasilkan output %PDF- valid berbasis SQL GROUP BY.
        $admin = $this->makeSuperAdmin();
        $pdfResponse = app(FeedbackExecutivePdfService::class)->export(
            Feedback::query(),
            $admin,
            includeSignature: false,
        );

        ob_start();
        $pdfResponse->sendContent();
        $binary = (string) ob_get_clean();
        $this->assertStringStartsWith('%PDF-', $binary);
    }

    public function test_dashboard_kpi_service_uses_single_aggregate_per_module_and_memoizes_counts(): void
    {
        $admin = $this->makeSuperAdmin();
        $this->actingAs($admin);

        News::factory()->create(['is_published' => true, 'published_at' => now()->subHour()]);
        News::factory()->create(['is_published' => true, 'published_at' => now()->addDay()]);
        News::factory()->create(['is_published' => false]);
        Article::factory()->create(['is_active' => true, 'published_at' => now()->subHour()]);
        Article::factory()->create(['is_active' => false]);
        Promotion::factory()->create([
            'is_active' => true,
            'start_date' => now()->subDay()->toDateString(),
            'end_date' => now()->addDays(3)->toDateString(),
        ]);

        /** @var DashboardKpiService $service */
        $service = app(DashboardKpiService::class);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $kpis = $service->buildForUser($admin);
        $editorial = $service->buildEditorialWorkspaceForUser($admin);

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $contentItem = collect($kpis)->firstWhere('key', 'content_overview');
        $this->assertNotNull($contentItem);
        $this->assertSame('3', $contentItem['value']);
        $this->assertStringContainsString('2 draf', $contentItem['secondary']);
        $this->assertStringContainsString('1 terjadwal', $contentItem['secondary']);

        $this->assertNotNull($editorial);
        $this->assertSame(3, $editorial['total_published']);
        $this->assertSame(2, $editorial['total_draft']);

        // Hitung query agregat pada tabel news: harus tepat 1 kali (bukan 6 kali sebelum optimasi).
        $newsAggregateQueries = collect($queries)
            ->pluck('query')
            ->filter(fn (string $sql): bool => str_contains($sql, 'news') && str_contains(strtoupper($sql), 'SUM(CASE'))
            ->count();
        $this->assertSame(1, $newsAggregateQueries);
    }

    public function test_strict_model_guardrails_prevent_lazy_loading_while_eager_loaded_queries_pass(): void
    {
        $this->assertTrue(Model::preventsLazyLoading());
        $this->assertTrue(Model::preventsSilentlyDiscardingAttributes());

        $pic = User::factory()->create(['is_active' => true, 'must_change_password' => false]);
        CrmLead::factory()->count(2)->create(['assigned_to_user_id' => $pic->id]);

        // Query eager-loaded resource tidak memicu lazy loading saat iterasi koleksi (> 1 baris).
        $loaded = CrmLeadResource::getEloquentQuery()->get();
        $this->assertCount(2, $loaded);
        foreach ($loaded as $item) {
            $this->assertSame($pic->name, $item->assignedUser?->name);
        }

        // Query koleksi tanpa eager loading wajib melempar LazyLoadingViolationException di lingkungan non-produksi.
        $unloaded = CrmLead::query()->get();
        $this->expectException(LazyLoadingViolationException::class);
        $unloaded->first()->assignedUser;
    }

    public function test_postgresql_schema_enforces_jsonb_published_version_fk_and_gin_index(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Verifikasi tipe jsonb, FK published_version_id, dan indeks GIN khusus PostgreSQL 15.');
        }

        $columnTypes = DB::table('information_schema.columns')
            ->where('table_schema', 'public')
            ->where(function ($query): void {
                $query->where(fn ($q) => $q->where('table_name', 'articles')->where('column_name', 'is_active'))
                    ->orWhere(fn ($q) => $q->where('table_name', 'audit_logs')->where('column_name', 'metadata'))
                    ->orWhere(fn ($q) => $q->where('table_name', 'questionnaire_responses')->where('column_name', 'ratings'))
                    ->orWhere(fn ($q) => $q->where('table_name', 'facility_services')->where('column_name', 'highlights'))
                    ->orWhere(fn ($q) => $q->where('table_name', 'dynamic_form_submission_answers')->where('column_name', 'value_json'));
            })
            ->get(['table_name', 'column_name', 'data_type'])
            ->mapWithKeys(fn ($row): array => ["{$row->table_name}.{$row->column_name}" => $row->data_type])
            ->all();

        $this->assertSame('boolean', $columnTypes['articles.is_active'] ?? null);
        $this->assertSame('jsonb', $columnTypes['audit_logs.metadata'] ?? null);
        $this->assertSame('jsonb', $columnTypes['questionnaire_responses.ratings'] ?? null);
        $this->assertSame('jsonb', $columnTypes['facility_services.highlights'] ?? null);
        $this->assertSame('jsonb', $columnTypes['dynamic_form_submission_answers.value_json'] ?? null);

        $hasPublishedVersionFk = DB::table('information_schema.table_constraints')
            ->where('table_schema', 'public')
            ->where('table_name', 'dynamic_forms')
            ->where('constraint_name', 'dynamic_forms_published_version_fk')
            ->where('constraint_type', 'FOREIGN KEY')
            ->exists();
        $this->assertTrue($hasPublishedVersionFk);

        $hasGinIndex = DB::table('pg_indexes')
            ->where('schemaname', 'public')
            ->where('tablename', 'dynamic_form_submission_answers')
            ->where('indexname', 'dfsa_value_json_gin_idx')
            ->exists();
        $this->assertTrue($hasGinIndex);
    }

    private function makeSuperAdmin(): User
    {
        $user = User::factory()->create([
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $user->assignRole('super_admin');

        return $user;
    }

    /**
     * @return array<string, string>
     */
    private function makeHmacHeaders(string $rawBody): array
    {
        $consId = 'test-web-client';
        $secret = 'test-secret-key-for-schema-normalization';
        config()->set('cms_api.clients', [$consId => $secret]);

        $timestamp = (string) time();
        $signature = base64_encode(hash_hmac('sha256', $timestamp.$consId.$rawBody, $secret, true));

        return [
            'X-Cons-ID' => $consId,
            'X-Timestamp' => $timestamp,
            'X-Signature' => $signature,
        ];
    }
}
