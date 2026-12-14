<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Resources\Questionnaires\Pages\ListQuestionnaires;
use App\Filament\Resources\Questionnaires\Pages\ManageQuestionnaireAnalytics;
use App\Models\AuditLog;
use App\Models\QuestionnaireMonthlyBaseline;
use App\Models\QuestionnaireResponse;
use App\Models\User;
use App\Services\QuestionnaireBaselineImportService;
use App\Services\QuestionnaireMonthlyMatrixService;
use App\Support\QuestionnaireDefinition;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Tests\Concerns\SeedsTestRolesAndUsers;
use Tests\TestCase;

class QuestionnaireMonthlyMatrixTest extends TestCase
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

    /**
     * @return array<string, string>
     */
    private function fullUnitRatings(string $unit, int $scaleIndex): array
    {
        $ratings = [];
        foreach (QuestionnaireDefinition::QUESTIONS[$unit] as $code => $scaleKey) {
            $ratings[$code] = QuestionnaireDefinition::SCALES[$scaleKey][$scaleIndex];
        }

        return $ratings;
    }

    public function test_weighted_monthly_matrix_handles_empty_months_as_null_and_enforces_live_first_precedence(): void
    {
        // Bulan Januari: 2 responden Rawat Jalan (100% positif, qr_barcode).
        for ($i = 0; $i < 2; $i++) {
            QuestionnaireResponse::create([
                'questionnaire_type' => 'rawat-jalan',
                'age_group' => '15 - 64 tahun',
                'gender' => 'Perempuan',
                'payment_method' => 'BPJS Kesehatan',
                'ratings' => $this->fullUnitRatings('rawat-jalan', 3),
                'suggestions' => "Saran Januari {$i}",
                'locale' => 'id',
                'source' => 'qr_barcode',
                'submitted_at' => '2026-01-15 10:00:00',
            ]);
        }

        // Bulan Februari: 8 responden Rawat Jalan (4 positif + 4 negatif = 50%, web_public).
        for ($i = 0; $i < 8; $i++) {
            QuestionnaireResponse::create([
                'questionnaire_type' => 'rawat-jalan',
                'age_group' => '15 - 64 tahun',
                'gender' => 'Laki-laki',
                'payment_method' => 'Tunai',
                'ratings' => $this->fullUnitRatings('rawat-jalan', $i < 4 ? 3 : 0),
                'suggestions' => "Saran Februari {$i}",
                'locale' => 'id',
                'source' => 'web_public',
                'submitted_at' => '2026-02-10 09:00:00',
            ]);
        }

        // Baseline pada Januari (harus DIABAIKAN karena live-first) dan Maret (harus DIGUNAKAN).
        QuestionnaireMonthlyBaseline::create([
            'year' => 2026,
            'month' => 1,
            'questionnaire_type' => 'rawat-jalan',
            'question_code' => 'waiting_room_comfort',
            'positive_percent' => 12.30,
            'respondent_count' => 99,
            'positive_count' => 12,
        ]);
        QuestionnaireMonthlyBaseline::create([
            'year' => 2026,
            'month' => 3,
            'questionnaire_type' => 'rawat-jalan',
            'question_code' => 'waiting_room_comfort',
            'positive_percent' => 90.00,
            'respondent_count' => 10,
            'positive_count' => 9,
        ]);

        $service = app(QuestionnaireMonthlyMatrixService::class);

        // 1. Tanpa baseline -> Januari (n=2, 100%) + Februari (n=8, 50%) -> Weighted = (2+4)/(2+8) = 60.0% (bukan 75.0%).
        $liveOnly = $service->buildAnnualReport(2026, 'rawat-jalan', 'all', false, true);
        $rj = $liveOnly['units'][0];

        $this->assertSame('live', $rj['month_origins'][1]);
        $this->assertSame('live', $rj['month_origins'][2]);
        $this->assertSame('empty', $rj['month_origins'][3]);
        $this->assertSame(2, $rj['month_respondent_counts'][1]);
        $this->assertSame(8, $rj['month_respondent_counts'][2]);
        $this->assertNull($rj['month_respondent_counts'][3]);
        $this->assertSame(100.0, $rj['monthly_averages'][1]);
        $this->assertSame(50.0, $rj['monthly_averages'][2]);
        $this->assertNull($rj['monthly_averages'][3]);
        $this->assertSame(60.0, $rj['annual_average']);

        // 2. Dengan baseline -> Januari tetap 100.0% (live-first, tidak double count), Maret menjadi baseline 90.0%.
        $combined = $service->buildAnnualReport(2026, 'rawat-jalan', 'all', true, true);
        $rjCombined = $combined['units'][0];
        $this->assertSame('live', $rjCombined['month_origins'][1]);
        $this->assertSame('baseline', $rjCombined['month_origins'][3]);
        $this->assertSame(100.0, $rjCombined['monthly_averages'][1]);
        $this->assertSame(90.0, $rjCombined['monthly_averages'][3]);
        $this->assertSame(20, $rjCombined['total_respondents']);

        // 3. Filter kanal qr_barcode -> hanya 2 responden Januari (baseline otomatis tidak diikutkan).
        $qrOnly = $service->buildAnnualReport(2026, 'rawat-jalan', 'qr_barcode', true, true);
        $this->assertSame(2, $qrOnly['summary']['total_live_responses']);
        $this->assertFalse($qrOnly['summary']['has_baseline_data']);
        $this->assertSame(100.0, $qrOnly['units'][0]['annual_average']);

        // 4. Query saran pasien mendukung filter bulan, kanal, dan kata kunci.
        $suggFeb = $service->querySuggestions(2026, 2, 'rawat-jalan', 'web_public', 'Februari 3')->get();
        $this->assertCount(1, $suggFeb);
        $this->assertSame('Saran Februari 3', $suggFeb->first()->suggestions);
    }

    public function test_baseline_importer_parses_marketing_xlsx_and_supports_cli_dry_run_and_overwrite(): void
    {
        $tmpPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'rse-baseline-test-'.uniqid().'.xlsx';

        $writer = new XlsxWriter;
        $writer->openToFile($tmpPath);
        $writer->addRow(Row::fromValues(['REKAP SURVEY KEPUASAN PASIEN']));
        $writer->addRow(Row::fromValues(['RAWAT JALAN', 'JAN', 'FEB', 'MAR', 'APR', 'MEI', 'JUN', 'JUL', 'AGU', 'SEP', 'OKT', 'NOV', 'DES', 'RATA-RATA']));
        $writer->addRow(Row::fromValues(['Jumlah Responden (n)', 50, 40]));
        $writer->addRow(Row::fromValues(['1. '.QuestionnaireDefinition::statement('rawat-jalan', 'waiting_room_comfort'), 0.94, 0.90]));
        $writer->addRow(Row::fromValues(['2. '.QuestionnaireDefinition::statement('rawat-jalan', 'examination_room_comfort'), '96%', '92%']));
        $writer->addRow(Row::fromValues(['INSTALASI GAWAT DARURAT (IGD)', 'JAN', 'FEB', 'MAR']));
        $writer->addRow(Row::fromValues(['1. '.QuestionnaireDefinition::statement('igd', 'speed_triage_arrival'), 0.88, 0.91]));
        $writer->close();

        try {
            // 1. CLI --dry-run tidak menulis ke DB.
            $this->artisan('questionnaires:import-baseline', [
                'file' => $tmpPath,
                '--year' => 2026,
                '--dry-run' => true,
            ])->assertExitCode(0);
            $this->assertDatabaseCount('questionnaire_monthly_baselines', 0);

            // 2. Service import asli menyimpan 6 baris (3 butir x 2 bulan) + AuditLog 0 PII.
            $summary = app(QuestionnaireBaselineImportService::class)->importFromXlsx(
                filePath: $tmpPath,
                year: 2026,
                actor: $this->superAdmin,
                overwrite: false,
            );
            $this->assertSame(6, $summary['rows_imported']);
            $this->assertSame(0, $summary['rows_skipped']);
            $this->assertDatabaseHas('questionnaire_monthly_baselines', [
                'year' => 2026,
                'month' => 1,
                'questionnaire_type' => 'rawat-jalan',
                'question_code' => 'waiting_room_comfort',
                'respondent_count' => 50,
            ]);
            $this->assertDatabaseHas('audit_logs', [
                'action' => 'questionnaire_baseline.imported',
            ]);

            // 3. Import ulang tanpa overwrite melewati 6 baris.
            $second = app(QuestionnaireBaselineImportService::class)->importFromXlsx(
                filePath: $tmpPath,
                year: 2026,
                actor: $this->superAdmin,
                overwrite: false,
            );
            $this->assertSame(0, $second['rows_imported']);
            $this->assertSame(6, $second['rows_skipped']);

            // 4. Import ulang dengan overwrite memperbarui 6 baris.
            $third = app(QuestionnaireBaselineImportService::class)->importFromXlsx(
                filePath: $tmpPath,
                year: 2026,
                actor: $this->superAdmin,
                overwrite: true,
            );
            $this->assertSame(6, $third['rows_imported']);
            $this->assertSame(0, $third['rows_skipped']);
        } finally {
            @unlink($tmpPath);
        }
    }

    public function test_manage_questionnaire_analytics_page_enforces_rbac_and_renders_all_three_tabs(): void
    {
        QuestionnaireResponse::create([
            'questionnaire_type' => 'rawat-jalan',
            'age_group' => '15 - 64 tahun',
            'gender' => 'Perempuan',
            'payment_method' => 'BPJS Kesehatan',
            'ratings' => $this->fullUnitRatings('rawat-jalan', 3),
            'suggestions' => 'Ruang tunggu sudah nyaman.',
            'locale' => 'id',
            'source' => 'web_public',
            'submitted_at' => '2026-05-10 10:00:00',
        ]);

        // 1. User tanpa izin ViewAny:QuestionnaireResponse ditolak 403.
        $unauthorizedUser = User::factory()->create(['must_change_password' => false]);
        $this->actingAs($unauthorizedUser);
        $this->get('/admin/questionnaires/analytics')->assertForbidden();

        // 2. Marketing dengan ViewAny saja bisa membuka halaman & membaca tab saran, tetapi TIDAK melihat tombol Ekspor/PDF/Impor Baseline.
        $this->actingAs($this->marketing);
        $this->marketing->givePermissionTo(['ViewAny:QuestionnaireResponse']);
        Livewire::test(ListQuestionnaires::class)
            ->assertActionVisible('monthlyAnalytics')
            ->assertActionHidden('importBaseline');

        Livewire::test(ManageQuestionnaireAnalytics::class)
            ->assertSuccessful()
            ->assertActionHidden('importBaseline')
            ->assertActionHidden('downloadPdfMatrix')
            ->assertActionHidden('downloadExcelWorkbook')
            ->call('setActiveTab', 'demographics')
            ->assertSet('activeTab', 'demographics')
            ->call('setActiveTab', 'suggestions')
            ->assertSet('activeTab', 'suggestions')
            ->assertSee('Ruang tunggu sudah nyaman.');

        // 3. Super Admin melihat seluruh aksi (Impor Baseline, PDF Matriks, Ekspor Excel).
        $this->actingAs($this->superAdmin);
        Livewire::test(ManageQuestionnaireAnalytics::class)
            ->assertSuccessful()
            ->assertActionVisible('importBaseline')
            ->assertActionVisible('downloadPdfMatrix')
            ->assertActionVisible('downloadExcelWorkbook')
            ->assertSee('Jumlah Responden (n)');
    }
}
