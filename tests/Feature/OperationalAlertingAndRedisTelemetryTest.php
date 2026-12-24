<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\FeedbackPriority;
use App\Jobs\SendCacheInvalidationWebhookJob;
use App\Models\Feedback;
use App\Models\User;
use App\Services\DoctorApiService;
use App\Services\DoctorSyncService;
use App\Services\IntegrationTelemetryService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Mockery;
use Tests\Concerns\SeedsTestRolesAndUsers;
use Tests\TestCase;

class OperationalAlertingAndRedisTelemetryTest extends TestCase
{
    use RefreshDatabase;
    use SeedsTestRolesAndUsers;

    private User $superAdmin;

    private User $marketing;

    private User $staffIt;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->seedDefaultTestUsersAndRoles();
        $this->artisan('app:super-admin:init', ['--email' => 'admin@rs-elisabeth.com'])->assertExitCode(0);

        $this->superAdmin = User::where('email', 'admin@rs-elisabeth.com')->firstOrFail();
        $this->marketing = User::where('email', 'marketing@rs-elisabeth.com')->firstOrFail();
        $this->staffIt = User::where('email', 'it@rs-elisabeth.com')->firstOrFail();

        foreach ([$this->superAdmin, $this->marketing, $this->staffIt] as $user) {
            $user->update(['must_change_password' => false]);
        }

        $this->staffIt->givePermissionTo('View:SystemMonitor');
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_doctor_sync_failure_notifies_technical_recipients_only_and_enforces_cooldown(): void
    {
        Config::set('rsapi.enabled', true);

        $apiMock = Mockery::mock(DoctorApiService::class);
        $apiMock->shouldReceive('getDaftarSpesialisasi')->twice()->andReturn([]);

        $service = new DoctorSyncService($apiMock);
        $firstResult = $service->syncFromMedInfras();
        $this->assertSame('failed', $firstResult['status']);

        $this->assertSame(1, $this->superAdmin->fresh()->unreadNotifications()->count());
        $this->assertSame(1, $this->staffIt->fresh()->unreadNotifications()->count());
        $this->assertSame(0, $this->marketing->fresh()->unreadNotifications()->count());

        // Eksekusi ulang dalam jendela cooldown 30 menit tidak boleh menggandakan notifikasi.
        $service->syncFromMedInfras();
        $this->assertSame(1, $this->superAdmin->fresh()->unreadNotifications()->count());
        $this->assertSame(1, $this->staffIt->fresh()->unreadNotifications()->count());
    }

    public function test_webhook_job_failure_notifies_technical_recipients_with_sanitized_summary(): void
    {
        $job = new SendCacheInvalidationWebhookJob('news', 'content.updated');
        $job->failed(new \RuntimeException('Timeout https://user:pass@web.test/hook?token=SECRET123 phone 081234567890'));

        $this->assertSame(1, $this->superAdmin->fresh()->unreadNotifications()->count());
        $this->assertSame(1, $this->staffIt->fresh()->unreadNotifications()->count());
        $this->assertSame(0, $this->marketing->fresh()->unreadNotifications()->count());

        $payload = json_encode($this->superAdmin->fresh()->unreadNotifications()->first()->data, JSON_UNESCAPED_SLASHES);
        $this->assertIsString($payload);
        $this->assertStringNotContainsString('SECRET123', $payload);
        $this->assertStringNotContainsString('user:pass@', $payload);
        $this->assertStringNotContainsString('081234567890', $payload);
        $this->assertStringContainsString('/admin/system-monitor', $payload);
    }

