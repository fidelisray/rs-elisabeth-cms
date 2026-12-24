<?php

namespace Tests\Feature;

use App\Enums\DynamicFormMode;
use App\Enums\DynamicFormStatus;
use App\Filament\Resources\DynamicForms\DynamicFormResource;
use App\Filament\Resources\DynamicForms\Pages\ListDynamicForms;
use App\Filament\Resources\DynamicForms\Pages\ManageDynamicFormAnalytics;
use App\Filament\Resources\DynamicForms\Pages\ViewDynamicForm;
use App\Filament\Resources\DynamicFormSubmissions\DynamicFormSubmissionResource;
use App\Filament\Resources\DynamicFormSubmissions\Pages\ListDynamicFormSubmissions;
use App\Filament\Widgets\DynamicFeedbackOverviewWidget;
use App\Filament\Widgets\PatientVoiceWorkspaceWidget;
use App\Livewire\DynamicFormLivePreview;
use App\Models\AuditLog;
use App\Models\DynamicForm;
use App\Models\DynamicFormSubmission;
use App\Models\DynamicFormUpload;
use App\Models\Role;
use App\Models\User;
use App\Services\DynamicForm\DynamicFormVersionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Concerns\SeedsTestRolesAndUsers;
use Tests\TestCase;

class DynamicFormOwnershipAndTokenTest extends TestCase
{
    use RefreshDatabase;
    use SeedsTestRolesAndUsers;

    private User $superAdmin;

    private User $creatorA;

    private User $creatorB;

    private DynamicForm $formA;

    private DynamicForm $formB;

    private DynamicFormSubmission $submissionA;

    private DynamicFormSubmission $submissionB;

    private DynamicFormUpload $uploadA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedDefaultTestUsersAndRoles();
        $this->artisan('app:super-admin:init', ['--email' => 'admin@rs-elisabeth.com'])->assertExitCode(0);

        $this->superAdmin = User::where('email', 'admin@rs-elisabeth.com')->firstOrFail();
        $this->creatorA = User::where('email', 'marketing@rs-elisabeth.com')->firstOrFail();

        $marketingRole = Role::where('name', 'marketing')->firstOrFail();
        $this->creatorB = User::factory()->create([
            'name' => 'Marketing Peer B',
            'email' => 'marketing.b@rs-elisabeth.com',
            'must_change_password' => false,
            'is_active' => true,
        ]);
        $this->creatorB->assignRole($marketingRole);

        $this->superAdmin->update(['must_change_password' => false]);
        $this->creatorA->update(['must_change_password' => false]);

        config([
            'filesystems.dynamic_form_private_disk' => 'private-test',
            'cms_api.clients' => [
                'WEB-FRONTEND' => 'test-secret-key',
            ],
        ]);
        Storage::fake('private-test');
        Cache::flush();

        $this->formA = $this->createPublishedFormFor($this->creatorA, 'Survei Unit A Eksklusif', 'survei-unit-a');
        $this->formB = $this->createPublishedFormFor($this->creatorB, 'Survei Unit B Eksklusif', 'survei-unit-b');

        $this->submissionA = DynamicFormSubmission::create([
            'dynamic_form_id' => $this->formA->id,
            'dynamic_form_version_id' => $this->formA->published_version_id,
            'ticket_number' => 'DFB-20261224-OWN001',
            'status' => 'baru',
            'answers' => ['catatan' => 'Respons khusus Unit A'],
            'locale' => 'id',
            'source' => 'web_public',
            'submitted_at' => now(),
        ]);

        $this->submissionB = DynamicFormSubmission::create([
            'dynamic_form_id' => $this->formB->id,
            'dynamic_form_version_id' => $this->formB->published_version_id,
            'ticket_number' => 'DFB-20261224-OWN002',
            'status' => 'baru',
            'answers' => ['catatan' => 'Respons khusus Unit B'],
            'locale' => 'id',
            'source' => 'web_public',
            'submitted_at' => now(),
        ]);

        $storagePath = 'dynamic-forms/'.$this->formA->id.'/2026/12/bukti-a.pdf';
        Storage::disk('private-test')->put($storagePath, '%PDF-1.4 unit A');

