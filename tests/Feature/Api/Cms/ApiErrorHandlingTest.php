<?php

namespace Tests\Feature\Api\Cms;

use App\Enums\DynamicFormMode;
use App\Enums\DynamicFormStatus;
use App\Models\DynamicForm;
use App\Models\DynamicFormVersion;
use App\Services\ContentPreviewService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;
use Tests\Traits\GeneratesHmacHeaders;

/**
 * MVP-1.2: error pada /api/* harus memakai status aslinya dan tidak
 * membocorkan detail internal.
 */
class ApiErrorHandlingTest extends TestCase
{
    use GeneratesHmacHeaders, RefreshDatabase;

    private function assertEnvelope($response, int $status): void
    {
        $response->assertStatus($status)
            ->assertJsonPath('success', false)
            ->assertJsonPath('status_code', $status)
            ->assertJsonStructure(['success', 'status_code', 'message', 'errors']);
    }

    public function test_wrong_method_returns_405_not_500(): void
    {
        $response = $this->withHmac()->postJson('/api/v1/news');

        $this->assertEnvelope($response, 405);
    }

    public function test_unauthenticated_sanctum_route_returns_401_not_500(): void
    {
        Route::get('/api/_test/sanctum-auth', fn () => response()->json(['ok' => true]))
            ->middleware('auth:sanctum');

        $response = $this->getJson('/api/_test/sanctum-auth');

        $this->assertEnvelope($response, 401);
    }

    public function test_unknown_endpoint_returns_404(): void
    {
        $response = $this->withHmac()->getJson('/api/v1/tidak-ada');

        $this->assertEnvelope($response, 404);
    }

    public function test_missing_model_returns_404(): void
    {
        $response = $this->withHmac()->getJson('/api/v1/news/slug-tidak-ada');

        $this->assertEnvelope($response, 404);
    }

    public function test_forbidden_returns_403(): void
    {
        Route::get('/api/_test/forbidden', fn () => abort(403, 'Dilarang.'));

        $response = $this->getJson('/api/_test/forbidden');

        $this->assertEnvelope($response, 403);
    }

    public function test_too_many_requests_returns_429(): void
    {
        Route::get('/api/_test/throttled', fn () => abort(429, 'Terlalu banyak.'));

        $response = $this->getJson('/api/_test/throttled');

        $this->assertEnvelope($response, 429);
    }

    public function test_validation_error_returns_422_with_field_errors(): void
    {
        Route::get('/api/_test/validate', function () {
            request()->validate(['q' => 'required']);
        });

        $response = $this->getJson('/api/_test/validate');

        $this->assertEnvelope($response, 422);
        $response->assertJsonPath('errors.q.0', fn ($v) => is_string($v));
    }

    public function test_unexpected_error_returns_500_without_leaking_details_when_debug_off(): void
    {
        config(['app.debug' => false]);
        Route::get('/api/_test/boom', fn () => throw new \RuntimeException('rahasia: password db = xyz'));

        $response = $this->getJson('/api/_test/boom');

        $this->assertEnvelope($response, 500);
        $this->assertStringNotContainsString('rahasia', $response->getContent());
        $this->assertStringNotContainsString('xyz', $response->getContent());
    }

    public function test_debug_flag_is_read_from_config_not_env(): void
    {
        // Setelah config:cache, env() mengembalikan null. Perilaku harus
        // mengikuti config('app.debug'), bukan env('APP_DEBUG').
        config(['app.debug' => true]);
        putenv('APP_DEBUG=false');
        $_ENV['APP_DEBUG'] = 'false';
        $_SERVER['APP_DEBUG'] = 'false';

        Route::get('/api/_test/boom-debug', fn () => throw new \RuntimeException('detail-debug'));

        $response = $this->getJson('/api/_test/boom-debug');

        $this->assertEnvelope($response, 500);
        $this->assertStringContainsString('detail-debug', $response->getContent());
    }

    public function test_hmac_failure_still_returns_401_envelope(): void
    {
        $response = $this->getJson('/api/v1/news');

        $this->assertEnvelope($response, 401);
    }

    public function test_manual_error_responses_include_null_errors_key_and_preserve_messages(): void
    {
        $this->withHmac()->getJson('/api/v1/articles/slug-tidak-ada')
            ->assertStatus(404)
            ->assertJsonPath('success', false)
            ->assertJsonPath('status_code', 404)
            ->assertJsonPath('message', 'Artikel tidak ditemukan.')
            ->assertJsonPath('errors', null)
            ->assertJsonStructure(['success', 'status_code', 'message', 'errors']);

        $this->withHmac()->getJson('/api/v1/promotions/slug-tidak-ada')
            ->assertStatus(404)
            ->assertJsonPath('success', false)
            ->assertJsonPath('status_code', 404)
            ->assertJsonPath('message', 'Promosi tidak ditemukan.')
            ->assertJsonPath('errors', null)
            ->assertJsonStructure(['success', 'status_code', 'message', 'errors']);

        $this->withHmac()->getJson('/api/v1/preview/unknown_module/1?token=invalid')
            ->assertStatus(404)
            ->assertJsonPath('success', false)
            ->assertJsonPath('status_code', 404)
            ->assertJsonPath('message', 'Modul pratinjau tidak dikenali.')
            ->assertJsonPath('errors', null)
            ->assertJsonStructure(['success', 'status_code', 'message', 'errors']);

        config(['web_frontend.preview_secret' => 'test-preview-secret']);
        $this->withHmac()->getJson('/api/v1/preview/news/1?token=tampered.token')
            ->assertStatus(403)
            ->assertJsonPath('success', false)
            ->assertJsonPath('status_code', 403)
            ->assertJsonPath('message', 'Token pratinjau tidak valid atau sudah kedaluwarsa.')
            ->assertJsonPath('errors', null)
            ->assertJsonStructure(['success', 'status_code', 'message', 'errors']);

        $signed = app(ContentPreviewService::class)->signDraftToken('news', 999999, 'id');
        $this->withHmac()->getJson('/api/v1/preview/news/999999?token='.urlencode($signed['token']))
            ->assertStatus(404)
            ->assertJsonPath('success', false)
            ->assertJsonPath('status_code', 404)
            ->assertJsonPath('message', 'Konten pratinjau tidak ditemukan.')
            ->assertJsonPath('errors', null)
            ->assertJsonStructure(['success', 'status_code', 'message', 'errors']);
    }

