<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Pages\Auth\CustomProfile;
use App\Filament\Pages\Auth\ForcePasswordChange;
use App\Models\DynamicForm;
use App\Models\DynamicFormUpload;
use App\Models\User;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Concerns\SeedsTestRolesAndUsers;
use Tests\TestCase;

class QaAuthAndProfileSecurityTest extends TestCase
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

        $this->superAdmin->update(['must_change_password' => false]);
        $this->marketing->update([
            'password' => Hash::make('StrongMarketing!2026'),
            'must_change_password' => false,
        ]);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_login_authenticates_valid_user_regenerates_session_and_logout_invalidates_session(): void
    {
        $this->get('/admin/login')->assertOk();
        $sessionIdBefore = session()->getId();

        Livewire::test(Login::class)
            ->fillForm([
                'email' => $this->marketing->email,
                'password' => 'StrongMarketing!2026',
            ])
            ->call('authenticate')
            ->assertHasNoFormErrors()
            ->assertRedirect('/admin');

        $this->assertAuthenticatedAs($this->marketing);
        $sessionIdAfterLogin = session()->getId();
        $this->assertNotSame($sessionIdBefore, $sessionIdAfterLogin);

        $this->get('/admin')->assertOk();

        // Logout memutus sesi autentikasi dan mencegah akses kembali ke panel.
        $this->post(Filament::getLogoutUrl())->assertRedirect();
        $this->assertGuest();
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_login_rejects_wrong_password_inactive_account_and_roleless_account_and_throttles_brute_force(): void
    {
        // 1. Password salah ditolak tanpa mengautentikasi sesi
        Livewire::test(Login::class)
            ->fillForm([
                'email' => $this->marketing->email,
                'password' => 'WrongPassword!999',
            ])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);
        $this->assertGuest();

        // 2. Akun nonaktif dengan password benar tetap ditolak dengan error autentikasi generik
        $inactive = User::factory()->create([
            'email' => 'inactive.staff@rs-elisabeth.com',
            'password' => Hash::make('ValidPass!2026'),
            'is_active' => false,
            'must_change_password' => false,
        ]);
        $inactive->assignRole('marketing');

        Livewire::test(Login::class)
            ->fillForm([
                'email' => $inactive->email,
                'password' => 'ValidPass!2026',
            ])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);
        $this->assertGuest();

        // 3. Akun aktif tanpa role ditolak masuk panel
        $roleless = User::factory()->create([
            'email' => 'roleless.staff@rs-elisabeth.com',
            'password' => Hash::make('ValidPass!2026'),
            'is_active' => true,
            'must_change_password' => false,
        ]);

        Livewire::test(Login::class)
            ->fillForm([
                'email' => $roleless->email,
                'password' => 'ValidPass!2026',
            ])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);
        $this->assertGuest();

        // 4. Brute-force: reset kuota IP lokal lalu uji 5 percobaan gagal -> ke-6 ditolak rate limiter
        $limiterKey = 'livewire-rate-limiter:'.sha1(Login::class.'|authenticate|'.request()->ip());
        RateLimiter::clear($limiterKey);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            Livewire::test(Login::class)
                ->fillForm([
                    'email' => $this->marketing->email,
                    'password' => 'BadAttempt!'.$attempt,
                ])
                ->call('authenticate')
                ->assertHasFormErrors(['email']);
        }

        // Percobaan ke-6 langsung ditolak oleh rate limiter bahkan jika kredensial benar
        Livewire::test(Login::class)
            ->fillForm([
                'email' => $this->marketing->email,
                'password' => 'StrongMarketing!2026',
            ])
            ->call('authenticate')
            ->assertNotified();

        $this->assertGuest();
        RateLimiter::clear($limiterKey);
    }

    public function test_custom_profile_validates_name_locks_email_against_tampering_and_scopes_break_glass_notice(): void
    {
        $originalEmail = $this->marketing->email;
        $this->actingAs($this->marketing);

        // Staf biasa tidak melihat instruksi CLI Break-Glass Super Admin
        $this->get('/admin/profile')
            ->assertOk()
            ->assertSee(ForcePasswordChange::getUrl(), false)
            ->assertDontSee('app:super-admin:reset-password');

        // Nama kosong dan melebihi 255 karakter ditolak
        Livewire::test(CustomProfile::class)
            ->fillForm(['name' => ''])
            ->call('save')
            ->assertHasFormErrors(['name' => 'required']);

        Livewire::test(CustomProfile::class)
            ->fillForm(['name' => str_repeat('A', 256)])
            ->call('save')
            ->assertHasFormErrors(['name' => 'max']);

        // Upaya manipulasi state Livewire untuk mengganti email terkunci (disabled) harus diabaikan
        Livewire::test(CustomProfile::class)
            ->fillForm([
                'name' => 'Staf Marketing Baru',
                'email' => 'hijacked@attacker.test',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->marketing->refresh();
        $this->assertSame('Staf Marketing Baru', $this->marketing->name);
        $this->assertSame($originalEmail, $this->marketing->email);

        // Super Admin melihat panduan CLI Break-Glass pada halaman profilnya (reset sesi agar AuthenticateSession bersih)
        $this->flushSession();
        $this->actingAs($this->superAdmin);
        $this->get('/admin/profile')
            ->assertOk()
            ->assertSee('app:super-admin:reset-password');
    }

    public function test_all_admin_panel_routes_reject_unauthenticated_guests_cleanly(): void
    {
        $form = DynamicForm::factory()->create();
        $upload = DynamicFormUpload::create([
            'token' => Str::uuid()->toString(),
            'dynamic_form_id' => $form->id,
            'field_key' => 'attachment',
            'disk' => 'local',
            'storage_path' => 'dynamic-forms/1/sample.pdf',
            'original_name' => 'sample.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 128,
            'expires_at' => now()->addHour(),
        ]);

        $protectedGetRoutes = [
            '/admin',
            '/admin/profile',
            '/admin/force-password-change',
            '/admin/system-monitor',
            '/admin/audit-logs',
            '/admin/news',
            '/admin/articles',
            '/admin/promotions',
            '/admin/banner-promotions',
            '/admin/facility-services',
            '/admin/room-facilities',
            '/admin/doctors',
            '/admin/online-libraries',
            '/admin/feedbacks/feedback',
            '/admin/questionnaires',
            '/admin/dynamic-forms',
            '/admin/dynamic-form-submissions',
            '/admin/crm-leads',
            '/admin/crm-lead-topics',
            '/admin/site-themes',
            '/admin/users',
            '/admin/shield/roles',
            "/admin/dynamic-form-uploads/{$upload->id}/download",
        ];

        foreach ($protectedGetRoutes as $uri) {
            $response = $this->get($uri);
            $this->assertTrue(
                $response->isRedirect(url('/admin/login')) || $response->getStatusCode() === 401,
                "Expected guest access to [{$uri}] to redirect to login or return 401, got {$response->getStatusCode()}."
            );
        }

        // POST /admin/locale juga terkunci di authenticatedRoutes
        $localeResponse = $this->post('/admin/locale', ['locale' => 'en']);
        $this->assertTrue(
            $localeResponse->isRedirect(url('/admin/login')) || $localeResponse->getStatusCode() === 401,
            "Expected guest POST /admin/locale to be rejected, got {$localeResponse->getStatusCode()}."
        );
    }
}
