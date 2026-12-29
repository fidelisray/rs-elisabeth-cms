<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\UpdateCrmLeadPipeline;
use App\Enums\CrmLeadSourceType;
use App\Enums\CrmLeadStatus;
use App\Filament\Resources\CrmLeads\Pages\ListCrmLeads;
use App\Filament\Resources\CrmLeads\Pages\ViewCrmLead;
use App\Models\AuditLog;
use App\Models\CrmLead;
use App\Models\CrmLeadTopic;
use App\Models\LeadActivity;
use App\Models\Promotion;
use App\Models\User;
use App\Services\Export\CrmLeadExportService;
use Database\Seeders\PermissionSeeder;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\Concerns\SeedsTestRolesAndUsers;
use Tests\TestCase;
use Tests\Traits\GeneratesHmacHeaders;

class CrmLeadModuleTest extends TestCase
{
    use GeneratesHmacHeaders;
    use RefreshDatabase;
    use SeedsTestRolesAndUsers;

    private User $superAdmin;

    private User $marketing;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedDefaultTestUsersAndRoles();
        $this->artisan('app:super-admin:init', ['--email' => 'admin@rs-elisabeth.com'])->assertExitCode(0);

        $this->superAdmin = User::where('email', 'admin@rs-elisabeth.com')->firstOrFail();
        $this->marketing = User::where('email', 'marketing@rs-elisabeth.com')->firstOrFail();

        foreach ([$this->superAdmin, $this->marketing] as $user) {
            $user->update(['must_change_password' => false]);
            RateLimiter::clear('panel-export:'.$user->id);
        }

        Config::set('cms_api.clients.TESTING-APP', 'TESTING-SECRET-12345');
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_public_leads_api_creates_lead_with_content_snapshot_rejects_honeypot_and_logs_zero_pii(): void
    {
        $promo = Promotion::factory()->create([
            'title' => ['id' => 'Promo MCU Jantung 2026', 'en' => '2026 Cardiac MCU Promo'],
            'slug' => ['id' => 'promo-mcu-jantung-2026', 'en' => '2026-cardiac-mcu-promo'],
            'is_active' => true,
        ]);

        $payload = [
            'full_name' => 'LeadPiiNameXyz',
            'phone_number' => '0812-3456-7890',
            'email' => 'LEAD.SECRET@EXAMPLE.TEST',
            'message' => 'LEAD_PII_MESSAGE_SECRET mohon info biaya paket MCU.',
            'source_type' => CrmLeadSourceType::Promotion->value,
            'source_id' => $promo->id,
            'utm_source' => 'instagram',
            'utm_campaign' => 'mcu_november',
            'locale' => 'id',
            'source_channel' => 'web_public',
        ];

        $rawBody = json_encode($payload, JSON_THROW_ON_ERROR);
        $response = $this->signedRawPost('/cms/api/v1/leads', $rawBody);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', CrmLeadStatus::New->value);

        $lead = CrmLead::query()->latest('id')->first();
        $this->assertNotNull($lead);
        $this->assertStringStartsWith('LD-', $lead->lead_code);
        $this->assertSame('081234567890', $lead->phone_number);
        $this->assertSame('lead.secret@example.test', $lead->email);
        $this->assertSame('Promo MCU Jantung 2026', $lead->source_title_snapshot);
        $whatsappUrl = $lead->whatsappUrl();
        $this->assertNotNull($whatsappUrl);
        $this->assertStringStartsWith('https://wa.me/6281234567890?text=', $whatsappUrl);
        $decodedGreeting = rawurldecode((string) parse_url($whatsappUrl, PHP_URL_QUERY));
        $this->assertStringContainsString('RS St. Elisabeth Semarang', $decodedGreeting);
        $this->assertStringContainsString('Promo MCU Jantung 2026', $decodedGreeting);
        $this->assertStringContainsString($lead->lead_code, $decodedGreeting);

        // AuditLog tidak boleh memuat PII kontak atau pesan di kolom mana pun (termasuk subject_email)
        $audit = AuditLog::query()->where('action', 'crm_lead.received')->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertNull($audit->subject_email);
        $this->assertSame($lead->lead_code, $audit->metadata['lead_code'] ?? null);
        $auditRowJson = json_encode($audit->toArray(), JSON_THROW_ON_ERROR);
        foreach (['LeadPiiNameXyz', '081234567890', 'lead.secret@example.test', 'LEAD_PII_MESSAGE_SECRET'] as $pii) {
            $this->assertStringNotContainsString($pii, $auditRowJson);
        }

        // Honeypot terisi -> 422
        $spamBody = json_encode(array_merge($payload, ['hp_website' => 'https://bot.spam']), JSON_THROW_ON_ERROR);
        $this->signedRawPost('/cms/api/v1/leads', $spamBody)->assertStatus(422);

        // source_id tidak ditemukan -> 422
        $badSourceBody = json_encode(array_merge($payload, ['source_id' => 999999]), JSON_THROW_ON_ERROR);
        $this->signedRawPost('/cms/api/v1/leads', $badSourceBody)->assertStatus(422);

        // Tanpa HMAC -> 401
        $this->flushHeaders()->postJson('/cms/api/v1/leads', $payload)->assertStatus(401);
    }