    public function test_scheduled_alert_check_notifies_stalled_queue_failed_jobs_and_critical_high_sla_with_zero_pii(): void
    {
        Config::set('queue.default', 'database');

        // 1. Antrean tertahan > 120 detik.
        $stalledAt = time() - 600;
        DB::table('jobs')->insert([
            'queue' => 'default',
            'payload' => json_encode(['displayName' => SendCacheInvalidationWebhookJob::class]),
            'attempts' => 0,
            'reserved_at' => null,
            'available_at' => $stalledAt,
            'created_at' => $stalledAt,
        ]);

        // 2. Baris failed_jobs baru.
        DB::table('failed_jobs')->insert([
            'uuid' => (string) Str::uuid(),
            'connection' => 'redis',
            'queue' => 'default',
            'payload' => json_encode(['displayName' => SendCacheInvalidationWebhookJob::class]),
            'exception' => "RuntimeException: Upstream 502 secret=TOPSECRET999\n#0 /app/Job.php(12)",
            'failed_at' => now(),
        ]);

        // 3. Keluhan Kritis melewati SLA, keluhan Tinggi mendekati SLA, dan keluhan Sedang melewati SLA (tidak dipantau).
        $breachedCritical = Feedback::factory()->create([
            'ticket_number' => 'FB-20261224-CRIT1',
            'reporter_name' => 'Rahasia Pelapor Kritis',
            'patient_name' => 'Rahasia Pasien Kritis',
            'phone_number' => '081299991111',
            'complaint_detail' => 'Detail keluhan rahasia medis pasien',
            'internal_note' => 'Catatan investigasi rahasia internal',
            'status' => 'baru',
            'priority' => FeedbackPriority::Critical->value,
            'sla_due_at' => now('Asia/Jakarta')->subHours(2),
        ]);

        $approachingHigh = Feedback::factory()->create([
            'ticket_number' => 'FB-20261224-HIGH1',
            'reporter_name' => 'Rahasia Pelapor Tinggi',
            'patient_name' => 'Rahasia Pasien Tinggi',
            'phone_number' => '081299992222',
            'complaint_detail' => 'Detail keluhan tinggi rahasia',
            'status' => 'diproses',
            'priority' => FeedbackPriority::High->value,
            'sla_due_at' => now('Asia/Jakarta')->addHours(2),
        ]);

        Feedback::factory()->create([
            'ticket_number' => 'FB-20261224-MED1',
            'status' => 'baru',
            'priority' => FeedbackPriority::Medium->value,
            'sla_due_at' => now('Asia/Jakarta')->subHours(5),
        ]);

        $this->artisan('app:ops:check-alerts')->assertExitCode(0);

        // Super Admin menerima 4 notifikasi: queue stalled + failed job + SLA breached + SLA approaching.
        $this->assertSame(4, $this->superAdmin->fresh()->unreadNotifications()->count());
        // Staff IT hanya menerima 2 notifikasi teknis (TIDAK menerima alert SLA keluhan pasien).
        $this->assertSame(2, $this->staffIt->fresh()->unreadNotifications()->count());
        // Marketing tidak menerima alert operasional maupun SLA.
        $this->assertSame(0, $this->marketing->fresh()->unreadNotifications()->count());

        $allSerialized = json_encode($this->superAdmin->fresh()->unreadNotifications()->pluck('data')->all(), JSON_UNESCAPED_SLASHES);
        $this->assertIsString($allSerialized);
        $this->assertStringContainsString('FB-20261224-CRIT1', $allSerialized);
        $this->assertStringContainsString('FB-20261224-HIGH1', $allSerialized);
        $this->assertStringNotContainsString('FB-20261224-MED1', $allSerialized);
        $this->assertStringContainsString('/admin/feedbacks/'.$breachedCritical->id, $allSerialized);
        $this->assertStringContainsString('/admin/feedbacks/'.$approachingHigh->id, $allSerialized);

        // Jaminan mutlak 0 PII pasien & 0 secret pada seluruh payload notifikasi.
        foreach ([
            'Rahasia Pelapor Kritis',
            'Rahasia Pasien Kritis',
            '081299991111',
            'Detail keluhan rahasia medis pasien',
            'Catatan investigasi rahasia internal',
            'Rahasia Pelapor Tinggi',
            'Rahasia Pasien Tinggi',
            '081299992222',
            'TOPSECRET999',
        ] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $allSerialized);
        }

        // Menjalankan ulang dalam jendela cooldown tidak menambah duplikat notifikasi.
        $this->artisan('app:ops:check-alerts')->assertExitCode(0);
        $this->assertSame(4, $this->superAdmin->fresh()->unreadNotifications()->count());

        // Endpoint desktop-feed mengembalikan JSON aman untuk Super Admin & Staff IT, dan 403 untuk Marketing.
        $feedResponse = $this->actingAs($this->superAdmin)
            ->getJson('/admin/ops-alerts/desktop-feed')
            ->assertOk();

        $this->assertCount(4, $feedResponse->json('items'));
        $rawFeed = (string) $feedResponse->getContent();
        $this->assertStringNotContainsString('Rahasia Pelapor Kritis', $rawFeed);
        $this->assertStringNotContainsString('081299991111', $rawFeed);

        $this->flushSession();
        app()->forgetScopedInstances();

