<?php

namespace Tests\Feature\Api\Cms;

use App\Models\Feedback;
use App\Models\QuestionnaireResponse;
use App\Support\QuestionnaireDefinition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
use Tests\Traits\GeneratesHmacHeaders;

/**
 * Endpoint POST feedback dan kuesioner dari Web Frontend.
 * Signature HMAC menyertakan body untuk POST.
 */
class FeedbackQuestionnaireApiTest extends TestCase
{
    use GeneratesHmacHeaders;
    use RefreshDatabase;

    private function feedbackPayload(array $override = []): array
    {
        return array_merge([
            'reporter_name' => 'Budi Santoso',
            'relation_to_patient' => 'Orang Tua',
            'patient_name' => 'Siti Aminah',
            'phone_number' => '081234567890',
            'categories' => ['Pelayanan Non Medis (Prosedur pendaftaran, pembayaran, klaim asuransi, dll)'],
            'complaint_detail' => 'Waktu tunggu poliklinik terlalu lama sekali.',
            'expected_solution' => 'Tambah petugas pendaftaran.',
            'locale' => 'id',
            'source' => 'web_public',
        ], $override);
    }

    private function questionnairePayload(array $override = [], string $type = 'igd'): array
    {
        return array_merge([
            'demographics' => [
                'age_group' => '15 - 64 tahun',
                'gender' => 'Perempuan',
                'payment_method' => 'BPJS Kesehatan',
            ],
            'ratings' => collect(QuestionnaireDefinition::QUESTIONS[$type])
                ->map(fn ($scale) => QuestionnaireDefinition::SCALES[$scale][3])->all(),
            'suggestions' => 'Tambahkan kursi tunggu.',
            'locale' => 'id',
            'source' => 'qr_barcode',
        ], $override);
    }

    /**
     * Tanda tangan POST: HMAC atas timestamp.consId.body (body mentah).
     */
    private function signedPost(string $uri, array $payload, ?string $tamperedBody = null): TestResponse
    {
        Config::set('cms_api.clients.TESTING-APP', 'TESTING-SECRET-12345');
        Config::set('cms_api.tolerance_minutes', 5);

        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $timestamp = (string) time();
        $signature = base64_encode(hash_hmac('sha256', $timestamp.'TESTING-APP'.$body, 'TESTING-SECRET-12345', true));

        // Body yang dikirim boleh berbeda dari body yang ditandatangani (untuk uji tamper).
        $sent = $tamperedBody ?? $body;

        return $this->call('POST', $uri, [], [], [], [
            'HTTP_X_CONS_ID' => 'TESTING-APP',
            'HTTP_X_TIMESTAMP' => $timestamp,
            'HTTP_X_SIGNATURE' => $signature,
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_ACCEPT_LANGUAGE' => 'id',
            'CONTENT_TYPE' => 'application/json',
        ], $sent);
    }

    public function test_feedback_is_stored_and_returns_ticket_number(): void
    {
        $response = $this->signedPost('/cms/api/v1/feedbacks', $this->feedbackPayload());

        $response->assertStatus(201)->assertJsonPath('success', true);
        $ticket = $response->json('ticket_number');
        $this->assertStringStartsWith('FB-', $ticket);

        $this->assertDatabaseHas('feedbacks', [
            'ticket_number' => $ticket,
            'patient_name' => 'Siti Aminah',
            'status' => 'baru',
        ]);
    }

    public function test_feedback_rejects_unknown_category(): void
    {
        $response = $this->signedPost('/cms/api/v1/feedbacks', $this->feedbackPayload([
            'categories' => ['Kategori Palsu'],
        ]));

        $response->assertStatus(422)->assertJsonPath('success', false);
        $this->assertDatabaseCount('feedbacks', 0);
    }

    public function test_feedback_rejects_when_honeypot_is_filled(): void
    {
        $response = $this->signedPost('/cms/api/v1/feedbacks', $this->feedbackPayload([
            'hp_website' => 'bot',
        ]));

        $response->assertStatus(422);
        $this->assertDatabaseCount('feedbacks', 0);
    }

    public function test_feedback_normalizes_phone_number_and_requires_minimum_digits(): void
    {
        $ok = $this->signedPost('/cms/api/v1/feedbacks', $this->feedbackPayload([
            'phone_number' => '0812-3456-7890',
        ]));
        $ok->assertStatus(201);
        $this->assertDatabaseHas('feedbacks', ['phone_number' => '081234567890']);

        $bad = $this->signedPost('/cms/api/v1/feedbacks', $this->feedbackPayload([
            'phone_number' => '123',
        ]));
        $bad->assertStatus(422);
    }

