<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\DynamicFormMode;
use App\Enums\DynamicFormStatus;
use App\Enums\FeedbackPriority;
use App\Enums\HospitalComplaintUnit;
use App\Filament\Resources\CrmLeads\CrmLeadResource;
use App\Filament\Resources\DynamicForms\DynamicFormResource;
use App\Filament\Resources\DynamicForms\Pages\ViewDynamicForm;
use App\Filament\Resources\DynamicFormSubmissions\DynamicFormSubmissionResource;
use App\Filament\Resources\Feedbacks\FeedbackResource;
use App\Filament\Resources\Feedbacks\Pages\ViewFeedback;
use App\Filament\Resources\Questionnaires\QuestionnaireResource;
use App\Models\CrmLead;
use App\Models\DynamicForm;
use App\Models\DynamicFormSubmission;
use App\Models\DynamicFormUpload;
use App\Models\Feedback;
use App\Models\QuestionnaireResponse;
use App\Models\User;
use App\Services\DynamicForm\DynamicFormSubmissionService;
use App\Services\DynamicForm\DynamicFormVersionService;
use App\Support\QuestionnaireDefinition;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Concerns\SeedsTestRolesAndUsers;
use Tests\TestCase;

class PatientVoiceDetailViewsTest extends TestCase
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

    public function test_view_feedback_renders_header_stepper_non_pii_whatsapp_and_enforces_super_admin_isolation(): void
    {
        $submittedAt = Carbon::parse('2026-12-01 09:00:00', 'Asia/Jakarta');
        $feedback = Feedback::factory()->create([
            'ticket_number' => 'FB-20261201-VIEW01',
            'reporter_name' => 'Rina Kartika',
            'patient_name' => 'PASIEN-RAHASIA-WA',
            'phone_number' => '081234567890',
            'complaint_detail' => 'KELUHAN-RAHASIA-WA antrean pendaftaran terlalu lama.',
            'expected_solution' => 'Penambahan loket pada jam puncak pagi.',
            'status' => 'baru',
            'priority' => FeedbackPriority::Medium->value,
            'submitted_at' => $submittedAt,
            'sla_due_at' => $submittedAt->copy()->addHours(72),
            'internal_note' => null,
        ]);

        // URL WhatsApp hanya menyertakan nomor tiket (nol PII pasien maupun isi keluhan).
        $waUrl = $feedback->whatsappUrl();
        $this->assertNotNull($waUrl);
        $this->assertStringStartsWith('https://wa.me/6281234567890?text=', $waUrl);
        $this->assertStringContainsString('FB-20261201-VIEW01', urldecode($waUrl));
        $this->assertStringNotContainsString('PASIEN-RAHASIA-WA', urldecode($waUrl));
        $this->assertStringNotContainsString('KELUHAN-RAHASIA-WA', urldecode($waUrl));

        $this->actingAs($this->superAdmin);

        $initialResponse = $this->get(FeedbackResource::getUrl('view', ['record' => $feedback]))->assertOk();
        $initialResponse->assertSee('data-rse-feedback-header', false);
        $initialResponse->assertSee('data-rse-feedback-stepper', false);
        $initialResponse->assertSee('data-rse-feedback-edit-trigger', false);
        $initialResponse->assertSee('https://wa.me/6281234567890?text=', false);
        $initialResponse->assertSee('Rina Kartika');
        $initialResponse->assertSee('FB-20261201-VIEW01');
        $initialResponse->assertSee('Website');
        $initialResponse->assertDontSee('web_public');

        // Aksi modal followUp memperbarui status/prioritas/unit & me-recalculate SLA ke +24 jam (Kritis).
        Livewire::test(ViewFeedback::class, ['record' => $feedback->getKey()])
            ->callAction('followUp', data: [
                'status' => 'diproses',
                'priority' => FeedbackPriority::Critical->value,
                'assigned_unit' => HospitalComplaintUnit::Igd->value,
                'internal_note' => 'CATATAN-SUPERADMIN-EKSKLUSIF-001',
            ])
            ->assertHasNoActionErrors();

        $feedback->refresh();
        $this->assertSame('diproses', $feedback->status);
        $this->assertSame(FeedbackPriority::Critical->value, $feedback->priority);
        $this->assertSame('2026-12-02 09:00', $feedback->sla_due_at?->format('Y-m-d H:i'));

        $afterResponse = $this->get(FeedbackResource::getUrl('view', ['record' => $feedback]))->assertOk();
        $afterResponse->assertSee('CATATAN-SUPERADMIN-EKSKLUSIF-001');
        $afterResponse->assertSee('data-rse-step="diproses"', false);
        $afterResponse->assertSee('data-rse-step-state="active"', false);

        // Marketing (bukan Super Admin): dapat melihat header & stepper, namun dilarang melihat catatan internal maupun tombol Ubah/Tindak lanjut.
        $this->flushSession();
        app()->forgetScopedInstances();
        $this->actingAs($this->marketing);

        $marketingResponse = $this->get(FeedbackResource::getUrl('view', ['record' => $feedback]))->assertOk();
        $marketingResponse->assertSee('data-rse-feedback-header', false);
        $marketingResponse->assertSee('data-rse-feedback-stepper', false);
        $marketingResponse->assertSee('data-rse-feedback-timeline', false);
        $marketingResponse->assertSee('Catatan internal eksklusif Super Admin.');
        $marketingResponse->assertDontSee('CATATAN-SUPERADMIN-EKSKLUSIF-001');
        $marketingResponse->assertDontSee('data-rse-feedback-edit-trigger', false);

        Livewire::test(ViewFeedback::class, ['record' => $feedback->getKey()])
            ->assertActionHidden('followUp');
    }

    public function test_view_questionnaire_renders_score_summary_distribution_and_baku_likert_answers(): void
    {
        $ratings = [
            'speed_triage_arrival' => 'Sangat Puas',
            'triage_efficiency' => 'Puas',
            'waiting_time_acceptable' => 'Tidak Setuju',
            'recommend_igd' => 'Sangat Setuju',
        ];

        $responseModel = QuestionnaireResponse::create([
            'questionnaire_type' => 'igd',
            'age_group' => '15 - 64 tahun',
            'gender' => 'Laki-laki',
            'payment_method' => 'Asuransi Swasta',
            'ratings' => $ratings,
            'suggestions' => 'Ruang triase bersih dan cepat tanggap.',
            'locale' => 'id',
            'source' => 'qr_barcode',
            'submitted_at' => Carbon::parse('2026-12-02 14:30:00', 'Asia/Jakarta'),
        ]);

        $this->actingAs($this->superAdmin);

        // Skor: (4 + 3 + 2 + 4) / 4 = 3.25; Positif: 3 dari 4 = 75%
        $http = $this->get(QuestionnaireResource::getUrl('view', ['record' => $responseModel]))->assertOk();
        $http->assertSee('data-rse-questionnaire-header', false);
        $http->assertSee('data-rse-questionnaire-summary', false);
        $http->assertSee('data-rse-questionnaire-answers', false);
        $http->assertSee('3,25');
        $http->assertSee('75%');
        $http->assertSee('Ruang triase bersih dan cepat tanggap.');
        $http->assertSee(QuestionnaireDefinition::label('speed_triage_arrival'));
        $http->assertSee('Sangat Puas');
        $http->assertSee('Tidak Setuju');
    }

    public function test_view_dynamic_form_submission_renders_summary_rich_fields_and_policy_gated_private_attachments(): void
    {
        config(['filesystems.dynamic_form_private_disk' => 'private-test']);
        Storage::fake('private-test');

        $form = DynamicForm::create([
            'title' => 'Survei Layanan Poliklinik Kustom',
            'slug' => 'survei-layanan-poliklinik-kustom',
            'mode' => DynamicFormMode::Questionnaire,
            'locale' => 'id',
            'status' => DynamicFormStatus::Draft,
            'allow_multiple_submissions' => true,
            'is_public_listed' => false,
            'created_by_user_id' => $this->marketing->id,
            'created_by' => $this->marketing->email,
        ]);

        $versionService = app(DynamicFormVersionService::class);
        $versionService->syncDraftStructure($form, [
            [
                'section_key' => 'sec_layanan',
                'title' => 'Evaluasi Layanan',
                'fields' => [
                    [
                        'field_key' => 'nilai_pelayanan',
                        'type' => 'rating',
                        'label' => 'Skor Pelayanan',
                        'is_required' => true,
                        'options' => ['max_stars' => 5],
                    ],
                    [
                        'field_key' => 'fasilitas_terbaik',
                        'type' => 'checkbox',
                        'label' => 'Fasilitas Unggulan',
                        'is_required' => false,
                        'options' => [
                            'choices' => [
                                ['key' => 'parkir', 'label' => 'Area Parkir'],
                                ['key' => 'apotek', 'label' => 'Layanan Apotek'],
                            ],
                        ],
                    ],
                    [
                        'field_key' => 'bukti_foto',
                        'type' => 'file_upload',
                        'label' => 'Lampiran Pendukung',
                        'is_required' => false,
                        'options' => ['allowed_mimes' => ['image/png']],
                    ],
                ],
            ],
        ], false);
        $versionService->publishDraftVersion($form, $this->superAdmin->email);
        $form->refresh();

        $upload = DynamicFormUpload::create([
            'token' => (string) Str::uuid(),
            'dynamic_form_id' => $form->id,
            'field_key' => 'bukti_foto',
            'disk' => 'private-test',
            'storage_path' => 'dynamic-forms/test/bukti.png',
            'original_name' => 'bukti-antrean.png',
            'mime_type' => 'image/png',
            'size_bytes' => 2048,
            'expires_at' => now()->addDay(),
        ]);

        $submission = DynamicFormSubmission::create([
            'dynamic_form_id' => $form->id,
            'dynamic_form_version_id' => $form->published_version_id,
            'answers' => [
                'nilai_pelayanan' => 4,
                'fasilitas_terbaik' => ['selected' => ['parkir', 'apotek']],
                'bukti_foto' => [[
                    'upload_id' => $upload->id,
                    'token' => $upload->token,
                    'original_name' => 'bukti-antrean.png',
                    'mime_type' => 'image/png',
                    'size_bytes' => 2048,
                ]],
            ],
            'locale' => 'id',
            'source' => 'web_public',
            'submitted_at' => Carbon::parse('2026-12-03 10:15:00', 'Asia/Jakarta'),
        ]);
        $upload->update(['submission_id' => $submission->id]);

        $this->actingAs($this->marketing);

        $http = $this->get(DynamicFormSubmissionResource::getUrl('view', ['record' => $submission]))->assertOk();
        $http->assertSee('data-rse-submission-header', false);
        $http->assertSee('data-rse-submission-summary', false);
        $http->assertSee('data-rse-submission-metadata', false);
        $http->assertDontSee('--rse-s-surface', false);
        $http->assertSee('4 / 5');
        $http->assertSee('Area Parkir');
        $http->assertSee('Layanan Apotek');
        $http->assertSee('bukti-antrean.png');
        $http->assertSee('<dd class="rse-dfs-kv-val">Website</dd>', false);
        $this->assertStringNotContainsString('web_public', $this->stripLivewireSnapshots((string) $http->getContent()));
        $http->assertSee(route('filament.admin.dynamic-forms.uploads.download', ['upload' => $upload->id]), false);
        $http->assertSee(DynamicFormResource::getUrl('view', ['record' => $form]), false);
        $http->assertSee(DynamicFormResource::getUrl('analytics', ['record' => $form]), false);

        // Jika formulir induk di-soft-delete, tautan cepat formulir/analitik disembunyikan secara aman.
        $form->delete();
        $trashedHttp = $this->get(DynamicFormSubmissionResource::getUrl('view', ['record' => $submission]))->assertOk();
        $trashedHttp->assertDontSee(DynamicFormResource::getUrl('analytics', ['record' => $form]), false);
    }

    public function test_view_dynamic_form_renders_structure_overview_quota_and_preserves_header_actions(): void
    {
        $form = DynamicForm::create([
            'title' => 'Formulir Evaluasi Rawat Inap',
            'slug' => 'evaluasi-rawat-inap',
            'description' => '<p>Evaluasi mutu kamar dan pelayanan perawat.</p>',
            'mode' => DynamicFormMode::Questionnaire,
            'locale' => 'id',
            'status' => DynamicFormStatus::Draft,
            'max_responses' => 10,
            'allow_multiple_submissions' => false,
            'is_public_listed' => true,
        ]);

        $versionService = app(DynamicFormVersionService::class);
        $versionService->syncDraftStructure($form, [
            [
                'section_key' => 'sec_kamar',
                'title' => 'Kenyamanan Kamar',
                'fields' => [
                    [
                        'field_key' => 'kebersihan',
                        'type' => 'rating',
                        'label' => 'Kebersihan Ruang Rawat',
                        'is_required' => true,
                        'options' => ['max_stars' => 5],
                    ],
                ],
            ],
            [
                'section_key' => 'sec_saran',
                'title' => 'Masukan Tambahan',
                'fields' => [
                    [
                        'field_key' => 'komentar',
                        'type' => 'long_text',
                        'label' => 'Komentar Pasien',
                        'is_required' => false,
                    ],
                ],
            ],
        ], false);
        $versionService->publishDraftVersion($form, $this->superAdmin->email);
        $form->refresh();

        $submissionService = app(DynamicFormSubmissionService::class);
        $submissionService->submit($form, ['answers' => ['kebersihan' => 5]]);
        $submissionService->submit($form, ['answers' => ['kebersihan' => 4]]);

        $this->actingAs($this->superAdmin);

        $http = $this->get(DynamicFormResource::getUrl('view', ['record' => $form]))->assertOk();
        $http->assertSee('data-rse-dynamic-form-header', false);
        $http->assertSee('data-rse-dynamic-form-structure', false);
        $http->assertSee('data-rse-dynamic-form-availability', false);
        $http->assertSee('/forms/'.$form->public_token);
        $http->assertSee('Kenyamanan Kamar');
        $http->assertSee('Kebersihan Ruang Rawat');
        $http->assertSee('Masukan Tambahan');
        $http->assertSee('Komentar Pasien');
        $http->assertSee('Menerima Respons');
        $http->assertSee('20%');
        $http->assertSee('8 tersisa');
        $http->assertSee('Pengaturan Formulir');
        $http->assertSee('Alamat Halaman Web');
        $http->assertDontSee('Konfigurasi Teknis');
        $http->assertDontSee('Slug API');

        Livewire::test(ViewDynamicForm::class, ['record' => $form->getRouteKey()])
            ->assertActionVisible('shareLink')
            ->assertActionVisible('analytics')
            ->assertActionVisible('preview')
            ->assertActionVisible('edit');
    }

    public function test_view_crm_lead_renders_human_readable_source_channel_and_campaign_labels(): void
    {
        $this->marketing->givePermissionTo(['ViewAny:CrmLead', 'View:CrmLead']);
        $this->actingAs($this->marketing);

        foreach ([
            'web_public' => 'Website',
            'qr_barcode' => 'QR Code',
            'whatsapp_cta' => 'WhatsApp',
        ] as $rawChannel => $expectedLabel) {
            $lead = CrmLead::factory()->create([
                'source_channel' => $rawChannel,
                'utm_source' => 'instagram',
                'utm_campaign' => 'promo-mcu',
            ]);

            $response = $this->get(CrmLeadResource::getUrl('view', ['record' => $lead]))->assertOk();
            $visible = $this->stripLivewireSnapshots((string) $response->getContent());

            $response->assertSee($expectedLabel);
            $response->assertSee('via '.$expectedLabel);
            $this->assertStringNotContainsString($rawChannel, $visible);
            $response->assertSee('Sumber Kampanye');
            $response->assertSee('Nama Kampanye');
            $this->assertStringNotContainsString('UTM Source', $visible);
            $this->assertStringNotContainsString('UTM Campaign', $visible);
        }
    }

    private function stripLivewireSnapshots(string $html): string
    {
        return (string) preg_replace('/wire:snapshot="[^"]*"/', '', $html);
    }
}