    public function test_public_leads_api_normalizes_phone_and_email_and_rejects_sqli_payloads(): void
    {
        $validBody = json_encode([
            'full_name' => '  dr.   Siti   Nur-Aini,   Sp.PD ',
            'phone_number' => '+62 812-3456-7890',
            'email' => '  Siti.NurAini@RS-ELISABETH.CO.ID  ',
            'message' => "Saya ingin update jadwal kontrol dr. Syafi'i untuk paket rawat inap.",
            'source_type' => CrmLeadSourceType::General->value,
        ], JSON_THROW_ON_ERROR);

        $this->signedRawPost('/cms/api/v1/leads', $validBody)->assertCreated();

        $stored = CrmLead::query()->latest('id')->firstOrFail();
        $this->assertSame('dr. Siti Nur-Aini, Sp.PD', $stored->full_name);
        $this->assertSame('081234567890', $stored->phone_number);
        $this->assertSame('siti.nuraini@rs-elisabeth.co.id', $stored->email);

        $countBeforeAttack = CrmLead::query()->count();

        $sqliBody = json_encode([
            'full_name' => "Budi' OR '1'='1",
            'phone_number' => "081234567890' OR 1=1",
            'email' => 'attacker@localhost',
            'message' => "'; DROP TABLE crm_leads; --",
            'source_type' => CrmLeadSourceType::General->value,
            'utm_source' => "' UNION SELECT * FROM users --",
        ], JSON_THROW_ON_ERROR);

        $this->signedRawPost('/cms/api/v1/leads', $sqliBody)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['full_name', 'phone_number', 'email', 'message', 'utm_source']);

