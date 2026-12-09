<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\DynamicFormMode;
use App\Enums\DynamicFormStatus;
use App\Filament\Pages\Dashboard;
use App\Filament\Resources\Doctors\DoctorResource;
use App\Filament\Widgets\DashboardActionStripWidget;
use App\Filament\Widgets\DashboardKpiOverviewWidget;
use App\Filament\Widgets\DashboardRecentActivityWidget;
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
        DashboardKpiService::invalidateCache();
    }

    public function test_dashboard_kpi_service_computes_accurate_counts_action_strip_and_recent_activity(): void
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
            'specializations' => [
                ['name' => ['id' => 'Endokrinologi', 'en' => 'Endocrinology']],
            ],
            'education' => [
                ['degree' => null, 'institution' => ['id' => 'Pendidikan ID', 'en' => 'Education EN'], 'year' => null],
            ],
            'certifications' => null,
        ]);
        Doctor::create([
            'paramedic_code' => 'KPI-DOC-002',
            'name' => 'dr. KPI Belum Lengkap',
            'specialty_code' => 'KSM01',
            'specialty_name' => 'Penyakit Dalam',
            'service_unit_name' => 'Poliklinik Penyakit Dalam',
            'is_active' => true,
            'bio' => null,
            'specializations' => null,
            'education' => null,
            'certifications' => null,
        ]);

        CrmLead::create([
            'lead_code' => 'LD-20261205-STRIP1',
            'full_name' => 'Prospek Strip',
            'phone_number' => '081233334444',
            'message' => 'Permintaan informasi promo kesehatan.',
            'source_type' => 'promotion',
            'status' => 'new',
            'submitted_at' => now(),
        ]);

        DB::table('failed_jobs')->insert([
            'uuid' => (string) Str::uuid(),
            'connection' => 'database',
            'queue' => 'default',
            'payload' => json_encode(['displayName' => 'App\\Jobs\\SendCacheInvalidationWebhookJob']),
            'exception' => "RuntimeException: Connection refused\n#0 stacktrace",
            'failed_at' => now(),
        ]);

        DashboardKpiService::invalidateCache();
        $this->actingAs($this->superAdmin);

        $service = app(DashboardKpiService::class);
        $cards = collect($service->buildForUser($this->superAdmin))->keyBy('key');

        $this->assertSame(['content_overview', 'promotions', 'doctors', 'system_health'], $cards->keys()->all());
        $this->assertSame('4', $cards['content_overview']['value']);
        $this->assertStringContainsString('2 draf', $cards['content_overview']['secondary']);
        $this->assertStringContainsString('filters%5Bis_published%5D%5Bvalue%5D=0', $cards['content_overview']['url']);

        $this->assertSame('2', $cards['promotions']['value']);
        $this->assertStringContainsString('expiring_soon', $cards['promotions']['url']);

        $this->assertSame('50%', $cards['doctors']['value']);
        $this->assertSame(50, $cards['doctors']['progress_percent']);
        $this->assertStringContainsString('profile_status', $cards['doctors']['url']);
        $this->assertSame('1', DoctorResource::getNavigationBadge());
        $this->assertSame('warning', DoctorResource::getNavigationBadgeColor());

        $this->assertStringContainsString('1 Gagal', $cards['system_health']['value']);
        $this->assertSame('danger', $cards['system_health']['status_dot']);
        $this->assertStringContainsString('/admin/system-monitor', $cards['system_health']['url']);

        // Action strip highlights incomplete doctors (warning), new leads (info), and failed queue (danger).
        $actionStrip = collect($service->buildActionStripForUser($this->superAdmin))->keyBy('key');
        $this->assertSame(['incomplete_doctors', 'new_leads', 'simrs_queue'], $actionStrip->keys()->all());
        $this->assertSame('warning', $actionStrip['incomplete_doctors']['tone']);
        $this->assertSame('info', $actionStrip['new_leads']['tone']);
        $this->assertSame('danger', $actionStrip['simrs_queue']['tone']);

        // Recent activity returns latest content items without patient PII.
        $recent = $service->buildRecentActivityForUser($this->superAdmin, 5);
        $this->assertCount(5, $recent);
        $this->assertArrayHasKey('status_key', $recent[0]);

        // Editorial workspace keeps backward-compatible method prioritizing drafts first.
        $editorial = $service->buildEditorialWorkspaceForUser($this->superAdmin);
        $this->assertNotNull($editorial);
        $this->assertSame(4, $editorial['total_published']);
        $this->assertSame(2, $editorial['total_draft']);
        $this->assertTrue($editorial['recent_items'][0]['is_draft']);
    }

    public function test_action_strip_normal_zero_states_render_in_success_tone_and_refresh_invalidates_cache(): void
    {
        $this->actingAs($this->superAdmin);
        $service = app(DashboardKpiService::class);

        $actionStrip = collect($service->buildActionStripForUser($this->superAdmin))->keyBy('key');
        $this->assertSame('success', $actionStrip['incomplete_doctors']['tone']);
        $this->assertSame('success', $actionStrip['new_leads']['tone']);
        $this->assertSame('success', $actionStrip['simrs_queue']['tone']);

        // Zero active promotions shows inline "Buat Promosi" CTA pointing to create URL.
        $cards = collect($service->buildForUser($this->superAdmin))->keyBy('key');
        $this->assertSame('0', $cards['promotions']['value']);
        $this->assertSame('Buat Promosi', $cards['promotions']['inline_cta_label']);
        $this->assertStringContainsString('/admin/promotions/create', (string) $cards['promotions']['inline_cta_url']);

        $versionBefore = DashboardKpiService::currentCacheVersion();
        Livewire::test(Dashboard::class)
            ->call('refreshDashboard')
            ->assertDispatched('rse-dashboard-refresh');
        $this->assertNotSame($versionBefore, DashboardKpiService::currentCacheVersion());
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

    public function test_dashboard_strictly_hides_system_health_and_unpermitted_widgets_from_non_it_roles(): void
    {
        $this->actingAs($this->marketing);
        $marketingCards = collect(app(DashboardKpiService::class)->buildForUser($this->marketing))->keyBy('key');
        $this->assertFalse($marketingCards->has('system_health'));
        $this->assertSame(['content_overview', 'promotions', 'doctors'], $marketingCards->keys()->all());

        // Non-super_admin Recent Activity "Lihat semua" opens a modal instead of linking to /admin/audit-logs.
        Livewire::test(DashboardRecentActivityWidget::class)
            ->assertOk()
            ->assertDontSee('/admin/audit-logs')
            ->call('openAllActivityModal')
            ->assertSet('showAllModal', true)
            ->assertSee('data-rse-recent-activity-modal', false)
            ->call('closeAllActivityModal')
            ->assertSet('showAllModal', false);

        // Pure editorial role (Article & Doctor only, no Feedback/Questionnaires/DynamicForm/CrmLead/SystemMonitor).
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

        $createOptions = app(DashboardKpiService::class)->buildCreateContentOptionsForUser($editor);
        $this->assertSame(['articles'], array_column($createOptions, 'key'));

        $response = $this->get('/admin')->assertOk();
        $response->assertSee('data-rse-action-strip', false);
        $response->assertSee('data-rse-dashboard-kpi-strip', false);
        $response->assertSee('data-rse-recent-activity', false);
        $response->assertSee('data-rse-patient-voice-workspace', false);
        $response->assertSee('Konten &amp; Draf', false);
        $response->assertSee('data-rse-content-row="articles"', false);
        $response->assertDontSee('data-rse-content-row="news"', false);
        $response->assertDontSee('role="tablist"', false);
        $response->assertDontSee('SIMRS');
        $response->assertDontSee('Kritik &amp; Saran', false);
        $response->assertDontSee('data-rse-pv-tab="crm_leads"', false);
        $response->assertDontSee('Prospek Pasien');
        $response->assertDontSee('(tanpa PII)');
        $response->assertSee('Belum ada data');

        // Bare role without any permissions does not render widgets.
        $bareRole = Role::findOrCreate('bare_role', 'web');
        $bareUser = User::factory()->create(['must_change_password' => false]);
        $bareUser->assignRole($bareRole);

        $this->flushSession();
        app()->forgetScopedInstances();
        $this->actingAs($bareUser);

        $this->assertFalse(DashboardActionStripWidget::canView());
        $this->assertFalse(DashboardKpiOverviewWidget::canView());
        $this->assertFalse(DashboardRecentActivityWidget::canView());
        $this->assertFalse(PatientVoiceWorkspaceWidget::canView());
    }

    public function test_dashboard_renders_livewire_tabs_without_pii_across_id_and_en(): void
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

        DashboardKpiService::invalidateCache();
        $this->actingAs($this->superAdmin);

        $response = $this->get('/admin')->assertOk();
        $response->assertSee('data-rse-dashboard-root', false);
        $response->assertSee('data-rse-action-strip', false);
        $response->assertSee('data-rse-dashboard-kpi-strip', false);
        $response->assertSee('data-rse-recent-activity', false);
        $response->assertSee('data-rse-patient-voice-workspace', false);
        $response->assertSee('data-rse-pv-tab="content"', false);
        $response->assertSee('data-rse-pv-tab="feedback"', false);
        $response->assertSee('data-rse-pv-tab="questionnaires"', false);
        $response->assertSee('data-rse-pv-tab="dynamic_forms"', false);
        $response->assertSee('data-rse-pv-tab="crm_leads"', false);
        $response->assertSee('/admin/audit-logs', false);
        $response->assertDontSee('fi-wi-account', false);
        $response->assertDontSee('(tanpa PII)');

        // Zero patient PII on initial load.
        foreach ([
            'Pelapor Rahasia KPI',
            'Pasien Rahasia KPI',
            '081234567890',
            'Catatan Internal Rahasia KPI',
            'Prospek Rahasia KPI',
            '081299990001',
            'prospek.rahasia@example.test',
            'Pesan Prospek Rahasia KPI',
            'Catatan Prospek Rahasia KPI',
        ] as $secretPii) {
            $response->assertDontSee($secretPii);
        }

        // Verify Livewire tab switching without reload & zero PII across every tab.
        Livewire::test(PatientVoiceWorkspaceWidget::class)
            ->assertOk()
            ->assertSee('data-rse-pv-panel="content"', false)
            ->call('setActiveTab', 'feedback')
            ->assertSee('FB-20261128-SECRET01')
            ->assertDontSee('Pelapor Rahasia KPI')
            ->assertDontSee('Pasien Rahasia KPI')
            ->assertDontSee('081234567890')
            ->assertDontSee('Catatan Internal Rahasia KPI')
            ->call('setActiveTab', 'questionnaires')
            ->assertSee('data-rse-pv-panel="questionnaires"', false)
            ->call('setActiveUnit', 'rawat-jalan')
            ->assertSet('activeUnit', 'rawat-jalan')
            ->call('setActiveTab', 'dynamic_forms')
            ->assertSee('Survei Unit Rawat Jalan')
            ->call('setActiveTab', 'crm_leads')
            ->assertSee('LD-20261205-DASH01')
            ->assertSee('Paket MCU Jantung Dashboard')
            ->assertDontSee('Prospek Rahasia KPI')
            ->assertDontSee('081299990001')
            ->assertDontSee('prospek.rahasia@example.test')
            ->assertDontSee('Pesan Prospek Rahasia KPI')
            ->assertDontSee('Catatan Prospek Rahasia KPI');

        // Verify dual-locale EN on Dashboard.
        app()->forgetScopedInstances();
        $enResponse = $this->withSession([SetAdminPanelLocale::SESSION_KEY => 'en'])
            ->get('/admin')
            ->assertOk();
        $enResponse->assertSee('Published Content');
        $enResponse->assertSee('Recent Activity');
        $enResponse->assertSee('Work Overview');
        $enResponse->assertSee('Content &amp; Drafts', false);
        $enResponse->assertSee('Custom Forms');
        $enResponse->assertSee('Patient Inquiries');

        Livewire::test(DashboardActionStripWidget::class)
            ->assertOk()
            ->assertSee('wire:poll.60s.visible="$refresh"', false);
        Livewire::test(DashboardKpiOverviewWidget::class)
            ->assertOk()
            ->assertSee('wire:poll.60s.visible="$refresh"', false);
        Livewire::test(DashboardRecentActivityWidget::class)
            ->assertOk()
            ->assertSee('wire:poll.60s.visible="$refresh"', false);
        Livewire::test(PatientVoiceWorkspaceWidget::class)
            ->assertOk()
            ->assertSee('wire:poll.60s.visible="$refresh"', false);

        // Disabling config('dashboard.polling_interval') omits wire:poll cleanly without breaking widgets.
        config(['dashboard.polling_interval' => '']);
        Livewire::test(DashboardActionStripWidget::class)->assertOk()->assertDontSee('wire:poll.', false);
        Livewire::test(DashboardKpiOverviewWidget::class)->assertOk()->assertDontSee('wire:poll.', false);
        Livewire::test(DashboardRecentActivityWidget::class)->assertOk()->assertDontSee('wire:poll.', false);
        Livewire::test(PatientVoiceWorkspaceWidget::class)->assertOk()->assertDontSee('wire:poll.', false);
    }
}
