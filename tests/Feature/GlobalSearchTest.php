<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\DynamicFormMode;
use App\Enums\DynamicFormStatus;
use App\Enums\FeedbackPriority;
use App\Enums\HospitalComplaintUnit;
use App\Models\Article;
use App\Models\CrmLead;
use App\Models\Doctor;
use App\Models\DynamicForm;
use App\Models\DynamicFormSubmission;
use App\Models\Feedback;
use App\Models\News;
use App\Models\Promotion;
use App\Models\User;
use App\Services\DynamicForm\DynamicFormVersionService;
use Filament\Facades\Filament;
use Filament\Livewire\GlobalSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\SeedsTestRolesAndUsers;
use Tests\TestCase;

class GlobalSearchTest extends TestCase
{
    use RefreshDatabase;
    use SeedsTestRolesAndUsers;

    private User $superAdmin;

    private User $marketing;

    private User $staffIt;

    protected function setUp(): void
    {
        parent::setUp();

        config(['filesystems.media_disk' => 'media-test']);
        Storage::fake('media-test');

        $this->seedDefaultTestUsersAndRoles();
        $this->artisan('app:super-admin:init', ['--email' => 'admin@rs-elisabeth.com'])->assertExitCode(0);

        $this->superAdmin = User::where('email', 'admin@rs-elisabeth.com')->firstOrFail();
        $this->marketing = User::where('email', 'marketing@rs-elisabeth.com')->firstOrFail();
        $this->staffIt = User::where('email', 'it@rs-elisabeth.com')->firstOrFail();

        foreach ([$this->superAdmin, $this->marketing, $this->staffIt] as $user) {
            $user->update(['must_change_password' => false]);
        }

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_global_search_returns_enriched_metadata_for_doctors_content_and_users_in_id_and_en(): void
    {
        News::factory()->create([
            'title' => ['id' => 'Berita Kardiologi Global', 'en' => 'Global Cardiology News'],
            'slug' => ['id' => 'berita-kardiologi-global', 'en' => 'global-cardiology-news'],
            'shorts' => ['id' => 'Ringkasan ID', 'en' => 'Summary EN'],
            'content' => ['id' => 'Konten ID', 'en' => 'Content EN'],
            'category' => ['id' => 'Jantung', 'en' => 'Cardiology'],
            'is_published' => true,
            'published_at' => now()->subHour(),
        ]);

        $today = Carbon::parse(Promotion::today(), (string) config('app.timezone', 'Asia/Jakarta'));
        Promotion::factory()->create([
            'title' => ['id' => 'Promo Screening Global', 'en' => 'Global Screening Promo'],
            'slug' => ['id' => 'promo-screening-global', 'en' => 'global-screening-promo'],
            'shorts' => ['id' => 'Singkat ID', 'en' => 'Short EN'],
            'description' => ['id' => 'Deskripsi ID', 'en' => 'Description EN'],
            'is_active' => true,
            'start_date' => $today->copy()->addDays(5)->toDateString(),
            'end_date' => $today->copy()->addDays(20)->toDateString(),
        ]);

        Doctor::create([
            'paramedic_code' => 'GS-CARD-99',
            'name' => 'dr. Santoso Jantung, Sp.JP',
            'specialty_code' => 'KSM-JP',
            'specialty_name' => 'Kardiologi Intervensi',
            'service_unit_name' => 'Poliklinik Jantung Terpadu',
            'is_active' => true,
            'bio' => ['id' => 'Bio ID', 'en' => 'Bio EN'],
            'specializations' => [
                ['name' => ['id' => 'Intervensi Koroner', 'en' => 'Coronary Intervention']],
            ],
            'education' => [
                ['degree' => null, 'institution' => ['id' => 'Pendidikan ID', 'en' => 'Education EN'], 'year' => null],
            ],
            'certifications' => null,
        ]);

        $this->actingAs($this->superAdmin);

        // Search doctor by specialty name & verify metadata details.
        Livewire::test(GlobalSearch::class)
            ->set('search', 'Kardiologi Intervensi')
            ->assertOk()
            ->assertSee('dr. Santoso Jantung, Sp.JP')
            ->assertSee('Spesialisasi')
            ->assertSee('Poliklinik Jantung Terpadu')
            ->assertSee('ID 3/3 · EN 3/3');

        // Search news by title & verify Status + Bilingual completeness details.
        Livewire::test(GlobalSearch::class)
            ->set('search', 'Berita Kardiologi Global')
            ->assertOk()
            ->assertSee('Berita Kardiologi Global')
            ->assertSee('Dipublikasikan')
            ->assertSee('ID · EN');

        // Search upcoming promotion & verify status label.
        Livewire::test(GlobalSearch::class)
            ->set('search', 'Promo Screening Global')
            ->assertOk()
            ->assertSee('Akan Datang')
            ->assertSee('ID · EN');

        // Search user by email (super_admin only) & verify role eager-loaded without lazy-loading error.
        Livewire::test(GlobalSearch::class)
            ->set('search', 'marketing@rs-elisabeth.com')
            ->assertOk()
            ->assertSee('marketing@rs-elisabeth.com')
            ->assertSee('marketing')
            ->assertSee('Aktif');

        // Verify EN locale labels on Global Search metadata.
        App::setLocale('en');
        Livewire::test(GlobalSearch::class)
            ->set('search', 'GS-CARD-99')
            ->assertOk()
            ->assertSee('Specialty')
            ->assertSee('Clinic')
            ->assertSee('Profile Completeness');
        App::setLocale('id');
    }

    public function test_global_search_for_feedback_leads_and_submissions_exposes_zero_patient_pii(): void
    {
        Feedback::factory()->create([
            'ticket_number' => 'FB-20261207-GS001',
            'reporter_name' => 'Pelapor Rahasia GS',
            'patient_name' => 'Pasien Rahasia GS',
            'phone_number' => '081999000111',
            'complaint_detail' => 'Detail Keluhan Rahasia GS',
            'internal_note' => 'Catatan Internal Rahasia GS',
            'priority' => FeedbackPriority::High->value,
            'assigned_unit' => HospitalComplaintUnit::Farmasi->value,
            'status' => 'diproses',
        ]);

        CrmLead::create([
            'lead_code' => 'LD-20261207-GS001',
            'full_name' => 'Prospek Rahasia GS',
            'phone_number' => '081888000222',
            'email' => 'prospek.rahasia.gs@example.test',
            'message' => 'Pesan Rahasia GS',
            'source_type' => 'promotion',
            'source_title_snapshot' => 'Paket Jantung Global Search',
            'status' => 'new',
            'follow_up_note' => 'Follow Up Rahasia GS',
            'submitted_at' => now(),
        ]);

        $form = DynamicForm::create([
            'title' => 'Survei Kepuasan Poli GS',
            'slug' => 'survei-kepuasan-poli-gs',
            'mode' => DynamicFormMode::Questionnaire,
            'locale' => 'id',
            'status' => DynamicFormStatus::Draft,
            'allow_multiple_submissions' => true,
            'is_public_listed' => true,
        ]);
        /** @var DynamicFormVersionService $versionService */
        $versionService = app(DynamicFormVersionService::class);
        $versionService->syncDraftStructure($form, [
            [
                'section_key' => 'sec_1',
                'title' => 'Umum',
                'fields' => [
                    [
                        'field_key' => 'nama_rahasia',
                        'type' => 'short_text',
                        'label' => 'Catatan',
                        'is_required' => false,
                    ],
                ],
            ],
        ], false);
        $version = $versionService->publishDraftVersion($form, $this->superAdmin->email);

        $submission = DynamicFormSubmission::create([
            'dynamic_form_id' => $form->id,
            'dynamic_form_version_id' => $version->id,
            'locale' => 'id',
            'source' => 'web_public',
            'answers' => ['nama_rahasia' => 'JAWABAN-RAHASIA-RESPONDEN-GS'],
            'submitted_at' => now(),
        ]);

        $this->actingAs($this->superAdmin);

        // Feedback found by ticket number, zero PII rendered.
        Livewire::test(GlobalSearch::class)
            ->set('search', 'FB-20261207-GS001')
            ->assertOk()
            ->assertSee('FB-20261207-GS001')
            ->assertSee('Diproses')
            ->assertDontSee('Pelapor Rahasia GS')
            ->assertDontSee('Pasien Rahasia GS')
            ->assertDontSee('081999000111')
            ->assertDontSee('Detail Keluhan Rahasia GS')
            ->assertDontSee('Catatan Internal Rahasia GS');

        // Searching by patient name or phone returns no Feedback hits.
        Livewire::test(GlobalSearch::class)
            ->set('search', 'Pasien Rahasia GS')
            ->assertOk()
            ->assertDontSee('FB-20261207-GS001');

        // CRM Lead found by lead code & topic, zero PII rendered.
        Livewire::test(GlobalSearch::class)
            ->set('search', 'LD-20261207-GS001')
            ->assertOk()
            ->assertSee('LD-20261207-GS001')
            ->assertSee('Paket Jantung Global Search')
            ->assertDontSee('Prospek Rahasia GS')
            ->assertDontSee('081888000222')
            ->assertDontSee('prospek.rahasia.gs@example.test')
            ->assertDontSee('Pesan Rahasia GS')
            ->assertDontSee('Follow Up Rahasia GS');

        // Searching by lead phone/name returns no CRM Lead hits.
        Livewire::test(GlobalSearch::class)
            ->set('search', 'Prospek Rahasia GS')
            ->assertOk()
            ->assertDontSee('LD-20261207-GS001');

        // Dynamic Form Submission found by form title with zero answers/PII exposed.
        Livewire::test(GlobalSearch::class)
            ->set('search', 'Survei Kepuasan Poli GS')
            ->assertOk()
            ->assertSee("Respons #{$submission->id}")
            ->assertSee('Survei Kepuasan Poli GS')
            ->assertDontSee('JAWABAN-RAHASIA-RESPONDEN-GS');
    }

    public function test_global_search_enforces_rbac_and_safe_urls_for_non_super_admin_and_readonly_roles(): void
    {
        $article = Article::factory()->create([
            'title' => ['id' => 'Artikel Audit ReadOnly GS', 'en' => 'ReadOnly Audit Article GS'],
            'slug' => ['id' => 'artikel-audit-readonly-gs', 'en' => 'readonly-audit-article-gs'],
            'is_active' => true,
        ]);

        // Marketing cannot search UserResource.
        $this->actingAs($this->marketing);
        Livewire::test(GlobalSearch::class)
            ->set('search', 'admin@rs-elisabeth.com')
            ->assertOk()
            ->assertSee('Pencarian tidak ditemukan.')
            ->assertDontSeeHtml('fi-global-search-result-link');

        // Staff IT (read-only on articles, no Update:Article) gets safe index URL rather than 403 edit URL.
        $this->actingAs($this->staffIt);
        $results = Filament::getGlobalSearchProvider()->getResults('Artikel Audit ReadOnly GS');
        $this->assertNotNull($results);

        $articleHits = collect($results->getCategories())->flatten();
        $matched = $articleHits->first(static fn ($hit): bool => str_contains((string) $hit->title, 'Artikel Audit ReadOnly GS'));
        $this->assertNotNull($matched);
        $this->assertStringNotContainsString("/articles/{$article->id}/edit", (string) $matched->url);
        $this->assertStringEndsWith('/admin/articles', (string) $matched->url);
    }
}
