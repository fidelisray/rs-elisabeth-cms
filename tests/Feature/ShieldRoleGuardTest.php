<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Exceptions\UserAccessException;
use App\Filament\Pages\SystemMonitorPage;
use App\Filament\Resources\Articles\ArticleResource;
use App\Filament\Resources\BannerPromotions\BannerPromotionResource;
use App\Filament\Resources\CrmLeads\CrmLeadResource;
use App\Filament\Resources\Doctors\DoctorResource;
use App\Filament\Resources\DynamicFormSubmissions\DynamicFormSubmissionResource;
use App\Filament\Resources\Feedbacks\FeedbackResource;
use App\Filament\Resources\Questionnaires\QuestionnaireResource;
use App\Filament\Resources\Roles\Pages\CreateRole;
use App\Filament\Resources\Roles\Pages\EditRole;
use App\Filament\Resources\Roles\Pages\ListRoles;
use App\Filament\Resources\Roles\RoleResource;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\UserResource;
use App\Models\Feedback;
use App\Models\Role;
use App\Models\User;
use App\Policies\FeedbackPolicy;
use App\Policies\RolePolicy;
use BezhanSalleh\FilamentShield\Facades\FilamentShield;
use BezhanSalleh\FilamentShield\Support\Utils;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\Concerns\SeedsTestRolesAndUsers;
use Tests\TestCase;

/**
 * K-7 & Single-Guard Hardening lewat UI Shield sungguhan (Livewire):
 * - Role super_admin terkunci View-only & izinnya tidak boleh dikurangi.
 * - Role baru dari UI Shield selalu tersimpan pada guard 'web' (tidak bisa salah ketik guard)
 *   sehingga menu sidebar langsung muncul bagi akun staf yang baru dibuat.
 * - Matriks Shield mengekspos 5 Custom Permissions Fase 1 & menghapus checkbox palsu.
 */
class ShieldRoleGuardTest extends TestCase
{
    use RefreshDatabase;
    use SeedsTestRolesAndUsers;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedDefaultTestUsersAndRoles();
        $this->artisan('app:super-admin:init', ['--email' => 'admin@rs-elisabeth.com'])->assertExitCode(0);

        $this->admin = User::where('email', 'admin@rs-elisabeth.com')->firstOrFail();
        $this->admin->update(['must_change_password' => false]);
        $this->actingAs($this->admin);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_shield_role_resource_uses_the_guarded_role_model(): void
    {
        $this->assertSame(Role::class, Utils::getRoleModel());
        $this->assertInstanceOf(Role::class, Role::findByName('super_admin', 'web'));
    }

    public function test_super_admin_role_is_view_only_in_list_and_cannot_be_edited_or_deleted(): void
    {
        $role = Role::findByName('super_admin', 'web');
        $policy = new RolePolicy;

        $this->assertFalse($policy->update($this->admin, $role));
        $this->assertFalse($policy->delete($this->admin, $role));

        Livewire::test(ListRoles::class)
            ->assertTableActionVisible('view', $role)
            ->assertTableActionHidden('edit', $role)
            ->assertTableActionHidden('delete', $role);

        $this->get(RoleResource::getUrl('edit', ['record' => $role]))->assertForbidden();
        $this->assertTrue(Role::where('name', 'super_admin')->exists());
    }

    public function test_saving_the_super_admin_role_form_cannot_reduce_its_permissions(): void
    {
        $role = Role::findByName('super_admin', 'web');
        $before = $role->permissions()->count();

        try {
            Livewire::test(EditRole::class, ['record' => $role->getRouteKey()])
                ->fillForm(['name' => 'super_admin'])
                ->call('save');
        } catch (\Throwable) {
            // Ditolak lewat 403 Policy atau UserAccessException dianggap terlindungi.
        }

        $this->assertSame($before, $role->fresh()->permissions()->count(), 'Menyimpan form role tidak boleh mengurangi permission super_admin.');
    }

