<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\DynamicFormMode;
use App\Enums\DynamicFormStatus;
use App\Filament\Widgets\DashboardKpiOverviewWidget;
use App\Filament\Widgets\PatientVoiceWorkspaceWidget;
use App\Http\Middleware\SetAdminPanelLocale;
use App\Models\Article;
use App\Models\CrmLead;
use App\Models\Doctor;
use App\Models\DynamicForm;
use App\Models\DynamicFormSubmission;
use App\Models\Feedback;
use App\Models\News;
use App\Models\Promotion;
use App\Models\QuestionnaireResponse;
use App\Models\Role;
use App\Models\User;
use App\Services\DashboardKpiService;
use App\Services\DynamicForm\DynamicFormVersionService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Concerns\SeedsTestRolesAndUsers;
use Tests\TestCase;

class DashboardKpiAndPatientVoiceTest extends TestCase
{
    use RefreshDatabase;
    use SeedsTestRolesAndUsers;

    private User $superAdmin;

    private User $marketing;

    private User $staffIt;

    protected function setUp(): void
    {
        parent::setUp();

        config(['filesystems.media_disk' => 'media-test']);
        Storage::fake('media-test');

        $this->seedDefaultTestUsersAndRoles();
        $this->artisan('app:super-admin:init', ['--email' => 'admin@rs-elisabeth.com'])->assertExitCode(0);

        $this->superAdmin = User::where('email', 'admin@rs-elisabeth.com')->firstOrFail();
        $this->marketing = User::where('email', 'marketing@rs-elisabeth.com')->firstOrFail();
        $this->staffIt = User::where('email', 'it@rs-elisabeth.com')->firstOrFail();

        foreach ([$this->superAdmin, $this->marketing, $this->staffIt] as $user) {
            $user->update(['must_change_password' => false]);
        }

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_dashboard_kpi_service_computes_accurate_counts_and_editorial_workspace_without_duplicate_feedback_card(): void
    {
        Article::factory()->create(['is_active' => true]);
        Article::factory()->create(['is_active' => false]);

        News::factory()->create(['is_published' => true]);
        News::factory()->create(['is_published' => false]);

        $today = Carbon::parse(Promotion::today(), (string) config('app.timezone', 'Asia/Jakarta'));

        Promotion::factory()->create([
            'is_active' => true,
            'start_date' => $today->copy()->subDay()->toDateString(),
            'end_date' => $today->copy()->addDays(3)->toDateString(),
        ]);
        Promotion::factory()->create([
            'is_active' => true,
            'start_date' => $today->copy()->subDay()->toDateString(),
            'end_date' => $today->copy()->addDays(20)->toDateString(),
        ]);

        Doctor::create([
            'paramedic_code' => 'KPI-DOC-001',
            'name' => 'dr. KPI Lengkap',
            'specialty_code' => 'KSM01',
            'specialty_name' => 'Penyakit Dalam',
            'service_unit_name' => 'Poliklinik Penyakit Dalam',
            'is_active' => true,
            'bio' => ['id' => 'Bio ID', 'en' => 'Bio EN'],
            'location' => ['id' => 'Lokasi ID', 'en' => 'Location EN'],
            'experience' => ['id' => 'Pengalaman ID', 'en' => 'Experience EN'],
            'education' => ['id' => 'Pendidikan ID', 'en' => 'Education EN'],
        ]);
        Doctor::create([
            'paramedic_code' => 'KPI-DOC-002',
            'name' => 'dr. KPI Belum Lengkap',
            'specialty_code' => 'KSM01',
            'specialty_name' => 'Penyakit Dalam',
            'service_unit_name' => 'Poliklinik Penyakit Dalam',
            'is_active' => true,
            'bio' => null,
            'location' => null,
            'experience' => null,
            'education' => null,
        ]);

        DB::table('failed_jobs')->insert([
            'uuid' => (string) Str::uuid(),
            'connection' => 'database',
            'queue' => 'default',
            'payload' => json_encode(['displayName' => 'App\\Jobs\\SendCacheInvalidationWebhookJob']),
            'exception' => "RuntimeException: Connection refused\n#0 stacktrace",
            'failed_at' => now(),
        ]);

        $this->actingAs($this->superAdmin);
        $service = app(DashboardKpiService::class);
        $cards = collect($service->buildForUser($this->superAdmin))->keyBy('key');

        // Zona 1 berisi 4 item untuk super_admin (tanpa kartu duplikat Kritik & Saran).
        $this->assertSame(['content_overview', 'promotions', 'doctors', 'system_health'], $cards->keys()->all());
        $this->assertSame('4', $cards['content_overview']['value']);
        $this->assertStringContainsString('2 draf', $cards['content_overview']['secondary']);
        $this->assertStringContainsString('filters%5Bis_published%5D%5Bvalue%5D=0', $cards['content_overview']['url']);

        $this->assertSame('2', $cards['promotions']['value']);
        $this->assertStringContainsString('expiring_soon', $cards['promotions']['url']);

        $this->assertSame('50%', $cards['doctors']['value']);
        $this->assertStringContainsString('profile_status', $cards['doctors']['url']);

        $this->assertStringContainsString('1 Gagal', $cards['system_health']['value']);
        $this->assertStringContainsString('/admin/system-monitor', $cards['system_health']['url']);

        // Workspace editorial memprioritaskan draf lebih dulu daripada konten sudah tayang.
        $editorial = $service->buildEditorialWorkspaceForUser($this->superAdmin);
        $this->assertNotNull($editorial);
        $this->assertSame(4, $editorial['total_published']);
        $this->assertSame(2, $editorial['total_draft']);
        $this->assertTrue($editorial['recent_items'][0]['is_draft']);
    }

    public function test_dashboard_system_health_warns_when_pending_jobs_are_stalled(): void
    {
        $stalledAt = time() - 600;
        DB::table('jobs')->insert([
            'queue' => 'default',
            'payload' => json_encode(['displayName' => 'App\\Jobs\\SendCacheInvalidationWebhookJob']),
            'attempts' => 0,
            'reserved_at' => null,
            'available_at' => $stalledAt,
            'created_at' => $stalledAt,
        ]);

        $this->actingAs($this->superAdmin);
        $cards = collect(app(DashboardKpiService::class)->buildForUser($this->superAdmin))->keyBy('key');

        $this->assertSame('1 Tertahan', $cards['system_health']['value']);
        $this->assertSame('warning', $cards['system_health']['tone']);
        $this->assertSame('Worker Tidak Aktif', $cards['system_health']['badge']);
    }

    public function test_dashboard_strictly_hides_system_health_and_unpermitted_patient_voice_from_non_it_roles(): void
    {
        // Marketing tanpa View:SystemMonitor tidak boleh melihat kartu SIMRS & Antrean Sistem.
        $this->actingAs($this->marketing);
        $marketingCards = collect(app(DashboardKpiService::class)->buildForUser($this->marketing))->keyBy('key');
        $this->assertFalse($marketingCards->has('system_health'));
        $this->assertSame(['content_overview', 'promotions', 'doctors'], $marketingCards->keys()->all());

        // Role konten murni (hanya Artikel & Dokter, tanpa Feedback/Kuesioner/DynamicForm/SystemMonitor).
        $contentOnlyRole = Role::findOrCreate('editorial_only', 'web');
        $contentOnlyRole->syncPermissions([
            'ViewAny:Article',
            'View:Article',
            'Create:Article',
            'Update:Article',
            'ViewAny:Doctor',
            'View:Doctor',
        ]);
        $editor = User::factory()->create(['must_change_password' => false]);
        $editor->assignRole($contentOnlyRole);

        $this->flushSession();
        app()->forgetScopedInstances();
        $this->actingAs($editor);

        $editorCards = collect(app(DashboardKpiService::class)->buildForUser($editor))->keyBy('key');
        $this->assertSame(['content_overview', 'doctors'], $editorCards->keys()->all());

        $response = $this->get('/admin')->assertOk();
        $response->assertSee('data-rse-dashboard-kpi-strip', false);
        $response->assertSee('data-rse-patient-voice-workspace', false);
        $response->assertSee('Konten &amp; Draf', false);
        $response->assertSee('Modul yang Dikelola');
        $response->assertSee('Buat Artikel');
        // Single-tab collapse: tidak ada tab bar dan tidak ada info IT maupun suara pasien tak berizin.
        $response->assertDontSee('role="tablist"', false);
        $response->assertDontSee('SIMRS');
        $response->assertDontSee('Antrean Gagal');
        $response->assertDontSee('Kritik &amp; Saran', false);
        $response->assertDontSee('Kuesioner Kepuasan');
        $response->assertDontSee('data-rse-pv-tab="crm_leads"', false);
        $response->assertDontSee('Prospek Pasien');

        // Empty state jujur: tidak ada badge positif palsu pada data 0 maupun istilah teknis (tanpa PII).
        $response->assertDontSee('Semua Tayang');
        $response->assertDontSee('Semua Selesai');
        $response->assertDontSee('Lengkap');
        $response->assertDontSee('(tanpa PII)');
        $response->assertSee('Belum ada data');

        // User dengan role kosong (tanpa izin apa pun) tidak merender widget kosong.
        $bareRole = Role::findOrCreate('bare_role', 'web');
        $bareUser = User::factory()->create(['must_change_password' => false]);
        $bareUser->assignRole($bareRole);

        $this->flushSession();
        app()->forgetScopedInstances();
        $this->actingAs($bareUser);

        $this->assertFalse(DashboardKpiOverviewWidget::canView());
        $this->assertFalse(PatientVoiceWorkspaceWidget::canView());
    }

    public function test_dashboard_renders_adaptive_workspace_without_pii_or_account_widget_across_id_and_en(): void
    {
        Feedback::factory()->create([
            'ticket_number' => 'FB-20261128-SECRET01',
            'reporter_name' => 'Pelapor Rahasia KPI',
            'patient_name' => 'Pasien Rahasia KPI',
            'phone_number' => '081234567890',
            'internal_note' => 'Catatan Internal Rahasia KPI',
            'status' => 'baru',
        ]);

        QuestionnaireResponse::factory()->create([
            'questionnaire_type' => 'igd',
            'ratings' => [
                'speed_triage_arrival' => 'Sangat Puas',
                'waiting_time_acceptable' => 'Tidak Setuju',
            ],
        ]);

        $form = DynamicForm::create([
            'title' => 'Survei Unit Rawat Jalan',
            'slug' => 'survei-unit-rawat-jalan',
            'mode' => DynamicFormMode::Questionnaire,
            'locale' => 'id',
            'status' => DynamicFormStatus::Draft,
            'allow_multiple_submissions' => true,
            'is_public_listed' => true,
        ]);
        /** @var DynamicFormVersionService $versionService */
        $versionService = app(DynamicFormVersionService::class);
        $versionService->syncDraftStructure($form, [
            [
                'section_key' => 'sec_1',
                'title' => 'Umum',
                'fields' => [
                    [
                        'field_key' => 'nilai',
                        'type' => 'rating',
                        'label' => 'Penilaian',
                        'is_required' => true,
                        'options' => ['max_stars' => 5, 'icon' => 'star'],
                    ],
                ],
            ],
        ], false);
        $version = $versionService->publishDraftVersion($form, $this->superAdmin->email);

        DynamicFormSubmission::create([
            'dynamic_form_id' => $form->id,
            'dynamic_form_version_id' => $version->id,
            'locale' => 'id',
            'source' => 'web_public',
            'answers' => ['nilai' => 5],
            'submitted_at' => now(),
        ]);

        CrmLead::create([
            'lead_code' => 'LD-20261205-DASH01',
            'full_name' => 'Prospek Rahasia KPI',
            'phone_number' => '081299990001',
            'email' => 'prospek.rahasia@example.test',
            'message' => 'Pesan Prospek Rahasia KPI untuk paket jantung.',
            'source_type' => 'promotion',
            'source_title_snapshot' => 'Paket MCU Jantung Dashboard',
            'status' => 'new',
            'follow_up_note' => 'Catatan Prospek Rahasia KPI',
            'submitted_at' => now(),
        ]);

        $this->actingAs($this->superAdmin);

        $response = $this->get('/admin')->assertOk();
        $response->assertSee('data-rse-dashboard-kpi-strip', false);
        $response->assertSee('data-rse-patient-voice-workspace', false);
        $response->assertSee('data-rse-pv-tab="content"', false);
        $response->assertSee('data-rse-pv-tab="feedback"', false);
        $response->assertSee('data-rse-pv-tab="questionnaires"', false);
        $response->assertSee('data-rse-pv-tab="dynamic_forms"', false);
        $response->assertSee('data-rse-pv-tab="crm_leads"', false);
        $response->assertSee('FB-20261128-SECRET01');
        $response->assertSee('Survei Unit Rawat Jalan');
        $response->assertSee('LD-20261205-DASH01');
        $response->assertSee('Paket MCU Jantung Dashboard');
        $response->assertDontSee('fi-wi-account', false);
        $response->assertDontSee('(tanpa PII)');

        // Nol PII pasien di Dashboard.
        $response->assertDontSee('Pelapor Rahasia KPI');
        $response->assertDontSee('Pasien Rahasia KPI');
        $response->assertDontSee('081234567890');
        $response->assertDontSee('Catatan Internal Rahasia KPI');
        $response->assertDontSee('Prospek Rahasia KPI');
        $response->assertDontSee('081299990001');
        $response->assertDontSee('prospek.rahasia@example.test');
        $response->assertDontSee('Pesan Prospek Rahasia KPI');
        $response->assertDontSee('Catatan Prospek Rahasia KPI');

        // Verifikasi dual-locale EN pada Dashboard.
        app()->forgetScopedInstances();
        $enResponse = $this->withSession([SetAdminPanelLocale::SESSION_KEY => 'en'])
            ->get('/admin')
            ->assertOk();
        $enResponse->assertSee('Published Content');
        $enResponse->assertSee('Work Overview');
        $enResponse->assertSee('Content &amp; Drafts', false);
        $enResponse->assertSee('Custom Forms');
        $enResponse->assertSee('Patient Inquiries');

        Livewire::test(DashboardKpiOverviewWidget::class)->assertOk();
        Livewire::test(PatientVoiceWorkspaceWidget::class)
            ->assertOk()
            ->assertDontSee('Pasien Rahasia KPI');
    }
}
