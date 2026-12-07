<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Resources\Roles\Pages\CreateRole;
use App\Filament\Resources\Roles\Pages\ListRoles;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Models\Article;
use App\Models\BannerPromotion;
use App\Models\CrmLead;
use App\Models\CrmLeadTopic;
use App\Models\Doctor;
use App\Models\DynamicForm;
use App\Models\DynamicFormSubmission;
use App\Models\FacilityService;
use App\Models\Feedback;
use App\Models\News;
use App\Models\OnlineLibrary;
use App\Models\Promotion;
use App\Models\QuestionnaireResponse;
use App\Models\Role;
use App\Models\RoomFacility;
use App\Models\SiteTheme;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\Concerns\SeedsTestRolesAndUsers;
use Tests\TestCase;

class QaRbacAndRoleUserManagementTest extends TestCase
{
    use RefreshDatabase;
    use SeedsTestRolesAndUsers;

    private User $superAdmin;

    private User $marketing;

    private User $staffIt;

    protected function setUp(): void
    {
        parent::setUp();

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

    public function test_full_seventeen_policy_matrix_enforces_super_admin_exclusives_and_blocks_roleless_accounts(): void
    {
        $roleless = User::factory()->create([
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $marketingRole = Role::findByName('marketing', 'web');
        $superAdminRole = Role::findByName(Role::SUPER_ADMIN, 'web');

        $records = [
            Article::class => Article::factory()->create(),
            BannerPromotion::class => BannerPromotion::factory()->create(),
            CrmLead::class => CrmLead::factory()->create(),
            CrmLeadTopic::class => CrmLeadTopic::factory()->create(),
            Doctor::class => Doctor::create([
                'paramedic_code' => 'DOC-QA-001',
                'name' => 'dr. QA Elisabeth, Sp.PD',
                'is_active' => true,
            ]),
            DynamicForm::class => DynamicForm::factory()->create(),
            FacilityService::class => FacilityService::factory()->create(),
            Feedback::class => Feedback::factory()->create(),
            News::class => News::factory()->create(),
            OnlineLibrary::class => OnlineLibrary::factory()->create(),
            Promotion::class => Promotion::factory()->create(),
            QuestionnaireResponse::class => QuestionnaireResponse::factory()->create(),
            RoomFacility::class => RoomFacility::factory()->create(),
            SiteTheme::class => SiteTheme::factory()->create(),
            Role::class => $marketingRole,
            User::class => $this->marketing,
        ];

        $submission = DynamicFormSubmission::create([
            'dynamic_form_id' => $records[DynamicForm::class]->id,
            'dynamic_form_version_id' => $records[DynamicForm::class]->versions()->create([
                'version_number' => 1,
                'status' => 'published',
                'schema_snapshot' => ['sections' => []],
                'published_at' => now(),
            ])->id,
            'answers' => [],
            'locale' => 'id',
            'source' => 'web_public',
            'submitted_at' => now(),
        ]);
        $records[DynamicFormSubmission::class] = $submission;

        // 1. User tanpa role & tanpa permission ditolak pada seluruh 17 policy
        foreach ($records as $modelClass => $record) {
            $this->assertFalse(Gate::forUser($roleless)->allows('viewAny', $modelClass), "Roleless should not viewAny {$modelClass}");
            $this->assertFalse(Gate::forUser($roleless)->allows('view', $record), "Roleless should not view {$modelClass}");
            $this->assertFalse(Gate::forUser($roleless)->allows('create', $modelClass), "Roleless should not create {$modelClass}");
            $this->assertFalse(Gate::forUser($roleless)->allows('update', $record), "Roleless should not update {$modelClass}");
            $this->assertFalse(Gate::forUser($roleless)->allows('delete', $record), "Roleless should not delete {$modelClass}");
        }

        // 2. Hard Invariant: UserPolicy menolak hapus/forceDelete terhadap akun super_admin maupun diri sendiri
        $this->assertFalse(Gate::forUser($this->superAdmin)->allows('delete', $this->superAdmin));
        $this->assertFalse(Gate::forUser($this->superAdmin)->allows('forceDelete', $this->superAdmin));
        $this->assertTrue(Gate::forUser($this->superAdmin)->allows('delete', $this->marketing));

        // 3. Hard Invariant: RolePolicy menolak update/delete/forceDelete pada role super_admin
        $this->assertFalse(Gate::forUser($this->superAdmin)->allows('update', $superAdminRole));
        $this->assertFalse(Gate::forUser($this->superAdmin)->allows('delete', $superAdminRole));
        $this->assertFalse(Gate::forUser($this->superAdmin)->allows('forceDelete', $superAdminRole));
        $this->assertTrue(Gate::forUser($this->superAdmin)->allows('update', $marketingRole));

        // 4. Hard Invariant: Doctor tidak pernah bisa dibuat/dihapus oleh siapa pun termasuk super_admin
        $this->assertFalse(Gate::forUser($this->superAdmin)->allows('create', Doctor::class));
        $this->assertFalse(Gate::forUser($this->superAdmin)->allows('delete', $records[Doctor::class]));
        $this->assertFalse(Gate::forUser($this->superAdmin)->allows('forceDelete', $records[Doctor::class]));

        // 5. Hard Invariant: Restore CrmLeadTopic eksklusif super_admin meski izin diberikan langsung ke marketing
        $restoreTopicPerm = Permission::findOrCreate('Restore:CrmLeadTopic', 'web');
        $restoreAnyTopicPerm = Permission::findOrCreate('RestoreAny:CrmLeadTopic', 'web');
        $this->marketing->givePermissionTo([$restoreTopicPerm, $restoreAnyTopicPerm]);

        $this->assertFalse(Gate::forUser($this->marketing)->allows('restore', $records[CrmLeadTopic::class]));
        $this->assertFalse(Gate::forUser($this->marketing)->allows('restoreAny', CrmLeadTopic::class));
        $this->assertTrue(Gate::forUser($this->superAdmin)->allows('restore', $records[CrmLeadTopic::class]));
        $this->assertTrue(Gate::forUser($this->superAdmin)->allows('restoreAny', CrmLeadTopic::class));

        // 6. Hard Invariant: Staff IT hanya read-only pada modul konten (tidak bisa create/update/delete)
        foreach ([Article::class, News::class, Promotion::class, BannerPromotion::class, FacilityService::class, RoomFacility::class, OnlineLibrary::class, SiteTheme::class] as $contentClass) {
            $this->assertTrue(Gate::forUser($this->staffIt)->allows('viewAny', $contentClass), "Staff IT should viewAny {$contentClass}");
            $this->assertFalse(Gate::forUser($this->staffIt)->allows('create', $contentClass), "Staff IT should not create {$contentClass}");
            $this->assertFalse(Gate::forUser($this->staffIt)->allows('update', $records[$contentClass]), "Staff IT should not update {$contentClass}");
            $this->assertFalse(Gate::forUser($this->staffIt)->allows('delete', $records[$contentClass]), "Staff IT should not delete {$contentClass}");
        }
    }

    public function test_user_form_validates_fields_rejects_case_insensitive_duplicate_email_and_blocks_super_admin_role_injection(): void
    {
        $this->actingAs($this->superAdmin);
        $marketingRole = Role::findByName('marketing', 'web');
        $superAdminRole = Role::findByName(Role::SUPER_ADMIN, 'web');

        // 1. Duplikat email beda huruf kapital + spasi ditolak
        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Duplikat Admin',
                'email' => '  ADMIN@RS-ELISABETH.COM  ',
                'roles' => $marketingRole->id,
            ])
            ->call('create')
            ->assertHasFormErrors(['email' => 'unique']);

        // 2. Format email tidak valid, nama kosong, nama > 255, dan tanpa role ditolak
        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => '',
                'email' => 'bukan-format-email',
                'roles' => null,
            ])
            ->call('create')
            ->assertHasFormErrors(['name', 'email', 'roles']);

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => str_repeat('N', 256),
                'email' => 'panjang@rs-elisabeth.com',
                'roles' => $marketingRole->id,
            ])
            ->call('create')
            ->assertHasFormErrors(['name' => 'max']);

        // 3. Percobaan menyisipkan ID role super_admin lewat payload Livewire ditolak oleh validasi opsi/pivot
        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Eskalasi Palsu',
                'email' => 'eskalasi@rs-elisabeth.com',
                'roles' => $superAdminRole->id,
            ])
            ->call('create')
            ->assertHasFormErrors(['roles']);

        $this->assertDatabaseMissing('users', ['email' => 'eskalasi@rs-elisabeth.com']);

        // 4. Pembuatan user valid menyimpan email ternormalisasi lowercase & must_change_password=true
        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'Staf Baru RS',
                'email' => '  Staf.Baru@RS-ELISABETH.COM ',
                'roles' => $marketingRole->id,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $created = User::where('email', 'staf.baru@rs-elisabeth.com')->first();
        $this->assertNotNull($created);
        $this->assertTrue($created->must_change_password);
        $this->assertTrue($created->is_active);
        $this->assertTrue($created->hasRole('marketing'));

        // 5. EditUser juga menolak duplikat email beda huruf kapital milik user lain
        Livewire::test(EditUser::class, ['record' => $created->getRouteKey()])
            ->fillForm([
                'name' => $created->name,
                'email' => 'MARKETING@RS-ELISABETH.COM',
                'roles' => $marketingRole->id,
            ])
            ->call('save')
            ->assertHasFormErrors(['email' => 'unique']);
    }

    public function test_role_management_enforces_unique_name_protects_super_admin_in_bulk_delete_and_revokes_panel_access_when_role_deleted(): void
    {
        $this->actingAs($this->superAdmin);
        $superAdminRole = Role::findByName(Role::SUPER_ADMIN, 'web');

        // 1. Nama role kosong, duplikat, atau melebihi 255 karakter ditolak
        Livewire::test(CreateRole::class)
            ->fillForm(['name' => ''])
            ->call('create')
            ->assertHasFormErrors(['name' => 'required']);

        Livewire::test(CreateRole::class)
            ->fillForm(['name' => 'marketing'])
            ->call('create')
            ->assertHasFormErrors(['name' => 'unique']);

        Livewire::test(CreateRole::class)
            ->fillForm(['name' => str_repeat('r', 256)])
            ->call('create')
            ->assertHasFormErrors(['name' => 'max']);

        // 2. Buat role kustom pada guard 'web' dan pasangkan ke user baru
        Livewire::test(CreateRole::class)
            ->fillForm(['name' => 'editor_humas'])
            ->call('create')
            ->assertHasNoFormErrors();

        $customRole = Role::where('name', 'editor_humas')->where('guard_name', 'web')->firstOrFail();

        $staff = User::factory()->create([
            'email' => 'humas@rs-elisabeth.com',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $staff->assignRole($customRole);
        $this->assertTrue($staff->canAccessPanel(Filament::getPanel('admin')));

        // 3. Bulk delete pada ListRoles tidak boleh bisa memilih atau menghapus super_admin
        Livewire::test(ListRoles::class)
            ->assertTableActionHidden('edit', $superAdminRole)
            ->assertTableActionHidden('delete', $superAdminRole)
            ->assertTableActionVisible('delete', $customRole);

        // 4. Menghapus role kustom yang sedang dipakai user mencabut akses panel bersih tanpa 500 error
        $customRole->delete();
        $staff->refresh();
        $this->assertFalse($staff->canAccessPanel(Filament::getPanel('admin')));

        $this->actingAs($staff)
            ->get('/admin')
            ->assertForbidden();
    }
}
