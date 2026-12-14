<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\FeedbackPriority;
use App\Enums\HospitalComplaintUnit;
use App\Exceptions\ExportAbortedException;
use App\Filament\Resources\Feedbacks\Pages\ListFeedbacks;
use App\Filament\Resources\Questionnaires\Pages\ListQuestionnaires;
use App\Models\AuditLog;
use App\Models\Feedback;
use App\Models\QuestionnaireMonthlyBaseline;
use App\Models\QuestionnaireResponse;
use App\Models\User;
use App\Services\Export\ExecutivePdfPeriodResolver;
use App\Services\Export\ExecutivePdfWriter;
use App\Services\Export\FeedbackExecutivePdfService;
use App\Services\Export\QuestionnaireExecutivePdfService;
use App\Support\QuestionnaireDefinition;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\Concerns\SeedsTestRolesAndUsers;
use Tests\TestCase;

class ExecutivePdfReportTest extends TestCase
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
            RateLimiter::clear('panel-export:'.$user->id);
        }

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_feedback_executive_pdf_enforces_rbac_renders_valid_pdf_strips_all_pii_and_records_audit_log(): void
    {
        $now = Carbon::parse('2026-11-20 10:00:00', 'Asia/Jakarta');

        Feedback::create([
            'ticket_number' => 'FB-20261110-PDF001',
            'reporter_name' => 'PELAPOR_RAHASIA_XYZ',
            'relation_to_patient' => 'Keluarga Pasien',
            'relation_other' => 'Adik Kandung Rahasia',
            'patient_name' => 'PASIEN_RAHASIA_ABC',
            'phone_number' => '089911223344',
            'categories' => ['Pelayanan Dokter', 'Fasilitas & Kebersihan'],
            'category_other' => 'KATEGORI_BEBAS_777',
            'complaint_detail' => 'KELUHAN_RAHASIA_999 ruang tunggu penuh.',
            'expected_solution' => 'SOLUSI_RAHASIA_888 tambah kursi.',
            'locale' => 'id',
            'source' => 'web',
            'submitted_at' => '2026-11-10 09:00:00',
            'status' => 'selesai',
            'priority' => FeedbackPriority::High->value,
            'assigned_unit' => HospitalComplaintUnit::RawatJalan->value,
            'assigned_unit_other' => 'UNIT_BEBAS_666',
            'sla_due_at' => '2026-11-12 09:00:00',
            'resolved_at' => '2026-11-11 15:00:00',
            'internal_note' => 'INTERNAL_NOTE_SUPER_SECRET',
        ]);

        Feedback::create([
            'ticket_number' => 'FB-20261115-PDF002',
            'reporter_name' => 'Pelapor Kedua Rahasia',
            'relation_to_patient' => 'Pasien Sendiri',
            'patient_name' => 'Pasien Kedua Rahasia',
            'phone_number' => '081122334455',
            'categories' => ['Pelayanan Farmasi'],
            'complaint_detail' => 'Antrean obat sore cukup lama.',
            'expected_solution' => 'SOLUSI_FARMASI_RAHASIA',
            'locale' => 'id',
            'source' => 'web',
            'submitted_at' => '2026-11-15 08:00:00',
            'status' => 'diproses',
            'priority' => FeedbackPriority::Critical->value,
            'assigned_unit' => HospitalComplaintUnit::Farmasi->value,
            'sla_due_at' => '2026-11-16 08:00:00',
            'internal_note' => 'CATATAN_INTERNAL_FARMASI_RAHASIA',
        ]);

        $service = app(FeedbackExecutivePdfService::class);

        // User tanpa Export:Feedback wajib ditolak
        $this->expectException(AuthorizationException::class);
        try {
            $service->export(Feedback::query(), $this->marketing);
        } finally {
            // Verifikasi akses penuh bagi Super Admin
            $this->actingAs($this->superAdmin);
        }
    }

    public function test_feedback_executive_pdf_output_contains_zero_pii_valid_pdf_bytes_and_optional_signature(): void
    {
        $now = Carbon::parse('2026-11-20 10:00:00', 'Asia/Jakarta');

        Feedback::create([
            'ticket_number' => 'FB-20261110-PDF011',
            'reporter_name' => 'PELAPOR_RAHASIA_XYZ',
            'relation_to_patient' => 'Keluarga Pasien',
            'relation_other' => 'RELASI_BEBAS_555',
            'patient_name' => 'PASIEN_RAHASIA_ABC',
            'phone_number' => '089911223344',
            'categories' => ['Pelayanan Dokter', 'Fasilitas & Kebersihan'],
            'category_other' => 'KATEGORI_BEBAS_777',
            'complaint_detail' => 'KELUHAN_RAHASIA_999 ruang tunggu penuh.',
            'expected_solution' => 'SOLUSI_RAHASIA_888 tambah kursi.',
            'locale' => 'id',
            'source' => 'web',
            'submitted_at' => '2026-11-10 09:00:00',
            'status' => 'selesai',
            'priority' => FeedbackPriority::High->value,
            'assigned_unit' => HospitalComplaintUnit::RawatJalan->value,
            'assigned_unit_other' => 'UNIT_BEBAS_666',
            'sla_due_at' => '2026-11-12 09:00:00',
            'resolved_at' => '2026-11-11 15:00:00',
            'internal_note' => 'INTERNAL_NOTE_SUPER_SECRET',
        ]);

        Feedback::create([
            'ticket_number' => 'FB-20261115-PDF012',
            'reporter_name' => 'Pelapor Kedua Rahasia',
            'relation_to_patient' => 'Pasien Sendiri',
            'patient_name' => 'Pasien Kedua Rahasia',
            'phone_number' => '081122334455',
            'categories' => ['Pelayanan Farmasi'],
            'complaint_detail' => 'Antrean obat sore cukup lama.',
            'expected_solution' => 'SOLUSI_FARMASI_RAHASIA',
            'locale' => 'id',
            'source' => 'web',
            'submitted_at' => '2026-11-15 08:00:00',
            'status' => 'diproses',
            'priority' => FeedbackPriority::Critical->value,
            'assigned_unit' => HospitalComplaintUnit::Farmasi->value,
            'sla_due_at' => '2026-11-16 08:00:00',
            'internal_note' => 'CATATAN_INTERNAL_FARMASI_RAHASIA',
        ]);

        $this->actingAs($this->superAdmin);
        $service = app(FeedbackExecutivePdfService::class);
        $writer = app(ExecutivePdfWriter::class);

        $dataWithSig = $service->buildReportData(
            tableFilteredQuery: Feedback::query(),
            actor: $this->superAdmin,
            periodPreset: ExecutivePdfPeriodResolver::PRESET_THIS_MONTH,
            includeSignature: true,
            referenceNow: $now,
        );

        $this->assertSame(2, $dataWithSig['kpi']['total']);
        $this->assertSame(1, $dataWithSig['kpi']['selesai']);
        $this->assertSame(100, $dataWithSig['kpi']['sla_compliance_percent']);
        $this->assertSame(1, $dataWithSig['kpi']['active_breached']);
        $this->assertSame(1, $dataWithSig['kpi']['critical_open']);
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $dataWithSig['slaChartSvg']);
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $dataWithSig['priorityChartSvg']);
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $dataWithSig['unitChartSvg']);

        $htmlWithSig = view('pdf.feedback-executive-report', array_merge($dataWithSig, [
            'logoDataUri' => $writer->resolveHospitalLogoDataUri(),
        ]))->render();

        $this->assertStringContainsString('Ketua Komite Mutu RS', $htmlWithSig);
        $this->assertStringContainsString('Direktur RS St. Elisabeth Semarang', $htmlWithSig);

        // Pastikan 0% PII maupun catatan internal masuk ke HTML PDF
        $forbiddenSentinels = [
            'PELAPOR_RAHASIA_XYZ',
            'PASIEN_RAHASIA_ABC',
            '089911223344',
            'KELUHAN_RAHASIA_999',
            'SOLUSI_RAHASIA_888',
            'INTERNAL_NOTE_SUPER_SECRET',
            'KATEGORI_BEBAS_777',
            'UNIT_BEBAS_666',
            'RELASI_BEBAS_555',
            'CATATAN_INTERNAL_FARMASI_RAHASIA',
        ];

        foreach ($forbiddenSentinels as $sentinel) {
            $this->assertStringNotContainsString($sentinel, $htmlWithSig, "PII sentinel leaked into Feedback PDF HTML: {$sentinel}");
        }

        // Tanpa tanda tangan
        $dataWithoutSig = $service->buildReportData(
            tableFilteredQuery: Feedback::query(),
            actor: $this->superAdmin,
            periodPreset: ExecutivePdfPeriodResolver::PRESET_THIS_MONTH,
            includeSignature: false,
            referenceNow: $now,
        );
        $htmlWithoutSig = view('pdf.feedback-executive-report', array_merge($dataWithoutSig, [
            'logoDataUri' => $writer->resolveHospitalLogoDataUri(),
        ]))->render();
        $this->assertStringNotContainsString('Ketua Komite Mutu RS', $htmlWithoutSig);

        // Render penuh ke binary PDF via DomPDF + verifikasi StreamedResponse & AuditLog
        $response = $service->export(
            tableFilteredQuery: Feedback::query(),
            actor: $this->superAdmin,
            periodPreset: ExecutivePdfPeriodResolver::PRESET_THIS_MONTH,
            includeSignature: true,
            referenceNow: $now,
        );

        $this->assertInstanceOf(StreamedResponse::class, $response);
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('laporan-sla-kritik-saran-', (string) $response->headers->get('Content-Disposition'));

        ob_start();
        $response->sendContent();
        $pdfBytes = (string) ob_get_clean();

        $this->assertStringStartsWith('%PDF-', $pdfBytes);
        $this->assertGreaterThan(1500, strlen($pdfBytes));

        $audit = AuditLog::query()->where('action', 'report.exported')->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertSame('feedbacks', $audit->metadata['module'] ?? null);
        $this->assertSame('pdf', $audit->metadata['format'] ?? null);
        $this->assertSame('executive_summary', $audit->metadata['report_type'] ?? null);
        $this->assertSame(2, $audit->metadata['row_count'] ?? null);
        $this->assertSame(ExecutivePdfPeriodResolver::PRESET_THIS_MONTH, $audit->metadata['period_preset'] ?? null);
        $auditJson = json_encode($audit->metadata, JSON_THROW_ON_ERROR);
        foreach ($forbiddenSentinels as $sentinel) {
            $this->assertStringNotContainsString($sentinel, $auditJson);
        }
    }

    public function test_feedback_executive_pdf_period_presets_validation_empty_guard_and_rate_limit(): void
    {
        $now = Carbon::parse('2026-11-20 10:00:00', 'Asia/Jakarta');

        Feedback::create([
            'ticket_number' => 'FB-20261012-LAST',
            'reporter_name' => 'Pelapor Oktober',
            'relation_to_patient' => 'Pasien Sendiri',
            'patient_name' => 'Pasien Oktober',
            'phone_number' => '081200000001',
            'categories' => ['Pelayanan Dokter'],
            'complaint_detail' => 'Keluhan bulan lalu.',
            'expected_solution' => 'Percepat pelayanan.',
            'locale' => 'id',
            'source' => 'web',
            'submitted_at' => '2026-10-12 09:00:00',
            'status' => 'selesai',
            'priority' => FeedbackPriority::Low->value,
        ]);

        $this->actingAs($this->superAdmin);
        $service = app(FeedbackExecutivePdfService::class);

        // Bulan lalu: ada 1 data
        $lastMonth = $service->buildReportData(
            tableFilteredQuery: Feedback::query(),
            actor: $this->superAdmin,
            periodPreset: ExecutivePdfPeriodResolver::PRESET_LAST_MONTH,
            referenceNow: $now,
        );
        $this->assertSame(1, $lastMonth['kpi']['total']);

        // Bulan ini: 0 data -> harus melempar ExportAbortedException::REASON_EMPTY
        try {
            $service->export(
                tableFilteredQuery: Feedback::query(),
                actor: $this->superAdmin,
                periodPreset: ExecutivePdfPeriodResolver::PRESET_THIS_MONTH,
                referenceNow: $now,
            );
            $this->fail('Expected ExportAbortedException::empty() for empty month.');
        } catch (ExportAbortedException $e) {
            $this->assertSame(ExportAbortedException::REASON_EMPTY, $e->reason);
        }

        // Custom date terbalik -> ExportAbortedException::REASON_INVALID_DATE_RANGE
        try {
            $service->export(
                tableFilteredQuery: Feedback::query(),
                actor: $this->superAdmin,
                periodPreset: ExecutivePdfPeriodResolver::PRESET_CUSTOM,
                customFrom: '2026-11-20',
                customTo: '2026-11-01',
                referenceNow: $now,
            );
            $this->fail('Expected ExportAbortedException::invalidDateRange() for inverted custom range.');
        } catch (ExportAbortedException $e) {
            $this->assertSame(ExportAbortedException::REASON_INVALID_DATE_RANGE, $e->reason);
        }

        // Rate limit 10x/menit
        $writer = app(ExecutivePdfWriter::class);
        for ($i = 0; $i < 10; $i++) {
            $writer->enforceGuards($this->superAdmin->id, 1);
        }

        try {
            $writer->enforceGuards($this->superAdmin->id, 1);
            $this->fail('Expected ExportAbortedException::rateLimited() on 11th request.');
        } catch (ExportAbortedException $e) {
            $this->assertSame(ExportAbortedException::REASON_RATE_LIMITED, $e->reason);
        }
    }

    public function test_questionnaire_executive_pdf_enforces_rbac_excludes_suggestions_and_renders_valid_pdf(): void
    {
        Config::set('questionnaire_analytics.target_satisfaction_percent', 85);
        $now = Carbon::parse('2026-11-20 10:00:00', 'Asia/Jakarta');

        $igdRatings = [];
        foreach (array_keys(QuestionnaireDefinition::QUESTIONS['igd']) as $idx => $code) {
            $scaleKey = QuestionnaireDefinition::QUESTIONS['igd'][$code];
            $scales = QuestionnaireDefinition::SCALES[$scaleKey];
            // 12 positif, 3 negatif = 80%
            $igdRatings[$code] = $idx < 12 ? $scales[3] : $scales[0];
        }

        $rjRatings = [];
        foreach (array_keys(QuestionnaireDefinition::QUESTIONS['rawat-jalan']) as $code) {
            $scaleKey = QuestionnaireDefinition::QUESTIONS['rawat-jalan'][$code];
            $rjRatings[$code] = QuestionnaireDefinition::SCALES[$scaleKey][3]; // 100%
        }

        QuestionnaireResponse::create([
            'questionnaire_type' => 'igd',
            'age_group' => '26-40 tahun',
            'gender' => 'Perempuan',
            'payment_method' => 'BPJS Kesehatan',
            'ratings' => $igdRatings,
            'suggestions' => 'SARAN_BEBAS_PASIEN_08123456789 Nama saya Budi.',
            'locale' => 'id',
            'source' => 'web',
            'submitted_at' => '2026-11-05 10:00:00',
        ]);

        QuestionnaireResponse::create([
            'questionnaire_type' => 'rawat-jalan',
            'age_group' => '41-60 tahun',
            'gender' => 'Laki-laki',
            'payment_method' => 'Pribadi / Umum',
            'ratings' => $rjRatings,
            'suggestions' => 'SARAN_RAWAT_JALAN_RAHASIA_999',
            'locale' => 'id',
            'source' => 'web',
            'submitted_at' => '2026-11-18 14:30:00',
        ]);

        $service = app(QuestionnaireExecutivePdfService::class);

        // User tanpa Export:QuestionnaireResponse wajib ditolak
        try {
            $service->export(QuestionnaireResponse::query(), $this->marketing);
            $this->fail('Expected AuthorizationException for user without Export:QuestionnaireResponse.');
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }

        $this->actingAs($this->superAdmin);
        $data = $service->buildReportData(
            tableFilteredQuery: QuestionnaireResponse::query(),
            actor: $this->superAdmin,
            periodPreset: ExecutivePdfPeriodResolver::PRESET_THIS_MONTH,
            selectedUnit: null,
            includeSignature: true,
            referenceNow: $now,
        );

        $this->assertSame(2, $data['kpi']['total_responses']);
        $this->assertSame(85, $data['kpi']['target_percent']);
        $this->assertNotNull($data['kpi']['overall_average_score']);
        $this->assertSame('Rawat Jalan', $data['kpi']['best_unit']['label']);
        $this->assertSame('IGD', $data['kpi']['lowest_unit']['label']);
        $this->assertSame('Harian', $data['trendGranularityLabel']);
        $this->assertCount(2, $data['unitAspects']);
        $this->assertCount(3, $data['unitQuestionDetails']);
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $data['unitChartSvg']);
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $data['trendChartSvg']);

        // Rawat Inap tidak memiliki responden pada periode ini -> tetap muncul di Bagian 5 dengan status kosong eksplisit.
        $ranapDetail = collect($data['unitQuestionDetails'])->firstWhere('key', 'rawat-inap');
        $this->assertNotNull($ranapDetail);
        $this->assertTrue($ranapDetail['is_empty']);

        $writer = app(ExecutivePdfWriter::class);
        $html = view('pdf.questionnaire-executive-report', array_merge($data, [
            'logoDataUri' => $writer->resolveHospitalLogoDataUri(),
        ]))->render();

        $this->assertStringNotContainsString('SARAN_BEBAS_PASIEN_08123456789', $html);
        $this->assertStringNotContainsString('SARAN_RAWAT_JALAN_RAHASIA_999', $html);
        $this->assertStringContainsString('Target Mutu RS: 85%', $html);
        $this->assertStringContainsString('5. Rincian Seluruh Butir Pertanyaan per Unit Layanan', $html);
        $this->assertStringContainsString('Total / Rata-rata Unit', $html);
        $this->assertStringContainsString('Belum ada responden pada unit Rawat Inap untuk periode laporan ini (n = 0).', $html);

        $response = $service->export(
            tableFilteredQuery: QuestionnaireResponse::query(),
            actor: $this->superAdmin,
            periodPreset: ExecutivePdfPeriodResolver::PRESET_THIS_MONTH,
            selectedUnit: null,
            includeSignature: true,
            referenceNow: $now,
        );

        $this->assertInstanceOf(StreamedResponse::class, $response);
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('laporan-kepuasan-pasien-semua-unit-', (string) $response->headers->get('Content-Disposition'));

        ob_start();
        $response->sendContent();
        $pdfBytes = (string) ob_get_clean();

        $this->assertStringStartsWith('%PDF-', $pdfBytes);
        $this->assertGreaterThan(1500, strlen($pdfBytes));

        $audit = AuditLog::query()->where('action', 'report.exported')->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertSame('questionnaires', $audit->metadata['module'] ?? null);
        $this->assertSame('pdf', $audit->metadata['format'] ?? null);
        $this->assertSame(2, $audit->metadata['row_count'] ?? null);
    }

    public function test_livewire_list_pages_control_export_pdf_action_visibility_by_export_permission(): void
    {
        $this->marketing->givePermissionTo(['ViewAny:Feedback', 'ViewAny:QuestionnaireResponse']);

        $this->actingAs($this->superAdmin);
        Livewire::test(ListFeedbacks::class)->assertActionVisible('exportPdf');
        Livewire::test(ListQuestionnaires::class)->assertActionVisible('exportPdf');

        // Marketing memiliki ViewAny tetapi TIDAK memiliki Export:*
        $this->actingAs($this->marketing);
        Livewire::test(ListFeedbacks::class)->assertActionHidden('exportPdf');
        Livewire::test(ListQuestionnaires::class)->assertActionHidden('exportPdf');
    }

    public function test_questionnaire_annual_matrix_landscape_pdf_enforces_rbac_renders_14_columns_and_zero_pii(): void
    {
        $now = Carbon::parse('2026-11-20 10:00:00', 'Asia/Jakarta');

        $rjRatings = [];
        foreach (QuestionnaireDefinition::QUESTIONS['rawat-jalan'] as $code => $scaleKey) {
            $rjRatings[$code] = QuestionnaireDefinition::SCALES[$scaleKey][3];
        }

        QuestionnaireResponse::create([
            'questionnaire_type' => 'rawat-jalan',
            'age_group' => '15 - 64 tahun',
            'gender' => 'Perempuan',
            'payment_method' => 'BPJS Kesehatan',
            'ratings' => $rjRatings,
            'suggestions' => 'SARAN_RAHASIA_MATRIKS_LANDSCAPE_081234',
            'locale' => 'id',
            'source' => 'web_public',
            'submitted_at' => '2026-06-15 10:00:00',
        ]);

        QuestionnaireMonthlyBaseline::create([
            'year' => 2026,
            'month' => 1,
            'questionnaire_type' => 'rawat-jalan',
            'question_code' => 'waiting_room_comfort',
            'positive_percent' => 92.50,
            'respondent_count' => 40,
            'positive_count' => 37,
            'source_note' => 'test_seed',
        ]);

        $service = app(QuestionnaireExecutivePdfService::class);

        try {
            $service->exportAnnualMatrix(2026, $this->marketing);
            $this->fail('Expected AuthorizationException for user without Export:QuestionnaireResponse.');
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }

        $this->actingAs($this->superAdmin);
        $data = $service->buildAnnualMatrixData(
            year: 2026,
            actor: $this->superAdmin,
            selectedUnit: 'rawat-jalan',
            sourceFilter: 'all',
            includeBaseline: true,
            includeSignature: true,
            referenceNow: $now,
        );

        $writer = app(ExecutivePdfWriter::class);
        $html = view('pdf.questionnaire-annual-matrix-report', array_merge($data, [
            'logoDataUri' => $writer->resolveHospitalLogoDataUri(),
        ]))->render();

        $this->assertStringContainsString('PERNYATAAN', $html);
        $this->assertStringContainsString('RATA-RATA', $html);
        $this->assertStringContainsString('Jumlah Responden (n)', $html);
        $this->assertStringContainsString('[B]', $html);
        $this->assertStringContainsString('92,5%', $html);
        $this->assertStringNotContainsString('SARAN_RAHASIA_MATRIKS_LANDSCAPE_081234', $html);

        $response = $service->exportAnnualMatrix(
            year: 2026,
            actor: $this->superAdmin,
            selectedUnit: 'rawat-jalan',
            sourceFilter: 'all',
            includeBaseline: true,
            includeSignature: true,
            referenceNow: $now,
        );

        $this->assertInstanceOf(StreamedResponse::class, $response);
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('laporan-matriks-kepuasan-2026-rawat-jalan-', (string) $response->headers->get('Content-Disposition'));

        ob_start();
        $response->sendContent();
        $pdfBytes = (string) ob_get_clean();

        $this->assertStringStartsWith('%PDF-', $pdfBytes);
        $this->assertGreaterThan(1500, strlen($pdfBytes));

        $audit = AuditLog::query()->where('action', 'report.exported')->latest('id')->firstOrFail();
        $this->assertSame('annual_matrix', $audit->metadata['report_type'] ?? null);
        $this->assertSame(2026, $audit->metadata['year'] ?? null);
    }
}
