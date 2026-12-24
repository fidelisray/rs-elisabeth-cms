<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\DynamicFormMode;
use App\Enums\DynamicFormStatus;
use App\Filament\Resources\DynamicForms\Pages\ManageDynamicFormAnalytics;
use App\Filament\Resources\DynamicFormSubmissions\Pages\ListDynamicFormSubmissions;
use App\Models\AuditLog;
use App\Models\DynamicForm;
use App\Models\DynamicFormSubmission;
use App\Models\DynamicFormUpload;
use App\Models\User;
use App\Services\DynamicForm\DynamicFormAnalyticsService;
use App\Services\DynamicForm\DynamicFormAnswerFilterService;
use App\Services\DynamicForm\DynamicFormExportService;
use App\Services\DynamicForm\DynamicFormLogicEvaluator;
use App\Services\DynamicForm\DynamicFormSubmissionService;
use App\Services\DynamicForm\DynamicFormVersionService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Concerns\SeedsTestRolesAndUsers;
use Tests\TestCase;

class DynamicFormAnswerFilterTest extends TestCase
{
    use RefreshDatabase;
    use SeedsTestRolesAndUsers;

    private User $superAdmin;

    private DynamicForm $form;

    /**
     * @var array<string, DynamicFormSubmission>
     */
    private array $submissions = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedDefaultTestUsersAndRoles();
        $this->artisan('app:super-admin:init', ['--email' => 'admin@rs-elisabeth.com'])->assertExitCode(0);

        $this->superAdmin = User::where('email', 'admin@rs-elisabeth.com')->firstOrFail();
        $this->superAdmin->update(['must_change_password' => false]);
        RateLimiter::clear('panel-export:'.$this->superAdmin->id);