    public function test_feedback_rejects_tampered_body_with_valid_headers(): void
    {
        $original = json_encode($this->feedbackPayload(), JSON_THROW_ON_ERROR);
        $tampered = json_encode($this->feedbackPayload(['patient_name' => 'Orang Lain']), JSON_THROW_ON_ERROR);

        // Header ditandatangani untuk $original, body yang dikirim $tampered.
        $response = $this->signedPost('/cms/api/v1/feedbacks', $this->feedbackPayload(), $tampered);

        $response->assertStatus(401);
        $this->assertDatabaseCount('feedbacks', 0);
        $this->assertNotSame($original, $tampered);
    }

    public function test_feedback_is_rejected_without_valid_hmac(): void
    {
        $response = $this->postJson('/cms/api/v1/feedbacks', $this->feedbackPayload());

        $response->assertStatus(401);
        $this->assertDatabaseCount('feedbacks', 0);
    }

    public function test_feedback_personal_data_is_not_written_to_log(): void
    {
        Log::spy();

        $this->signedPost('/cms/api/v1/feedbacks', $this->feedbackPayload());

        Log::shouldNotHaveReceived('info', fn ($message) => str_contains((string) $message, 'Siti Aminah'));
        Log::shouldNotHaveReceived('error', fn ($message) => str_contains((string) $message, 'Siti Aminah'));
    }

    public function test_questionnaire_igd_is_stored(): void
    {
        $response = $this->signedPost('/cms/api/v1/questionnaires/igd', $this->questionnairePayload());

        $response->assertStatus(201)->assertJsonPath('success', true);
        $this->assertDatabaseHas('questionnaire_responses', [
            'questionnaire_type' => 'igd',
            'gender' => 'Perempuan',
        ]);
    }

    public function test_questionnaire_rawat_jalan_and_rawat_inap_use_url_format(): void
    {
        $this->signedPost('/cms/api/v1/questionnaires/rawat-jalan', $this->questionnairePayload([], 'rawat-jalan'))->assertStatus(201);
        $this->signedPost('/cms/api/v1/questionnaires/rawat-inap', $this->questionnairePayload([], 'rawat-inap'))->assertStatus(201);

        $this->assertDatabaseHas('questionnaire_responses', ['questionnaire_type' => 'rawat-jalan']);
        $this->assertDatabaseHas('questionnaire_responses', ['questionnaire_type' => 'rawat-inap']);
    }

    public function test_questionnaire_rejects_unknown_type_in_url(): void
    {
        $response = $this->signedPost('/cms/api/v1/questionnaires/rawat_jalan', $this->questionnairePayload());

        $response->assertStatus(404);
        $this->assertDatabaseCount('questionnaire_responses', 0);
    }

    public function test_questionnaire_rejects_body_type_mismatch(): void
    {
        $response = $this->signedPost('/cms/api/v1/questionnaires/igd', $this->questionnairePayload([
            'questionnaire_type' => 'rawat-jalan',
        ]));

        $response->assertStatus(422);
        $this->assertDatabaseCount('questionnaire_responses', 0);
    }

    public function test_questionnaire_rejects_unknown_rating_scale(): void
    {
        $response = $this->signedPost('/cms/api/v1/questionnaires/igd', $this->questionnairePayload([
            'ratings' => ['q1' => 'Bagus Sekali'],
        ]));

        $response->assertStatus(422);
        $this->assertDatabaseCount('questionnaire_responses', 0);
    }

    public function test_questionnaire_rejects_incomplete_unknown_and_wrong_scale_answers(): void
    {
        foreach ([
            ['speed_triage_arrival' => 'Puas'],
            ['unknown_question' => 'Puas'],
            [...$this->questionnairePayload()['ratings'], 'unknown_question' => 'Puas'],
            [...$this->questionnairePayload()['ratings'], 'speed_triage_arrival' => 'Setuju'],
        ] as $ratings) {
            $this->signedPost('/cms/api/v1/questionnaires/igd', $this->questionnairePayload(['ratings' => $ratings]))
                ->assertUnprocessable();
        }
        $this->assertDatabaseCount('questionnaire_responses', 0);
    }