        $this->uploadA = DynamicFormUpload::create([
            'token' => (string) Str::uuid(),
            'dynamic_form_id' => $this->formA->id,
            'submission_id' => $this->submissionA->id,
            'field_key' => 'lampiran',
            'disk' => 'private-test',
            'storage_path' => $storagePath,
            'original_name' => 'bukti-a.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 15,
            'expires_at' => now()->addHours(24),
            'attached_at' => now(),
        ]);
    }

    public function test_policy_matrix_enforces_creator_and_super_admin_only_ownership(): void
    {
        // Creator A owns formA & submissionA, denied on formB & submissionB
        $this->assertTrue(Gate::forUser($this->creatorA)->allows('view', $this->formA));
        $this->assertTrue(Gate::forUser($this->creatorA)->allows('update', $this->formA));
        $this->assertTrue(Gate::forUser($this->creatorA)->allows('delete', $this->formA));
        $this->assertTrue(Gate::forUser($this->creatorA)->allows('regenerateLink', $this->formA));
        $this->assertFalse(Gate::forUser($this->creatorA)->allows('transferOwnership', $this->formA));

        $this->assertFalse(Gate::forUser($this->creatorA)->allows('view', $this->formB));
        $this->assertFalse(Gate::forUser($this->creatorA)->allows('update', $this->formB));
        $this->assertFalse(Gate::forUser($this->creatorA)->allows('delete', $this->formB));
        $this->assertFalse(Gate::forUser($this->creatorA)->allows('replicate', $this->formB));
        $this->assertFalse(Gate::forUser($this->creatorA)->allows('regenerateLink', $this->formB));
        $this->assertFalse(Gate::forUser($this->creatorA)->allows('transferOwnership', $this->formB));

        // Even when explicitly granted Replicate:DynamicForm, ownership still blocks formB
        $this->creatorA->givePermissionTo('Replicate:DynamicForm');
        $this->assertTrue(Gate::forUser($this->creatorA)->allows('replicate', $this->formA));
        $this->assertFalse(Gate::forUser($this->creatorA)->allows('replicate', $this->formB));

        $this->assertTrue(Gate::forUser($this->creatorA)->allows('view', $this->submissionA));
        $this->assertTrue(Gate::forUser($this->creatorA)->allows('downloadAttachment', $this->submissionA));
        $this->assertFalse(Gate::forUser($this->creatorA)->allows('view', $this->submissionB));
        $this->assertFalse(Gate::forUser($this->creatorA)->allows('downloadAttachment', $this->submissionB));

        // Super Admin can access both and exclusively transfer ownership
        foreach ([$this->formA, $this->formB] as $form) {
            $this->assertTrue(Gate::forUser($this->superAdmin)->allows('view', $form));
            $this->assertTrue(Gate::forUser($this->superAdmin)->allows('update', $form));
            $this->assertTrue(Gate::forUser($this->superAdmin)->allows('regenerateLink', $form));
            $this->assertTrue(Gate::forUser($this->superAdmin)->allows('transferOwnership', $form));
        }

        $this->assertTrue(Gate::forUser($this->superAdmin)->allows('view', $this->submissionA));
        $this->assertTrue(Gate::forUser($this->superAdmin)->allows('view', $this->submissionB));
        $this->assertTrue(Gate::forUser($this->superAdmin)->allows('downloadAttachment', $this->submissionA));
    }

    public function test_creator_b_is_isolated_across_all_eight_panel_and_endpoint_layers(): void
    {
        $this->actingAs($this->creatorB);

        // Layer 1 & 2: DynamicForms list shows only own form (formB), hides formA
        Livewire::test(ListDynamicForms::class)
            ->assertCanSeeTableRecords([$this->formB])
            ->assertCanNotSeeTableRecords([$this->formA]);

        // Layer 2: Direct URL to another creator's view, edit, and analytics pages are denied (404/403)
        $this->get(DynamicFormResource::getUrl('view', ['record' => $this->formA]))->assertNotFound();
        $this->get(DynamicFormResource::getUrl('edit', ['record' => $this->formA]))->assertNotFound();
        $this->get(DynamicFormResource::getUrl('analytics', ['record' => $this->formA]))->assertNotFound();

        // Layer 3: Global Search returns only own forms & submissions
        $formSearchIds = DynamicFormResource::getGlobalSearchEloquentQuery()->pluck('id')->all();
        $this->assertSame([$this->formB->id], $formSearchIds);

        $subSearchIds = DynamicFormSubmissionResource::getGlobalSearchEloquentQuery()->pluck('id')->all();
        $this->assertSame([$this->submissionB->id], $subSearchIds);

        // Layer 4: Submissions list & direct view hide other creator's submissions
        Livewire::test(ListDynamicFormSubmissions::class)
            ->assertCanSeeTableRecords([$this->submissionB])
            ->assertCanNotSeeTableRecords([$this->submissionA]);

        $this->get(DynamicFormSubmissionResource::getUrl('view', ['record' => $this->submissionA]))
            ->assertNotFound();

        // Layer 5: Private attachment download of another creator's submission is forbidden (403)
        $this->get(route('filament.admin.dynamic-forms.uploads.download', ['upload' => $this->uploadA]))
            ->assertForbidden();

        // Layer 6: Direct analytics Livewire mount on another creator's form returns 404 (hides existence)
        Livewire::test(ManageDynamicFormAnalytics::class, ['record' => $this->formA->getRouteKey()])
            ->assertNotFound();

        // Layer 7: Interactive live preview component blocks unauthorized formId
        Livewire::test(DynamicFormLivePreview::class, ['formId' => $this->formA->id])
            ->assertSet('formTitle', '')
            ->assertSet('schema', [])
            ->assertSet('previewError', __('Formulir tidak ditemukan untuk pratinjau.'));

        // Layer 8: Dashboard widgets scope metrics & lists to own forms only
        Cache::flush();
        Livewire::test(PatientVoiceWorkspaceWidget::class)
            ->call('setActiveTab', 'dynamic_forms')
            ->assertSee('Survei Unit B Eksklusif')
            ->assertDontSee('Survei Unit A Eksklusif');

        Livewire::test(DynamicFeedbackOverviewWidget::class)
            ->assertSee('1');

        // Confirm owner (Creator A) can download their own submission's private attachment
        $this->flushSession();
        $this->actingAs($this->creatorA)
            ->get(route('filament.admin.dynamic-forms.uploads.download', ['upload' => $this->uploadA]))
            ->assertOk();
    }

    public function test_super_admin_sees_all_forms_and_can_transfer_ownership_with_audit_log(): void
    {
        $this->actingAs($this->superAdmin);

        Livewire::test(ListDynamicForms::class)
            ->assertCanSeeTableRecords([$this->formA, $this->formB]);

        // Transfer ownership of formA from Creator A to Creator B via ViewDynamicForm action
        Livewire::test(ViewDynamicForm::class, ['record' => $this->formA->getRouteKey()])
            ->callAction('transferOwnership', data: [
                'new_owner_id' => $this->creatorB->id,
            ])
            ->assertHasNoActionErrors();

        $this->formA->refresh();
        $this->assertSame($this->creatorB->id, $this->formA->created_by_user_id);

        $audit = AuditLog::where('action', 'dynamic_form.ownership_transferred')
            ->where('subject_id', (string) $this->formA->id)
            ->latest('id')
            ->first();

        $this->assertNotNull($audit);
        $this->assertSame($this->creatorA->id, $audit->metadata['previous_owner_id'] ?? null);
        $this->assertSame($this->creatorB->id, $audit->metadata['new_owner_id'] ?? null);

        // Ownership handoff effect: Creator B now sees both forms, Creator A loses access to formA
        $this->actingAs($this->creatorB);
        Livewire::test(ListDynamicForms::class)
            ->assertCanSeeTableRecords([$this->formA, $this->formB]);

        $this->actingAs($this->creatorA);
        Livewire::test(ListDynamicForms::class)
            ->assertCanNotSeeTableRecords([$this->formA]);
    }

    public function test_public_token_lifecycle_rejects_slug_enumeration_and_regenerates_cleanly(): void
    {
        Http::fake(['*' => Http::response(['success' => true], 200)]);
        Config::set('web_frontend.webhook_url', 'http://localhost/webhook');

        $oldToken = (string) $this->formA->public_token;
        $this->assertSame(DynamicForm::PUBLIC_TOKEN_LENGTH, strlen($oldToken));
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{24}$/', $oldToken);
        $this->assertFalse($this->formA->is_public_listed);

        // API rejects slug enumeration with 404 and serves active form by public_token
        $this->getJson('/api/v1/cms/forms/'.$this->formA->slug, $this->signedGetHeaders())
            ->assertNotFound();

        $this->getJson('/api/v1/cms/forms/'.$oldToken, $this->signedGetHeaders())
            ->assertOk()
            ->assertJsonPath('data.public_token', $oldToken)
            ->assertJsonPath('data.title', 'Survei Unit A Eksklusif');

        // Creator A regenerates link via ViewDynamicForm action
        $this->actingAs($this->creatorA);
        Livewire::test(ViewDynamicForm::class, ['record' => $this->formA->getRouteKey()])
            ->callAction('regenerateLink')
            ->assertHasNoActionErrors();

        $this->formA->refresh();
        $newToken = (string) $this->formA->public_token;

        $this->assertNotSame($oldToken, $newToken);
        $this->assertSame(DynamicForm::PUBLIC_TOKEN_LENGTH, strlen($newToken));

        // Old token immediately returns 404, new token returns 200, and existing submission stays intact
        $this->getJson('/api/v1/cms/forms/'.$oldToken, $this->signedGetHeaders())
            ->assertNotFound();

        $this->getJson('/api/v1/cms/forms/'.$newToken, $this->signedGetHeaders())
            ->assertOk()
            ->assertJsonPath('data.public_token', $newToken);

        $this->assertDatabaseHas('dynamic_form_submissions', [
            'id' => $this->submissionA->id,
            'dynamic_form_id' => $this->formA->id,
        ]);

        // AuditLog records link regeneration WITHOUT leaking raw old or new public_token
        $audit = AuditLog::where('action', 'dynamic_form.link_regenerated')
            ->where('subject_id', (string) $this->formA->id)
            ->latest('id')
            ->first();

        $this->assertNotNull($audit);
        $serializedMeta = json_encode($audit->metadata);
        $this->assertIsString($serializedMeta);
        $this->assertStringNotContainsString($oldToken, $serializedMeta);
        $this->assertStringNotContainsString($newToken, $serializedMeta);
        $this->assertSame('panel', $audit->metadata['source'] ?? null);
    }

    private function createPublishedFormFor(User $owner, string $title, string $slug): DynamicForm
    {
        $this->actingAs($owner);

        $form = DynamicForm::create([
            'title' => $title,
            'slug' => $slug,
            'mode' => DynamicFormMode::Feedback,
            'locale' => 'id',
            'status' => DynamicFormStatus::Draft,
            'allow_multiple_submissions' => true,
            'is_public_listed' => false,
            'created_by_user_id' => $owner->id,
            'created_by' => $owner->email,
        ]);

        /** @var DynamicFormVersionService $service */
        $service = app(DynamicFormVersionService::class);
        $service->syncDraftStructure($form, [
            [
                'section_key' => 'sec_utama',
                'title' => 'Bagian Utama',
                'fields' => [
                    [
                        'field_key' => 'catatan',
                        'type' => 'short_text',
                        'label' => 'Catatan Singkat',
                        'is_required' => true,
                    ],
                ],
            ],
        ], false);

        $service->publishDraftVersion($form, $owner->email);
        $form->refresh();

        return $form;
    }

    /**
     * @return array<string, string>
     */
    private function signedGetHeaders(): array
    {
        $consId = 'WEB-FRONTEND';
        $timestamp = (string) time();
        $signature = base64_encode(hash_hmac('sha256', $timestamp.$consId, 'test-secret-key', true));

        return [
            'X-Cons-ID' => $consId,
            'X-Timestamp' => $timestamp,
            'X-Signature' => $signature,
        ];
    }
}
