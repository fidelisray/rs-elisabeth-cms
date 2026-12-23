<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Resources\Questionnaires\Pages\ListQuestionnaires;
use App\Filament\Resources\Questionnaires\QuestionnaireResource;
use App\Filament\Widgets\DashboardQuestionnaireSatisfactionChartWidget;
use App\Filament\Widgets\QuestionnaireCategoryChartWidget;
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
        $listRes->assertSee('data-rse-category-chart', false);
        $listRes->assertSee('wire:poll.30s.visible="updateChartData"', false);
        $listRes->assertSee('Analitik Tren Kepuasan Pasien');
        $listRes->assertSee('Respons per Kategori Pertanyaan');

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
        $this->assertFalse(QuestionnaireCategoryChartWidget::canView());

        $editorDash = $this->get('/admin')->assertOk();
        $editorDash->assertDontSee('data-rse-satisfaction-chart', false);
        $editorDash->assertDontSee('Tren Kepuasan Pasien');
        $this->get(QuestionnaireResource::getUrl('index'))->assertForbidden();
    }

    public function test_category_breakdown_aggregates_13_dimensions_with_likert_sorting_and_livewire_sync(): void
    {
        $now = Carbon::parse('2026-11-30 14:00:00', 'Asia/Jakarta');

        // Rawat Jalan: Fasilitas 100% (4.00), Tenaga Medis 33% (1 positif + 2 negatif), Staf Pendukung 100%, Pengalaman 100%.
        $rjRatings = [];
        foreach (QuestionnaireDefinition::QUESTIONS['rawat-jalan'] as $code => $scaleKey) {
            $rjRatings[$code] = QuestionnaireDefinition::SCALES[$scaleKey][3]; // Skor 4
        }
        $rjRatings['doctor_schedule_punctuality'] = 'Sangat Tidak Puas'; // Skor 1
        $rjRatings['doctor_explanation'] = 'Tidak Puas'; // Skor 2

        QuestionnaireResponse::factory()->create([
            'questionnaire_type' => 'rawat-jalan',
            'ratings' => $rjRatings,
            'suggestions' => 'SARAN-PRIBADI-KATEGORI-NO-LEAK',
            'submitted_at' => $now->copy()->subHours(2),
        ]);

        // IGD: Kecepatan respon 25% (1 dari 4 positif), dimensi lain 100%.
        $igdRatings = [];
        foreach (QuestionnaireDefinition::QUESTIONS['igd'] as $code => $scaleKey) {
            $igdRatings[$code] = QuestionnaireDefinition::SCALES[$scaleKey][3];
        }
        $igdRatings['triage_efficiency'] = 'Sangat Tidak Puas';
        $igdRatings['post_triage_care_speed'] = 'Sangat Tidak Puas';
        $igdRatings['waiting_time_acceptable'] = 'Sangat Tidak Setuju';

        QuestionnaireResponse::factory()->create([
            'questionnaire_type' => 'igd',
            'ratings' => $igdRatings,
            'suggestions' => 'SARAN-IGD-NO-LEAK',
            'submitted_at' => $now->copy()->subHour(),
        ]);

        // Baris soft-deleted harus diabaikan.
        $deleted = QuestionnaireResponse::factory()->create([
            'questionnaire_type' => 'rawat-inap',
            'ratings' => ['room_bed_comfort' => 'Sangat Puas'],
            'submitted_at' => $now->copy()->subMinutes(15),
        ]);
        $deleted->delete();

        $service = app(QuestionnaireAnalyticsService::class);

        // 1. Mode Semua Layanan (13 dimensi, awalan unit, Rawat Inap tetap null bukan 0%).
        $allDefault = $service->buildCategoryBreakdown('day', 'all', 'resource', 'default', $now);
        $this->assertCount(13, $allDefault['categories']);
        $this->assertSame(2, $allDefault['summary']['total_responses']);
        $this->assertStringStartsWith('[Rawat Jalan] ', $allDefault['categories'][0]['chart_label']);

        $medicalStaff = collect($allDefault['categories'])->firstWhere('composite_key', 'rawat-jalan:care_quality');
        $this->assertSame(33, $medicalStaff['positive_percent']);
        $this->assertSame(2.33, $medicalStaff['average_score']);
        $this->assertSame('2,33', $medicalStaff['average_label']);

        $ranapRoom = collect($allDefault['categories'])->firstWhere('composite_key', 'rawat-inap:comfort_facilities');
        $this->assertNull($ranapRoom['positive_percent']);
        $this->assertSame('-', $ranapRoom['average_label']);

        // 2. Mode Urutan Skor Terendah menempatkan IGD Kecepatan respon (25%) pertama & kategori null di bagian akhir.
        $allLowest = $service->buildCategoryBreakdown('day', 'all', 'resource', 'lowest_first', $now);
        $this->assertSame('igd:response_speed', $allLowest['categories'][0]['composite_key']);
        $this->assertSame(25, $allLowest['categories'][0]['positive_percent']);
        $this->assertNull($allLowest['categories'][12]['positive_percent']);

        // 3. Mode 1 unit menghilangkan awalan [Rawat Jalan] dan hanya menampilkan 4 dimensi Rawat Jalan.
        $rjOnly = $service->buildCategoryBreakdown('day', 'rawat-jalan', 'resource', 'default', $now);
        $this->assertCount(4, $rjOnly['categories']);
        $this->assertStringNotContainsString('[Rawat Jalan]', $rjOnly['categories'][0]['chart_label']);

        // 4. Verifikasi Livewire event dispatch dari grafik Tren & sinkronisasi ke grafik Kategori (0 PII).
        $this->actingAs($this->superAdmin);
        Livewire::test(QuestionnaireSatisfactionChartWidget::class)
            ->call('setPeriod', 'month')
            ->assertDispatched('rse-questionnaire-analytics-filter-changed', period: 'month', unit: 'all')
            ->call('setUnit', 'igd')
            ->assertDispatched('rse-questionnaire-analytics-filter-changed', period: 'month', unit: 'igd')
            ->call('refreshNow')
            ->assertDispatched('rse-questionnaire-analytics-refresh');

        Livewire::test(QuestionnaireCategoryChartWidget::class)
            ->assertOk()
            ->assertDontSee('SARAN-PRIBADI-KATEGORI-NO-LEAK')
            ->assertDontSee('SARAN-IGD-NO-LEAK')
            ->call('syncFromTrendFilters', 'month', 'igd')
            ->assertSet('period', 'month')
            ->assertSet('unit', 'igd')
            ->call('setUnit', 'all')
            ->assertSet('unit', 'all')
            ->call('setSortOrder', 'lowest_first')
            ->assertSet('sortOrder', 'lowest_first')
            ->call('refreshNow')
            ->assertOk();
    }

    public function test_period_breakdown_handles_day_week_month_year_calendar_filters_and_dimension_filter(): void
    {
        $now = Carbon::parse('2026-12-14 12:30:00', 'Asia/Jakarta');

        // 1. Normalisasi jendela Hari (0/0 -> 7 hari, 8m/3b -> cap 90 hari).
        $this->assertSame(['weeks' => 1, 'months' => 0, 'total_days' => 7], QuestionnaireAnalyticsService::normalizeDayWindow(0, 0));
        $this->assertSame(['weeks' => 8, 'months' => 3, 'total_days' => 90], QuestionnaireAnalyticsService::normalizeDayWindow(8, 3));
        $this->assertSame(['weeks' => 0, 'months' => 1, 'total_days' => 30], QuestionnaireAnalyticsService::normalizeDayWindow(0, 1));

        // 2. Seed data pada beberapa pekan di Okt-Des 2026 + tahun 2025.
        $rjHigh = [];
        foreach (QuestionnaireDefinition::QUESTIONS['rawat-jalan'] as $code => $scaleKey) {
            $rjHigh[$code] = QuestionnaireDefinition::SCALES[$scaleKey][3]; // 100% (Skor 4)
        }
        $rjLowCare = $rjHigh;
        $rjLowCare['doctor_schedule_punctuality'] = 'Sangat Tidak Puas'; // Skor 1
        $rjLowCare['doctor_explanation'] = 'Tidak Puas'; // Skor 2
        $rjLowCare['nurse_responsiveness'] = 'Tidak Puas'; // Skor 2 (0% untuk care_quality)

        // Okt M4 (19 - 25 Okt 2026): Rawat Jalan 100%
        QuestionnaireResponse::factory()->create([
            'questionnaire_type' => 'rawat-jalan',
            'ratings' => $rjHigh,
            'suggestions' => 'SARAN-PERIODE-TIDAK-BOLEH-BOCOR',
            'submitted_at' => Carbon::parse('2026-10-21 10:00:00', 'Asia/Jakarta'),
        ]);

        // Nov M3 (9 - 15 Nov 2026): Rawat Jalan care_quality 0%, total 8/11 = 73% (< 80% target)
        QuestionnaireResponse::factory()->create([
            'questionnaire_type' => 'rawat-jalan',
            'ratings' => $rjLowCare,
            'suggestions' => 'SARAN-NOV-M3-RAHASIA',
            'submitted_at' => Carbon::parse('2026-11-11 09:00:00', 'Asia/Jakarta'),
        ]);

        // Tahun 2025 (untuk verifikasi 5 tahun terakhir)
        QuestionnaireResponse::factory()->create([
            'questionnaire_type' => 'igd',
            'ratings' => ['speed_triage_arrival' => 'Sangat Puas'],
            'submitted_at' => Carbon::parse('2025-05-10 08:00:00', 'Asia/Jakarta'),
        ]);

        $service = app(QuestionnaireAnalyticsService::class);

        // 3. Filter Minggu: Okt-Des 2026 -> 5 (Okt) + 6 (Nov) + 5 (Des) = 16 pekan Senin-Minggu.
        $weekMulti = $service->buildPeriodBreakdown(
            period: 'week',
            unit: 'all',
            dimension: 'all',
            calendarOptions: ['week_year' => 2026, 'week_start_month' => 10, 'week_end_month' => 12],
            referenceNow: $now,
        );
        $this->assertSame('combined', $weekMulti['bar_mode']);
        $this->assertCount(16, $weekMulti['buckets']);
        $this->assertCount(3, $weekMulti['month_groups']);
        $this->assertSame('Okt - Des 2026', $weekMulti['summary']['period_label']);
        $this->assertSame('1 - 4 Okt 2026', $weekMulti['buckets'][0]['range_label']);
        $this->assertSame('19 - 25 Okt 2026', $weekMulti['buckets'][3]['range_label']);
        $this->assertSame('1 Nov 2026', $weekMulti['buckets'][5]['range_label']);
        $this->assertSame('9 - 15 Nov 2026', $weekMulti['buckets'][7]['range_label']);
        $this->assertSame('30 Nov 2026', $weekMulti['buckets'][10]['range_label']);
        $this->assertSame('1 - 6 Des 2026', $weekMulti['buckets'][11]['range_label']);
        $this->assertSame('28 - 31 Des 2026', $weekMulti['buckets'][15]['range_label']);
        // Pekan kosong wajib null, bukan 0% palsu.
        $this->assertNull($weekMulti['buckets'][0]['positive_percent']);
        $this->assertSame(100, $weekMulti['buckets'][3]['positive_percent']);
        $this->assertSame(73, $weekMulti['buckets'][7]['positive_percent']);
        $this->assertSame('Okt M4', $weekMulti['summary']['highest_period']['badge_label']);
        $this->assertSame('Nov M3', $weekMulti['summary']['lowest_period']['badge_label']);

        // 1 bulan saja pada Minggu (Okt 2026) -> mode 3 batang berdampingan (grouped).
        $weekSingle = $service->buildPeriodBreakdown(
            period: 'week',
            unit: 'all',
            dimension: 'all',
            calendarOptions: ['week_year' => 2026, 'week_start_month' => 10, 'week_end_month' => 10],
            referenceNow: $now,
        );
        $this->assertSame('grouped', $weekSingle['bar_mode']);
        $this->assertCount(5, $weekSingle['buckets']);

        // Rentang bulan terbalik (Nov -> Sep) otomatis dikoreksi ke Nov -> Nov.
        $weekInverted = $service->buildPeriodBreakdown(
            period: 'week',
            unit: 'all',
            dimension: 'all',
            calendarOptions: ['week_year' => 2026, 'week_start_month' => 11, 'week_end_month' => 9],
            referenceNow: $now,
        );
        $this->assertCount(6, $weekInverted['buckets']);
        $this->assertSame('November 2026', $weekInverted['summary']['period_label']);

        // 4. Filter Bulan: tepat 12 bucket tetap (Jan-Des) + grouped mode.
        $monthData = $service->buildPeriodBreakdown(
            period: 'month',
            unit: 'all',
            dimension: 'all',
            calendarOptions: ['selected_year' => 2026],
            referenceNow: $now,
        );
        $this->assertSame('grouped', $monthData['bar_mode']);
        $this->assertCount(12, $monthData['buckets']);
        $this->assertNull($monthData['buckets'][0]['positive_percent']); // Jan kosong
        $this->assertSame(100, $monthData['buckets'][9]['positive_percent']); // Okt 100%
        $this->assertSame(73, $monthData['buckets'][10]['positive_percent']); // Nov 73%

        // 5. Filter Tahun: 5 tahun kalender terakhir (2022-2026).
        $yearData = $service->buildPeriodBreakdown(
            period: 'year',
            unit: 'all',
            dimension: 'all',
            referenceNow: $now,
        );
        $this->assertSame('grouped', $yearData['bar_mode']);
        $this->assertCount(5, $yearData['buckets']);
        $this->assertSame(['2022', '2023', '2024', '2025', '2026'], array_column($yearData['buckets'], 'short_label'));
        $this->assertSame(100, $yearData['buckets'][3]['positive_percent']); // 2025

        // 6. Filter Hari: Hari ini (1H), 7H (grouped), dan 30H (combined) + label periode deskriptif.
        $this->assertSame(['day' => 'Hari', 'week' => 'Minggu', 'month' => 'Bulan', 'year' => 'Tahun'], QuestionnaireAnalyticsService::periodOptions());
        $this->assertSame(['day' => 'Harian', 'week' => 'Mingguan', 'month' => 'Bulanan', 'year' => 'Tahunan'], QuestionnaireAnalyticsService::categoryPeriodOptions());

        // Tambah respons hari ini (2026-12-14) dan kemarin (2026-12-13) untuk menguji preset "Hari ini".
        QuestionnaireResponse::factory()->create([
            'questionnaire_type' => 'rawat-jalan',
            'ratings' => $rjHigh,
            'submitted_at' => Carbon::parse('2026-12-14 09:30:00', 'Asia/Jakarta'),
        ]);
        QuestionnaireResponse::factory()->create([
            'questionnaire_type' => 'rawat-jalan',
            'ratings' => $rjLowCare,
            'submitted_at' => Carbon::parse('2026-12-13 15:00:00', 'Asia/Jakarta'),
        ]);

        $todayPeriod = $service->buildPeriodBreakdown('day', 'all', 'all', ['day_today_only' => true], $now);
        $this->assertCount(1, $todayPeriod['buckets']);
        $this->assertSame('grouped', $todayPeriod['bar_mode']);
        $this->assertSame(1, $todayPeriod['summary']['total_responses']);
        $this->assertSame(11, $todayPeriod['summary']['total_answers']);
        $this->assertSame('14 Des 2026', $todayPeriod['summary']['date_range_label']);
        $this->assertSame('1 hari, Hari ini', $todayPeriod['summary']['scope_duration_label']);
        $this->assertSame(100, $todayPeriod['buckets'][0]['positive_percent']);

        $todayCategory = $service->buildCategoryBreakdown('day', 'all', 'resource', 'default', $now, false, ['day_today_only' => true]);
        $this->assertSame(1, $todayCategory['summary']['total_responses']);
        $this->assertSame(11, $todayCategory['summary']['total_answers']);
        $this->assertSame('14 Des 2026', $todayCategory['summary']['date_range_label']);
        $this->assertSame('1 hari, Hari ini', $todayCategory['summary']['scope_duration_label']);

        $day7 = $service->buildPeriodBreakdown('day', 'all', 'all', ['day_weeks' => 1, 'day_months' => 0], $now);
        $this->assertSame('grouped', $day7['bar_mode']);
        $this->assertCount(7, $day7['buckets']);
        $this->assertSame(2, $day7['summary']['total_responses']);
        $this->assertSame('8 - 14 Des 2026', $day7['summary']['date_range_label']);
        $this->assertSame('7 hari terakhir', $day7['summary']['scope_duration_label']);

        $day30 = $service->buildPeriodBreakdown('day', 'all', 'all', ['day_weeks' => 0, 'day_months' => 1], $now);
        $this->assertSame('combined', $day30['bar_mode']);
        $this->assertCount(30, $day30['buckets']);
        $this->assertSame('15 Nov - 14 Des 2026', $day30['summary']['date_range_label']);
        $this->assertSame('30 hari terakhir', $day30['summary']['scope_duration_label']);

        $this->assertSame('1 Okt - 31 Des 2026', $weekMulti['summary']['date_range_label']);
        $this->assertSame('16 pekan kalender, Senin-Minggu', $weekMulti['summary']['scope_duration_label']);
        $this->assertSame('1 Jan - 31 Des 2026', $monthData['summary']['date_range_label']);
        $this->assertSame('12 bulan kalender', $monthData['summary']['scope_duration_label']);
        $this->assertSame('1 Jan 2022 - 31 Des 2026', $yearData['summary']['date_range_label']);
        $this->assertSame('5 tahun kalender', $yearData['summary']['scope_duration_label']);

        // Verifikasi format rentang tanggal WIB dalam Bahasa Inggris (locale = en).
        app()->setLocale('en');
        $day30En = $service->buildPeriodBreakdown('day', 'all', 'all', ['day_weeks' => 0, 'day_months' => 1], $now);
        $this->assertSame('15 Nov - 14 Dec 2026', $day30En['summary']['date_range_label']);
        app()->setLocale('id');

        // 7. Filter Dimensi spesifik (rawat-jalan:care_quality) -> Nov M3 menjadi 0% & mode combined.
        $dimFiltered = $service->buildPeriodBreakdown(
            period: 'week',
            unit: 'all',
            dimension: 'rawat-jalan:care_quality',
            calendarOptions: ['week_year' => 2026, 'week_start_month' => 10, 'week_end_month' => 12],
            referenceNow: $now,
        );
        $this->assertSame('combined', $dimFiltered['bar_mode']);
        $this->assertSame(100, $dimFiltered['buckets'][3]['positive_percent']);
        $this->assertSame(0, $dimFiltered['buckets'][7]['positive_percent']);
        $this->assertSame('all', QuestionnaireAnalyticsService::normalizeDimension('rawat-jalan:care_quality', 'igd'));

        // 8. Verifikasi Livewire Mode Ganda, Bar Parameter selalu tampil, Banner Cakupan, Preset Hari ini, Warna Violet Gabungan, Dormant Target, dan 0 PII.
        $this->actingAs($this->superAdmin);
        config(['questionnaire_analytics.target_satisfaction_percent' => null]);

        Livewire::test(QuestionnaireCategoryChartWidget::class)
            ->assertSet('viewMode', 'dimensions')
            ->assertSet('dayOnlyToday', false)
            ->assertSee('data-rse-cat-subfilter', false)
            ->assertSee('data-rse-cat-scope-banner', false)
            ->assertSee('Cakupan Data')
            ->assertSee('Harian')
            ->assertSee('Hari ini')
            ->assertDontSee('Di bawah target')
            ->assertDontSee('Target Mutu SPM')
            ->assertDontSee('SARAN-PERIODE-TIDAK-BOLEH-BOCOR')
            ->call('applyDayToday')
            ->assertSet('dayOnlyToday', true)
            ->assertSee('1 hari, Hari ini')
            ->call('applyDayPreset', 1, 0)
            ->assertSet('dayOnlyToday', false)
            ->assertSet('dayWeeks', 1)
            ->assertSet('dayMonths', 0)
            ->call('applyDayToday')
            ->call('syncFromTrendFilters', 'day', 'all')
            ->assertSet('dayOnlyToday', false)
            ->call('setViewMode', 'period')
            ->assertSet('viewMode', 'period')
            ->call('applyDayPreset', 0, 1)
            ->assertSee('#6D28D9', false)
            ->assertSee('rse-cc-legend-swatch--combined', false)
            ->call('setPeriod', 'week')
            ->set('weekYear', 2026)
            ->set('weekStartMonth', 10)
            ->set('weekEndMonth', 12)
            ->set('dimension', 'rawat-jalan:care_quality')
            ->assertSet('dimension', 'rawat-jalan:care_quality')
            ->call('setUnit', 'igd')
            ->assertSet('dimension', 'all')
            ->assertDontSee('SARAN-NOV-M3-RAHASIA');

        // Aktifkan target 80% -> badge Di bawah target & label Target Mutu SPM (80%) muncul.
        config(['questionnaire_analytics.target_satisfaction_percent' => 80]);
        QuestionnaireAnalyticsService::invalidateCache();

        Livewire::test(QuestionnaireCategoryChartWidget::class)
            ->call('setViewMode', 'period')
            ->call('setPeriod', 'week')
            ->set('weekYear', 2026)
            ->set('weekStartMonth', 10)
            ->set('weekEndMonth', 12)
            ->assertSee('Di bawah target')
            ->assertSee('7% di bawah target')
            ->assertSee('Target Mutu SPM (80%)');
    }

    public function test_permanent_survey_qr_code_header_action_works_when_responses_exist_and_syncs_active_unit(): void
    {
        config(['web_frontend.public_url' => 'https://rs-elisabeth.test']);

        $now = Carbon::now('Asia/Jakarta');
        QuestionnaireResponse::factory()->create([
            'questionnaire_type' => 'rawat-jalan',
            'ratings' => ['q1' => 'Sangat Puas', 'q2' => 'Puas'],
            'submitted_at' => $now->copy()->subMinutes(10),
        ]);
        QuestionnaireResponse::factory()->create([
            'questionnaire_type' => 'igd',
            'ratings' => ['q1' => 'Sangat Puas', 'q2' => 'Puas'],
            'submitted_at' => $now->copy()->subMinutes(5),
        ]);
        QuestionnaireAnalyticsService::invalidateCache();

        foreach ([$this->superAdmin, $this->marketing] as $actor) {
            $this->actingAs($actor);

            Livewire::test(ListQuestionnaires::class)
                ->assertActionVisible('surveyQrCode')
                ->callAction('surveyQrCode')
                ->assertDispatched('rse-open-survey-qr-modal');
        }

        // Saat data sudah ada (non-empty), empty state hilang namun event header tetap membuka modal dan menyinkronkan unit aktif grafik.
        $this->actingAs($this->superAdmin);
        Livewire::test(QuestionnaireSatisfactionChartWidget::class)
            ->assertDontSee('data-rse-open-qr-modal', false)
            ->call('setUnit', 'igd')
            ->assertSet('unit', 'igd')
            ->dispatch('rse-open-survey-qr-modal')
            ->assertSet('showQrModal', true)
            ->assertSet('qrUnit', 'igd')
            ->assertSee('data-rse-survey-qr-modal', false)
            ->assertSee('https://rs-elisabeth.test/kuesioner/igd?source=qr_barcode')
            ->call('selectQrUnit', 'rawat-inap')
            ->assertSet('qrUnit', 'rawat-inap')
            ->assertSee('https://rs-elisabeth.test/kuesioner/rawat-inap?source=qr_barcode')
            ->call('closeQrModal')
            ->assertSet('showQrModal', false);

        // Verifikasi paritas i18n EN pada header halaman Kuesioner Kepuasan.
        app()->forgetScopedInstances();
        $enResponse = $this->withSession([SetAdminPanelLocale::SESSION_KEY => 'en'])
            ->get(QuestionnaireResource::getUrl('index'))
            ->assertOk();
        $enResponse->assertSee('Survey QR Code');
    }
}
