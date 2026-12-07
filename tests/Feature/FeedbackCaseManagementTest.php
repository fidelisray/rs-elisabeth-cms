<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\FollowUpFeedback;
use App\Enums\FeedbackPriority;
use App\Enums\FeedbackSlaStatus;
use App\Enums\HospitalComplaintUnit;
use App\Filament\Resources\Feedbacks\FeedbackResource;
use App\Filament\Resources\Feedbacks\Pages\ListFeedbacks;
use App\Filament\Resources\Feedbacks\Pages\ViewFeedback;
use App\Filament\Widgets\PatientVoiceWorkspaceWidget;
use App\Http\Requests\Api\Cms\StoreFeedbackApiRequest;
use App\Models\AuditLog;
use App\Models\Feedback;
use App\Models\FeedbackFollowup;
use App\Models\User;
use App\Services\FeedbackService;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use LogicException;
use Tests\Concerns\SeedsTestRolesAndUsers;
use Tests\TestCase;

class FeedbackCaseManagementTest extends TestCase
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

    public function test_public_feedback_api_and_model_auto_initialize_medium_priority_and_sla_without_breaking_v1(): void
    {
        config([
            'cms_api.clients.TESTING-APP' => 'TESTING-SECRET-12345',
            'cms_api.tolerance_minutes' => 5,
        ]);

        $payload = json_encode([
            'reporter_name' => 'Budi Santoso',
            'relation_to_patient' => StoreFeedbackApiRequest::RELATIONS[0],
            'patient_name' => 'Siti Aminah',
            'phone_number' => '081234567890',
            'categories' => [StoreFeedbackApiRequest::CATEGORIES[0]],
            'complaint_detail' => 'Waktu tunggu pengambilan obat di farmasi lebih dari satu jam.',
            'expected_solution' => 'Mohon penambahan petugas loket pada jam sibuk.',
            'locale' => 'id',
            'source' => 'web_public',
        ], JSON_THROW_ON_ERROR);

        $timestamp = (string) time();
        $signature = base64_encode(hash_hmac('sha256', $timestamp.'TESTING-APP'.$payload, 'TESTING-SECRET-12345', true));

        $response = $this->call(
            'POST',
            '/api/v1/cms/feedbacks',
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

        $ticket = (string) $response->json('ticket_number');
        $feedback = Feedback::where('ticket_number', $ticket)->firstOrFail();

        $this->assertSame(FeedbackPriority::Medium->value, $feedback->priority);
        $this->assertNotNull($feedback->sla_due_at);
        $this->assertSame(
            $feedback->submitted_at->copy()->addHours(72)->format('Y-m-d H:i'),
            $feedback->sla_due_at->format('Y-m-d H:i'),
        );
        $this->assertNull($feedback->resolved_at);
        $this->assertSame(FeedbackSlaStatus::OnTrack, $feedback->slaStatus());

        // Normalisasi +628 ke 08xxxxxxxxxx dan penolakan payload SQLi langsung pada API CMS.
        $normalizedPayload = json_encode([
            'reporter_name' => "  dr.   Maria   Syafi'i ",
            'relation_to_patient' => StoreFeedbackApiRequest::RELATIONS[0],
            'patient_name' => "dr. Maria Syafi'i",
            'phone_number' => '+62 812-3456-7890',
            'categories' => [StoreFeedbackApiRequest::CATEGORIES[0]],
            'complaint_detail' => 'Antrean farmasi cukup panjang pada pagi hari; mohon evaluasi.',
            'expected_solution' => 'Mohon penambahan petugas loket pada jam sibuk.',
        ], JSON_THROW_ON_ERROR);

        $sigNorm = base64_encode(hash_hmac('sha256', $timestamp.'TESTING-APP'.$normalizedPayload, 'TESTING-SECRET-12345', true));
        $normResponse = $this->call('POST', '/api/v1/cms/feedbacks', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_CONS_ID' => 'TESTING-APP',
            'HTTP_X_TIMESTAMP' => $timestamp,
            'HTTP_X_SIGNATURE' => $sigNorm,
        ], $normalizedPayload);
        $normResponse->assertCreated();
        $savedFeedback = Feedback::where('ticket_number', (string) $normResponse->json('ticket_number'))->firstOrFail();
        $this->assertSame('081234567890', $savedFeedback->phone_number);

        $countBeforeAttack = Feedback::query()->count();
        $attackPayload = json_encode([
            'reporter_name' => 'Budi -- DROP TABLE',
            'relation_to_patient' => StoreFeedbackApiRequest::RELATIONS[0],
            'patient_name' => '=CMD|calc',
            'phone_number' => "081234567890' OR '1'='1",
            'categories' => [StoreFeedbackApiRequest::CATEGORIES[0]],
            'complaint_detail' => "Keluhan'; DROP TABLE feedbacks; --",
            'expected_solution' => "Solusi ' UNION SELECT null, version()",
        ], JSON_THROW_ON_ERROR);

        $sigAttack = base64_encode(hash_hmac('sha256', $timestamp.'TESTING-APP'.$attackPayload, 'TESTING-SECRET-12345', true));
        $this->call('POST', '/api/v1/cms/feedbacks', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_CONS_ID' => 'TESTING-APP',
            'HTTP_X_TIMESTAMP' => $timestamp,
            'HTTP_X_SIGNATURE' => $sigAttack,
        ], $attackPayload)
            ->assertStatus(422)
            ->assertJsonValidationErrors([
                'reporter_name',
                'patient_name',
                'phone_number',
                'complaint_detail',
                'expected_solution',
            ]);

        $this->assertSame($countBeforeAttack, Feedback::query()->count());
    }

    public function test_followup_action_enforces_priority_sla_recalculation_manual_override_validation_and_append_only_timeline(): void
    {
        $submittedAt = Carbon::parse('2026-11-28 08:00:00', 'Asia/Jakarta');
        $feedback = Feedback::factory()->create([
            'status' => 'baru',
            'submitted_at' => $submittedAt,
            'sla_due_at' => null,
            'internal_note' => null,
        ]);

        $this->assertSame('2026-12-01 08:00', $feedback->sla_due_at?->format('Y-m-d H:i'));

        // Non-super-admin ditolak keras meski diberi izin langsung.
        $this->actingAs($this->marketing);
        $this->marketing->givePermissionTo('Update:Feedback');
        try {
            app(FollowUpFeedback::class)->handle($feedback, ['status' => 'diproses']);
            $this->fail('Expected AuthorizationException for non-super-admin.');
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }

        // Super Admin: no-op ditolak.
        $this->actingAs($this->superAdmin);
        try {
            app(FollowUpFeedback::class)->handle($feedback, [
                'status' => 'baru',
                'priority' => 'medium',
                'internal_note' => '',
            ]);
            $this->fail('Expected ValidationException on no-op follow-up.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        // Super Admin: opsi unit 'lainnya' mewajibkan detail.
        try {
            app(FollowUpFeedback::class)->handle($feedback, [
                'status' => 'diproses',
                'assigned_unit' => HospitalComplaintUnit::Lainnya->value,
                'assigned_unit_other' => '',
            ]);
            $this->fail('Expected ValidationException when assigned_unit_other is empty.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('assigned_unit_other', $e->errors());
        }

        // Super Admin: ubah prioritas ke Kritis -> SLA otomatis menjadi +24 jam dari submitted_at.
        app(FollowUpFeedback::class)->handle($feedback, [
            'status' => 'diproses',
            'priority' => FeedbackPriority::Critical->value,
            'assigned_unit' => HospitalComplaintUnit::Lainnya->value,
            'assigned_unit_other' => 'Poli Jantung Lantai 2',
            'internal_note' => 'INVESTIGASI-RAHASIA-STEP-1',
        ]);

        $feedback->refresh();
        $this->assertSame('diproses', $feedback->status);
        $this->assertSame('critical', $feedback->priority);
        $this->assertSame('2026-11-29 08:00', $feedback->sla_due_at?->format('Y-m-d H:i'));
        $this->assertSame('Lainnya: Poli Jantung Lantai 2', $feedback->formattedAssignedUnit(baku: true));
        $this->assertSame('INVESTIGASI-RAHASIA-STEP-1', $feedback->internal_note);
        $this->assertCount(1, $feedback->followups);

        // AuditLog tidak boleh memuat teks note maupun assigned_unit_other maupun PII pasien.
        $audit = AuditLog::where('action', 'feedback.followed_up')->latest('id')->firstOrFail();
        $encodedAudit = (string) json_encode($audit->metadata);
        $this->assertSame('critical', $audit->metadata['priority']);
        $this->assertSame('lainnya', $audit->metadata['assigned_unit']);
        $this->assertTrue($audit->metadata['sla_changed']);
        $this->assertTrue($audit->metadata['note_changed']);
        $this->assertStringNotContainsString('INVESTIGASI-RAHASIA-STEP-1', $encodedAudit);
        $this->assertStringNotContainsString('Poli Jantung Lantai 2', $encodedAudit);
        $this->assertStringNotContainsString($feedback->patient_name, $encodedAudit);

        // Menutup ke 'selesai' tanpa catatan penyelesaian ditolak.
        try {
            app(FollowUpFeedback::class)->handle($feedback, [
                'status' => 'selesai',
                'internal_note' => '',
            ]);
            $this->fail('Expected ValidationException when closing without resolution note.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('internal_note', $e->errors());
        }

        // Manual SLA override + penutupan dengan catatan penyelesaian valid -> resolved_at terisi & unit non-lainnya membersihkan assigned_unit_other.
        $customDeadline = '2026-12-05 17:00:00';
        app(FollowUpFeedback::class)->handle($feedback, [
            'status' => 'selesai',
            'assigned_unit' => HospitalComplaintUnit::Farmasi->value,
            'sla_due_at' => $customDeadline,
            'internal_note' => 'INVESTIGASI-RAHASIA-RESOLVED',
        ]);

        $feedback->refresh();
        $this->assertSame('selesai', $feedback->status);
        $this->assertNotNull($feedback->resolved_at);
        $this->assertNull($feedback->assigned_unit_other);
        $this->assertSame('2026-12-05 17:00', $feedback->sla_due_at?->format('Y-m-d H:i'));
        $this->assertSame('INVESTIGASI-RAHASIA-RESOLVED', $feedback->internal_note);
        $this->assertCount(2, $feedback->followups);

        // Reopen ke 'diproses' mereset resolved_at menjadi null.
        app(FollowUpFeedback::class)->handle($feedback, [
            'status' => 'diproses',
            'internal_note' => 'Pasien meminta verifikasi lanjutan.',
        ]);
        $feedback->refresh();
        $this->assertNull($feedback->resolved_at);
        $this->assertCount(3, $feedback->followups);

        // Append-only guard pada FeedbackFollowup: update & delete melempar LogicException.
        /** @var FeedbackFollowup $entry */
        $entry = $feedback->followups()->firstOrFail();

        try {
            $entry->update(['note' => 'Percobaan ubah timeline']);
            $this->fail('Expected LogicException on FeedbackFollowup update.');
        } catch (LogicException) {
            $this->addToAssertionCount(1);
        }

        try {
            $entry->delete();
            $this->fail('Expected LogicException on FeedbackFollowup delete.');
        } catch (LogicException) {
            $this->addToAssertionCount(1);
        }
    }

    public function test_view_feedback_isolates_internal_notes_exclusively_to_super_admin_while_showing_structured_timeline(): void
    {
        $feedback = Feedback::factory()->create([
            'status' => 'baru',
            'internal_note' => null,
        ]);

        $this->actingAs($this->superAdmin);
        app(FollowUpFeedback::class)->handle($feedback, [
            'status' => 'diproses',
            'priority' => FeedbackPriority::High->value,
            'assigned_unit' => HospitalComplaintUnit::Igd->value,
            'internal_note' => 'RAHASIA-INVESTIGASI-INTERNAL-999',
        ]);

        // Super Admin melihat timeline + teks catatan investigasi internal.
        $superResponse = $this->get(FeedbackResource::getUrl('view', ['record' => $feedback]))->assertOk();
        $superResponse->assertSee('data-rse-feedback-timeline', false);
        $superResponse->assertSee('RAHASIA-INVESTIGASI-INTERNAL-999');
        $superResponse->assertSee('IGD');

        // Marketing (memiliki View:Feedback tetapi bukan super_admin) melihat progres terstruktur tetapi 0 karakter catatan internal.
        $this->flushSession();
        app()->forgetScopedInstances();
        $this->actingAs($this->marketing);

        $marketingResponse = $this->get(FeedbackResource::getUrl('view', ['record' => $feedback]))->assertOk();
        $marketingResponse->assertSee('data-rse-feedback-timeline', false);
        $marketingResponse->assertSee('IGD');
        $marketingResponse->assertSee('Tinggi');
        $marketingResponse->assertSee('Catatan internal eksklusif Super Admin.');
        $marketingResponse->assertDontSee('RAHASIA-INVESTIGASI-INTERNAL-999');
    }

    public function test_dashboard_zone2_sla_alerts_and_feedback_table_filters_work_without_pii(): void
    {
        $now = now('Asia/Jakarta');

        $breached = Feedback::factory()->create([
            'ticket_number' => 'FB-20261101-BREACH',
            'status' => 'baru',
            'priority' => FeedbackPriority::Critical->value,
            'assigned_unit' => HospitalComplaintUnit::Igd->value,
            'submitted_at' => $now->copy()->subDays(3),
            'sla_due_at' => $now->copy()->subHours(5),
            'patient_name' => 'Pasien Rahasia Breach',
        ]);

        $approaching = Feedback::factory()->create([
            'ticket_number' => 'FB-20261129-APPROACH',
            'status' => 'diproses',
            'priority' => FeedbackPriority::High->value,
            'assigned_unit' => HospitalComplaintUnit::Farmasi->value,
            'submitted_at' => $now->copy()->subHours(40),
            'sla_due_at' => $now->copy()->addHours(4),
        ]);

        $onTrack = Feedback::factory()->create([
            'ticket_number' => 'FB-20261130-ONTRACK',
            'status' => 'baru',
            'priority' => FeedbackPriority::Low->value,
            'assigned_unit' => HospitalComplaintUnit::RawatJalan->value,
            'submitted_at' => $now->copy(),
            'sla_due_at' => $now->copy()->addDays(5),
        ]);

        $summary = app(FeedbackService::class)->getFeedbackSummary();
        $this->assertSame(1, $summary['sla_breached']);
        $this->assertSame(1, $summary['sla_approaching']);
        $this->assertSame(1, $summary['sla_on_track']);
        $this->assertSame(1, $summary['critical_open']);

        $this->actingAs($this->superAdmin);

        // Dasbor merender alert SLA click-through di tab Livewire Kritik & Saran tanpa kartu duplikat dan tanpa PII.
        $dashboard = $this->get('/admin')->assertOk();
        $dashboard->assertDontSee('data-rse-kpi-card="feedback"', false);
        $dashboard->assertDontSee('Pasien Rahasia Breach');

        Livewire::test(PatientVoiceWorkspaceWidget::class)
            ->call('setActiveTab', 'feedback')
            ->assertSee('data-rse-sla-alert="breached"', false)
            ->assertSee('data-rse-sla-alert="approaching"', false)
            ->assertSee('1 Lewat SLA')
            ->assertSee('1 Mendekati SLA')
            ->assertSee('filters%5Bsla_status%5D%5Bvalue%5D=breached', false)
            ->assertDontSee('Pasien Rahasia Breach');

        // Filter tabel FeedbackResource: priority, assigned_unit, dan sla_status.
        Livewire::test(ListFeedbacks::class)
            ->filterTable('sla_status', FeedbackSlaStatus::Breached->value)
            ->assertCanSeeTableRecords([$breached])
            ->assertCanNotSeeTableRecords([$approaching, $onTrack]);

        Livewire::test(ListFeedbacks::class)
            ->filterTable('priority', FeedbackPriority::High->value)
            ->assertCanSeeTableRecords([$approaching])
            ->assertCanNotSeeTableRecords([$breached, $onTrack]);

        Livewire::test(ListFeedbacks::class)
            ->filterTable('assigned_unit', HospitalComplaintUnit::RawatJalan->value)
            ->assertCanSeeTableRecords([$onTrack])
            ->assertCanNotSeeTableRecords([$breached, $approaching]);
    }

    public function test_view_feedback_modal_action_updates_timeline_and_refreshes_record(): void
    {
        $feedback = Feedback::factory()->create(['status' => 'baru']);

        $this->actingAs($this->superAdmin);

        Livewire::test(ViewFeedback::class, ['record' => $feedback->getKey()])
            ->callAction('followUp', data: [
                'status' => 'diproses',
                'priority' => FeedbackPriority::High->value,
                'assigned_unit' => HospitalComplaintUnit::Laboratorium->value,
                'internal_note' => 'Koordinasi kepala ruang laboratorium.',
            ])
            ->assertHasNoActionErrors();

        $feedback->refresh();
        $this->assertSame('diproses', $feedback->status);
        $this->assertSame('high', $feedback->priority);
        $this->assertSame('laboratorium', $feedback->assigned_unit);
        $this->assertCount(1, $feedback->followups);
    }
}