        config(['filesystems.dynamic_form_private_disk' => 'private-test']);
        Storage::fake('private-test');

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->seedRichFormAndSubmissions();
    }

    public function test_answer_filter_covers_all_field_types_and_prevents_checkbox_and_like_wildcard_false_positives(): void
    {
        $analytics = app(DynamicFormAnalyticsService::class);
        $filterService = app(DynamicFormAnswerFilterService::class);

        // InfoBlock wajib dikecualikan dari katalog field dapat-difilter
        $fields = $filterService->filterableFieldsForForm($this->form);
        $this->assertArrayNotHasKey('info_pengantar', $fields);
        $this->assertArrayHasKey('unit_radio', $fields);

        // 1. Radio (pilihan biasa & __other__)
        $radioIds = $analytics->filteredSubmissionsQuery($this->form, answerFilter: [
            'field_key' => 'unit_radio',
            'operator' => DynamicFormAnswerFilterService::OP_EQUALS,
            'value' => 'rawat_jalan',
        ])->pluck('id')->all();
        $this->assertSame([$this->submissions['alpha']->id], $radioIds);

        $otherIds = $analytics->filteredSubmissionsQuery($this->form, answerFilter: [
            'field_key' => 'unit_radio',
            'operator' => DynamicFormAnswerFilterService::OP_EQUALS,
            'value' => DynamicFormLogicEvaluator::OTHER_CHOICE_KEY,
        ])->pluck('id')->all();
        $this->assertSame([$this->submissions['gamma']->id], $otherIds);

        // 2. Dropdown
        $dropdownIds = $analytics->filteredSubmissionsQuery($this->form, answerFilter: [
            'field_key' => 'layanan_dropdown',
            'operator' => DynamicFormAnswerFilterService::OP_EQUALS,
            'value' => 'bpjs',
        ])->pluck('id')->all();
        $this->assertEqualsCanonicalizing(
            [$this->submissions['alpha']->id, $this->submissions['gamma']->id],
            $dropdownIds,
        );

        // 3. Checkbox: 'igd' TIDAK boleh mencocokkan 'igd_khusus' (anti false-positive substring)
        $checkboxIds = $analytics->filteredSubmissionsQuery($this->form, answerFilter: [
            'field_key' => 'fasilitas_checkbox',
            'operator' => DynamicFormAnswerFilterService::OP_CONTAINS_OPTION,
            'value' => 'igd',
        ])->pluck('id')->all();
        $this->assertSame([$this->submissions['alpha']->id], $checkboxIds);

        $checkboxSpecialIds = $analytics->filteredSubmissionsQuery($this->form, answerFilter: [
            'field_key' => 'fasilitas_checkbox',
            'operator' => DynamicFormAnswerFilterService::OP_CONTAINS_OPTION,
            'value' => 'igd_khusus',
        ])->pluck('id')->all();
        $this->assertSame([$this->submissions['beta']->id], $checkboxSpecialIds);

        // 4. Numeric Rating & Linear Scale (termasuk perbandingan numerik 10 >= 2)
        $scaleGteIds = $analytics->filteredSubmissionsQuery($this->form, answerFilter: [
            'field_key' => 'skala_linier',
            'operator' => DynamicFormAnswerFilterService::OP_GTE,
            'value' => '9',
        ])->pluck('id')->all();
        $this->assertSame([$this->submissions['alpha']->id], $scaleGteIds);

        $ratingLteIds = $analytics->filteredSubmissionsQuery($this->form, answerFilter: [
            'field_key' => 'kepuasan_rating',
            'operator' => DynamicFormAnswerFilterService::OP_LTE,
            'value' => '2',
        ])->pluck('id')->all();
        $this->assertSame([$this->submissions['beta']->id], $ratingLteIds);

        // 5. Matrix Grid (baris spesifik vs semua baris)
        $matrixSpecificIds = $analytics->filteredSubmissionsQuery($this->form, answerFilter: [
            'field_key' => 'matriks_pelayanan',
            'row_key' => 'dokter',
            'operator' => DynamicFormAnswerFilterService::OP_EQUALS,
            'value' => 'kurang',
        ])->pluck('id')->all();
        $this->assertSame([$this->submissions['beta']->id], $matrixSpecificIds);

        $matrixAllRowsIds = $analytics->filteredSubmissionsQuery($this->form, answerFilter: [
            'field_key' => 'matriks_pelayanan',
            'row_key' => DynamicFormAnswerFilterService::ALL_MATRIX_ROWS,
            'operator' => DynamicFormAnswerFilterService::OP_EQUALS,
            'value' => 'kurang',
        ])->pluck('id')->all();
        $this->assertEqualsCanonicalizing(
            [$this->submissions['beta']->id, $this->submissions['gamma']->id],
            $matrixAllRowsIds,
        );

        // 6. Short Text: contains case-insensitive, equals case-insensitive, dan escaping wildcard % dan _
        $textContainsIds = $analytics->filteredSubmissionsQuery($this->form, answerFilter: [
            'field_key' => 'catatan_singkat',
            'operator' => DynamicFormAnswerFilterService::OP_CONTAINS,
            'value' => 'ramah',
        ])->pluck('id')->all();
        $this->assertSame([$this->submissions['alpha']->id], $textContainsIds);

        $wildcardPercentIds = $analytics->filteredSubmissionsQuery($this->form, answerFilter: [
            'field_key' => 'catatan_singkat',
            'operator' => DynamicFormAnswerFilterService::OP_CONTAINS,
            'value' => '100%',
        ])->pluck('id')->all();
        $this->assertSame([$this->submissions['beta']->id], $wildcardPercentIds);

        $wildcardUnderscoreIds = $analytics->filteredSubmissionsQuery($this->form, answerFilter: [
            'field_key' => 'catatan_singkat',
            'operator' => DynamicFormAnswerFilterService::OP_CONTAINS,
            'value' => 'kode_vip',
        ])->pluck('id')->all();
        $this->assertSame([$this->submissions['gamma']->id], $wildcardUnderscoreIds);

        $textEqualsIds = $analytics->filteredSubmissionsQuery($this->form, answerFilter: [
            'field_key' => 'catatan_singkat',
            'operator' => DynamicFormAnswerFilterService::OP_EQUALS,
            'value' => 'diskon 100% jelas',
        ])->pluck('id')->all();
        $this->assertSame([$this->submissions['beta']->id], $textEqualsIds);

        // 7. Date & Time
        $dateIds = $analytics->filteredSubmissionsQuery($this->form, answerFilter: [
            'field_key' => 'tanggal_kunjungan',
            'operator' => DynamicFormAnswerFilterService::OP_GTE,
            'value' => '2026-11-15',
        ])->pluck('id')->all();
        $this->assertSame([$this->submissions['gamma']->id], $dateIds);

        $timeIds = $analytics->filteredSubmissionsQuery($this->form, answerFilter: [
            'field_key' => 'jam_kunjungan',
            'operator' => DynamicFormAnswerFilterService::OP_LTE,
            'value' => '09:00',
        ])->pluck('id')->all();
        $this->assertSame([$this->submissions['alpha']->id], $timeIds);

        // 8. File Upload (has_files vs no_files)
        $hasFilesIds = $analytics->filteredSubmissionsQuery($this->form, answerFilter: [
            'field_key' => 'lampiran_berkas',
            'operator' => DynamicFormAnswerFilterService::OP_HAS_FILES,
        ])->pluck('id')->all();
        $this->assertSame([$this->submissions['alpha']->id], $hasFilesIds);

        $noFilesIds = $analytics->filteredSubmissionsQuery($this->form, answerFilter: [
            'field_key' => 'lampiran_berkas',
            'operator' => DynamicFormAnswerFilterService::OP_NO_FILES,
        ])->pluck('id')->all();
        $this->assertEqualsCanonicalizing(
            [$this->submissions['beta']->id, $this->submissions['gamma']->id],
            $noFilesIds,
        );
    }

    public function test_export_service_applies_answer_filter_wysiwyg_and_never_logs_answer_value_in_audit_log(): void
    {
        $this->actingAs($this->superAdmin);
        $exportService = app(DynamicFormExportService::class);
        $needle = 'KODE_VIP';

        $dataset = $exportService->buildDataset($this->form, [
            'answer_filter' => [
                'field_key' => 'catatan_singkat',
                'operator' => DynamicFormAnswerFilterService::OP_CONTAINS,
                'value' => $needle,
            ],
        ]);

        $this->assertCount(1, $dataset['rows']);
        $this->assertSame($this->submissions['gamma']->id, $dataset['rows'][0][0]);

        $response = $exportService->streamCsv($this->form, [
            'answer_filter' => [
                'field_key' => 'catatan_singkat',
                'operator' => DynamicFormAnswerFilterService::OP_CONTAINS,
                'value' => $needle,
            ],
        ], $this->superAdmin);

        ob_start();
        $response->sendContent();
        $csv = (string) ob_get_clean();

        $this->assertStringContainsString((string) $this->submissions['gamma']->id, $csv);
        $this->assertStringNotContainsString('Pelayanan sangat ramah', $csv);

        // AuditLog hanya mencatat metadata aman tanpa menyalin teks jawaban mentah
        $audit = AuditLog::query()->where('action', 'report.exported')->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertSame('dynamic_forms', $audit->metadata['module'] ?? null);
        $this->assertSame(1, $audit->metadata['row_count'] ?? null);
        $this->assertTrue($audit->metadata['filters']['has_answer_filter'] ?? false);
        $this->assertSame('catatan_singkat', $audit->metadata['filters']['answer_field_key'] ?? null);
        $this->assertSame(DynamicFormAnswerFilterService::OP_CONTAINS, $audit->metadata['filters']['answer_operator'] ?? null);

        $auditJson = json_encode($audit->metadata, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString($needle, $auditJson);
        $this->assertStringNotContainsString(strtolower($needle), $auditJson);
    }

    public function test_livewire_submissions_table_filter_and_analytics_drill_down_work_seamlessly(): void
    {
        $this->actingAs($this->superAdmin);

        // 1. Tabel Respons Formulir Kustom: filter berdasarkan jawaban field + ekspor WYSIWYG
        Livewire::test(ListDynamicFormSubmissions::class)
            ->filterTable('answer_filter', [
                'form_id' => $this->form->id,
                'field_key' => 'fasilitas_checkbox',
                'operator' => DynamicFormAnswerFilterService::OP_CONTAINS_OPTION,
                'value_choice' => 'igd',
            ])
            ->assertCanSeeTableRecords([$this->submissions['alpha']])
            ->assertCanNotSeeTableRecords([$this->submissions['beta'], $this->submissions['gamma']])
            ->callAction('exportData', [
                'dynamic_form_id' => $this->form->id,
                'format' => 'csv',
            ]);

        $tableExportAudit = AuditLog::query()->where('action', 'report.exported')->latest('id')->first();
        $this->assertNotNull($tableExportAudit);
        $this->assertSame(1, $tableExportAudit->metadata['row_count'] ?? null);
        $this->assertTrue($tableExportAudit->metadata['filters']['has_answer_filter'] ?? false);
        $this->assertSame('fasilitas_checkbox', $tableExportAudit->metadata['filters']['answer_field_key'] ?? null);

        // 2. Halaman Ringkasan & Analitik: drill-down segmen + ekspor WYSIWYG + hapus filter
        $component = Livewire::test(ManageDynamicFormAnalytics::class, ['record' => $this->form->getRouteKey()])
            ->assertSee('Total Respons Terfilter')
            ->assertDontSee('(kepuasan_rating)')
            ->assertSee('Versi v1 (Tayang)')
            ->set('answerFieldKey', 'kepuasan_rating')
            ->assertSet('answerOperator', DynamicFormAnswerFilterService::OP_EQUALS)
            ->set('answerOperator', DynamicFormAnswerFilterService::OP_GTE)
            ->set('answerValue', '4')
            ->assertSee('Filter Jawaban Aktif:');

        $viewData = $component->viewData('analytics');
        $this->assertSame(2, $viewData['summary']['total_submissions']);

        $component->call('exportCsv');
        $analyticsExportAudit = AuditLog::query()->where('action', 'report.exported')->latest('id')->first();
        $this->assertNotNull($analyticsExportAudit);
        $this->assertSame(2, $analyticsExportAudit->metadata['row_count'] ?? null);
        $this->assertSame('kepuasan_rating', $analyticsExportAudit->metadata['filters']['answer_field_key'] ?? null);

        $component
            ->call('clearAnswerFilter')
            ->assertSet('answerFieldKey', '')
            ->assertSet('answerValue', '');

        $restoredData = $component->viewData('analytics');
        $this->assertSame(3, $restoredData['summary']['total_submissions']);
    }

    private function seedRichFormAndSubmissions(): void
    {
        $this->form = DynamicForm::create([
            'title' => 'Survei Mutu Lengkap',
            'slug' => 'survei-mutu-lengkap',
            'mode' => DynamicFormMode::Questionnaire->value,
            'locale' => 'id',
            'status' => DynamicFormStatus::Draft->value,
            'is_public_listed' => true,
        ]);

        $versionService = app(DynamicFormVersionService::class);
        $versionService->syncDraftStructure($this->form, [
            [
                'section_key' => 'sec_utama',
                'title' => 'Bagian Utama',
                'fields' => [
                    [
                        'field_key' => 'info_pengantar',
                        'type' => 'info_block',
                        'label' => 'Petunjuk Pengisian',
                    ],
                    [
                        'field_key' => 'unit_radio',
                        'type' => 'radio',
                        'label' => 'Unit Kunjungan',
                        'options' => [
                            'choices' => [
                                ['key' => 'rawat_jalan', 'label' => 'Rawat Jalan'],
                                ['key' => 'rawat_inap', 'label' => 'Rawat Inap'],
                            ],
                            'allow_other' => true,
                            'other_label' => 'Unit Lainnya',
                        ],
                    ],
                    [
                        'field_key' => 'layanan_dropdown',
                        'type' => 'dropdown',
                        'label' => 'Penjamin Biaya',
                        'options' => [
                            'choices' => [
                                ['key' => 'bpjs', 'label' => 'BPJS Kesehatan'],
                                ['key' => 'umum', 'label' => 'Pribadi / Umum'],
                            ],
                        ],
                    ],
                    [
                        'field_key' => 'fasilitas_checkbox',
                        'type' => 'checkbox',
                        'label' => 'Fasilitas yang Digunakan',
                        'options' => [
                            'choices' => [
                                ['key' => 'igd', 'label' => 'IGD'],
                                ['key' => 'igd_khusus', 'label' => 'IGD Khusus'],
                                ['key' => 'farmasi', 'label' => 'Farmasi'],
                            ],
                        ],
                    ],
                    [
                        'field_key' => 'kepuasan_rating',
                        'type' => 'rating',
                        'label' => 'Rating Kepuasan',
                        'options' => ['max_stars' => 5],
                    ],
                    [
                        'field_key' => 'skala_linier',
                        'type' => 'linear_scale',
                        'label' => 'Skor NPS',
                        'options' => ['min_value' => 1, 'max_value' => 10],
                    ],
                    [
                        'field_key' => 'matriks_pelayanan',
                        'type' => 'matrix_grid',
                        'label' => 'Penilaian Petugas',
                        'options' => [
                            'rows' => [
                                ['key' => 'dokter', 'label' => 'Dokter'],
                                ['key' => 'perawat', 'label' => 'Perawat'],
                            ],
                            'columns' => [
                                ['key' => 'kurang', 'label' => 'Kurang'],
                                ['key' => 'cukup', 'label' => 'Cukup'],
                                ['key' => 'baik', 'label' => 'Baik'],
                            ],
                        ],
                    ],
                    [
                        'field_key' => 'catatan_singkat',
                        'type' => 'short_text',
                        'label' => 'Catatan Singkat',
                    ],
                    [
                        'field_key' => 'tanggal_kunjungan',
                        'type' => 'date',
                        'label' => 'Tanggal Kunjungan',
                    ],
                    [
                        'field_key' => 'jam_kunjungan',
                        'type' => 'time',
                        'label' => 'Jam Kunjungan',
                    ],
                    [
                        'field_key' => 'lampiran_berkas',
                        'type' => 'file_upload',
                        'label' => 'Lampiran Bukti',
                        'options' => [
                            'allowed_extensions' => ['pdf'],
                            'max_size_mb' => 5,
                            'max_files' => 2,
                        ],
                    ],
                ],
            ],
        ]);
        $versionService->publishDraftVersion($this->form, $this->superAdmin->email);
        $this->form->refresh();

        $uploadToken = (string) Str::uuid();
        Storage::disk('private-test')->put('dynamic-forms/temp/bukti.pdf', '%PDF-1.4 sample');
        DynamicFormUpload::create([
            'token' => $uploadToken,
            'dynamic_form_id' => $this->form->id,
            'field_key' => 'lampiran_berkas',
            'disk' => 'private-test',
            'storage_path' => 'dynamic-forms/temp/bukti.pdf',
            'original_name' => 'bukti.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 15,
            'expires_at' => now()->addHour(),
        ]);

        $submitService = app(DynamicFormSubmissionService::class);

        $this->submissions['alpha'] = $submitService->submit($this->form, [
            'locale' => 'id',
            'source' => 'web',
            'answers' => [
                'unit_radio' => ['selected' => 'rawat_jalan'],
                'layanan_dropdown' => 'bpjs',
                'fasilitas_checkbox' => ['selected' => ['igd', 'farmasi']],
                'kepuasan_rating' => 5,
                'skala_linier' => 10,
                'matriks_pelayanan' => ['dokter' => 'baik', 'perawat' => 'baik'],
                'catatan_singkat' => 'Pelayanan sangat RAMAH dan cepat',
                'tanggal_kunjungan' => '2026-11-05',
                'jam_kunjungan' => '08:30',
                'lampiran_berkas' => [$uploadToken],
            ],
        ]);

        $this->submissions['beta'] = $submitService->submit($this->form, [
            'locale' => 'id',
            'source' => 'web',
            'answers' => [
                'unit_radio' => ['selected' => 'rawat_inap'],
                'layanan_dropdown' => 'umum',
                'fasilitas_checkbox' => ['selected' => ['igd_khusus']],
                'kepuasan_rating' => 2,
                'skala_linier' => 3,
                'matriks_pelayanan' => ['dokter' => 'kurang', 'perawat' => 'cukup'],
                'catatan_singkat' => 'Diskon 100% jelas',
                'tanggal_kunjungan' => '2026-11-10',
                'jam_kunjungan' => '13:15',
            ],
        ]);

        $this->submissions['gamma'] = $submitService->submit($this->form, [
            'locale' => 'id',
            'source' => 'web',
            'answers' => [
                'unit_radio' => ['selected' => DynamicFormLogicEvaluator::OTHER_CHOICE_KEY, 'other_text' => 'Radiologi'],
                'layanan_dropdown' => 'bpjs',
                'fasilitas_checkbox' => ['selected' => ['farmasi']],
                'kepuasan_rating' => 4,
                'skala_linier' => 8,
                'matriks_pelayanan' => ['dokter' => 'baik', 'perawat' => 'kurang'],
                'catatan_singkat' => 'Layanan dengan KODE_VIP rapi',
                'tanggal_kunjungan' => '2026-11-18',
                'jam_kunjungan' => '15:45',
            ],
        ]);
    }
}
