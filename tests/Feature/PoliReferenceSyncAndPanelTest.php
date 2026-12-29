<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Pages\SystemMonitorPage;
use App\Filament\Resources\PoliReferences\Pages\ListPoliReferences;
use App\Jobs\SendCacheInvalidationWebhookJob;
use App\Models\AuditLog;
use App\Models\PoliReference;
use App\Models\Role;
use App\Models\User;
use App\Services\IntegrationTelemetryService;
use App\Services\PoliReferenceSyncService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\SeedsTestRolesAndUsers;
use Tests\TestCase;

class PoliReferenceSyncAndPanelTest extends TestCase
{
    use RefreshDatabase;
    use SeedsTestRolesAndUsers;

    private string $tempSourceDb = '';

    private string $tempImportJson = '';

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Cache::flush();

        $this->seedDefaultTestUsersAndRoles();
        $this->artisan('app:super-admin:init', ['--email' => 'admin@rs-elisabeth.com'])->assertExitCode(0);
        $this->superAdmin = User::where('email', 'admin@rs-elisabeth.com')->firstOrFail();
        $this->superAdmin->update(['must_change_password' => false]);

        $this->tempSourceDb = sys_get_temp_dir().DIRECTORY_SEPARATOR.'poli_source_'.uniqid('', true).'.sqlite';
        $this->tempImportJson = sys_get_temp_dir().DIRECTORY_SEPARATOR.'poli_import_'.uniqid('', true).'.json';
        touch($this->tempSourceDb);

        config([
            'regonline.enabled' => true,
            'regonline.db_connection' => 'poli_source_test',
            'regonline.source_table' => 'ref_poli_online',
            'database.connections.poli_source_test' => [
                'driver' => 'sqlite',
                'database' => $this->tempSourceDb,
                'prefix' => '',
            ],
            'ops_alerts.enabled' => true,
        ]);