    public function test_collection_and_custom_endpoints_expose_additive_success_envelope(): void
    {
        $form = DynamicForm::create([
            'title' => 'Form Envelope Test',
            'slug' => 'form-envelope-test',
            'mode' => DynamicFormMode::Questionnaire->value,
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
            'schema_snapshot' => ['sections' => []],
        ]);
        $form->update(['published_version_id' => $version->id]);

        $paths = [
            '/api/v1/news',
            '/api/v1/doctors',
            '/api/v1/banner-promotions',
            '/api/v1/lead-topics',
            '/api/v1/poli-references',
            '/api/v1/forms',
            '/api/v1/forms/'.$form->public_token,
        ];

        foreach ($paths as $path) {
            $this->withHmac()->getJson($path)
                ->assertOk()
                ->assertJsonPath('success', true)
                ->assertJsonPath('status_code', 200)
                ->assertJsonPath('message', 'Data retrieved successfully.')
                ->assertJsonStructure(['success', 'status_code', 'message', 'data']);
        }
    }

    public function test_legacy_api_prefix_returns_404_json_and_cms_admin_path_is_isolated(): void
    {
        foreach (['/cms/api/v1/news', '/api/v1/cms/news'] as $legacyPath) {
            $this->assertEnvelope($this->withHmac()->getJson($legacyPath), 404);
        }

        $this->get('/cms/admin')->assertNotFound();
        $this->get('/cms/admin/login')->assertNotFound();
    }

    public function test_authorization_cms_hmac_fallback_supports_get_post_and_rejects_invalid_or_smuggled_headers(): void
    {
        $consId = 'WEB-TEST';
        $secret = 'secret-test';
        config([
            'cms_api.clients' => [$consId => $secret],
            'cms_api.tolerance_minutes' => 5,
        ]);
        $timestamp = (string) time();
        $getSig = base64_encode(hash_hmac('sha256', $timestamp.$consId, $secret, true));

        // 1. GET hanya dengan Authorization: CmsHmac (tanpa header X-*).
        $this->getJson('/api/v1/news', [
            'Authorization' => "CmsHmac cons_id={$consId}, timestamp={$timestamp}, signature=\"{$getSig}\"",
        ])->assertOk();

        // 2. POST raw JSON {} hanya dengan Authorization: CmsHmac -> 422 validasi (bukan 401).
        $rawBody = '{}';
        $postSig = base64_encode(hash_hmac('sha256', $timestamp.$consId.$rawBody, $secret, true));
        $this->call(
            'POST',
            '/api/v1/feedbacks',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_AUTHORIZATION' => "CmsHmac cons_id={$consId}, timestamp={$timestamp}, signature={$postSig}",
            ],
            $rawBody
        )->assertStatus(422);

        // 3. Mode both ketika sebagian header X-* terpotong namun X-Cons-ID yang tersisa cocok.
        $this->getJson('/api/v1/news', [
            'X-Cons-ID' => $consId,
            'Authorization' => "CmsHmac cons_id={$consId}, timestamp={$timestamp}, signature={$getSig}",
        ])->assertOk();

        // 4. Penolakan 401: signature salah, timestamp kedaluwarsa, scheme salah, duplikat, key tak dikenal, mixed-source, konflik smuggling.
        $expiredTs = (string) (time() - 600);
        $expiredSig = base64_encode(hash_hmac('sha256', $expiredTs.$consId, $secret, true));

        $invalidCases = [
            'wrong signature' => [
                'Authorization' => "CmsHmac cons_id={$consId}, timestamp={$timestamp}, signature=invalid==",
            ],
            'expired timestamp' => [
                'Authorization' => "CmsHmac cons_id={$consId}, timestamp={$expiredTs}, signature={$expiredSig}",
            ],
            'wrong scheme' => [
                'Authorization' => "Bearer cons_id={$consId}, timestamp={$timestamp}, signature={$getSig}",
            ],
            'duplicate key' => [
                'Authorization' => "CmsHmac cons_id={$consId}, cons_id={$consId}, timestamp={$timestamp}, signature={$getSig}",
            ],
            'unknown key' => [
                'Authorization' => "CmsHmac cons_id={$consId}, timestamp={$timestamp}, signature={$getSig}, foo=bar",
            ],
            'incomplete mixed-source borrow' => [
                'X-Cons-ID' => $consId,
                'Authorization' => "CmsHmac timestamp={$timestamp}, signature={$getSig}",
            ],
            'conflicting X-Cons-ID smuggling' => [
                'X-Cons-ID' => 'OTHER-CLIENT',
                'Authorization' => "CmsHmac cons_id={$consId}, timestamp={$timestamp}, signature={$getSig}",
            ],
        ];

        foreach ($invalidCases as $label => $headers) {
            $response = $this->getJson('/api/v1/news', $headers);
            $this->assertEnvelope($response, 401);
            $this->assertSame(401, $response->status(), "Expected 401 for case: {$label}");
        }
    }
}
