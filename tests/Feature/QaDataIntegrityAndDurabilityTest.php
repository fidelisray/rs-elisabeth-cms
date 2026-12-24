<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\FollowUpFeedback;
use App\Actions\HardDeleteContent;
use App\Actions\UpdateCrmLeadPipeline;
use App\Enums\CrmLeadStatus;
use App\Enums\DynamicFormFieldType;
use App\Enums\DynamicFormMode;
use App\Enums\DynamicFormStatus;
use App\Jobs\SendCacheInvalidationWebhookJob;
use App\Models\AuditLog;
use App\Models\CrmLead;
use App\Models\CrmLeadTopic;
use App\Models\Doctor;
use App\Models\DynamicForm;
use App\Models\DynamicFormSubmission;
use App\Models\DynamicFormUpload;
use App\Models\DynamicFormVersion;
use App\Models\Feedback;
use App\Models\FeedbackFollowup;
use App\Models\LeadActivity;
use App\Models\News;
use App\Models\User;
use App\Services\DoctorSyncService;
use App\Services\DynamicForm\DynamicFormSubmissionService;
use App\Services\WebFrontendWebhookService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;
use RuntimeException;
use Tests\Concerns\SeedsTestRolesAndUsers;
use Tests\TestCase;

class QaDataIntegrityAndDurabilityTest extends TestCase
{
    use RefreshDatabase;
    use SeedsTestRolesAndUsers;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        Bus::fake();
        Config::set('filesystems.media_disk', 'media-test');
        Config::set('filesystems.dynamic_form_private_disk', 'private-test');
        Storage::fake('media-test');
        Storage::fake('private-test');

        $this->seedDefaultTestUsersAndRoles();
        $this->artisan('app:super-admin:init', ['--email' => 'admin@rs-elisabeth.com'])->assertExitCode(0);