    public function test_other_role_can_still_be_edited_through_shield(): void
    {
        $role = Role::findByName('marketing', 'web');

        Livewire::test(EditRole::class, ['record' => $role->getRouteKey()])
            ->fillForm(['name' => 'marketing'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue(Role::where('name', 'marketing')->where('guard_name', 'web')->exists());
    }

    public function test_user_form_does_not_offer_super_admin_role_option(): void
    {
        $panel = Filament::getPanel('admin');
        $this->assertNotNull($panel);

        $component = Livewire::test(CreateUser::class);
        $select = $component->instance()->getSchema('form')->getFlatComponents()['roles'] ?? null;

        $this->assertNotNull($select, 'Field roles harus ada di form user.');

        $labels = collect($select->getOptions())->map(fn ($l) => strtolower((string) $l))->values();

        $this->assertFalse($labels->contains(fn ($l) => str_contains($l, 'super')), 'Opsi super_admin tidak boleh muncul di form user.');
        $this->assertTrue($labels->contains(fn ($l) => str_contains($l, 'marketing')));
    }

    public function test_creating_custom_role_via_shield_forces_web_guard_and_renders_sidebar_menus_for_new_user(): void
    {
        // Simulasi skenario nyata: admin membuat role baru "Marketing RS" (bahkan jika state guard_name dicoba diubah)
        // dengan izin Articles, Banner Promotions, Doctors, Feedback (View + Export), dan View:SystemMonitor.
        Livewire::test(CreateRole::class)
            ->fillForm([
                'name' => 'Marketing RS',
                'guard_name' => 'marketing-admin',
                ArticleResource::class => ['ViewAny:Article', 'View:Article', 'Create:Article', 'Update:Article'],
                BannerPromotionResource::class => ['ViewAny:BannerPromotion', 'View:BannerPromotion'],
                DoctorResource::class => ['ViewAny:Doctor', 'View:Doctor', 'Update:Doctor'],
                FeedbackResource::class => ['ViewAny:Feedback', 'View:Feedback'],
                'custom_permissions_tab' => ['Export:Feedback', 'View:SystemMonitor'],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $createdRole = Role::where('name', 'Marketing RS')->firstOrFail();
        $this->assertSame('web', $createdRole->guard_name);
        $this->assertSame(0, Permission::where('guard_name', '!=', 'web')->count());
        $this->assertTrue($createdRole->hasPermissionTo('ViewAny:Article', 'web'));
        $this->assertTrue($createdRole->hasPermissionTo('ViewAny:BannerPromotion', 'web'));
        $this->assertTrue($createdRole->hasPermissionTo('ViewAny:Doctor', 'web'));
        $this->assertTrue($createdRole->hasPermissionTo('ViewAny:Feedback', 'web'));
        $this->assertTrue($createdRole->hasPermissionTo('Export:Feedback', 'web'));
        $this->assertTrue($createdRole->hasPermissionTo('View:SystemMonitor', 'web'));

        // Buat user baru (yusuf@rs-elisabeth.com) dengan role Marketing RS yang baru dibuat.
        $yusuf = User::factory()->create([
            'name' => 'Yusuf Marketing',
            'email' => 'yusuf@rs-elisabeth.com',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $yusuf->assignRole($createdRole);

        $this->flushSession();
        app()->forgetScopedInstances();
        $this->actingAs($yusuf->fresh());

        $panel = Filament::getPanel('admin');
        Filament::setCurrentPanel($panel);

        $this->assertTrue($yusuf->canAccessPanel($panel));
        $this->assertTrue(ArticleResource::canAccess());
        $this->assertTrue(BannerPromotionResource::canAccess());
        $this->assertTrue(DoctorResource::canAccess());
        $this->assertTrue(FeedbackResource::canAccess());
        $this->assertFalse(QuestionnaireResource::canAccess());
        $this->assertTrue(SystemMonitorPage::canAccess());
        $this->assertTrue(Gate::forUser($yusuf)->allows('export', Feedback::class));

        $navLabels = collect($panel->getNavigation())
            ->flatMap(fn ($group) => collect($group->getItems())->map(fn ($item) => $item->getLabel()))
            ->values()
            ->all();

        $this->assertContains('Artikel', $navLabels);
        $this->assertContains('Banner Promosi', $navLabels);
        $this->assertContains('Profil Dokter', $navLabels);
        $this->assertContains('Kritik & Saran', $navLabels);
        $this->assertNotContains('Kuesioner Kepuasan', $navLabels);
        $this->assertContains('Sistem & Integrasi', $navLabels);
    }

    public function test_role_model_rejects_unregistered_guard_names_and_defaults_blank_guard_to_web(): void
    {
        $defaultRole = Role::create(['name' => 'Peran Default Guard']);
        $this->assertSame('web', $defaultRole->guard_name);

        $this->expectException(UserAccessException::class);

        Role::create([
            'name' => 'Peran Guard Rusak',
            'guard_name' => 'marketing-admin',
        ]);
    }

    public function test_legacy_non_web_role_is_hidden_from_user_form_denied_panel_access_and_still_deletable(): void
    {
        // Sisipkan role rusak historis langsung via DB (melewati guard model untuk simulasi data lama).
        $brokenRoleId = DB::table('roles')->insertGetId([
            'name' => 'Legacy Broken Role',
            'guard_name' => 'marketing-admin',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $component = Livewire::test(CreateUser::class);
        $select = $component->instance()->getSchema('form')->getFlatComponents()['roles'] ?? null;
        $this->assertNotNull($select);
        $this->assertArrayNotHasKey($brokenRoleId, $select->getOptions());

        // User yang hanya memiliki role non-web tidak boleh lolos canAccessPanel() maupun PatientSubmissionPolicy.
        $orphanUser = User::factory()->create([
            'is_active' => true,
            'must_change_password' => false,
        ]);
        DB::table('model_has_roles')->insert([
            'role_id' => $brokenRoleId,
            'model_type' => User::class,
            'model_id' => $orphanUser->id,
        ]);

        $orphanUser->refresh();
        $this->assertFalse($orphanUser->canAccessPanel(Filament::getPanel('admin')));
        $this->assertFalse((new FeedbackPolicy)->viewAny($orphanUser));

        // Super Admin tetap dapat menghapus role non-web historis tersebut dari halaman ListRoles.
        $brokenRole = Role::findOrFail($brokenRoleId);
        Livewire::test(ListRoles::class)
            ->assertSee('marketing-admin')
            ->callTableAction('delete', $brokenRole);

        $this->assertDatabaseMissing('roles', ['id' => $brokenRoleId]);
    }

    public function test_shield_matrix_exposes_phase1_custom_permissions_and_excludes_policy_blocked_checkboxes(): void
    {
        $resources = FilamentShield::getResources() ?? [];

        // Resource eksklusif super_admin tidak tampil di matriks izin operasional.
        $this->assertArrayNotHasKey(UserResource::class, $resources);
        $this->assertArrayNotHasKey(RoleResource::class, $resources);

        // Feedback & Kuesioner tersedia eksplisit hanya untuk ViewAny & View (read-only).
        $this->assertSame(
            ['viewAny', 'view'],
            array_keys($resources[FeedbackResource::class]['permissions'] ?? []),
        );
        $this->assertSame(
            ['viewAny', 'view'],
            array_keys($resources[QuestionnaireResource::class]['permissions'] ?? []),
        );

        // DoctorResource (SIMRS) hanya punya viewAny, view, update.
        $this->assertSame(
            ['viewAny', 'view', 'update'],
            array_keys($resources[DoctorResource::class]['permissions'] ?? []),
        );

        // DynamicFormSubmissionResource (immutable) hanya punya viewAny, view.
        $this->assertSame(
            ['viewAny', 'view'],
            array_keys($resources[DynamicFormSubmissionResource::class]['permissions'] ?? []),
        );

        // CrmLeadResource (inbound CRM) hanya punya viewAny, view, update (delete/restore eksklusif super_admin).
        $this->assertSame(
            ['viewAny', 'view', 'update'],
            array_keys($resources[CrmLeadResource::class]['permissions'] ?? []),
        );

        // Resource konten tidak menampilkan Restore / ForceDelete (eksklusif super_admin).
        $articlePermissions = array_keys($resources[ArticleResource::class]['permissions'] ?? []);
        $this->assertNotContains('restore', $articlePermissions);
        $this->assertNotContains('restoreAny', $articlePermissions);
        $this->assertNotContains('forceDelete', $articlePermissions);
        $this->assertNotContains('forceDeleteAny', $articlePermissions);

        // Tab Pages & Widgets nonaktif karena sudah dikelola via Policy & Custom Permissions.
        $this->assertSame([], FilamentShield::getPages() ?? []);
        $this->assertSame([], FilamentShield::getWidgets() ?? []);

        // 7 Custom Permissions (5 Fase 1 + Export:CrmLead Fase 2C + Sync:PoliReference) terekspos utuh dengan kunci presisi.
        $this->assertSame([
            'View:SystemMonitor',
            'Trigger:WebCacheInvalidation',
            'Export:Feedback',
            'Export:QuestionnaireResponse',
            'Export:DynamicFormSubmission',
            'Export:CrmLead',
            'Sync:PoliReference',
        ], array_keys(RoleResource::customPermissionLabels()));
    }
}
