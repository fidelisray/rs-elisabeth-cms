<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\DynamicFormMode;
use App\Enums\DynamicFormStatus;
use App\Models\DynamicForm;
use App\Models\DynamicFormSubmission;
use App\Models\DynamicFormSubmissionAnswer;
use App\Services\DynamicForm\DynamicFormAnalyticsService;
use App\Services\DynamicForm\DynamicFormLogicEvaluator;
use App\Services\DynamicForm\DynamicFormVersionService;
use Filament\Facades\Filament;
use Filament\FontProviders\LocalFontProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class GoLiveHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_unused_sanctum_api_user_route_is_removed(): void
    {
        $this->getJson('/api/user')->assertNotFound();
    }

    public function test_trust_proxies_ignores_spoofed_headers_by_default_and_honors_configured_proxy(): void
    {
        Route::get('/_test/proxy-probe', static function (Request $request) {
            return response()->json([
                'ip' => $request->ip(),
                'is_secure' => $request->isSecure(),
                'scheme' => $request->getScheme(),
            ]);
        });

        // 1. Default (TRUSTED_PROXIES kosong / null): header X-Forwarded-* harus diabaikan.
        config(['trustedproxy.proxies' => null]);

        $this->withServerVariables(['REMOTE_ADDR' => '10.20.30.40'])
            ->withHeaders([
                'X-Forwarded-For' => '203.0.113.99',
                'X-Forwarded-Proto' => 'https',
            ])
            ->getJson('http://localhost/_test/proxy-probe')
            ->assertOk()
            ->assertExactJson([
                'ip' => '10.20.30.40',
                'is_secure' => false,
                'scheme' => 'http',
            ]);

        // 2. Saat CIDR/IP proxy RS dikonfigurasi di config('trustedproxy.proxies'), IP asli & HTTPS dihormati.
        config(['trustedproxy.proxies' => '10.20.30.0/24']);

        $this->withServerVariables(['REMOTE_ADDR' => '10.20.30.40'])
            ->withHeaders([
                'X-Forwarded-For' => '203.0.113.99',
                'X-Forwarded-Proto' => 'https',
            ])
            ->getJson('http://localhost/_test/proxy-probe')
            ->assertOk()
            ->assertExactJson([
                'ip' => '203.0.113.99',
                'is_secure' => true,
                'scheme' => 'https',
            ]);

        // 3. Klien di luar CIDR proxy tetap tidak dipercaya.
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
            ->withHeaders([
                'X-Forwarded-For' => '203.0.113.99',
                'X-Forwarded-Proto' => 'https',
            ])
            ->getJson('http://localhost/_test/proxy-probe')
            ->assertOk()
            ->assertExactJson([
                'ip' => '198.51.100.7',
                'is_secure' => false,
                'scheme' => 'http',
            ]);
    }

    public function test_admin_panel_uses_self_hosted_plus_jakarta_sans_without_google_cdn(): void
    {
        $panel = Filament::getPanel('admin');

        $this->assertSame('Plus Jakarta Sans', $panel->getFontFamily());
        $this->assertSame(LocalFontProvider::class, $panel->getFontProvider());

        $fontHtml = $panel->getFontHtml()->toHtml();
        $this->assertStringContainsString('/fonts/plus-jakarta-sans/index.css', $fontHtml);
        $this->assertStringNotContainsString('fonts.googleapis.com', $fontHtml);
        $this->assertStringNotContainsString('fonts.gstatic.com', $fontHtml);

        $this->assertFileExists(public_path('fonts/plus-jakarta-sans/index.css'));
        $this->assertFileExists(public_path('fonts/plus-jakarta-sans/plus-jakarta-sans-latin-wght.woff2'));
        $this->assertFileExists(public_path('fonts/plus-jakarta-sans/plus-jakarta-sans-latin-ext-wght.woff2'));
    }

    public function test_streaming_dynamic_form_analytics_produces_exact_aggregates_for_all_field_types_and_large_volume(): void
    {
        $versionService = app(DynamicFormVersionService::class);
        $analyticsService = app(DynamicFormAnalyticsService::class);

        $form = DynamicForm::create([
            'title' => 'Survei Streaming Skala',
            'slug' => 'survei-streaming-skala',
            'mode' => DynamicFormMode::Questionnaire,
            'locale' => 'id',
            'status' => DynamicFormStatus::Draft,
        ]);

        $versionService->syncDraftStructure($form, [
            [
                'section_key' => 'sec_main',
                'title' => 'Evaluasi Lengkap',
                'fields' => [
                    [
                        'field_key' => 'poli',
                        'type' => 'radio',
                        'label' => 'Poli Tujuan',
                        'is_required' => true,
                        'options' => [
                            'choices' => [
                                ['key' => 'jantung', 'label' => 'Poli Jantung'],
                                ['key' => 'anak', 'label' => 'Poli Anak'],
                            ],
                            'allow_other' => true,
                            'other_label' => 'Poli Lainnya',
                        ],
                    ],
                    [
                        'field_key' => 'fasilitas',
                        'type' => 'checkbox',
                        'label' => 'Fasilitas Dipakai',
                        'is_required' => false,
                        'options' => [
                            'choices' => [
                                ['key' => 'parkir', 'label' => 'Parkir'],
                                ['key' => 'farmasi', 'label' => 'Farmasi'],
                            ],
                            'allow_other' => true,
                        ],
                    ],
                    [
                        'field_key' => 'skor',
                        'type' => 'rating',
                        'label' => 'Penilaian Umum',
                        'is_required' => true,
                        'options' => ['max_stars' => 5],
                    ],
                    [
                        'field_key' => 'matriks',
                        'type' => 'matrix_grid',
                        'label' => 'Matriks Mutu',
                        'is_required' => false,
                        'options' => [
                            'rows' => [
                                ['key' => 'r_ramah', 'label' => 'Keramahan'],
                                ['key' => 'r_cepat', 'label' => 'Kecepatan'],
                            ],
                            'columns' => [
                                ['key' => 'c_puas', 'label' => 'Puas', 'score' => 4],
                                ['key' => 'c_cukup', 'label' => 'Cukup', 'score' => 2],
                            ],
                        ],
                    ],
                    [
                        'field_key' => 'lampiran',
                        'type' => 'file_upload',
                        'label' => 'Bukti Kunjungan',
                        'is_required' => false,
                    ],
                    [
                        'field_key' => 'komentar',
                        'type' => 'short_text',
                        'label' => 'Komentar Singkat',
                        'is_required' => false,
                    ],
                ],
            ],
        ]);

        $version = $versionService->publishDraftVersion($form);

        // Sisipkan 200 respons terstruktur (4 pola berulang x 50 = 200 respons, 1.400 baris jawaban)
        $baseTime = Carbon::parse('2026-12-01 08:00:00');
        $answerRows = [];

        for ($i = 1; $i <= 200; $i++) {
            $pattern = $i % 4;
            $sub = DynamicFormSubmission::create([
                'dynamic_form_id' => $form->id,
                'dynamic_form_version_id' => $version->id,
                'ticket_number' => sprintf('STR-%04d', $i),
                'answers' => [],
                'locale' => 'id',
                'source' => 'web_public',
                'submitted_at' => $baseTime->copy()->addMinutes($i),
            ]);

            $radioVal = match ($pattern) {
                1 => 'jantung',
                2 => 'anak',
                3 => 'jantung',
                default => DynamicFormLogicEvaluator::OTHER_CHOICE_KEY,
            };
            $radioJson = $pattern === 0 ? json_encode(['other_text' => "Poli Khusus #{$i}"]) : null;
            $ratingVal = match ($pattern) {
                1 => 5,
                2 => 4,
                3 => 3,
                default => 2,
            };
            $selectedCheck = match ($pattern) {
                1 => ['selected' => ['parkir', 'farmasi']],
                2 => ['selected' => ['parkir']],
                3 => ['selected' => ['farmasi']],
                default => ['selected' => [DynamicFormLogicEvaluator::OTHER_CHOICE_KEY], 'other_text' => "Lain #{$i}"],
            };
            $matCol = ($pattern === 1 || $pattern === 3) ? 'c_puas' : 'c_cukup';

            $nowStr = $baseTime->copy()->addMinutes($i)->toDateTimeString();
            $answerRows[] = [
                'submission_id' => $sub->id,
                'dynamic_form_id' => $form->id,
                'dynamic_form_version_id' => $version->id,
                'field_key' => 'poli',
                'field_type' => 'radio',
                'row_key' => null,
                'value_text' => $radioVal,
                'value_number' => null,
                'value_json' => $radioJson,
                'created_at' => $nowStr,
            ];
            $answerRows[] = [
                'submission_id' => $sub->id,
                'dynamic_form_id' => $form->id,
                'dynamic_form_version_id' => $version->id,
                'field_key' => 'fasilitas',
                'field_type' => 'checkbox',
                'row_key' => null,
                'value_text' => null,
                'value_number' => null,
                'value_json' => json_encode($selectedCheck),
                'created_at' => $nowStr,
            ];
            $answerRows[] = [
                'submission_id' => $sub->id,
                'dynamic_form_id' => $form->id,
                'dynamic_form_version_id' => $version->id,
                'field_key' => 'skor',
                'field_type' => 'rating',
                'row_key' => null,
                'value_text' => (string) $ratingVal,
                'value_number' => $ratingVal,
                'value_json' => null,
                'created_at' => $nowStr,
            ];
            $answerRows[] = [
                'submission_id' => $sub->id,
                'dynamic_form_id' => $form->id,
                'dynamic_form_version_id' => $version->id,
                'field_key' => 'matriks',
                'field_type' => 'matrix_grid',
                'row_key' => 'r_ramah',
                'value_text' => $matCol,
                'value_number' => null,
                'value_json' => json_encode([$matCol]),
                'created_at' => $nowStr,
            ];
            $answerRows[] = [
                'submission_id' => $sub->id,
                'dynamic_form_id' => $form->id,
                'dynamic_form_version_id' => $version->id,
                'field_key' => 'matriks',
                'field_type' => 'matrix_grid',
                'row_key' => 'r_cepat',
                'value_text' => 'c_puas',
                'value_number' => null,
                'value_json' => json_encode(['c_puas']),
                'created_at' => $nowStr,
            ];
            $answerRows[] = [
                'submission_id' => $sub->id,
                'dynamic_form_id' => $form->id,
                'dynamic_form_version_id' => $version->id,
                'field_key' => 'lampiran',
                'field_type' => 'file_upload',
                'row_key' => null,
                'value_text' => null,
                'value_number' => null,
                'value_json' => json_encode([[
                    'upload_id' => $i,
                    'original_name' => "bukti-{$i}.pdf",
                    'mime_type' => 'application/pdf',
                    'size_bytes' => 2048,
                ]]),
                'created_at' => $nowStr,
            ];
            $answerRows[] = [
                'submission_id' => $sub->id,
                'dynamic_form_id' => $form->id,
                'dynamic_form_version_id' => $version->id,
                'field_key' => 'komentar',
                'field_type' => 'short_text',
                'row_key' => null,
                'value_text' => "Komentar responden #{$i}",
                'value_number' => null,
                'value_json' => null,
                'created_at' => $nowStr,
            ];
        }

        foreach (array_chunk($answerRows, 250) as $chunk) {
            DynamicFormSubmissionAnswer::insert($chunk);
        }

        $result = $analyticsService->summarize($form->fresh());
        $byKey = collect($result['questions'])->keyBy('field_key');

        $this->assertSame(200, $result['summary']['total_submissions']);
        $this->assertSame(100.0, $result['summary']['avg_fill_rate']);

        // Radio: jantung=100 (50%), anak=50 (25%), __other__=50 (25%), other_samples max 5 terbaru (DESC)
        $radio = $byKey['poli'];
        $radioDist = collect($radio['distribution'])->keyBy('key');
        $this->assertSame(200, $radio['answered_count']);
        $this->assertSame(100, $radioDist['jantung']['count']);
        $this->assertSame(50, $radioDist['anak']['count']);
        $this->assertSame(50, $radioDist[DynamicFormLogicEvaluator::OTHER_CHOICE_KEY]['count']);
        $this->assertCount(5, $radio['other_samples']);
        $this->assertSame('Poli Khusus #200', $radio['other_samples'][0]);

        // Checkbox: parkir=100, farmasi=100, __other__=50
        $checkbox = $byKey['fasilitas'];
        $checkDist = collect($checkbox['distribution'])->keyBy('key');
        $this->assertSame(100, $checkDist['parkir']['count']);
        $this->assertSame(100, $checkDist['farmasi']['count']);
        $this->assertSame(50, $checkDist[DynamicFormLogicEvaluator::OTHER_CHOICE_KEY]['count']);
        $this->assertCount(5, $checkbox['other_samples']);

        // Rating: 50x(5+4+3+2) => avg = 3.5, median = (3+4)/2 = 3.5
        $rating = $byKey['skor'];
        $this->assertSame(200, $rating['answered_count']);
        $this->assertSame(3.5, $rating['average']);
        $this->assertSame(3.5, $rating['median']);

        // Matrix: answered_count distinct submission = 200 (meski 2 baris per submission!)
        $matrix = $byKey['matriks'];
        $this->assertSame(200, $matrix['answered_count']);
        $mRows = collect($matrix['rows'])->keyBy('row_key');
        $this->assertSame(200, $mRows['r_ramah']['answered_count']);
        $this->assertSame(3.0, $mRows['r_ramah']['avg_score']); // 100x4 + 100x2 = 600 / 200 = 3.0
        $this->assertSame(4.0, $mRows['r_cepat']['avg_score']); // 200x4 / 200 = 4.0

        // Files: capped 15 terbaru dengan Carbon submitted_at
        $files = $byKey['lampiran'];
        $this->assertSame(200, $files['answered_count']);
        $this->assertCount(15, $files['recent_files']);
        $this->assertSame('bukti-200.pdf', $files['recent_files'][0]['original_name']);
        $this->assertInstanceOf(Carbon::class, $files['recent_files'][0]['submitted_at']);
        $this->assertTrue($files['recent_files'][0]['can_inline_preview']);

        // Text: capped 15 terbaru dengan Carbon submitted_at
        $texts = $byKey['komentar'];
        $this->assertSame(200, $texts['answered_count']);
        $this->assertCount(15, $texts['recent_responses']);
        $this->assertSame('Komentar responden #200', $texts['recent_responses'][0]['value']);
        $this->assertInstanceOf(Carbon::class, $texts['recent_responses'][0]['submitted_at']);
    }
}