        $this->actingAs($this->staffIt)
            ->getJson('/admin/ops-alerts/desktop-feed')
            ->assertOk()
            ->assertJsonCount(2, 'items');

        $this->flushSession();
        app()->forgetScopedInstances();

        $this->actingAs($this->marketing)
            ->getJson('/admin/ops-alerts/desktop-feed')
            ->assertForbidden();
    }

    public function test_prune_operational_notifications_deletes_expired_records_and_keeps_recent_ones(): void
    {
        $now = now();

        DB::table('notifications')->insert([
            [
                'id' => (string) Str::uuid(),
                'type' => 'Filament\\Notifications\\DatabaseNotification',
                'notifiable_type' => User::class,
                'notifiable_id' => $this->superAdmin->id,
                'data' => json_encode(['title' => 'Old Read']),
                'read_at' => $now->copy()->subDays(45),
                'created_at' => $now->copy()->subDays(46),
                'updated_at' => $now->copy()->subDays(45),
            ],
            [
                'id' => (string) Str::uuid(),
                'type' => 'Filament\\Notifications\\DatabaseNotification',
                'notifiable_type' => User::class,
                'notifiable_id' => $this->superAdmin->id,
                'data' => json_encode(['title' => 'Recent Read']),
                'read_at' => $now->copy()->subDays(5),
                'created_at' => $now->copy()->subDays(6),
                'updated_at' => $now->copy()->subDays(5),
            ],
            [
                'id' => (string) Str::uuid(),
                'type' => 'Filament\\Notifications\\DatabaseNotification',
                'notifiable_type' => User::class,
                'notifiable_id' => $this->superAdmin->id,
                'data' => json_encode(['title' => 'Old Unread']),
                'read_at' => null,
                'created_at' => $now->copy()->subDays(120),
                'updated_at' => $now->copy()->subDays(120),
            ],
            [
                'id' => (string) Str::uuid(),
                'type' => 'Filament\\Notifications\\DatabaseNotification',
                'notifiable_type' => User::class,
                'notifiable_id' => $this->superAdmin->id,
                'data' => json_encode(['title' => 'Recent Unread']),
                'read_at' => null,
                'created_at' => $now->copy()->subDays(10),
                'updated_at' => $now->copy()->subDays(10),
            ],
        ]);

        $this->artisan('app:ops:prune-notifications')->assertExitCode(0);

        $remainingTitles = $this->superAdmin->fresh()->notifications()
            ->get()
            ->map(static fn ($n): string => (string) ($n->data['title'] ?? ''))
            ->sort()
            ->values()
            ->all();

        $this->assertSame(['Recent Read', 'Recent Unread'], $remainingTitles);
    }

    public function test_integration_telemetry_reads_pending_and_stalled_jobs_on_redis_queue_driver(): void
    {
        Config::set('queue.default', 'redis');
        Config::set('queue.connections.redis.connection', 'default');
        Config::set('queue.connections.redis.queue', 'default');
        Config::set('web_frontend.pending_jobs_stale_seconds', 120);

        $now = time();
        $stalePayload = json_encode([
            'displayName' => SendCacheInvalidationWebhookJob::class,
            'pushedAt' => $now - 300,
        ], JSON_THROW_ON_ERROR);
        $freshPayload = json_encode([
            'displayName' => 'App\\Jobs\\OtherJob',
            'pushedAt' => $now - 10,
        ], JSON_THROW_ON_ERROR);

        $redisConn = Mockery::mock();
        $redisConn->shouldReceive('llen')->once()->with('queues:default')->andReturn(2);
        $redisConn->shouldReceive('zcard')->once()->with('queues:default:delayed')->andReturn(1);
        $redisConn->shouldReceive('zcard')->once()->with('queues:default:reserved')->andReturn(0);
        $redisConn->shouldReceive('lrange')->once()->with('queues:default', 0, 49)->andReturn([$stalePayload, $freshPayload]);

        Redis::shouldReceive('connection')->once()->with('default')->andReturn($redisConn);

        $summary = app(IntegrationTelemetryService::class)->getPendingJobsSummary();

        $this->assertSame(3, $summary['total']);
        $this->assertSame(1, $summary['webhook_count']);
        $this->assertGreaterThanOrEqual(299, $summary['oldest_age_seconds']);
        $this->assertNotNull($summary['oldest_at']);
        $this->assertTrue($summary['is_stalled']);
    }
}
