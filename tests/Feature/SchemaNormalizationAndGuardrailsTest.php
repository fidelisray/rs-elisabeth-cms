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
use App\Models\PromotionCategory;
use App\Models\QuestionnaireMonthlyBaseline;
use App\Models\QuestionnaireResponse;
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

    public function test_promotions_single_featured_unique_enforces_exclusivity_at_db_and_model_layers(): void
    {
        $category = PromotionCategory::query()->create([
            'name' => ['id' => 'Promo Khusus', 'en' => 'Special Promo'],
            'slug' => 'promo-khusus',
            'is_active' => true,
        ]);

        $first = Promotion::factory()->create([
            'promotion_category_id' => $category->id,
            'is_featured' => true,
        ]);

        $second = Promotion::factory()->create([
            'promotion_category_id' => $category->id,
            'is_featured' => true,
        ]);

        $this->assertFalse($first->fresh()->is_featured);
        $this->assertTrue($second->fresh()->is_featured);

        try {
            DB::transaction(static function () use ($first): void {
                DB::table('promotions')
                    ->where('id', $first->id)
                    ->update(['is_featured' => true]);
            });
            $this->fail('Partial unique index promotions_single_featured_unique seharusnya menolak 2 promo unggulan aktif.');
        } catch (QueryException) {
            $this->assertTrue(true);
        }

        $second->delete();
        $first->refresh();
        $first->update(['is_featured' => true]);
        $this->assertTrue($first->fresh()->is_featured);
    }

    public function test_questionnaire_monthly_baseline_supports_soft_deletes_audit_users_and_reimport(): void
    {
        $staff = $this->makeSuperAdmin();
        $this->actingAs($staff);

        $baseline = QuestionnaireMonthlyBaseline::query()->create([
            'year' => 2025,
            'month' => 1,
            'questionnaire_type' => 'rawat-jalan',
            'question_code' => 'rj_01',
            'positive_percent' => 88.5,
            'respondent_count' => 200,
            'positive_count' => 177,
            'source_note' => 'excel_import',
        ]);

        $baseline->delete();

        $trashed = QuestionnaireMonthlyBaseline::withTrashed()->findOrFail($baseline->id);
        $this->assertNotNull($trashed->deleted_at);
        $this->assertSame($staff->id, $trashed->deleted_by_user_id);
        $this->assertSame($staff->email, $trashed->deleted_by);

        $reimported = QuestionnaireMonthlyBaseline::query()->create([
            'year' => 2025,
            'month' => 1,
            'questionnaire_type' => 'rawat-jalan',
            'question_code' => 'rj_01',
            'positive_percent' => 91.0,
            'respondent_count' => 200,
            'positive_count' => 182,
            'source_note' => 'excel_import',
        ]);
        $this->assertNotSame($baseline->id, $reimported->id);

        try {
            DB::transaction(static function (): void {
                DB::table('questionnaire_monthly_baselines')->insert([
                    'year' => 2025,
                    'month' => 1,
                    'questionnaire_type' => 'rawat-jalan',
                    'question_code' => 'rj_01',
                    'positive_percent' => 85.0,
                    'source_note' => 'excel_import',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });
            $this->fail('Partial unique index qmb_year_month_type_code_unique seharusnya menolak baseline aktif duplikat.');
        } catch (QueryException) {
            $this->assertTrue(true);
        }
    }

    public function test_questionnaire_response_populates_non_null_submitted_at_when_omitted(): void
    {
        $response = QuestionnaireResponse::query()->create([
            'questionnaire_type' => 'igd',
            'age_group' => '25-44',
            'gender' => 'Laki-laki',
            'payment_method' => 'BPJS',
            'ratings' => ['igd_01' => 'Sangat Puas'],
            'locale' => 'id',
            'source' => 'qr_barcode',
            'submitted_at' => null,
        ]);

        $this->assertNotNull($response->submitted_at);
        $rawSubmittedAt = DB::table('questionnaire_responses')
            ->where('id', $response->id)
            ->value('submitted_at');
        $this->assertNotNull($rawSubmittedAt);
    }

    public function test_postgresql_schema_enforces_hardened_jsonb_checks_and_indexes(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Verifikasi constraint CHECK, jsonb tambahan, dan indeks PostgreSQL 15.');
        }

        $columns = DB::table('information_schema.columns')
            ->where('table_schema', 'public')
            ->where(function ($query): void {
                $query->where(fn ($q) => $q->where('table_name', 'crm_lead_topics')->where('column_name', 'name'))
                    ->orWhere(fn ($q) => $q->where('table_name', 'promotion_categories')->where('column_name', 'name'))
                    ->orWhere(fn ($q) => $q->where('table_name', 'promotions')->where('column_name', 'price_items'))
                    ->orWhere(fn ($q) => $q->where('table_name', 'questionnaire_responses')->where('column_name', 'submitted_at'));
            })
            ->get(['table_name', 'column_name', 'data_type', 'is_nullable'])
            ->keyBy(fn ($row): string => "{$row->table_name}.{$row->column_name}");

        $this->assertSame('jsonb', $columns['crm_lead_topics.name']->data_type ?? null);
        $this->assertSame('jsonb', $columns['promotion_categories.name']->data_type ?? null);
        $this->assertSame('jsonb', $columns['promotions.price_items']->data_type ?? null);
        $this->assertSame('NO', $columns['questionnaire_responses.submitted_at']->is_nullable ?? null);

        $constraints = DB::table('pg_constraint as c')
            ->join('pg_namespace as n', 'n.oid', '=', 'c.connamespace')
            ->where('n.nspname', 'public')
            ->where('c.contype', 'c')
            ->pluck('c.conname')
            ->all();

        foreach ([
            'promotions_date_range_check',
            'feedbacks_status_check',
            'feedbacks_priority_check',
            'qr_questionnaire_type_check',
            'qmb_questionnaire_type_check',
            'qmb_month_range_check',
            'qmb_positive_percent_range_check',
            'dynamic_forms_mode_check',
            'dynamic_forms_status_check',
            'dynamic_forms_schedule_range_check',
            'dfv_status_check',
            'crm_leads_status_check',
            'crm_leads_source_type_check',
            'crm_leads_source_exclusivity_check',
            'site_themes_schedule_range_check',
            'site_themes_frequency_range_check',
        ] as $expectedConstraint) {
            $this->assertContains($expectedConstraint, $constraints, "Constraint {$expectedConstraint} harus terdaftar di PostgreSQL.");
        }

        // BilingualJsonConstraints aktif di crm_lead_topics dan promotion_categories.
        $this->assertNotEmpty(
            collect($constraints)->filter(fn (string $name): bool => str_starts_with($name, 'crm_lead_topics_'))->all()
        );
        $this->assertNotEmpty(
            collect($constraints)->filter(fn (string $name): bool => str_starts_with($name, 'promotion_categories_'))->all()
        );

        // CHECK constraint menolak nilai invalid di PostgreSQL.
        try {
            DB::transaction(static function (): void {
                DB::table('questionnaire_responses')->insert([
                    'questionnaire_type' => 'invalid-unit',
                    'age_group' => '25-44',
                    'gender' => 'Laki-laki',
                    'payment_method' => 'Umum',
                    'ratings' => json_encode(['q1' => 'Puas'], JSON_THROW_ON_ERROR),
                    'submitted_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });
            $this->fail('Constraint qr_questionnaire_type_check seharusnya menolak unit invalid.');
        } catch (QueryException) {
            $this->assertTrue(true);
        }

        $indexes = DB::table('pg_indexes')
            ->where('schemaname', 'public')
            ->pluck('indexname')
            ->all();

        foreach ([
            'promotions_single_featured_unique',
            'qmb_year_month_type_code_unique',
            'audit_logs_actor_user_id_idx',
            'feedback_followups_actor_user_id_idx',
            'dynamic_forms_public_listing_idx',
            'dff_section_sort_idx',
            'dfs_form_respondent_hash_idx',
            'dfs_version_id_idx',
            'dfsa_version_id_idx',
            'dfu_submission_expires_idx',
            'lead_activities_user_id_idx',
        ] as $expectedIndex) {
            $this->assertContains($expectedIndex, $indexes, "Indeks {$expectedIndex} harus hadir di PostgreSQL.");
        }

        foreach ([
            'doctors_is_active_index',
            'feedbacks_status_index',
            'questionnaire_responses_questionnaire_type_index',
            'dynamic_forms_mode_index',
            'dynamic_forms_locale_index',
            'dynamic_forms_status_index',
            'dynamic_forms_is_public_listed_index',
            'dynamic_form_submissions_status_index',
            'dynamic_form_submissions_respondent_identifier_hash_index',
        ] as $removedIndex) {
            $this->assertNotContains($removedIndex, $indexes, "Indeks redundan {$removedIndex} seharusnya sudah dibersihkan.");
        }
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
