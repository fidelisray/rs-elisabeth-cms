<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Resources\Questionnaires\QuestionnaireResource;
use App\Filament\Widgets\DashboardQuestionnaireSatisfactionChartWidget;
use App\Filament\Widgets\QuestionnaireSatisfactionChartWidget;
use App\Http\Middleware\SetAdminPanelLocale;
use App\Models\QuestionnaireResponse;
use App\Models\Role;
use App\Models\User;
use App\Services\QuestionnaireAnalyticsService;
use App\Support\QuestionnaireDefinition;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\Concerns\SeedsTestRolesAndUsers;
use Tests\TestCase;

class QuestionnaireSatisfactionAnalyticsTest extends TestCase
{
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
        }

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_questionnaire_api_and_model_precompute_answer_counts_and_invalidate_cache_instantly(): void
    {
        config([
            'cms_api.clients.TESTING-APP' => 'TESTING-SECRET-12345',
            'cms_api.tolerance_minutes' => 5,
        ]);

        $versionBefore = QuestionnaireAnalyticsService::currentCacheVersion();

        // Buat 15 jawaban IGD: 12 positif, 3 negatif -> 80%.
        $ratings = [];
        $idx = 0;
        foreach (QuestionnaireDefinition::QUESTIONS['igd'] as $code => $scaleKey) {
            $ratings[$code] = $idx < 12
                ? QuestionnaireDefinition::SCALES[$scaleKey][3]
                : QuestionnaireDefinition::SCALES[$scaleKey][0];
            $idx++;
        }

        $payload = json_encode([
            'demographics' => [
                'age_group' => '15 - 64 tahun',
                'gender' => 'Perempuan',
                'payment_method' => 'BPJS Kesehatan',
            ],
            'ratings' => $ratings,
            'suggestions' => 'SARAN-PRIBADI-TIDAK-BOLEH-DI-GRAFIK',
            'locale' => 'id',
            'source' => 'qr_barcode',
        ], JSON_THROW_ON_ERROR);

        $timestamp = (string) time();
        $signature = base64_encode(hash_hmac('sha256', $timestamp.'TESTING-APP'.$payload, 'TESTING-SECRET-12345', true));

        $response = $this->call(
            'POST',
            '/api/v1/cms/questionnaires/igd',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_ACCEPT_LANGUAGE' => 'id',
                'HTTP_X_CONS_ID' => 'TESTING-APP',
                'HTTP_X_TIMESTAMP' => $timestamp,
                'HTTP_X_SIGNATURE' => $signature,
            ],
            $payload,
        );

        $response->assertCreated()->assertJsonPath('success', true);

        $record = QuestionnaireResponse::query()->latest('id')->firstOrFail();
        $this->assertSame(12, $record->positive_answers_count);
        $this->assertSame(15, $record->total_answers_count);
        $this->assertNotSame($versionBefore, QuestionnaireAnalyticsService::currentCacheVersion());
    }

    public function test_analytics_service_computes_accurate_day_week_month_year_series_with_null_empty_buckets(): void
    {
        $now = Carbon::parse('2026-11-30 14:00:00', 'Asia/Jakarta');

        // Hari ini (Senin 30 Nov 2026): Rawat Jalan 100% (2/2 positif) dan IGD 50% (1/2 positif).
        QuestionnaireResponse::factory()->create([
            'questionnaire_type' => 'rawat-jalan',
            'ratings' => ['q1' => 'Sangat Puas', 'q2' => 'Puas'],
            'submitted_at' => $now->copy()->subHours(2),
        ]);
        QuestionnaireResponse::factory()->create([
            'questionnaire_type' => 'igd',
            'ratings' => ['q1' => 'Puas', 'q2' => 'Tidak Puas'],
            'submitted_at' => $now->copy()->subHour(),
        ]);

        // Kemarin (Minggu 29 Nov 2026 -> termasuk pekan ISO sebelumnya mulai Senin 23 Nov 2026): Rawat Inap 0% (0/2).
        QuestionnaireResponse::factory()->create([
            'questionnaire_type' => 'rawat-inap',
            'ratings' => ['q1' => 'Tidak Puas', 'q2' => 'Sangat Tidak Puas'],
            'submitted_at' => Carbon::parse('2026-11-29 18:00:00', 'Asia/Jakarta'),
        ]);

        // Bulan lalu (Okt 2026) dan tahun lalu (2025).
        QuestionnaireResponse::factory()->create([
            'questionnaire_type' => 'rawat-jalan',
            'ratings' => ['q1' => 'Puas', 'q2' => 'Tidak Puas'],
            'submitted_at' => Carbon::parse('2026-10-15 10:00:00', 'Asia/Jakarta'),
        ]);
        QuestionnaireResponse::factory()->create([
            'questionnaire_type' => 'rawat-jalan',
            'ratings' => ['q1' => 'Sangat Puas', 'q2' => 'Sangat Puas'],
            'submitted_at' => Carbon::parse('2025-06-10 09:00:00', 'Asia/Jakarta'),
        ]);

        // Baris soft-deleted tidak boleh ikut dihitung.
        $deleted = QuestionnaireResponse::factory()->create([
            'questionnaire_type' => 'igd',
            'ratings' => ['q1' => 'Tidak Puas', 'q2' => 'Tidak Puas'],
            'submitted_at' => $now->copy()->subMinutes(10),
        ]);
        $deleted->delete();

        $service = app(QuestionnaireAnalyticsService::class);

        // 1. Mode Hari (dashboard = 14 hari vs resource = 30 hari).
        $dayDash = $service->buildTrend('day', 'all', 'dashboard', $now);
        $this->assertCount(14, $dayDash['labels']);
        $this->assertSame(3, $dayDash['summary']['total_responses']);
        $this->assertSame(100, $dayDash['series']['rawat-jalan']['percentages'][13]);
        $this->assertSame(1, $dayDash['series']['rawat-jalan']['counts'][13]);
        $this->assertSame(50, $dayDash['series']['igd']['percentages'][13]);
        $this->assertSame(0, $dayDash['series']['rawat-inap']['percentages'][12]);
        // Bucket tanpa respons wajib null (bukan 0%).
        $this->assertNull($dayDash['series']['rawat-jalan']['percentages'][0]);
        $this->assertSame(0, $dayDash['series']['rawat-jalan']['counts'][0]);

        $dayRes = $service->buildTrend('day', 'rawat-jalan', 'resource', $now);
        $this->assertCount(30, $dayRes['labels']);
        $this->assertSame(['rawat-jalan'], array_keys($dayRes['series']));

        // 2. Mode Minggu (12 minggu, awal pekan Senin -> 29 Nov masuk pekan 2026-11-23, 30 Nov masuk pekan 2026-11-30).
        $weekTrend = $service->buildTrend('week', 'all', 'resource', $now);
        $this->assertCount(12, $weekTrend['labels']);
        $this->assertSame('2026-11-23', $weekTrend['bucket_keys'][10]);
        $this->assertSame('2026-11-30', $weekTrend['bucket_keys'][11]);
        $this->assertSame(1, $weekTrend['series']['rawat-inap']['counts'][10]);
        $this->assertSame(1, $weekTrend['series']['rawat-jalan']['counts'][11]);

        // 3. Mode Bulan (12 bulan).
        $monthTrend = $service->buildTrend('month', 'rawat-jalan', 'resource', $now);
        $this->assertCount(12, $monthTrend['labels']);
        $this->assertSame('2026-10', $monthTrend['bucket_keys'][10]);
        $this->assertSame('2026-11', $monthTrend['bucket_keys'][11]);
        $this->assertSame(50, $monthTrend['series']['rawat-jalan']['percentages'][10]);
        $this->assertSame(100, $monthTrend['series']['rawat-jalan']['percentages'][11]);

        // 4. Mode Tahun (5 tahun).
        $yearTrend = $service->buildTrend('year', 'rawat-jalan', 'resource', $now);
        $this->assertCount(5, $yearTrend['labels']);
        $this->assertSame(['2022', '2023', '2024', '2025', '2026'], $yearTrend['bucket_keys']);
        $this->assertSame(100, $yearTrend['series']['rawat-jalan']['percentages'][3]);
        $this->assertSame(75, $yearTrend['series']['rawat-jalan']['percentages'][4]);
        $this->assertNull($yearTrend['series']['rawat-jalan']['percentages'][0]);
    }

    public function test_dormant_quality_target_is_hidden_by_default_and_activates_via_config(): void
    {
        QuestionnaireResponse::factory()->create([
            'questionnaire_type' => 'rawat-jalan',
            'ratings' => ['q1' => 'Sangat Puas', 'q2' => 'Puas'],
            'submitted_at' => now('Asia/Jakarta'),
        ]);

        $this->actingAs($this->superAdmin);

        // Default: dormant (null), tidak ada garis referensi Target Mutu di dataset.
        config(['questionnaire_analytics.target_satisfaction_percent' => null]);
        $defaultTrend = app(QuestionnaireAnalyticsService::class)->buildTrend('day', 'all', 'dashboard', null, true);
        $this->assertNull($defaultTrend['target_percent']);

        $widgetDefault = Livewire::test(DashboardQuestionnaireSatisfactionChartWidget::class);
        $widgetDefault->assertOk()->assertDontSee('Target Mutu');

        // Aktifkan via config/.env -> garis referensi Target Mutu (80%) otomatis hadir.
        config(['questionnaire_analytics.target_satisfaction_percent' => 80]);
        $enabledTrend = app(QuestionnaireAnalyticsService::class)->buildTrend('day', 'all', 'dashboard', null, true);
        $this->assertSame(80, $enabledTrend['target_percent']);

        $widgetEnabled = Livewire::test(DashboardQuestionnaireSatisfactionChartWidget::class);
        $widgetEnabled->assertOk()->assertSee('Target Mutu (80%)');
    }

    public function test_live_chart_widgets_enforce_strict_rbac_adaptive_combo_mode_zero_pii_and_dual_locale(): void
    {
        QuestionnaireResponse::factory()->create([
            'questionnaire_type' => 'rawat-jalan',
            'ratings' => ['q1' => 'Sangat Puas', 'q2' => 'Puas'],
            'suggestions' => 'SARAN-RAHASIA-PASIEN-TIDAK-BOLEH-BOCOR',
            'submitted_at' => now('Asia/Jakarta'),
        ]);

        // 1. Super Admin melihat grafik di Dasbor (/admin) dan halaman Kuesioner Kepuasan.
        $this->actingAs($this->superAdmin);
        $dashRes = $this->get('/admin')->assertOk();
        $dashRes->assertSee('data-rse-satisfaction-chart="dashboard"', false);
        $dashRes->assertSee('wire:poll.60s.visible="updateChartData"', false);
        $dashRes->assertSee('Tren Kepuasan Pasien');

        $listRes = $this->get(QuestionnaireResource::getUrl('index'))->assertOk();
        $listRes->assertSee('data-rse-satisfaction-chart="resource"', false);
        $listRes->assertSee('wire:poll.30s.visible="updateChartData"', false);
        $listRes->assertSee('Analitik Tren Kepuasan Pasien');

        // Kedua widget grafik tidak pernah memuat kolom teks bebas/saran responden (nol PII)
        // dan versi Dasbor mendukung filter unit layanan serta modal Kode QR Survei.
        config(['web_frontend.public_url' => 'https://rs-elisabeth.test']);
        Livewire::test(DashboardQuestionnaireSatisfactionChartWidget::class)
            ->assertOk()
            ->assertDontSee('SARAN-RAHASIA-PASIEN-TIDAK-BOLEH-BOCOR')
            ->call('setUnit', 'rawat-jalan')
            ->assertSet('unit', 'rawat-jalan')
            ->call('openQrModal')
            ->assertSet('showQrModal', true)
            ->assertSee('data-rse-survey-qr-modal', false)
            ->assertSee('https://rs-elisabeth.test/kuesioner/rawat-jalan?source=qr_barcode')
            ->call('selectQrUnit', 'igd')
            ->assertSet('qrUnit', 'igd')
            ->assertSee('https://rs-elisabeth.test/kuesioner/igd?source=qr_barcode')
            ->call('closeQrModal')
            ->assertSet('showQrModal', false);

        // Uji interaksi Livewire pada widget halaman Kuesioner: ganti periode, ganti unit ke mode combo dual-axis, & Segarkan.
        Livewire::test(QuestionnaireSatisfactionChartWidget::class)
            ->assertDontSee('SARAN-RAHASIA-PASIEN-TIDAK-BOLEH-BOCOR')
            ->assertSet('period', 'day')
            ->assertSet('unit', 'all')
            ->call('setPeriod', 'week')
            ->assertSet('period', 'week')
            ->call('setPeriod', 'month')
            ->assertSet('period', 'month')
            ->call('setPeriod', 'year')
            ->assertSet('period', 'year')
            ->call('setUnit', 'rawat-jalan')
            ->assertSet('unit', 'rawat-jalan')
            ->assertSee('Volume Responden')
            ->call('refreshNow')
            ->assertOk();

        // Uji locale EN pada Dasbor.
        app()->forgetScopedInstances();
        $enDash = $this->withSession([SetAdminPanelLocale::SESSION_KEY => 'en'])
            ->get('/admin')
            ->assertOk();
        $enDash->assertSee('Patient Satisfaction Trend');
        $enDash->assertSee('data-rse-chart-unit="all"', false);

        // 2. Role konten murni TANPA ViewAny:QuestionnaireResponse tidak melihat widget grafik di Dasbor & ditolak 403 di Kuesioner.
        $editorialRole = Role::findOrCreate('editorial_no_survey', 'web');
        $editorialRole->syncPermissions(['ViewAny:Article', 'View:Article']);
        $editor = User::factory()->create(['must_change_password' => false]);
        $editor->assignRole($editorialRole);

        $this->flushSession();
        app()->forgetScopedInstances();
        $this->actingAs($editor);

        $this->assertFalse(DashboardQuestionnaireSatisfactionChartWidget::canView());
        $this->assertFalse(QuestionnaireSatisfactionChartWidget::canView());

        $editorDash = $this->get('/admin')->assertOk();
        $editorDash->assertDontSee('data-rse-satisfaction-chart', false);
        $editorDash->assertDontSee('Tren Kepuasan Pasien');
        $this->get(QuestionnaireResource::getUrl('index'))->assertForbidden();
    }
}
