<?php

declare(strict_types=1);

namespace Tests\Feature\Api\Cms;

use App\Enums\CrmLeadSourceType;
use App\Enums\DynamicFormFieldType;
use App\Enums\DynamicFormMode;
use App\Enums\DynamicFormStatus;
use App\Http\Requests\Api\Cms\StoreFeedbackApiRequest;
use App\Models\DynamicForm;
use App\Models\DynamicFormVersion;
use App\Models\Feedback;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class QaApiSecurityAndValidationBoundaryTest extends TestCase
{
    use RefreshDatabase;

    private const CONS_ID = 'TESTING-APP';

    private const SECRET = 'TESTING-SECRET-12345';

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('cms_api.clients', [
            self::CONS_ID => self::SECRET,
        ]);
        Config::set('cms_api.tolerance_minutes', 5);
        Config::set('filesystems.dynamic_form_private_disk', 'private-test');
        Storage::fake('private-test');

        RateLimiter::clear('cms-api:'.self::CONS_ID);
    }

    public function test_hmac_middleware_rejects_expired_future_malformed_timestamps_unknown_client_and_missing_headers(): void
    {
        // 1. Masing-masing header wajib hilang -> 401 (flushHeaders agar header antar request tidak terbawa)
        $nowTs = (string) time();
        $validSig = $this->signGet($nowTs);

        $this->flushHeaders()->withHeaders(['X-Timestamp' => $nowTs, 'X-Signature' => $validSig])
            ->getJson('/cms/api/v1/news')
            ->assertStatus(401)
            ->assertJsonPath('status_code', 401);

        $this->flushHeaders()->withHeaders(['X-Cons-ID' => self::CONS_ID, 'X-Signature' => $validSig])
            ->getJson('/cms/api/v1/news')
            ->assertStatus(401);

        $this->flushHeaders()->withHeaders(['X-Cons-ID' => self::CONS_ID, 'X-Timestamp' => $nowTs])
            ->getJson('/cms/api/v1/news')
            ->assertStatus(401);

        // 2. Client ID tidak dikenal -> 401
        $this->flushHeaders()->withHeaders([
            'X-Cons-ID' => 'UNKNOWN-CLIENT',
            'X-Timestamp' => $nowTs,
            'X-Signature' => base64_encode(hash_hmac('sha256', $nowTs.'UNKNOWN-CLIENT', self::SECRET, true)),
        ])->getJson('/cms/api/v1/news')->assertStatus(401);

        // 3. Timestamp kedaluwarsa (> 5 menit di masa lalu) -> 401
        $expiredTs = (string) (time() - 360);
        $this->flushHeaders()->withHeaders([
            'X-Cons-ID' => self::CONS_ID,
            'X-Timestamp' => $expiredTs,
            'X-Signature' => $this->signGet($expiredTs),
        ])->getJson('/cms/api/v1/news')->assertStatus(401);

        // 4. Timestamp terlalu jauh di masa depan (> 5 menit ke depan) -> 401
        $futureTs = (string) (time() + 360);
        $this->flushHeaders()->withHeaders([
            'X-Cons-ID' => self::CONS_ID,
            'X-Timestamp' => $futureTs,
            'X-Signature' => $this->signGet($futureTs),
        ])->getJson('/cms/api/v1/news')->assertStatus(401);

        // 5. Timestamp non-numerik / korup (termasuk prefix angka + suffix huruf) -> 401
        foreach (['abc', $nowTs.'xyz', '-1700000000', '1700000000.5'] as $malformedTs) {
            $this->flushHeaders()->withHeaders([
                'X-Cons-ID' => self::CONS_ID,
                'X-Timestamp' => $malformedTs,
                'X-Signature' => $this->signGet($malformedTs),
            ])->getJson('/cms/api/v1/news')->assertStatus(401);
        }

        // 6. Timestamp valid dalam jendela toleransi -> 200
        $this->flushHeaders()->withHeaders([
            'X-Cons-ID' => self::CONS_ID,
            'X-Timestamp' => $nowTs,
            'X-Signature' => $validSig,
        ])->getJson('/cms/api/v1/news')->assertOk();
    }

    public function test_hmac_multipart_upload_rejects_bad_sha256_format_hash_mismatch_and_multi_file_attack(): void
    {
        $form = $this->createPublishedUploadForm();

        $pdfBytes = "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n";
        $validHash = hash('sha256', $pdfBytes);
        $fileA = UploadedFile::fake()->createWithContent('lampiran-a.pdf', $pdfBytes);
        $fileB = UploadedFile::fake()->createWithContent('lampiran-b.pdf', $pdfBytes);

        // 1. Format X-Content-SHA256 bukan hex 64 karakter -> 401
        $this->multipartUpload("/cms/api/v1/forms/{$form->public_token}/uploads", [
            'field_key' => 'lampiran',
            'file' => $fileA,
        ], 'not-a-sha256')->assertStatus(401);

        // 2. Hash SHA-256 tidak cocok dengan isi berkas -> 401
        $wrongHash = hash('sha256', 'tampered-content');
        $this->multipartUpload("/cms/api/v1/forms/{$form->public_token}/uploads", [
            'field_key' => 'lampiran',
            'file' => UploadedFile::fake()->createWithContent('lampiran-a.pdf', $pdfBytes),
        ], $wrongHash)->assertStatus(401);

        // 3. Serangan multi-file (> 1 file dalam satu request multipart) -> 401
        $this->multipartUpload("/cms/api/v1/forms/{$form->public_token}/uploads", [
            'field_key' => 'lampiran',
            'file' => UploadedFile::fake()->createWithContent('lampiran-a.pdf', $pdfBytes),
            'extra_file' => $fileB,
        ], $validHash)->assertStatus(401);

        // 4. Single file dengan X-Content-SHA256 valid -> 201
        $this->multipartUpload("/cms/api/v1/forms/{$form->public_token}/uploads", [
            'field_key' => 'lampiran',
            'file' => UploadedFile::fake()->createWithContent('lampiran-ok.pdf', $pdfBytes),
        ], $validHash)->assertCreated()->assertJsonPath('success', true);
    }

    public function test_feedback_api_enforces_exact_length_boundaries_conditional_relation_other_and_sqli_guard(): void
    {
        $base = [
            'reporter_name' => 'Budi Santoso',
            'relation_to_patient' => 'Diri Sendiri',
            'patient_name' => 'Budi Santoso',
            'phone_number' => '081234567890',
            'categories' => [StoreFeedbackApiRequest::CATEGORIES[0]],
            'complaint_detail' => str_repeat('a', 10),
            'expected_solution' => str_repeat('b', 5),
        ];

        // 1. Batas minimum (10 dan 5) diterima -> 201
        $this->signedRawPost('/cms/api/v1/feedbacks', json_encode($base, JSON_THROW_ON_ERROR))
            ->assertCreated();

        // 2. Di bawah batas minimum (9 dan 4) ditolak -> 422
        $tooShort = array_merge($base, [
            'complaint_detail' => str_repeat('a', 9),
            'expected_solution' => str_repeat('b', 4),
        ]);
        $this->signedRawPost('/cms/api/v1/feedbacks', json_encode($tooShort, JSON_THROW_ON_ERROR))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['complaint_detail', 'expected_solution']);

        // 3. Tepat di batas maksimum (3000 dan 1500) diterima -> 201
        $atMax = array_merge($base, [
            'complaint_detail' => str_repeat('a', 3000),
            'expected_solution' => str_repeat('b', 1500),
        ]);
        $this->signedRawPost('/cms/api/v1/feedbacks', json_encode($atMax, JSON_THROW_ON_ERROR))
            ->assertCreated();

        // 4. Melebihi batas maksimum (3001 dan 1501) ditolak -> 422
        $aboveMax = array_merge($base, [
            'complaint_detail' => str_repeat('a', 3001),
            'expected_solution' => str_repeat('b', 1501),
        ]);
        $this->signedRawPost('/cms/api/v1/feedbacks', json_encode($aboveMax, JSON_THROW_ON_ERROR))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['complaint_detail', 'expected_solution']);

        // 5. relation_to_patient = 'Lainnya' wajib mengisi relation_other
        $missingRelationOther = array_merge($base, [
            'relation_to_patient' => 'Lainnya',
            'relation_other' => '',
        ]);
        $this->signedRawPost('/cms/api/v1/feedbacks', json_encode($missingRelationOther, JSON_THROW_ON_ERROR))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['relation_other']);

        // 6. Pola SQL injection pada nama dan keluhan ditolak -> 422
        $sqliPayload = array_merge($base, [
            'reporter_name' => "Ani' OR '1'='1",
            'complaint_detail' => "'; DROP TABLE feedbacks; -- keluhan",
        ]);
        $this->signedRawPost('/cms/api/v1/feedbacks', json_encode($sqliPayload, JSON_THROW_ON_ERROR))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['reporter_name', 'complaint_detail']);
    }

    public function test_feedback_api_accepts_foreign_phone_and_ordinary_complaint_and_explains_rejected_phone(): void
    {
        $detail = 'Perawat berkata "tunggu" -- padahal sudah 2 jam';
        $payload = [
            'reporter_name' => 'Budi Santoso',
            'relation_to_patient' => 'Diri Sendiri',
            'patient_name' => 'Budi Santoso',
            'phone_number' => '+65 6123 4567',
            'categories' => [StoreFeedbackApiRequest::CATEGORIES[0]],
            'complaint_detail' => $detail,
            'expected_solution' => 'Mohon penambahan petugas.',
        ];

        $response = $this->signedRawPost('/cms/api/v1/feedbacks', json_encode($payload, JSON_THROW_ON_ERROR));

        $response->assertCreated();
        $feedback = Feedback::query()->where('ticket_number', $response->json('ticket_number'))->firstOrFail();
        $this->assertSame('+6561234567', $feedback->phone_number);
        $this->assertSame($detail, $feedback->complaint_detail);
        $this->assertStringStartsWith('https://wa.me/6561234567?text=', (string) $feedback->whatsappUrl());

        $this->signedRawPost('/cms/api/v1/feedbacks', json_encode(['phone_number' => '8310076'] + $payload, JSON_THROW_ON_ERROR))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['phone_number' => 'Sertakan kode area untuk telepon rumah']);
        $this->assertSame(1, Feedback::query()->count());
    }

    public function test_crm_lead_api_enforces_exact_length_boundaries_enums_and_utm_constraints(): void
    {
        $base = [
            'full_name' => 'Siti Rahayu',
            'phone_number' => '081234567890',
            'email' => 'siti.rahayu@example.com',
            'message' => '12345',
            'source_type' => CrmLeadSourceType::General->value,
            'source_channel' => 'web_public',
            'locale' => 'id',
            'utm_source' => 'google_ads',
            'utm_campaign' => 'promo-mcu-2026',
        ];

        // 1. Batas minimum (5) & maksimum (2000) diterima -> 201
        $this->signedRawPost('/cms/api/v1/leads', json_encode($base, JSON_THROW_ON_ERROR))
            ->assertCreated();

        $this->signedRawPost('/cms/api/v1/leads', json_encode(array_merge($base, [
            'message' => str_repeat('m', 2000),
        ]), JSON_THROW_ON_ERROR))->assertCreated();

        // 2. Di bawah minimum (4) dan melebihi maksimum (2001) ditolak -> 422
        $this->signedRawPost('/cms/api/v1/leads', json_encode(array_merge($base, [
            'message' => '1234',
        ]), JSON_THROW_ON_ERROR))->assertStatus(422)->assertJsonValidationErrors(['message']);

        $this->signedRawPost('/cms/api/v1/leads', json_encode(array_merge($base, [
            'message' => str_repeat('m', 2001),
        ]), JSON_THROW_ON_ERROR))->assertStatus(422)->assertJsonValidationErrors(['message']);

        // 3. Enum source_type, source_channel, locale, email, dan UTM tidak valid ditolak -> 422
        $invalid = [
            'full_name' => 'Siti Rahayu',
            'phone_number' => '081234567890',
            'email' => 'not-an-email',
            'message' => 'Mohon informasi layanan.',
            'source_type' => 'unknown_source',
            'source_channel' => 'telegram_bot',
            'locale' => 'fr',
            'utm_source' => '<script>alert(1)</script>',
            'utm_campaign' => str_repeat('c', 151),
        ];
        $this->signedRawPost('/cms/api/v1/leads', json_encode($invalid, JSON_THROW_ON_ERROR))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email', 'source_type', 'source_channel', 'locale', 'utm_source', 'utm_campaign']);
    }

    private function signGet(string $timestamp): string
    {
        return base64_encode(hash_hmac('sha256', $timestamp.self::CONS_ID, self::SECRET, true));
    }

    private function signedRawPost(string $uri, string $rawBody): TestResponse
    {
        $timestamp = (string) time();
        $signature = base64_encode(hash_hmac('sha256', $timestamp.self::CONS_ID.$rawBody, self::SECRET, true));

        $server = $this->transformHeadersToServerVars([
            'X-Cons-ID' => self::CONS_ID,
            'X-Timestamp' => $timestamp,
            'X-Signature' => $signature,
            'Accept' => 'application/json',
            'Accept-Language' => 'id',
            'Content-Type' => 'application/json',
        ]);

        return $this->call('POST', $uri, [], [], [], $server, $rawBody);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function multipartUpload(string $uri, array $data, string $contentSha256): TestResponse
    {
        $timestamp = (string) time();
        $signature = base64_encode(hash_hmac('sha256', $timestamp.self::CONS_ID.$contentSha256, self::SECRET, true));

        return $this->withHeaders([
            'X-Cons-ID' => self::CONS_ID,
            'X-Timestamp' => $timestamp,
            'X-Signature' => $signature,
            'X-Content-SHA256' => $contentSha256,
            'Accept' => 'application/json',
        ])->post($uri, $data);
    }

    private function createPublishedUploadForm(): DynamicForm
    {
        $form = DynamicForm::create([
            'title' => 'Form Upload QA',
            'slug' => 'form-upload-qa',
            'mode' => DynamicFormMode::Feedback->value,
            'locale' => 'id',
            'status' => DynamicFormStatus::Published->value,
            'is_public_listed' => true,
            'allow_multiple_submissions' => true,
        ]);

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
                        'fields' => [
                            [
                                'field_key' => 'lampiran',
                                'type' => DynamicFormFieldType::FileUpload->value,
                                'label' => 'Lampiran',
                                'is_required' => false,
                                'options' => [
                                    'allowed_extensions' => ['pdf'],
                                    'max_file_size_mb' => 2,
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ]);

        $form->update(['published_version_id' => $version->id]);

        return $form->fresh();
    }
}