        Schema::connection('poli_source_test')->create('ref_poli_online', function ($table): void {
            $table->string('kode_poli', 50);
            $table->string('nama_poli', 255);
            $table->string('isActive', 5);
        });
    }

    protected function tearDown(): void
    {
        DB::purge('poli_source_test');

        foreach ([$this->tempSourceDb, $this->tempImportJson] as $path) {
            if ($path !== '' && is_file($path)) {
                @unlink($path);
            }
        }

        parent::tearDown();
    }

    public function test_sync_inserts_updates_prunes_and_skips_webhook_when_unchanged(): void
    {
        DB::connection('poli_source_test')->table('ref_poli_online')->insert([
            ['kode_poli' => 'PL-01', 'nama_poli' => 'KLINIK ANAK', 'isActive' => 'y'],
            ['kode_poli' => 'PL-27', 'nama_poli' => 'KLINIK UMUM', 'isActive' => 'n'],
        ]);

        $service = app(PoliReferenceSyncService::class);
        $first = $service->syncFromSqlServer('manual');

        $this->assertSame('success', $first['status']);
        $this->assertSame(2, $first['total']);
        $this->assertSame(1, $first['active']);
        $this->assertSame(2, $first['created']);
        $this->assertSame(0, $first['updated']);
        $this->assertSame(0, $first['removed']);
        $this->assertTrue($first['webhook_dispatched']);
        $this->assertDatabaseCount('regonline_poli_references', 2);

        Queue::assertPushed(SendCacheInvalidationWebhookJob::class, 1);
        Queue::assertPushed(
            SendCacheInvalidationWebhookJob::class,
            static fn (SendCacheInvalidationWebhookJob $job): bool => $job->module === 'poli_references'
        );

        // Sync kedua tanpa perubahan -> tidak boleh memicu webhook tambahan.
        Queue::fake();
        $unchanged = $service->syncFromSqlServer('schedule');
        $this->assertSame('success', $unchanged['status']);
        $this->assertSame(2, $unchanged['unchanged']);
        $this->assertFalse($unchanged['webhook_dispatched']);
        Queue::assertNothingPushed();

        // Ubah status PL-27 -> aktif, hapus PL-01, tambah PL-02.
        DB::connection('poli_source_test')->table('ref_poli_online')->where('kode_poli', 'PL-01')->delete();
        DB::connection('poli_source_test')->table('ref_poli_online')->where('kode_poli', 'PL-27')->update(['isActive' => 'y']);
        DB::connection('poli_source_test')->table('ref_poli_online')->insert([
            ['kode_poli' => 'PL-02', 'nama_poli' => 'KLINIK BEDAH', 'isActive' => 'y'],
        ]);

        Queue::fake();
        $diff = $service->syncFromSqlServer('schedule');
        $this->assertSame('success', $diff['status']);
        $this->assertSame(1, $diff['created']);
        $this->assertSame(1, $diff['updated']);
        $this->assertSame(1, $diff['removed']);
        $this->assertTrue($diff['webhook_dispatched']);
        $this->assertDatabaseMissing('regonline_poli_references', ['code' => 'PL-01']);
        $this->assertDatabaseHas('regonline_poli_references', ['code' => 'PL-27', 'is_active' => true]);
        $this->assertDatabaseHas('regonline_poli_references', ['code' => 'PL-02', 'is_active' => true]);
        Queue::assertPushed(SendCacheInvalidationWebhookJob::class, 1);
    }

    public function test_safety_guard_rejects_empty_source_and_dispatches_operational_alert_without_wiping_mirror(): void
    {
        PoliReference::factory()->create(['code' => 'PL-01', 'name' => 'KLINIK ANAK', 'is_active' => true]);

        $result = app(PoliReferenceSyncService::class)->syncFromSqlServer('schedule');

        $this->assertSame('failed', $result['status']);
        $this->assertDatabaseCount('regonline_poli_references', 1);
        $this->assertSame(1, $this->superAdmin->fresh()->unreadNotifications()->count());
        Queue::assertNothingPushed();
    }

    public function test_unconfigured_sqlsrv_dispatches_warning_alert_with_six_hour_cooldown(): void
    {
        config([
            'regonline.db_connection' => 'sqlsrv',
            'database.connections.sqlsrv.host' => '',
            'database.connections.sqlsrv.database' => '',
            'ops_alerts.cooldown_minutes.poli_sync_unconfigured' => 360,
        ]);

        $service = app(PoliReferenceSyncService::class);
        $first = $service->syncFromSqlServer('schedule');

        $this->assertSame('unconfigured', $first['status']);
        $this->assertSame('unconfigured', app(IntegrationTelemetryService::class)->getLastPoliSyncSnapshot()['status'] ?? null);
        $this->assertSame(1, $this->superAdmin->fresh()->unreadNotifications()->count());

        $notification = $this->superAdmin->fresh()->unreadNotifications()->firstOrFail();
        $this->assertSame('Sinkronisasi Referensi Poli Belum Dikonfigurasi', $notification->data['title'] ?? null);
        $this->assertSame('warning', $notification->data['status'] ?? null);

        // Panggilan ulang dalam jendela cooldown 6 jam tidak boleh mengirim spam notifikasi.
        $service->syncFromSqlServer('schedule');
        $this->assertSame(1, $this->superAdmin->fresh()->unreadNotifications()->count());

        // Setelah cooldown 360 menit berakhir, peringatan kembali dikirim.
        $this->travel(361)->minutes();
        $service->syncFromSqlServer('schedule');
        $this->assertSame(2, $this->superAdmin->fresh()->unreadNotifications()->count());
    }

    public function test_drastic_drop_safety_guard_blocks_large_drop_and_allows_cli_force_override(): void
    {
        for ($i = 1; $i <= 10; $i++) {
            PoliReference::factory()->create([
                'code' => sprintf('PL-%02d', $i),
                'name' => sprintf('KLINIK %02d', $i),
                'is_active' => true,
            ]);
        }

        // Sumber hanya mengembalikan 5 dari 10 poli (turun 50%) -> ditahan safety guard.
        for ($i = 1; $i <= 5; $i++) {
            DB::connection('poli_source_test')->table('ref_poli_online')->insert([
                'kode_poli' => sprintf('PL-%02d', $i),
                'nama_poli' => sprintf('KLINIK %02d', $i),
                'isActive' => 'y',
            ]);
        }

        $service = app(PoliReferenceSyncService::class);
        $blocked = $service->syncFromSqlServer('schedule');

        $this->assertSame('failed', $blocked['status']);
        $this->assertStringContainsString('turun drastis', (string) $blocked['error_summary']);
        $this->assertDatabaseCount('regonline_poli_references', 10);
        $this->assertSame(1, $this->superAdmin->fresh()->unreadNotifications()->count());
        Queue::assertNothingPushed();

        // Tambah 1 poli sehingga menjadi 6 dari 10 (turun 40% < 50%) -> diizinkan.
        DB::connection('poli_source_test')->table('ref_poli_online')->insert([
            'kode_poli' => 'PL-06',
            'nama_poli' => 'KLINIK 06',
            'isActive' => 'y',
        ]);

        $allowed = $service->syncFromSqlServer('schedule');
        $this->assertSame('success', $allowed['status']);
        $this->assertSame(6, $allowed['total']);
        $this->assertDatabaseCount('regonline_poli_references', 6);
        Queue::assertPushed(SendCacheInvalidationWebhookJob::class, 1);

        // Kembalikan mirror menjadi 10 poli lalu turunkan sumber menjadi 4 (turun 60%), jalankan --force.
        for ($i = 7; $i <= 10; $i++) {
            PoliReference::factory()->create([
                'code' => sprintf('PL-%02d', $i),
                'name' => sprintf('KLINIK %02d', $i),
                'is_active' => true,
            ]);
        }
        DB::connection('poli_source_test')->table('ref_poli_online')->whereIn('kode_poli', ['PL-05', 'PL-06'])->delete();

        Queue::fake();
        $this->artisan('poli:sync', ['--force' => true])->assertExitCode(0);

        $this->assertDatabaseCount('regonline_poli_references', 4);
        Queue::assertPushed(SendCacheInvalidationWebhookJob::class, 1);

        $audit = AuditLog::query()->where('action', 'poli_references.synced')->latest('id')->firstOrFail();
        $this->assertTrue($audit->metadata['forced'] ?? false);
    }

    public function test_drastic_drop_guard_allows_reduction_when_existing_mirror_is_below_minimum_threshold(): void
    {
        for ($i = 1; $i <= 8; $i++) {
            PoliReference::factory()->create([
                'code' => sprintf('PL-%02d', $i),
                'name' => sprintf('KLINIK %02d', $i),
                'is_active' => true,
            ]);
        }

        for ($i = 1; $i <= 2; $i++) {
            DB::connection('poli_source_test')->table('ref_poli_online')->insert([
                'kode_poli' => sprintf('PL-%02d', $i),
                'nama_poli' => sprintf('KLINIK %02d', $i),
                'isActive' => 'y',
            ]);
        }

        $result = app(PoliReferenceSyncService::class)->syncFromSqlServer('schedule');

        $this->assertSame('success', $result['status']);
        $this->assertSame(2, $result['total']);
        $this->assertDatabaseCount('regonline_poli_references', 2);
    }

    public function test_poli_sync_schedule_runs_when_enabled_even_if_sqlsrv_unconfigured_and_skips_when_disabled(): void
    {
        config([
            'regonline.enabled' => true,
            'regonline.db_connection' => 'sqlsrv',
            'database.connections.sqlsrv.host' => '',
            'database.connections.sqlsrv.database' => '',
        ]);

        $events = collect(app(Schedule::class)->events())
            ->filter(static fn ($event): bool => str_contains((string) $event->command, 'poli:sync'));

        $this->assertCount(1, $events);
        $event = $events->first();
        $this->assertTrue($event->filtersPass($this->app));

        config(['regonline.enabled' => false]);
        $this->assertFalse($event->filtersPass($this->app));
    }

    public function test_cli_poli_sync_imports_json_and_prints_status(): void
    {
        file_put_contents($this->tempImportJson, json_encode([
            'updated_at' => '2026-12-28T07:05:16+07:00',
            'source' => 'dbo.ref_poli_online',
            'items' => [
                ['code' => 'PL-01', 'name' => 'KLINIK ANAK', 'is_active' => true],
                ['code' => 'PL-27', 'name' => 'KLINIK UMUM', 'is_active' => false],
            ],
        ], JSON_THROW_ON_ERROR));

        $this->artisan('poli:sync', ['--import' => $this->tempImportJson])
            ->expectsOutputToContain('Impor snapshot selesai: 2 poli (1 aktif, 1 nonaktif).')
            ->assertExitCode(0);

        $this->assertDatabaseHas('regonline_poli_references', ['code' => 'PL-01', 'is_active' => true, 'source' => 'manual_json_import']);
        $this->assertDatabaseHas('regonline_poli_references', ['code' => 'PL-27', 'is_active' => false, 'source' => 'manual_json_import']);

        $this->artisan('poli:sync', ['--status' => true])
            ->expectsOutputToContain('1 aktif / 1 nonaktif')
            ->assertExitCode(0);

        $this->assertTrue(AuditLog::where('action', 'poli_references.imported_json')->exists());
    }

    public function test_filament_resource_enforces_rbac_read_only_and_supports_sync_and_json_import(): void
    {
        Storage::fake('local');

        $viewerRole = Role::findOrCreate('poli_viewer', 'web');
        $viewerRole->syncPermissions(['ViewAny:PoliReference', 'View:PoliReference']);
        $viewerUser = User::factory()->create(['must_change_password' => false]);
        $viewerUser->assignRole($viewerRole);

        $noAccessUser = User::factory()->create(['must_change_password' => false]);
        $noAccessRole = Role::findOrCreate('no_poli_access', 'web');
        $noAccessUser->assignRole($noAccessRole);

        // User tanpa izin -> 403.
        $this->actingAs($noAccessUser)
            ->get('/admin/poli-references')
            ->assertForbidden();

        // User read-only -> boleh lihat, tetapi tidak melihat tombol Sync maupun Impor JSON.
        $this->actingAs($viewerUser);
        Livewire::test(ListPoliReferences::class)
            ->assertSuccessful()
            ->assertActionHidden('syncPoliReferences')
            ->assertActionHidden('importJsonSnapshot');

        // Super admin -> dapat menjalankan Sync & Impor JSON.
        DB::connection('poli_source_test')->table('ref_poli_online')->insert([
            ['kode_poli' => 'PL-01', 'nama_poli' => 'KLINIK ANAK', 'isActive' => 'y'],
        ]);

        $this->actingAs($this->superAdmin);
        Livewire::test(ListPoliReferences::class)
            ->assertSuccessful()
            ->assertActionVisible('syncPoliReferences')
            ->assertActionVisible('importJsonSnapshot')
            ->callAction('syncPoliReferences')
            ->assertNotified('Sinkronisasi referensi poli selesai');

        $this->assertDatabaseHas('regonline_poli_references', ['code' => 'PL-01', 'is_active' => true]);

        $jsonContent = json_encode([
            'items' => [
                ['code' => 'PL-31', 'name' => 'KLINIK ELISABETH BEDAH', 'is_active' => true],
                ['code' => 'PL-27', 'name' => 'KLINIK UMUM', 'is_active' => false],
            ],
        ], JSON_THROW_ON_ERROR);
        $uploaded = UploadedFile::fake()->createWithContent('poli_references.json', $jsonContent);

        Livewire::test(ListPoliReferences::class)
            ->callAction('importJsonSnapshot', ['snapshot_file' => $uploaded])
            ->assertNotified('Impor snapshot referensi poli selesai');

        $this->assertDatabaseHas('regonline_poli_references', ['code' => 'PL-31', 'is_active' => true]);
        $this->assertDatabaseMissing('regonline_poli_references', ['code' => 'PL-01']);
        $this->assertSame([], Storage::disk('local')->allFiles('tmp/poli-reference-imports'));
    }

    public function test_system_monitor_renders_poli_reference_card_in_id_and_en_without_sensitive_connection_details(): void
    {
        config([
            'regonline.db_connection' => 'sqlsrv',
            'database.connections.sqlsrv.host' => '10.99.88.77',
            'database.connections.sqlsrv.database' => 'SECRET_REGONLINE_DB',
        ]);

        PoliReference::factory()->create(['code' => 'PL-01', 'is_active' => true]);
        PoliReference::factory()->inactive()->create(['code' => 'PL-27']);

        $this->actingAs($this->superAdmin);

        app()->setLocale('id');
        $this->withSession(['locale' => 'id'])
            ->get('/admin/system-monitor')
            ->assertOk()
            ->assertSee('Sinkronisasi Referensi Poli (RegOnline)')
            ->assertSee('2 / 1')
            ->assertDontSee('10.99.88.77')
            ->assertDontSee('SECRET_REGONLINE_DB');

        app()->setLocale('en');
        $this->withSession(['locale' => 'en'])
            ->get('/admin/system-monitor')
            ->assertOk()
            ->assertSee('Clinic Reference Sync (RegOnline)')
            ->assertSee('2 / 1')
            ->assertDontSee('10.99.88.77')
            ->assertDontSee('SECRET_REGONLINE_DB');

        $this->assertArrayHasKey('poli_references', SystemMonitorPage::moduleOptions());
        app()->setLocale('id');
    }
}