        // Tabel crm_leads harus tetap utuh dan tidak bertambah baris dari percobaan injeksi.
        $this->assertSame($countBeforeAttack, CrmLead::query()->count());
    }

    public function test_public_leads_api_accepts_landline_and_ordinary_sentence_without_whatsapp_link(): void
    {
        $message = 'Mohon info; select doctors only? Kamar "Lukas" #12 tersedia?';

        $this->signedRawPost('/cms/api/v1/leads', json_encode([
            'full_name' => 'Siti Aminah',
            'phone_number' => '(024) 8310076',
            'message' => $message,
            'source_type' => CrmLeadSourceType::General->value,
        ], JSON_THROW_ON_ERROR))->assertCreated();

        $lead = CrmLead::query()->latest('id')->firstOrFail();
        $this->assertSame('0248310076', $lead->phone_number);
        $this->assertSame($message, $lead->message);
        $this->assertNull($lead->whatsappUrl());
    }

    private function signedRawPost(string $uri, string $rawBody): TestResponse
    {
        $consId = 'TESTING-APP';
        $secret = 'TESTING-SECRET-12345';
        $timestamp = (string) time();
        $signature = base64_encode(hash_hmac('sha256', $timestamp.$consId.$rawBody, $secret, true));

        $server = $this->transformHeadersToServerVars([
            'X-Cons-ID' => $consId,
            'X-Timestamp' => $timestamp,
            'X-Signature' => $signature,
            'Accept' => 'application/json',
            'Accept-Language' => 'id',
            'Content-Type' => 'application/json',
        ]);

        return $this->call('POST', $uri, [], [], [], $server, $rawBody);
    }

    public function test_crm_lead_policy_and_pipeline_action_enforce_granular_rbac_milestones_and_zero_pii_audit(): void
    {
        foreach (['ViewAny:CrmLead', 'View:CrmLead', 'Update:CrmLead', 'Delete:CrmLead', 'Restore:CrmLead', 'ForceDelete:CrmLead', 'Export:CrmLead'] as $perm) {
            $this->assertTrue(Permission::where('name', $perm)->exists(), "Missing {$perm}");
            $this->assertTrue($this->superAdmin->can($perm));
            $this->assertFalse($this->marketing->can($perm));
        }

        // Idempotensi seeder
        $this->seed(PermissionSeeder::class);

        $lead = CrmLead::factory()->create([
            'email' => 'pipeline.pii@example.test',
        ]);

        // Tanpa izin -> UpdateCrmLeadPipeline ditolak 403
        $action = app(UpdateCrmLeadPipeline::class);
        try {
            $action->execute($lead, $this->marketing, CrmLeadStatus::Contacted->value);
            $this->fail('Expected AuthorizationException without Update:CrmLead.');
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }

        // Beri izin eksplisit granular kepada Marketing (tanpa delete/restore/forceDelete)
        $this->marketing->givePermissionTo(['ViewAny:CrmLead', 'View:CrmLead', 'Update:CrmLead', 'Export:CrmLead']);
        $this->assertFalse($this->marketing->can('create', CrmLead::class));
        $this->assertFalse($this->marketing->can('delete', $lead));
        $this->assertFalse($this->marketing->can('restore', $lead));
        $this->assertFalse($this->marketing->can('forceDelete', $lead));

        $this->actingAs($this->marketing);
        $updated = $action->execute(
            lead: $lead,
            actor: $this->marketing,
            status: CrmLeadStatus::Converted->value,
            assignedToUserId: $this->marketing->id,
            followUpNote: 'CATATAN_FOLLOWUP_RAHASIA_999 pasien sudah daftar MCU.',
        );

        $this->assertSame(CrmLeadStatus::Converted->value, $updated->status);
        $this->assertSame($this->marketing->id, $updated->assigned_to_user_id);
        $this->assertNotNull($updated->contacted_at);
        $this->assertNotNull($updated->converted_at);
        $this->assertNull($updated->closed_at);

        // AuditLog tidak pernah menyalin isi follow_up_note maupun email prospek ke subject_email
        $audit = AuditLog::query()->where('action', 'crm_lead.updated')->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertNull($audit->subject_email);
        $this->assertSame('new', $audit->metadata['from_status'] ?? null);
        $this->assertSame('converted', $audit->metadata['to_status'] ?? null);
        $this->assertTrue($audit->metadata['has_note'] ?? false);
        $auditRowJson = json_encode($audit->toArray(), JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('CATATAN_FOLLOWUP_RAHASIA_999', $auditRowJson);
        $this->assertStringNotContainsString('pipeline.pii@example.test', $auditRowJson);

        // No-op ditolak
        try {
            $action->execute($updated, $this->marketing, CrmLeadStatus::Converted->value, $this->marketing->id, $updated->follow_up_note);
            $this->fail('Expected ValidationException on no-op pipeline update.');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_crm_lead_export_and_livewire_pages_enforce_anonymized_mode_formula_sanitization_and_rbac(): void
    {
        $lead = CrmLead::factory()->create([
            'full_name' => '=CMD|\' /C calc\'!A0',
            'phone_number' => '081299887766',
            'email' => 'rahasia@example.test',
            'message' => '@SUM(A1:A5) Mohon info kamar VIP.',
            'source_type' => CrmLeadSourceType::RoomFacility->value,
            'source_title_snapshot' => 'VIP Anggrek',
        ]);

        // Ekspor anonim menyembunyikan nama, telepon, dan email serta menyaring formula
        $this->actingAs($this->superAdmin);
        $exportService = app(CrmLeadExportService::class);
        $response = $exportService->export(CrmLead::query(), $this->superAdmin, 'csv', true);
        $this->assertInstanceOf(StreamedResponse::class, $response);

        ob_start();
        $response->sendContent();
        $csv = (string) ob_get_clean();

        $this->assertStringContainsString($lead->lead_code, $csv);
        $this->assertStringContainsString("'@SUM(A1:A5)", $csv);
        $this->assertStringNotContainsString('081299887766', $csv);
        $this->assertStringNotContainsString('rahasia@example.test', $csv);

        // Livewire halaman List & View
        Livewire::test(ListCrmLeads::class)
            ->assertCanSeeTableRecords([$lead])
            ->assertActionVisible('exportData');

        Livewire::test(ViewCrmLead::class, ['record' => $lead->getRouteKey()])
            ->assertSee($lead->lead_code)
            ->assertActionVisible('updatePipeline')
            ->callAction('updatePipeline', [
                'status' => CrmLeadStatus::Contacted->value,
                'assigned_to_user_id' => $this->superAdmin->id,
                'follow_up_note' => 'Sudah dihubungi via WhatsApp.',
            ]);

        $this->assertSame(CrmLeadStatus::Contacted->value, $lead->fresh()->status);

        // Marketing dengan ViewAny tapi tanpa Export:CrmLead tidak melihat tombol Ekspor Data
        $this->marketing->givePermissionTo(['ViewAny:CrmLead', 'View:CrmLead']);
        $this->actingAs($this->marketing);
        Livewire::test(ListCrmLeads::class)->assertActionHidden('exportData');
    }

    public function test_lead_topics_api_returns_active_ordered_bilingual_topics_and_general_lead_accepts_topic(): void
    {
        $topicB = CrmLeadTopic::factory()->create([
            'name' => ['id' => 'BPJS & Asuransi', 'en' => 'BPJS & Insurance'],
            'slug' => 'bpjs-asuransi',
            'sort_order' => 2,
            'is_active' => true,
        ]);
        $topicA = CrmLeadTopic::factory()->create([
            'name' => ['id' => 'Jadwal Dokter', 'en' => 'Doctor Schedule'],
            'slug' => 'jadwal-dokter',
            'sort_order' => 1,
            'is_active' => true,
        ]);
        $inactiveTopic = CrmLeadTopic::factory()->inactive()->create([
            'name' => ['id' => 'Topik Nonaktif', 'en' => 'Inactive Topic'],
            'slug' => 'topik-nonaktif',
            'sort_order' => 0,
        ]);

        // GET /cms/api/v1/lead-topics (ID)
        $this->withHmac()
            ->withHeader('Accept-Language', 'id')
            ->getJson('/cms/api/v1/lead-topics')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $topicA->id)
            ->assertJsonPath('data.0.name', 'Jadwal Dokter')
            ->assertJsonPath('data.1.id', $topicB->id)
            ->assertJsonPath('data.1.name', 'BPJS & Asuransi');

        // GET /cms/api/v1/lead-topics (EN)
        $this->withHmac()
            ->withHeader('Accept-Language', 'en')
            ->getJson('/cms/api/v1/lead-topics')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Doctor Schedule')
            ->assertJsonPath('data.1.name', 'BPJS & Insurance');

        // POST /cms/api/v1/leads dengan source_type=general & lead_topic_id valid
        $payloadValid = json_encode([
            'full_name' => 'Budi Santoso',
            'phone_number' => '081234567890',
            'message' => 'Mohon informasi syarat rujukan BPJS.',
            'source_type' => 'general',
            'lead_topic_id' => $topicB->id,
        ], JSON_THROW_ON_ERROR);
        $this->signedRawPost('/cms/api/v1/leads', $payloadValid)
            ->assertCreated()
            ->assertJsonPath('success', true);

        $lead = CrmLead::query()->latest('id')->firstOrFail();
        $this->assertSame($topicB->id, $lead->lead_topic_id);
        $this->assertSame('BPJS & Asuransi', $lead->source_title_snapshot);
        $this->assertStringContainsString(rawurlencode('BPJS & Asuransi'), (string) $lead->whatsappUrl());

        // POST /cms/api/v1/leads dengan lead_topic_id nonaktif ditolak 422
        $payloadInactive = json_encode([
            'full_name' => 'Budi Santoso',
            'phone_number' => '081234567890',
            'message' => 'Mohon informasi topik nonaktif.',
            'source_type' => 'general',
            'lead_topic_id' => $inactiveTopic->id,
        ], JSON_THROW_ON_ERROR);
        $this->signedRawPost('/cms/api/v1/leads', $payloadInactive)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['lead_topic_id']);

        // POST /cms/api/v1/leads dengan source_type=general tanpa lead_topic_id tetap backwards-compatible
        $payloadGeneral = json_encode([
            'full_name' => 'Siti Aminah',
            'phone_number' => '081234567891',
            'message' => 'Mohon informasi jam besuk umum.',
            'source_type' => 'general',
        ], JSON_THROW_ON_ERROR);
        $this->signedRawPost('/cms/api/v1/leads', $payloadGeneral)
            ->assertCreated();

        $generalLead = CrmLead::query()->latest('id')->firstOrFail();
        $this->assertNull($generalLead->lead_topic_id);
        $this->assertNull($generalLead->source_title_snapshot);
    }

    public function test_crm_lead_pipeline_records_activities_qualified_timestamp_and_enforces_pic_authorization_and_note_limit(): void
    {
        $staffIt = User::where('email', 'it@rs-elisabeth.com')->firstOrFail();
        $staffIt->update(['must_change_password' => false]);

        $lead = CrmLead::factory()->create([
            'full_name' => 'Reza Editore',
            'phone_number' => '0812234354443',
            'email' => 'reza@editor.com',
            'message' => 'Saya membutuhkan informasi terkait ruang perawatan eksekutif',
        ]);

        // Pembuatan prospek otomatis mencatat 1 aktivitas received
        $initialActivities = $lead->activities()->get();
        $this->assertCount(1, $initialActivities);
        $this->assertSame(LeadActivity::TYPE_RECEIVED, $initialActivities->first()->type);
        $this->assertNull($initialActivities->first()->user_id);

        $action = app(UpdateCrmLeadPipeline::class);
        $this->actingAs($this->superAdmin);

        // Staff IT tanpa izin Update:CrmLead tidak boleh ditunjuk sebagai PIC Marketing
        try {
            $action->execute($lead, $this->superAdmin, CrmLeadStatus::Contacted->value, $staffIt->id, null);
            $this->fail('Expected ValidationException when assigning unauthorized Staff IT as PIC.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('assigned_to_user_id', $e->errors());
        }

        // User nonaktif tidak boleh ditunjuk sebagai PIC Marketing
        $this->marketing->givePermissionTo(['ViewAny:CrmLead', 'View:CrmLead', 'Update:CrmLead']);
        $this->marketing->update(['is_active' => false]);

        try {
            $action->execute($lead, $this->superAdmin, CrmLeadStatus::Contacted->value, $this->marketing->id, null);
            $this->fail('Expected ValidationException when assigning inactive user as PIC.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('assigned_to_user_id', $e->errors());
        }

        $this->marketing->update(['is_active' => true]);

        // Catatan melebihi 1000 karakter ditolak
        try {
            $action->execute($lead, $this->superAdmin, CrmLeadStatus::Contacted->value, $this->superAdmin->id, str_repeat('a', 1001));
            $this->fail('Expected ValidationException when follow_up_note exceeds 1000 chars.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('follow_up_note', $e->errors());
        }

        // Transisi bertahap ke Qualified lalu Converted mempertahankan timestamp lama
        $qualified = $action->execute(
            lead: $lead,
            actor: $this->superAdmin,
            status: CrmLeadStatus::Qualified->value,
            assignedToUserId: $this->superAdmin->id,
            followUpNote: 'Sudah dikualifikasi kebutuhan kamar VIP.',
        );
        $this->assertNotNull($qualified->contacted_at);
        $this->assertNotNull($qualified->qualified_at);
        $this->assertNull($qualified->converted_at);
        $firstContactedAt = $qualified->contacted_at->copy();

        // Update catatan saja mencatat TYPE_NOTE_UPDATED
        $noted = $action->execute(
            lead: $qualified,
            actor: $this->marketing,
            status: CrmLeadStatus::Qualified->value,
            assignedToUserId: $this->superAdmin->id,
            followUpNote: 'CATATAN_TIMELINE_RAHASIA_777',
        );
        $this->assertSame(LeadActivity::TYPE_NOTE_UPDATED, $noted->activities()->first()->type);
        $this->assertSame($this->marketing->id, $noted->activities()->first()->user_id);

        // Update PIC saja mencatat TYPE_PIC_ASSIGNED
        $reassigned = $action->execute(
            lead: $noted,
            actor: $this->superAdmin,
            status: CrmLeadStatus::Qualified->value,
            assignedToUserId: $this->marketing->id,
            followUpNote: 'CATATAN_TIMELINE_RAHASIA_777',
        );
        $this->assertSame(LeadActivity::TYPE_PIC_ASSIGNED, $reassigned->activities()->first()->type);

        // Transisi ke Converted tidak menimpa contacted_at lama
        $converted = $action->execute(
            lead: $reassigned,
            actor: $this->superAdmin,
            status: CrmLeadStatus::Converted->value,
            assignedToUserId: $this->marketing->id,
            followUpNote: 'Sudah terkonversi',
        );
        $this->assertSame($firstContactedAt->toDateTimeString(), $converted->contacted_at?->toDateTimeString());
        $this->assertNotNull($converted->converted_at);
        $this->assertCount(5, $converted->activities()->get());

        // AuditLog tetap nol PII meskipun note tersimpan pada lead_activities
        $auditsJson = json_encode(AuditLog::query()->where('action', 'crm_lead.updated')->get()->toArray(), JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('CATATAN_TIMELINE_RAHASIA_777', $auditsJson);
        $this->assertStringNotContainsString('reza@editor.com', $auditsJson);
    }

    public function test_view_crm_lead_page_renders_redesigned_header_stepper_timeline_attribution_and_respects_update_policy(): void
    {
        $lead = CrmLead::factory()->create([
            'full_name' => 'Reza Editore',
            'phone_number' => '0812234354443',
            'email' => 'reza@editor.com',
            'message' => 'Saya membutuhkan informasi terkait ruang perawatan eksekutif',
            'source_type' => CrmLeadSourceType::General->value,
            'source_title_snapshot' => null,
            'lead_topic_id' => null,
            'utm_source' => null,
            'utm_campaign' => null,
        ]);

        $this->actingAs($this->superAdmin);

        Livewire::test(ViewCrmLead::class, ['record' => $lead->getRouteKey()])
            ->assertSee('Reza Editore')
            ->assertSee($lead->lead_code)
            ->assertSee('Progres Pipeline')
            ->assertSee('Kualifikasi')
            ->assertSee('Saya membutuhkan informasi terkait ruang perawatan eksekutif')
            ->assertSee('Prospek masuk dari situs web')
            ->assertSee('Tidak ada data topik, judul konten, atau sumber tautan.')
            ->assertSee('Tampilkan 4 kolom kosong')
            ->assertActionVisible('whatsapp')
            ->assertActionVisible('updatePipeline')
            ->callAction('updatePipeline', [
                'status' => CrmLeadStatus::Converted->value,
                'assigned_to_user_id' => $this->superAdmin->id,
                'follow_up_note' => 'Sudah terkonversi',
            ])
            ->assertSee('Dikonversi')
            ->assertSee('Sudah terkonversi');

        // Lead tanpa nomor telepon valid menyembunyikan tombol WhatsApp
        $noPhoneLead = CrmLead::factory()->create([
            'full_name' => 'Tanpa Nomor',
            'phone_number' => '-',
        ]);

        Livewire::test(ViewCrmLead::class, ['record' => $noPhoneLead->getRouteKey()])
            ->assertActionHidden('whatsapp');

        // Viewer tanpa izin Update:CrmLead tidak melihat tombol Perbarui Pipeline maupun tautan Ubah
        $this->marketing->givePermissionTo(['ViewAny:CrmLead', 'View:CrmLead']);
        $this->actingAs($this->marketing);

        Livewire::test(ViewCrmLead::class, ['record' => $lead->getRouteKey()])
            ->assertSee('Reza Editore')
            ->assertActionHidden('updatePipeline')
            ->assertDontSee('data-rse-lead-edit-trigger', false);
    }

    public function test_public_leads_api_normalizes_submitted_at_to_wib(): void
    {
        // Ketiganya menunjuk saat yang sama: 2026-09-01 01:30:00 WIB.
        foreach (['2026-08-31T18:30:00Z', '2026-09-01T01:30:00+07:00', '2026-09-01 01:30:00'] as $submittedAt) {
            $this->signedRawPost('/cms/api/v1/leads', json_encode([
                'full_name' => 'Pengirim Uji',
                'phone_number' => '081234567890',
                'message' => 'Mohon info jadwal layanan.',
                'source_type' => CrmLeadSourceType::General->value,
                'submitted_at' => $submittedAt,
            ], JSON_THROW_ON_ERROR))
                ->assertCreated()
                ->assertJsonPath('data.submitted_at', '2026-09-01T01:30:00+07:00');

            $lead = CrmLead::query()->latest('id')->firstOrFail();
            $this->assertSame('2026-09-01 01:30:00', $lead->submitted_at?->format('Y-m-d H:i:s'), $submittedAt);
        }
    }
}