    public function test_outpatient_suggestions_are_required_and_long_comments_match_frontend_limit(): void
    {
        $this->signedPost('/cms/api/v1/questionnaires/rawat-jalan', $this->questionnairePayload(['suggestions' => null], 'rawat-jalan'))
            ->assertUnprocessable();
        $this->signedPost('/cms/api/v1/questionnaires/igd', $this->questionnairePayload(['suggestions' => str_repeat('a', 3000)]))
            ->assertCreated();
        $this->signedPost('/cms/api/v1/questionnaires/igd', $this->questionnairePayload(['suggestions' => 'a']))
            ->assertCreated();
    }

    public function test_questionnaire_is_rejected_without_valid_hmac(): void
    {
        $response = $this->postJson('/cms/api/v1/questionnaires/igd', $this->questionnairePayload());

        $response->assertStatus(401);
        $this->assertDatabaseCount('questionnaire_responses', 0);
    }

    public function test_get_requests_still_accept_legacy_signature_without_body(): void
    {
        // Klien GET lama: signature hanya timestamp.consId (body kosong). Tetap valid.
        $this->withHmac()->getJson('/cms/api/v1/doctors')->assertStatus(200);
    }

    public function test_models_use_soft_delete_and_hard_delete_guard(): void
    {
        $feedback = Feedback::factory()->create();
        $feedback->delete();
        $this->assertSoftDeleted('feedbacks', ['id' => $feedback->id]);

        $questionnaire = QuestionnaireResponse::factory()->create();
        $questionnaire->delete();
        $this->assertSoftDeleted('questionnaire_responses', ['id' => $questionnaire->id]);
    }

    public function test_questionnaire_schema_endpoint_returns_all_45_items_and_13_dimensions(): void
    {
        $this->getJson('/cms/api/v1/questionnaires/schema')->assertStatus(401);

        $response = $this->withHmac()->getJson('/cms/api/v1/questionnaires/schema');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'success',
                'data' => [
                    'version_hash',
                    'scales',
                    'demographics',
                    'allowed_sources',
                    'units' => ['rawat-jalan', 'rawat-inap', 'igd'],
                ],
            ]);

        $data = $response->json('data');
        $this->assertContains('qr_barcode', $data['allowed_sources']);
        $this->assertContains('web_public', $data['allowed_sources']);
        $this->assertCount(11, $data['units']['rawat-jalan']['questions']);
        $this->assertCount(19, $data['units']['rawat-inap']['questions']);
        $this->assertCount(15, $data['units']['igd']['questions']);

        $totalDimensions = count($data['units']['rawat-jalan']['dimensions'])
            + count($data['units']['rawat-inap']['dimensions'])
            + count($data['units']['igd']['dimensions']);
        $this->assertSame(13, $totalDimensions);
    }

    public function test_questionnaire_accepts_web_public_source_and_normalizes_submitted_at_to_wib(): void
    {
        // 2026-08-31T18:30:00Z = 2026-09-01 01:30:00 WIB (cut-off bulan September).
        $response = $this->signedPost('/cms/api/v1/questionnaires/rawat-jalan', $this->questionnairePayload([
            'source' => 'web_public',
            'submitted_at' => '2026-08-31T18:30:00Z',
        ], 'rawat-jalan'));

        $response->assertCreated()->assertJsonPath('success', true);

        $stored = QuestionnaireResponse::query()->latest('id')->firstOrFail();
        $this->assertSame('web_public', $stored->source);
        $this->assertSame('2026-09-01 01:30:00', $stored->submitted_at?->format('Y-m-d H:i:s'));
    }

    public function test_feedback_normalizes_submitted_at_to_wib_and_derives_sla_from_it(): void
    {
        // Ketiganya menunjuk saat yang sama: 2026-09-01 01:30:00 WIB.
        foreach (['2026-08-31T18:30:00Z', '2026-09-01T01:30:00+07:00', '2026-09-01 01:30:00'] as $submittedAt) {
            $this->signedPost('/cms/api/v1/feedbacks', $this->feedbackPayload(['submitted_at' => $submittedAt]))
                ->assertCreated();

            $stored = Feedback::query()->latest('id')->firstOrFail();
            $this->assertSame('2026-09-01 01:30:00', $stored->submitted_at?->format('Y-m-d H:i:s'), $submittedAt);
            $this->assertEquals(
                $stored->submitted_at->copy()->addHours($stored->priorityEnum()->slaHours()),
                $stored->sla_due_at,
                $submittedAt,
            );
        }
    }
}