        $this->superAdmin = User::where('email', 'admin@rs-elisabeth.com')->firstOrFail();
        $this->superAdmin->update(['must_change_password' => false]);
    }

    public function test_foreign_key_referential_integrity_preserves_business_data_cascades_lead_activities_and_restricts_used_form_version(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('PRAGMA foreign_keys = ON');
        }

        $staff = User::factory()->create([
            'name' => 'Staf Akan Dihapus',
            'email' => 'deleted.staff@rs-elisabeth.com',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $staff->assignRole('marketing');
        $staff->givePermissionTo(['ViewAny:CrmLead', 'View:CrmLead', 'Update:CrmLead']);

        $this->actingAs($staff);

        $news = News::factory()->create();
        $topic = CrmLeadTopic::factory()->create([
            'name' => ['id' => 'Rawat Inap VIP', 'en' => 'VIP Inpatient'],
            'slug' => 'rawat-inap-vip',
        ]);
        $lead = CrmLead::factory()->create([
            'lead_topic_id' => $topic->id,
            'source_title_snapshot' => 'Rawat Inap VIP',
        ]);

        app(UpdateCrmLeadPipeline::class)->execute(
            lead: $lead,
            actor: $staff,
            status: CrmLeadStatus::Contacted->value,
            assignedToUserId: $staff->id,
            followUpNote: 'Sudah dihubungi PIC.',
        );

        $audit = AuditLog::where('actor_user_id', $staff->id)->latest('id')->firstOrFail();
        $activity = LeadActivity::where('lead_id', $lead->id)->where('user_id', $staff->id)->firstOrFail();

        $feedback = Feedback::factory()->create();
        $followup = FeedbackFollowup::create([
            'feedback_id' => $feedback->id,
            'actor_user_id' => $staff->id,
            'actor_name' => $staff->name,
            'status_from' => 'baru',
            'status_to' => 'diproses',
            'priority_from' => 'medium',
            'priority_to' => 'medium',
            'created_at' => now(),
        ]);

        // 1. Menghapus User reguler menjalankan nullOnDelete tanpa menghilangkan data bisnis/snapshot
        $this->actingAs($this->superAdmin);
        $this->assertTrue($staff->delete());

        $this->assertNull($audit->fresh()->actor_user_id);
        $this->assertSame('deleted.staff@rs-elisabeth.com', $audit->fresh()->actor_email);
        $this->assertNull($followup->fresh()->actor_user_id);
        $this->assertSame('Staf Akan Dihapus', $followup->fresh()->actor_name);
        $this->assertNull($lead->fresh()->assigned_to_user_id);
        $this->assertNull($activity->fresh()->user_id);
        $this->assertNull($news->fresh()->created_by_user_id);
        $this->assertNotNull($news->fresh()->created_by);

        // 2. Hard-delete CrmLeadTopic menjalankan nullOnDelete pada crm_leads tanpa menghapus prospek
        $topic->delete();
        app(HardDeleteContent::class)->handle($topic->fresh());

        $lead->refresh();
        $this->assertNull($lead->lead_topic_id);
        $this->assertSame('Rawat Inap VIP', $lead->source_title_snapshot);

        // 3. Hard-delete CrmLead menjalankan cascadeOnDelete pada lead_activities (nol orphan)
        $this->assertGreaterThanOrEqual(2, LeadActivity::where('lead_id', $lead->id)->count());
        $lead->delete();
        app(HardDeleteContent::class)->handle($lead->fresh());
        $this->assertSame(0, LeadActivity::where('lead_id', $lead->id)->count());

        // 4. Menghapus DynamicFormVersion yang masih dipakai submission ditolak oleh restrictOnDelete
        [$form, $version] = $this->createPublishedFormWithFields([
            ['field_key' => 'nama', 'type' => DynamicFormFieldType::ShortText->value, 'label' => 'Nama', 'is_required' => true],
        ]);
        app(DynamicFormSubmissionService::class)->submit($form, [
            'version_id' => $version->id,
            'answers' => ['nama' => 'Responden Uji'],
            'locale' => 'id',
        ]);

        try {
            DB::transaction(static function () use ($version): void {
                DB::table('dynamic_form_versions')->where('id', $version->id)->delete();
            });
            $this->fail('Expected QueryException due to restrictOnDelete on dynamic_form_versions.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }

        $this->assertDatabaseHas('dynamic_form_versions', ['id' => $version->id]);
    }

    public function test_audit_log_and_feedback_followup_enforce_append_only_immutability_at_model_level(): void
    {
        $audit = AuditLog::record('qa.immutability.check', $this->superAdmin, ['ok' => true]);

        try {
            $audit->update(['action' => 'tampered.action']);
            $this->fail('Expected LogicException when updating AuditLog.');
        } catch (LogicException) {
            $this->addToAssertionCount(1);
        }

        try {
            $audit->delete();
            $this->fail('Expected LogicException when deleting AuditLog.');
        } catch (LogicException) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame('qa.immutability.check', $audit->fresh()->action);

        $feedback = Feedback::factory()->create();
        $followup = FeedbackFollowup::create([
            'feedback_id' => $feedback->id,
            'actor_user_id' => $this->superAdmin->id,
            'actor_name' => $this->superAdmin->name,
            'status_from' => 'baru',
            'status_to' => 'diproses',
            'priority_from' => 'medium',
            'priority_to' => 'high',
            'created_at' => now(),
        ]);

        try {
            $followup->update(['note' => 'tampered']);
            $this->fail('Expected LogicException when updating FeedbackFollowup.');
        } catch (LogicException) {
            $this->addToAssertionCount(1);
        }

        try {
            $followup->delete();
            $this->fail('Expected LogicException when deleting FeedbackFollowup.');
        } catch (LogicException) {
            $this->addToAssertionCount(1);
        }

        $this->assertDatabaseHas('feedback_followups', ['id' => $followup->id]);
    }

    public function test_transactional_atomicity_rolls_back_partial_writes_and_cleans_orphan_private_uploads(): void
    {
        // 1. DynamicFormSubmissionService: jika upload kedua gagal di tengah transaksi,
        //    submission dan attachment upload pertama wajib ikut rollback penuh.
        [$form, $version] = $this->createPublishedFormWithFields([
            [
                'field_key' => 'file_a',
                'type' => DynamicFormFieldType::FileUpload->value,
                'label' => 'File A',
                'is_required' => true,
                'options' => ['allowed_extensions' => ['pdf'], 'max_file_size_mb' => 2],
            ],
            [
                'field_key' => 'file_b',
                'type' => DynamicFormFieldType::FileUpload->value,
                'label' => 'File B',
                'is_required' => true,
                'options' => ['allowed_extensions' => ['pdf'], 'max_file_size_mb' => 2],
            ],
        ]);

        $freshUploadA = $this->makeUpload($form, 'file_a');
        $freshUploadB = $this->makeUpload($form, 'file_b');

        // Pakai uploadA + uploadB sekali untuk simulasi submission pertama
        $firstSubmission = app(DynamicFormSubmissionService::class)->submit($form, [
            'version_id' => $version->id,
            'answers' => [
                'file_a' => [$freshUploadA->token],
                'file_b' => [$freshUploadB->token],
            ],
        ]);

        // Sekarang kirim submission kedua: file_a = upload baru, file_b = token sudah terpakai
        $newUploadA = $this->makeUpload($form, 'file_a');

        try {
            app(DynamicFormSubmissionService::class)->submit($form, [
                'version_id' => $version->id,
                'answers' => [
                    'file_a' => [$newUploadA->token],
                    'file_b' => [$freshUploadB->token],
                ],
            ]);
            $this->fail('Expected ValidationException when reusing an already-attached upload token.');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }

        // Pastikan tidak ada submission kedua dan newUploadA tetap bersih (tidak terikat)
        $this->assertSame(1, DynamicFormSubmission::where('dynamic_form_id', $form->id)->count());
        $this->assertNull($newUploadA->fresh()->submission_id);
        $this->assertNull($newUploadA->fresh()->attached_at);
        $this->assertSame($firstSubmission->id, $freshUploadB->fresh()->submission_id);

        // 2. DynamicFormUploadApiController: jika DB insert gagal setelah file ditulis ke s3_private,
        //    file yatim pada storage harus langsung dihapus.
        Config::set('cms_api.clients', ['TESTING-APP' => 'TESTING-SECRET-12345']);
        $pdfBytes = "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n";
        $sha = hash('sha256', $pdfBytes);
        $ts = (string) time();
        $sig = base64_encode(hash_hmac('sha256', $ts.'TESTING-APP'.$sha, 'TESTING-SECRET-12345', true));

        $filesBeforeFailedUpload = Storage::disk('private-test')->allFiles();

        $failUploadCreate = true;
        Event::listen('eloquent.creating: '.DynamicFormUpload::class, static function () use (&$failUploadCreate): void {
            if ($failUploadCreate) {
                throw new RuntimeException('Simulated DB insert failure');
            }
        });

        try {
            $this->withHeaders([
                'X-Cons-ID' => 'TESTING-APP',
                'X-Timestamp' => $ts,
                'X-Signature' => $sig,
                'X-Content-SHA256' => $sha,
                'Accept' => 'application/json',
            ])->post("/api/v1/cms/forms/{$form->public_token}/uploads", [
                'field_key' => 'file_a',
                'file' => UploadedFile::fake()->createWithContent('orphan.pdf', $pdfBytes),
            ])->assertStatus(500);
        } finally {
            $failUploadCreate = false;
        }

        $this->assertSame($filesBeforeFailedUpload, Storage::disk('private-test')->allFiles());

        // 3. UpdateCrmLeadPipeline rollback penuh jika penulisan LeadActivity gagal di tengah transaksi
        $lead = CrmLead::factory()->create(['status' => CrmLeadStatus::New->value]);
        $this->actingAs($this->superAdmin);

        $failActivityCreate = true;
        Event::listen('eloquent.creating: '.LeadActivity::class, static function () use (&$failActivityCreate): void {
            if ($failActivityCreate) {
                throw new RuntimeException('Simulated LeadActivity insert failure');
            }
        });

        try {
            app(UpdateCrmLeadPipeline::class)->execute(
                lead: $lead,
                actor: $this->superAdmin,
                status: CrmLeadStatus::Converted->value,
                assignedToUserId: $this->superAdmin->id,
                followUpNote: 'Should roll back',
            );
            $this->fail('Expected RuntimeException during simulated LeadActivity failure.');
        } catch (RuntimeException) {
            $this->addToAssertionCount(1);
        } finally {
            $failActivityCreate = false;
        }

        $lead->refresh();
        $this->assertSame(CrmLeadStatus::New->value, $lead->status);
        $this->assertNull($lead->contacted_at);
        $this->assertNull($lead->converted_at);

        // 4. FollowUpFeedback rollback penuh jika penulisan FeedbackFollowup gagal di tengah transaksi
        $feedback = Feedback::factory()->create(['status' => 'baru', 'resolved_at' => null]);

        $failFollowupCreate = true;
        Event::listen('eloquent.creating: '.FeedbackFollowup::class, static function () use (&$failFollowupCreate): void {
            if ($failFollowupCreate) {
                throw new RuntimeException('Simulated FeedbackFollowup insert failure');
            }
        });

        try {
            app(FollowUpFeedback::class)->handle($feedback, [
                'status' => 'selesai',
                'priority' => 'high',
                'internal_note' => 'Penyelesaian yang harus rollback.',
            ]);
            $this->fail('Expected RuntimeException during simulated FeedbackFollowup failure.');
        } catch (RuntimeException) {
            $this->addToAssertionCount(1);
        } finally {
            $failFollowupCreate = false;
        }

        $feedback->refresh();
        $this->assertSame('baru', $feedback->status);
        $this->assertNull($feedback->resolved_at);
    }

    public function test_durability_of_quota_dedup_webhook_superseding_simrs_failure_and_scheduler_locks(): void
    {
        // 1. Kuota max_responses=1 dan deduplikasi respondent_key case/whitespace-insensitive
        [$form, $version] = $this->createPublishedFormWithFields(
            [['field_key' => 'nama', 'type' => DynamicFormFieldType::ShortText->value, 'label' => 'Nama', 'is_required' => true]],
            ['max_responses' => 2, 'allow_multiple_submissions' => false],
        );

        app(DynamicFormSubmissionService::class)->submit($form, [
            'version_id' => $version->id,
            'answers' => ['nama' => 'Pasien Pertama'],
            'respondent_key' => '  Pasien@Test.ID  ',
        ]);

        // Responden sama dengan beda spasi & huruf kecil ditolak duplikasi
        try {
            app(DynamicFormSubmissionService::class)->submit($form, [
                'version_id' => $version->id,
                'answers' => ['nama' => 'Pasien Pertama Lagi'],
                'respondent_key' => 'pasien@test.id',
            ]);
            $this->fail('Expected ValidationException on normalized duplicate respondent_key.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('respondent_key', $e->errors());
        }

        // Responden kedua mengisi kuota 2/2 -> berhasil; responden ketiga ditolak karena kuota penuh
        app(DynamicFormSubmissionService::class)->submit($form, [
            'version_id' => $version->id,
            'answers' => ['nama' => 'Pasien Kedua'],
            'respondent_key' => 'pasien2@test.id',
        ]);

        try {
            app(DynamicFormSubmissionService::class)->submit($form, [
                'version_id' => $version->id,
                'answers' => ['nama' => 'Pasien Ketiga'],
                'respondent_key' => 'pasien3@test.id',
            ]);
            $this->fail('Expected ValidationException when max_responses quota is exhausted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('form', $e->errors());
        }

        // 2. Webhook durability: tries/backoff/timeout, failed() nol secret, dan module='all' menggugurkan job lebih tua
        $job = new SendCacheInvalidationWebhookJob('news', 'content.updated', 'berita-lama', microtime(true) - 10);
        $this->assertSame(3, $job->tries);
        $this->assertSame(5, $job->backoff);
        $this->assertSame(15, $job->timeout);

        Cache::put(SendCacheInvalidationWebhookJob::LAST_INVALIDATED_CACHE_PREFIX.'all', microtime(true), now()->addMinutes(5));
        Http::fake();
        $job->handle(app(WebFrontendWebhookService::class));
        Http::assertNothingSent();

        Log::spy();
        Config::set('web_frontend.webhook_secret', 'SUPER_SECRET_WEBHOOK_KEY');
        $job->failed(new RuntimeException('Upstream HTTP 503 Service Unavailable'));

        Log::shouldHaveReceived('error')->once()->withArgs(function (string $message, array $context): bool {
            $serialized = json_encode($context, JSON_THROW_ON_ERROR);

            return str_contains($message, 'Job gagal')
                && ! str_contains($serialized, 'SUPER_SECRET_WEBHOOK_KEY');
        });

        // 3. SIMRS MedInfras resilience: HTTP 500 & JSON korup tidak menghapus dokter atau data marketing
        $existingDoctor = Doctor::create([
            'paramedic_code' => 'DOC-RESILIENT-01',
            'name' => 'dr. Resilien, Sp.JP',
            'specialty_code' => 'JP',
            'specialty_name' => 'Jantung',
            'bio' => ['id' => 'Profil dokter ID', 'en' => 'Doctor bio EN'],
            'specializations' => [
                ['name' => ['id' => 'Kardiologi Klinis', 'en' => 'Clinical Cardiology']],
            ],
            'education' => [
                ['degree' => null, 'institution' => ['id' => 'FK Undip', 'en' => 'Undip Medical'], 'year' => null],
            ],
            'certifications' => null,
            'is_active' => true,
        ]);

        Config::set('rsapi.enabled', true);
        Config::set('rsapi.base_url', 'https://simrs.invalid.test');
        Config::set('rsapi.cons_id', 'RS-TEST');
        Config::set('rsapi.secret_key', 'RS-SECRET');
        Cache::flush();

        Http::fake([
            '*' => Http::sequence()
                ->push('{"broken-json', 500)
                ->push([], 500),
        ]);

        $syncResult = app(DoctorSyncService::class)->syncFromMedInfras();
        $this->assertSame('failed', $syncResult['status']);

        $existingDoctor->refresh();
        $this->assertTrue($existingDoctor->is_active);
        $this->assertSame('Profil dokter ID', $existingDoctor->getTranslation('bio', 'id', false));
        $this->assertSame('Doctor bio EN', $existingDoctor->getTranslation('bio', 'en', false));
        $this->assertSame('FK Undip', $existingDoctor->education[0]['institution']['id']);

        // 4. Scheduler durability: ketiga command terjadwal wajib withoutOverlapping dan onOneServer
        $events = collect(app(Schedule::class)->events());
        foreach (['dokter:refresh', 'app:dynamic-forms:cleanup-uploads', 'app:content:publish-scheduled'] as $cmd) {
            $event = $events->first(static fn ($item): bool => str_contains((string) $item->command, $cmd));
            $this->assertNotNull($event, "Missing scheduled command [{$cmd}].");
            $this->assertTrue($event->withoutOverlapping, "Scheduled command [{$cmd}] must enforce withoutOverlapping.");
            $this->assertTrue($event->onOneServer, "Scheduled command [{$cmd}] must enforce onOneServer.");
        }
    }

    public function test_lead_activities_migration_backfill_is_idempotent_and_survives_down_up_round_trip(): void
    {
        $activeLead = CrmLead::factory()->create([
            'status' => CrmLeadStatus::Converted->value,
            'assigned_to_user_id' => $this->superAdmin->id,
            'follow_up_note' => 'Sudah terkonversi historis',
            'submitted_at' => now()->subDays(2),
            'contacted_at' => now()->subDay(),
            'converted_at' => now()->subHours(5),
        ]);

        $trashedLead = CrmLead::factory()->create([
            'status' => CrmLeadStatus::Closed->value,
            'assigned_to_user_id' => $this->superAdmin->id,
            'submitted_at' => now()->subDays(3),
            'closed_at' => now()->subDays(1),
        ]);
        $trashedLead->delete();

        $migration = require database_path('migrations/2026_12_07_100000_create_lead_activities_table.php');

        // Down menghapus tabel lead_activities & kolom qualified_at
        $migration->down();
        $this->assertFalse(Schema::hasTable('lead_activities'));
        $this->assertFalse(Schema::hasColumn('crm_leads', 'qualified_at'));

        // Up membangun kembali struktur & mem-backfill data aktif maupun soft-deleted secara akurat
        $migration->up();
        $this->assertTrue(Schema::hasTable('lead_activities'));
        $this->assertTrue(Schema::hasColumn('crm_leads', 'qualified_at'));

        $activeCount = LeadActivity::where('lead_id', $activeLead->id)->count();
        $trashedCount = LeadActivity::where('lead_id', $trashedLead->id)->count();
        $this->assertSame(3, $activeCount); // received + contacted + converted
        $this->assertSame(2, $trashedCount); // received + closed

        // Menjalankan up() kedua kali tetap idempoten (nol duplikasi baris)
        $migration->up();
        $this->assertSame($activeCount, LeadActivity::where('lead_id', $activeLead->id)->count());
        $this->assertSame($trashedCount, LeadActivity::where('lead_id', $trashedLead->id)->count());
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     * @param  array<string, mixed>  $overrides
     * @return array{0: DynamicForm, 1: DynamicFormVersion}
     */
    private function createPublishedFormWithFields(array $fields, array $overrides = []): array
    {
        $form = DynamicForm::create(array_merge([
            'title' => 'Form Integrity '.Str::random(6),
            'slug' => 'form-integrity-'.strtolower(Str::random(8)),
            'mode' => DynamicFormMode::Feedback->value,
            'locale' => 'id',
            'status' => DynamicFormStatus::Published->value,
            'is_public_listed' => true,
            'allow_multiple_submissions' => true,
        ], $overrides));

        $version = DynamicFormVersion::create([
            'dynamic_form_id' => $form->id,
            'version_number' => 1,
            'status' => 'published',
            'published_at' => now(),
            'schema_snapshot' => [
                'sections' => [
                    [
                        'section_key' => 'sec_1',
                        'title' => 'Bagian 1',
                        'fields' => $fields,
                    ],
                ],
            ],
        ]);

        $form->update(['published_version_id' => $version->id]);

        return [$form->fresh(), $version->fresh()];
    }

    private function makeUpload(DynamicForm $form, string $fieldKey): DynamicFormUpload
    {
        $path = "dynamic-forms/{$form->id}/".Str::uuid()->toString().'.pdf';
        Storage::disk('private-test')->put($path, '%PDF-1.4 sample');

        return DynamicFormUpload::create([
            'token' => Str::uuid()->toString(),
            'dynamic_form_id' => $form->id,
            'field_key' => $fieldKey,
            'disk' => 'private-test',
            'storage_path' => $path,
            'original_name' => 'sample.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 15,
            'expires_at' => now()->addHours(24),
        ]);
    }
}
