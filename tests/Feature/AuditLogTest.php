<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\CustomProfile;
use App\Filament\Pages\Auth\ForcePasswordChange;
use App\Models\AuditLog;
use App\Models\CrmLead;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Audit minimal untuk pembuatan super_admin, perubahan password, dan reset password CLI break-glass.
 * Password (plaintext atau hash) tidak boleh masuk ke audit log.
 */
class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    private function seedRolesOnly(): void
    {
        $this->seed(PermissionSeeder::class);
    }

    private function initAdmin(): User
    {
        $this->artisan('app:super-admin:init', ['--email' => 'admin@rs-elisabeth.com'])->assertExitCode(0);
        $admin = User::where('email', 'admin@rs-elisabeth.com')->first();
        $admin->update(['must_change_password' => false]);

        return $admin;
    }

    public function test_audit_logs_table_exists_with_no_password_columns(): void
    {
        $this->assertTrue(Schema::hasTable('audit_logs'));
        $columns = Schema::getColumnListing('audit_logs');
        $this->assertNotContains('password', $columns);
        $this->assertNotContains('password_hash', $columns);
        $this->assertNotContains('recovery_code', $columns);
        $this->assertNotContains('code_hash', $columns);
    }

    public function test_super_admin_init_creates_audit_record_without_password(): void
    {
        $this->seedRolesOnly();

        $this->artisan('app:super-admin:init', ['--email' => 'admin@rs-elisabeth.com'])->assertExitCode(0);

        $audit = AuditLog::where('action', 'super_admin.created')->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertSame('admin@rs-elisabeth.com', $audit->subject_email);
        $this->assertSame('console', $audit->actor_type);
        $this->assertArrayNotHasKey('password', $audit->metadata ?? []);
        $this->assertArrayNotHasKey('password_hash', $audit->metadata ?? []);
    }

    public function test_forced_password_change_creates_audit_record_without_password(): void
    {
        $this->seedRolesOnly();
        $this->artisan('app:super-admin:init', ['--email' => 'admin@rs-elisabeth.com'])->assertExitCode(0);
        $user = User::where('email', 'admin@rs-elisabeth.com')->first();
        $this->actingAs($user);

        Livewire::test(ForcePasswordChange::class)
            ->fillForm(['password' => 'PasswordBaru#2026', 'passwordConfirmation' => 'PasswordBaru#2026'])
            ->call('save')
            ->assertHasNoFormErrors();

        $audit = AuditLog::where('action', 'super_admin.password_changed')->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertSame((string) $user->id, (string) $audit->subject_id);
        $this->assertSame($user->email, $audit->subject_email);
        $this->assertArrayNotHasKey('password', $audit->metadata ?? []);
        $this->assertArrayNotHasKey('password_hash', $audit->metadata ?? []);
        $this->assertStringNotContainsString('PasswordBaru#2026', json_encode($audit->toArray()));
    }

    public function test_super_admin_profile_password_change_creates_audit_record(): void
    {
        $this->seedRolesOnly();
        $this->artisan('app:super-admin:init', ['--email' => 'admin@rs-elisabeth.com'])->assertExitCode(0);
        $user = User::where('email', 'admin@rs-elisabeth.com')->first();
        $user->update(['must_change_password' => false]);
        $this->actingAs($user);

        // Halaman profil menampilkan tombol tautan ganti password terpusat
        Livewire::test(CustomProfile::class)
            ->assertSee('Ganti Password')
            ->assertSee(ForcePasswordChange::getUrl());

        // Penggantian password dilakukan di halaman ganti password terpusat
        Livewire::test(ForcePasswordChange::class)
            ->fillForm([
                'password' => 'ProfileBaru#2026',
                'passwordConfirmation' => 'ProfileBaru#2026',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $audit = AuditLog::where('action', 'super_admin.password_changed')->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertSame((string) $user->id, (string) $audit->subject_id);
        $this->assertSame('profile', $audit->metadata['source'] ?? null);
        $this->assertStringNotContainsString('ProfileBaru#2026', json_encode($audit->toArray()));
        $this->assertTrue(Hash::check('ProfileBaru#2026', $user->fresh()->password));
    }

    public function test_repeated_password_changes_create_separate_audit_records(): void
    {
        $this->seedRolesOnly();
        $this->artisan('app:super-admin:init', ['--email' => 'admin@rs-elisabeth.com'])->assertExitCode(0);
        $user = User::where('email', 'admin@rs-elisabeth.com')->first();
        $this->actingAs($user);

        Livewire::test(ForcePasswordChange::class)
            ->fillForm(['password' => 'PasswordSatu#2026', 'passwordConfirmation' => 'PasswordSatu#2026'])
            ->call('save');

        Livewire::test(ForcePasswordChange::class)
            ->fillForm([
                'password' => 'PasswordDua#2026',
                'passwordConfirmation' => 'PasswordDua#2026',
            ])
            ->call('save');

        $this->assertSame(2, AuditLog::where('action', 'super_admin.password_changed')
            ->where('subject_id', $user->id)->count());
    }

    public function test_all_super_admin_security_actions_are_audited_without_leaking_passwords(): void
    {
        $this->seedRolesOnly();

        // 1. super_admin.created
        $exitCode = Artisan::call('app:super-admin:init', ['--email' => 'admin@rs-elisabeth.com']);
        $this->assertSame(0, $exitCode);
        $initOutput = Artisan::output();

        preg_match('/PASSWORD\s*(?:=|:)\s*([A-Za-z0-9]{24})/', $initOutput, $pwMatch);
        $initPassword = $pwMatch[1];
        $this->assertStringNotContainsString('RECOVERY_CODE_', $initOutput);

        $user = User::where('email', 'admin@rs-elisabeth.com')->firstOrFail();
        $initPasswordHash = $user->password;

        // 2. super_admin.password_changed
        $this->actingAs($user->fresh());
        Livewire::test(ForcePasswordChange::class)
            ->fillForm(['password' => 'PasswordGanti#2026', 'passwordConfirmation' => 'PasswordGanti#2026'])
            ->call('save')
            ->assertHasNoFormErrors();
        $changedPasswordHash = $user->fresh()->password;

        // 3. super_admin.password_reset (Pure CLI-Only Break-Glass)
        $resetExit = Artisan::call('app:super-admin:reset-password', ['--force' => true]);
        $this->assertSame(0, $resetExit);
        $resetOutput = Artisan::output();
        preg_match('/PASSWORD=([A-Za-z0-9]{24})/', $resetOutput, $resetPwMatch);
        $resetPassword = $resetPwMatch[1];
        $resetPasswordHash = $user->fresh()->password;

        $expectedActions = [
            'super_admin.created',
            'super_admin.password_changed',
            'super_admin.password_reset',
        ];

        foreach ($expectedActions as $action) {
            $this->assertTrue(
                AuditLog::where('action', $action)->exists(),
                "Action {$action} wajib tercatat di audit_logs."
            );
        }

        $allAuditsPayload = json_encode(AuditLog::all()->toArray());
        $secrets = [
            $initPassword,
            $initPasswordHash,
            'PasswordGanti#2026',
            $changedPasswordHash,
            $resetPassword,
            $resetPasswordHash,
        ];

        foreach ($secrets as $secret) {
            $this->assertStringNotContainsString($secret, $allAuditsPayload);
        }
    }

    public function test_record_only_captures_subject_email_for_user_subjects(): void
    {
        $user = User::factory()->create(['email' => 'internal.staff@rs-elisabeth.com']);
        $lead = CrmLead::factory()->create(['email' => 'prospect.pii@example.test']);

        $userAudit = AuditLog::record('user.updated', $user);
        $leadAudit = AuditLog::record('crm_lead.received', $lead, ['lead_code' => $lead->lead_code]);

        $this->assertSame('internal.staff@rs-elisabeth.com', $userAudit->subject_email);
        $this->assertNull($leadAudit->subject_email);
        $this->assertStringNotContainsString(
            'prospect.pii@example.test',
            json_encode($leadAudit->toArray(), JSON_THROW_ON_ERROR)
        );
    }
}
