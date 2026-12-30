<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\DynamicFormMode;
use App\Enums\DynamicFormStatus;
use App\Models\Article;
use App\Models\DynamicForm;
use App\Models\DynamicFormSubmission;
use App\Models\DynamicFormSubmissionAnswer;
use App\Services\DynamicForm\DynamicFormAnalyticsService;
use App\Services\DynamicForm\DynamicFormLogicEvaluator;
use App\Services\DynamicForm\DynamicFormVersionService;
use App\Support\CmsApiClients;
use Filament\Facades\Filament;
use Filament\FontProviders\LocalFontProvider;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpFoundation\Cookie;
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

    public function test_console_schedule_registers_all_six_production_maintenance_alert_and_sync_jobs_in_wib(): void
    {
        /** @var Schedule $schedule */
        $schedule = app(Schedule::class);
        $events = collect($schedule->events());

        $expectedCommands = [
            'dokter:refresh',
            'app:dynamic-forms:cleanup-uploads',
            'app:content:publish-scheduled',
            'queue:prune-failed --hours=168',
            'app:ops:check-alerts',
            'app:ops:prune-notifications',
            'poli:sync',
        ];

        foreach ($expectedCommands as $commandFragment) {
            $event = $events->first(
                static fn ($e): bool => is_string($e->command) && str_contains($e->command, $commandFragment),
            );

            $this->assertNotNull($event, "Scheduled command '{$commandFragment}' must be registered.");
            $this->assertSame('Asia/Jakarta', $event->timezone);
            $this->assertTrue($event->withoutOverlapping);
            $this->assertTrue($event->onOneServer);
        }
    }

    public function test_application_queries_do_not_use_non_sargable_coalesce_on_submitted_at(): void
    {
        $offenders = [];

        foreach (File::allFiles(app_path()) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $contents = File::get($file->getPathname());
            if (preg_match('/COALESCE\s*\(\s*submitted_at/i', $contents) === 1) {
                $offenders[] = $file->getRelativePathname();
            }
        }

        $this->assertSame([], $offenders, 'Non-sargable COALESCE(submitted_at, ...) found in: '.implode(', ', $offenders));
    }

    public function test_openresty_forwarded_scheme_and_host_aware_https_protect_domain_while_allowing_lan_ip_access(): void
    {
        Route::middleware('web')->get('/_test/https-probe', static function (Request $request) {
            return response()->json([
                'is_secure' => $request->isSecure(),
                'scheme' => $request->getScheme(),
                'host' => $request->getHost(),
                'generated_url' => url('/admin/login'),
            ]);
        });

        $findSessionCookie = static function (array $cookies, string $cookieName): ?Cookie {
            foreach ($cookies as $cookie) {
                if ($cookie instanceof Cookie && $cookie->getName() === $cookieName) {
                    return $cookie;
                }
            }

            return null;
        };

        $sessionCookieName = (string) config('session.cookie');
        config([
            'app.url' => 'https://cms.rs-elisabeth.com',
            'session.secure' => null,
            'trustedproxy.proxies' => '127.0.0.1,10.0.0.0/8,172.16.0.0/12,192.168.0.0/16',
            'trustedproxy.force_https' => false,
        ]);

        // 1. OpenResty terpercaya mengirim X-Forwarded-Scheme: https (termasuk saat X-Forwarded-Proto masih http).
        $openRestyResponse = $this->flushHeaders()
            ->withServerVariables(['REMOTE_ADDR' => '172.17.12.1'])
            ->get('http://cms.rs-elisabeth.com/_test/https-probe', [
                'Host' => 'cms.rs-elisabeth.com',
                'X-Forwarded-Proto' => 'http',
                'X-Forwarded-Scheme' => 'https',
            ])
            ->assertOk()
            ->assertExactJson([
                'is_secure' => true,
                'scheme' => 'https',
                'host' => 'cms.rs-elisabeth.com',
                'generated_url' => 'https://cms.rs-elisabeth.com/admin/login',
            ]);

        $openRestyCookie = $findSessionCookie($openRestyResponse->headers->getCookies(), $sessionCookieName);
        $this->assertNotNull($openRestyCookie);
        $this->assertTrue($openRestyCookie->isSecure());

        // 2. Host-Aware APP_FORCE_HTTPS=true: domain produksi memaksa HTTPS & cookie Secure meski header proxy kosong.
        config(['trustedproxy.force_https' => true]);

        $domainResponse = $this->flushHeaders()
            ->withServerVariables(['REMOTE_ADDR' => '172.17.12.1'])
            ->get('http://cms.rs-elisabeth.com/_test/https-probe', [
                'Host' => 'cms.rs-elisabeth.com',
            ])
            ->assertOk()
            ->assertExactJson([
                'is_secure' => true,
                'scheme' => 'https',
                'host' => 'cms.rs-elisabeth.com',
                'generated_url' => 'https://cms.rs-elisabeth.com/admin/login',
            ]);

        $domainCookie = $findSessionCookie($domainResponse->headers->getCookies(), $sessionCookieName);
        $this->assertNotNull($domainCookie);
        $this->assertTrue($domainCookie->isSecure());

        // 3. Akses langsung via IP LAN server (172.17.12.3:2302) tetap HTTP tanpa cookie Secure & tanpa kebocoran forceScheme.
        $lanResponse = $this->flushHeaders()
            ->withServerVariables(['REMOTE_ADDR' => '172.17.12.50'])
            ->get('http://172.17.12.3:2302/_test/https-probe', [
                'Host' => '172.17.12.3:2302',
            ])
            ->assertOk()
            ->assertExactJson([
                'is_secure' => false,
                'scheme' => 'http',
                'host' => '172.17.12.3',
                'generated_url' => 'http://172.17.12.3:2302/admin/login',
            ]);

        $lanCookie = $findSessionCookie($lanResponse->headers->getCookies(), $sessionCookieName);
        $this->assertNotNull($lanCookie);
        $this->assertFalse($lanCookie->isSecure());

        // 4. Healthcheck localhost tetap HTTP walau APP_FORCE_HTTPS=true.
        $this->flushHeaders()
            ->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->get('http://localhost/_test/https-probe')
            ->assertOk()
            ->assertExactJson([
                'is_secure' => false,
                'scheme' => 'http',
                'host' => 'localhost',
                'generated_url' => 'http://localhost/admin/login',
            ]);

        // 5. Klien eksternal tidak terpercaya memalsukan X-Forwarded-Scheme & X-Forwarded-Host harus diabaikan.
        $spoofedResponse = $this->flushHeaders()
            ->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])
            ->get('http://172.17.12.3:2302/_test/https-probe', [
                'Host' => '172.17.12.3:2302',
                'X-Forwarded-Host' => 'cms.rs-elisabeth.com',
                'X-Forwarded-Scheme' => 'https',
                'X-Forwarded-Proto' => 'https',
            ])
            ->assertOk()
            ->assertExactJson([
                'is_secure' => false,
                'scheme' => 'http',
                'host' => '172.17.12.3',
                'generated_url' => 'http://172.17.12.3:2302/admin/login',
            ]);

        $spoofedCookie = $findSessionCookie($spoofedResponse->headers->getCookies(), $sessionCookieName);
        $this->assertNotNull($spoofedCookie);
        $this->assertFalse($spoofedCookie->isSecure());
    }

    public function test_destructive_database_commands_can_be_prohibited_for_production_schema_freeze(): void
    {
        $this->assertFalse((bool) config('database.prohibit_destructive'));

        DB::prohibitDestructiveCommands(true);

        try {
            $exitCode = Artisan::call('db:wipe', ['--force' => true]);
            $output = Artisan::output();

            $this->assertSame(1, $exitCode);
            $this->assertStringContainsString('prohibited', strtolower($output));
        } finally {
            DB::prohibitDestructiveCommands(false);
        }
    }

    public function test_swagger_documentation_endpoints_return_404_when_disabled(): void
    {
        config(['l5-swagger.enabled' => false]);

        $this->get('/api/documentation')->assertNotFound();
        $this->get('/docs/api-docs.json')->assertNotFound();
    }

    public function test_generated_swagger_spec_covers_previously_missing_endpoints(): void
    {
        $specPath = storage_path('api-docs/api-docs.json');
        $this->assertFileExists($specPath);

        $decoded = json_decode((string) File::get($specPath), true);
        $this->assertIsArray($decoded);
        $paths = array_keys((array) ($decoded['paths'] ?? []));

        foreach ([
            '/api/v1/doctors',
            '/api/v1/doctors/{paramedicCode}',
            '/api/v1/feedbacks',
            '/api/v1/questionnaires/schema',
            '/api/v1/questionnaires/{type}',
        ] as $expectedPath) {
            $this->assertContains($expectedPath, $paths, "Missing OpenAPI path: {$expectedPath}");
        }

        $operationCount = 0;
        foreach ((array) ($decoded['paths'] ?? []) as $path => $methods) {
            $this->assertStringStartsWith('/api/v1/', (string) $path);
            $this->assertStringNotContainsString('/api/v1/cms', (string) $path);
            $operationCount += count((array) $methods);
        }
        $this->assertSame(27, $operationCount);
    }

    public function test_public_robots_txt_disallows_all_crawlers(): void
    {
        $robotsPath = public_path('robots.txt');
        $this->assertFileExists($robotsPath);

        $content = File::get($robotsPath);
        $this->assertStringContainsString('User-agent: *', $content);
        $this->assertStringContainsString('Disallow: /', $content);
    }

    public function test_trusted_proxy_ignores_x_forwarded_port_on_web_and_api_pagination_urls(): void
    {
        Route::middleware('web')->get('/_test/port-probe', static function () {
            return response()->json([
                'generated_url' => url('/admin/login'),
                'paginator_path' => Paginator::resolveCurrentPath(),
            ]);
        });

        $consId = 'WEB-TEST';
        $secret = 'secret-test';
        $timestamp = (string) time();
        $signature = base64_encode(hash_hmac('sha256', $timestamp.$consId, $secret, true));

        config([
            'trustedproxy.proxies' => '127.0.0.1,10.0.0.0/8,172.16.0.0/12,192.168.0.0/16',
            'cms_api.clients' => [$consId => $secret],
        ]);

        Article::factory()->create([
            'is_active' => true,
            'published_at' => now()->subMinute(),
        ]);

        $proxyHeaders = [
            'Host' => 'latu.rs-elisabeth.com',
            'X-Forwarded-Host' => 'latu.rs-elisabeth.com',
            'X-Forwarded-Proto' => 'https',
            'X-Forwarded-Port' => '2302',
            // cms_nginx mengirim nilai kosong untuk trafik yang bukan dari API Gateway.
            'X-Forwarded-Prefix' => '',
        ];

        $this->flushHeaders()
            ->withServerVariables(['REMOTE_ADDR' => '172.17.12.1'])
            ->get('http://latu.rs-elisabeth.com/_test/port-probe', $proxyHeaders)
            ->assertOk()
            ->assertExactJson([
                'generated_url' => 'https://latu.rs-elisabeth.com/admin/login',
                'paginator_path' => 'https://latu.rs-elisabeth.com/_test/port-probe',
            ]);

        $apiResponse = $this->flushHeaders()
            ->withServerVariables(['REMOTE_ADDR' => '172.17.12.1'])
            ->getJson('http://latu.rs-elisabeth.com/api/v1/articles?lang=id', array_merge($proxyHeaders, [
                'X-Cons-ID' => $consId,
                'X-Timestamp' => $timestamp,
                'X-Signature' => $signature,
            ]))
            ->assertOk()
            ->assertHeader('Content-Language', 'id');

        $this->assertStringContainsString('Accept-Language', (string) $apiResponse->headers->get('Vary'));
        $this->assertSame('https://latu.rs-elisabeth.com/api/v1/articles', $apiResponse->json('meta.path'));

        // API Gateway memotong /cms dari alamat publik; cms_nginx mengirimkannya kembali lewat X-Forwarded-Prefix.
        $geniHeaders = [
            'Host' => 'geni.rs-elisabeth.com',
            'X-Forwarded-Host' => 'geni.rs-elisabeth.com',
            'X-Forwarded-Proto' => 'https',
            'X-Forwarded-Port' => '2302',
            'X-Forwarded-Prefix' => '/cms',
            'X-Cons-ID' => $consId,
            'X-Timestamp' => $timestamp,
            'X-Signature' => $signature,
        ];
        $geniResponse = $this->flushHeaders()
            ->withServerVariables(['REMOTE_ADDR' => '172.17.12.1'])
            ->getJson('http://geni.rs-elisabeth.com/api/v1/articles?lang=id', $geniHeaders)
            ->assertOk();
        $this->assertSame('https://geni.rs-elisabeth.com/cms/api/v1/articles', $geniResponse->json('meta.path'));
        $this->assertStringStartsWith('https://geni.rs-elisabeth.com/cms/api/v1/articles?', (string) $geniResponse->json('links.first'));
        $this->assertStringNotContainsString(':2302', (string) $apiResponse->json('links.first'));
    }

    public function test_cms_api_clients_resolver_supports_multi_client_json_and_ignores_invalid_entries(): void
    {
        $resolved = CmsApiClients::resolve(
            'WEB-FRONT',
            'sec-web',
            '{"MOBILE-RS":"sec-mob","EMPTY":"","BAD":123,"  ":"ignored"}'
        );

        $this->assertSame([
            'WEB-FRONT' => 'sec-web',
            'MOBILE-RS' => 'sec-mob',
        ], $resolved);

        $this->assertSame(
            ['WEB-FRONT' => 'sec-web'],
            CmsApiClients::resolve('WEB-FRONT', 'sec-web', 'not-json')
        );

        config(['cms_api.clients' => $resolved]);

        $timestamp = (string) time();
        $signature = base64_encode(hash_hmac('sha256', $timestamp.'MOBILE-RS', 'sec-mob', true));

        $this->getJson('/api/v1/articles', [
            'X-Cons-ID' => 'MOBILE-RS',
            'X-Timestamp' => $timestamp,
            'X-Signature' => $signature,
        ])->assertOk();
    }

    public function test_cms_api_ip_rate_limiter_isolates_forwarded_client_ips_behind_trusted_gateway(): void
    {
        config([
            'trustedproxy.proxies' => '10.0.0.0/8,172.16.0.0/12,192.168.0.0/16',
            'cms_api.rate_limit_per_ip_per_minute' => 2,
            'cms_api.clients' => ['WEB-TEST' => 'secret-test'],
        ]);

        $badHeaders = [
            'X-Forwarded-For' => '198.51.100.10',
            'X-Cons-ID' => 'WEB-TEST',
            'X-Timestamp' => (string) time(),
            'X-Signature' => 'invalid-signature',
        ];

        $this->withServerVariables(['REMOTE_ADDR' => '172.17.12.1'])
            ->getJson('/api/v1/articles', $badHeaders)
            ->assertStatus(401);

        $this->withServerVariables(['REMOTE_ADDR' => '172.17.12.1'])
            ->getJson('/api/v1/articles', $badHeaders)
            ->assertStatus(401);

        $this->withServerVariables(['REMOTE_ADDR' => '172.17.12.1'])
            ->getJson('/api/v1/articles', $badHeaders)
            ->assertStatus(429);

        $timestamp = (string) time();
        $signature = base64_encode(hash_hmac('sha256', $timestamp.'WEB-TEST', 'secret-test', true));

        $this->withServerVariables(['REMOTE_ADDR' => '172.17.12.1'])
            ->getJson('/api/v1/articles', [
                'X-Forwarded-For' => '203.0.113.50',
                'X-Cons-ID' => 'WEB-TEST',
                'X-Timestamp' => $timestamp,
                'X-Signature' => $signature,
            ])
            ->assertOk();
    }

    public function test_cms_nginx_config_restricts_gateway_to_api_v1_and_safely_forwards_proxy_and_auth_headers(): void
    {
        $nginxConfig = File::get(base_path('docker/nginx/default.conf'));

        $this->assertStringContainsString('"~*^1:/api/v1/(?![^?]*(\.\.|%2e))" 0;', $nginxConfig);
        $this->assertStringNotContainsString('/(cms/)?api/v1/', $nginxConfig);
        $this->assertStringContainsString('fastcgi_param HTTP_X_FORWARDED_PREFIX $gateway_prefix;', $nginxConfig);
        $this->assertStringNotContainsString('HTTP_X_FORWARDED_PREFIX $gateway_prefix if_not_empty;', $nginxConfig);
        $this->assertStringContainsString('fastcgi_param HTTP_X_FORWARDED_HOST $gateway_forwarded_host if_not_empty;', $nginxConfig);
        $this->assertStringContainsString('fastcgi_param HTTP_X_FORWARDED_PROTO $gateway_forwarded_proto if_not_empty;', $nginxConfig);
        $this->assertStringContainsString('fastcgi_param HTTP_AUTHORIZATION $http_authorization if_not_empty;', $nginxConfig);
    }
}
