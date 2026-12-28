<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Doctor;
use App\Models\PoliReference;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Layanan telemetri operasional zero-migration untuk System & Integrations Monitor
 * dan KPI Dashboard.
 *
 * ATURAN KEAMANAN:
 * - Tidak pernah menyimpan atau mengekspos secret key, Cons-ID, password, token,
 *   URL kredensial, payload mentah failed_jobs, maupun PII pasien.
 * - Seluruh operasi pembacaan/penulisan cache bersifat fail-safe agar gangguan cache
 *   tidak pernah memutus alur webhook atau sinkronisasi SIMRS.
 */
class IntegrationTelemetryService
{
    public const CACHE_KEY_WEBHOOK_LAST = 'integration:telemetry:webhook_last';

    public const CACHE_KEY_DOCTOR_SYNC_LAST = 'integration:telemetry:doctor_sync_last';

    public const CACHE_KEY_POLI_SYNC_LAST = 'integration:telemetry:poli_sync_last';

    private const TELEMETRY_TTL_DAYS = 30;

    /**
     * @var list<string>
     */
    private const SENSITIVE_METADATA_FRAGMENTS = [
        'password',
        'secret',
        'token',
        'signature',
        'cons_id',
        'consid',
        'api_key',
        'apikey',
        'authorization',
        'phone',
        'reporter_name',
        'patient_name',
        'complaint',
        'internal_note',
        'answers',
    ];

    /**
     * Rekam hasil pengiriman webhook terakhir ke Cache store (non-sensitif).
     */
    public static function recordWebhookResult(
        string $status,
        string $module,
        string $event,
        ?int $httpStatus = null,
        ?string $errorSummary = null,
    ): void {
        try {
            Cache::put(
                self::CACHE_KEY_WEBHOOK_LAST,
                [
                    'status' => $status,
                    'module' => $module,
                    'event' => $event,
                    'http_status' => $httpStatus,
                    'error_summary' => $errorSummary !== null ? self::sanitizeMessage($errorSummary) : null,
                    'recorded_at' => now()->toIso8601String(),
                ],
                now()->addDays(self::TELEMETRY_TTL_DAYS),
            );
        } catch (\Throwable) {
            // Jangan gagalkan pengiriman webhook bila cache store sementara bermasalah.
        }
    }

    /**
     * Rekam hasil sinkronisasi SIMRS MedInfras terakhir ke Cache store (non-sensitif).
     *
     * @param  array<string, mixed>  $result
     */
    public static function recordDoctorSyncResult(array $result): void
    {
        try {
            Cache::put(
                self::CACHE_KEY_DOCTOR_SYNC_LAST,
                [
                    'status' => (string) ($result['status'] ?? 'unknown'),
                    'created' => (int) ($result['created'] ?? 0),
                    'updated' => (int) ($result['updated'] ?? 0),
                    'unchanged' => (int) ($result['unchanged'] ?? 0),
                    'total' => (int) ($result['total'] ?? 0),
                    'failed_specialties' => array_values(array_map('strval', (array) ($result['failed_specialties'] ?? []))),
                    'excluded_specialties' => array_values(array_map('strval', (array) ($result['excluded_specialties'] ?? []))),
                    'recorded_at' => now()->toIso8601String(),
                ],
                now()->addDays(self::TELEMETRY_TTL_DAYS),
            );
        } catch (\Throwable) {
            // Jangan gagalkan sinkronisasi SIMRS bila cache store sementara bermasalah.
        }
    }

    /**
     * Rekam hasil sinkronisasi referensi poli RegOnline terakhir ke Cache store (non-sensitif).
     *
     * @param  array<string, mixed>  $result
     */
    public static function recordPoliSyncResult(array $result): void
    {
        try {
            $errorSummary = isset($result['error_summary']) && is_string($result['error_summary']) && trim($result['error_summary']) !== ''
                ? self::sanitizeMessage($result['error_summary'])
                : null;

            Cache::put(
                self::CACHE_KEY_POLI_SYNC_LAST,
                [
                    'status' => (string) ($result['status'] ?? 'unknown'),
                    'source' => (string) ($result['source'] ?? 'dbo.ref_poli_online'),
                    'total' => (int) ($result['total'] ?? 0),
                    'active' => (int) ($result['active'] ?? 0),
                    'inactive' => (int) ($result['inactive'] ?? 0),
                    'created' => (int) ($result['created'] ?? 0),
                    'updated' => (int) ($result['updated'] ?? 0),
                    'removed' => (int) ($result['removed'] ?? 0),
                    'unchanged' => (int) ($result['unchanged'] ?? 0),
                    'webhook_dispatched' => (bool) ($result['webhook_dispatched'] ?? false),
                    'error_summary' => $errorSummary,
                    'recorded_at' => now()->toIso8601String(),
                ],
                now()->addDays(self::TELEMETRY_TTL_DAYS),
            );
        } catch (\Throwable) {
            // Jangan gagalkan sinkronisasi poli bila cache store sementara bermasalah.
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getLastPoliSyncSnapshot(): ?array
    {
        try {
            $snapshot = Cache::get(self::CACHE_KEY_POLI_SYNC_LAST);

            return is_array($snapshot) ? $snapshot : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getLastWebhookSnapshot(): ?array
    {
        try {
            $snapshot = Cache::get(self::CACHE_KEY_WEBHOOK_LAST);

            return is_array($snapshot) ? $snapshot : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getLastDoctorSyncSnapshot(): ?array
    {
        try {
            $snapshot = Cache::get(self::CACHE_KEY_DOCTOR_SYNC_LAST);

            return is_array($snapshot) ? $snapshot : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Hitung total baris failed_jobs secara aman lintas driver.
     */
    public function getFailedJobsCount(): int
    {
        try {
            if (! Schema::hasTable('failed_jobs')) {
                return 0;
            }

            return (int) DB::table('failed_jobs')->count();
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * Ringkasan read-only antrean tertahan lintas driver (redis atau database) tanpa payload mentah.
     *
     * @return array{total: int, webhook_count: int, oldest_age_seconds: int, oldest_at: ?string, is_stalled: bool}
     */
    public function getPendingJobsSummary(): array
    {
        $queueConnection = (string) config('queue.default', 'database');

        if ($queueConnection === 'redis') {
            return $this->getRedisPendingJobsSummary();
        }

        return $this->getDatabasePendingJobsSummary($queueConnection === 'sync');
    }

    /**
     * Ringkasan 1 baris failed_jobs terbaru (tanpa payload mentah) untuk deteksi alert berkala.
     *
     * @return array{id: int, uuid: string, job: string, queue: string, failed_at: string, error_summary: string}|null
     */
    public function getLatestFailedJobSnapshot(): ?array
    {
        try {
            if (! Schema::hasTable('failed_jobs')) {
                return null;
            }

            $row = DB::table('failed_jobs')
                ->select(['id', 'uuid', 'queue', 'payload', 'exception', 'failed_at'])
                ->orderByDesc('id')
                ->first();

            if ($row === null) {
                return null;
            }

            return [
                'id' => (int) $row->id,
                'uuid' => (string) ($row->uuid ?? '-'),
                'job' => $this->extractJobName((string) ($row->payload ?? '')),
                'queue' => (string) ($row->queue ?? 'default'),
                'failed_at' => (string) ($row->failed_at ?? '-'),
                'error_summary' => self::sanitizeMessage($this->extractFirstExceptionLine((string) ($row->exception ?? ''))),
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Ringkasan antrean tertahan pada driver database (tabel jobs).
     *
     * @return array{total: int, webhook_count: int, oldest_age_seconds: int, oldest_at: ?string, is_stalled: bool}
     */
    private function getDatabasePendingJobsSummary(bool $isSyncQueue): array
    {
        $empty = ['total' => 0, 'webhook_count' => 0, 'oldest_age_seconds' => 0, 'oldest_at' => null, 'is_stalled' => false];

        try {
            if (! Schema::hasTable('jobs')) {
                return $empty;
            }

            $total = (int) DB::table('jobs')->count();
            if ($total === 0) {
                return $empty;
            }

            $webhookCount = (int) DB::table('jobs')
                ->where('payload', 'like', '%SendCacheInvalidationWebhookJob%')
                ->count();

            $oldestAvailableAt = (int) DB::table('jobs')
                ->whereNull('reserved_at')
                ->where('available_at', '<=', time())
                ->min('available_at');

            $oldestTimestamp = $oldestAvailableAt > 0
                ? $oldestAvailableAt
                : (int) DB::table('jobs')->min('created_at');

            $age = $oldestAvailableAt > 0 ? max(0, time() - $oldestAvailableAt) : 0;
            $threshold = (int) config('web_frontend.pending_jobs_stale_seconds', 120);

            return [
                'total' => $total,
                'webhook_count' => $webhookCount,
                'oldest_age_seconds' => $age,
                'oldest_at' => $oldestTimestamp > 0 ? date('c', $oldestTimestamp) : null,
                'is_stalled' => ($oldestAvailableAt > 0 && $age >= $threshold) || $isSyncQueue,
            ];
        } catch (\Throwable) {
            return $empty;
        }
    }

    /**
     * Ringkasan antrean tertahan pada driver Redis (queues:<queue> + delayed + reserved).
     *
     * @return array{total: int, webhook_count: int, oldest_age_seconds: int, oldest_at: ?string, is_stalled: bool}
     */
    private function getRedisPendingJobsSummary(): array
    {
        $empty = ['total' => 0, 'webhook_count' => 0, 'oldest_age_seconds' => 0, 'oldest_at' => null, 'is_stalled' => false];

        try {
            $redisConnection = (string) config('queue.connections.redis.connection', 'default');
            $queueName = (string) config('queue.connections.redis.queue', 'default');
            $queueKey = 'queues:'.$queueName;

            $redis = Redis::connection($redisConnection);
            $readyCount = (int) $redis->llen($queueKey);
            $delayedCount = (int) $redis->zcard($queueKey.':delayed');
            $reservedCount = (int) $redis->zcard($queueKey.':reserved');

            $total = $readyCount + $delayedCount + $reservedCount;
            if ($total === 0) {
                return $empty;
            }

            $samples = $readyCount > 0 ? (array) $redis->lrange($queueKey, 0, 49) : [];
            $threshold = (int) config('web_frontend.pending_jobs_stale_seconds', 120);

            return $this->summarizeRedisQueueSamples($total, $samples, $threshold);
        } catch (\Throwable) {
            return $empty;
        }
    }

    /**
     * Hitung metrik webhook & usia antrean dari sampel payload mentah Redis tanpa mengekspos isinya.
     *
     * @param  array<int, mixed>  $rawPayloads
     * @return array{total: int, webhook_count: int, oldest_age_seconds: int, oldest_at: ?string, is_stalled: bool}
     */
    public function summarizeRedisQueueSamples(int $total, array $rawPayloads, int $thresholdSeconds, ?int $nowTimestamp = null): array
    {
        $now = $nowTimestamp ?? time();
        $webhookCount = 0;
        $oldestPushedAt = null;

        foreach ($rawPayloads as $rawPayload) {
            if (! is_string($rawPayload) || $rawPayload === '') {
                continue;
            }

            if (str_contains($rawPayload, 'SendCacheInvalidationWebhookJob')) {
                $webhookCount++;
            }

            $decoded = json_decode($rawPayload, true);
            if (! is_array($decoded)) {
                continue;
            }

            $pushedAt = $decoded['pushedAt'] ?? null;
            if (is_numeric($pushedAt)) {
                $ts = (int) floor((float) $pushedAt);
                if ($ts > 0 && ($oldestPushedAt === null || $ts < $oldestPushedAt)) {
                    $oldestPushedAt = $ts;
                }
            }
        }

        $age = $oldestPushedAt !== null ? max(0, $now - $oldestPushedAt) : 0;

        return [
            'total' => $total,
            'webhook_count' => $webhookCount,
            'oldest_age_seconds' => $age,
            'oldest_at' => $oldestPushedAt !== null ? date('c', $oldestPushedAt) : null,
            'is_stalled' => $oldestPushedAt !== null && $age >= $thresholdSeconds,
        ];
    }

    /**
     * Ringkasan read-only aman dari tabel failed_jobs (maks N terbaru).
     * Payload mentah TIDAK pernah dikembalikan untuk mencegah kebocoran PII/secret.
     *
     * @return array{total: int, recent: list<array{uuid: string, job: string, queue: string, connection: string, failed_at: string, error_summary: string}>}
     */
    public function getFailedJobsSummary(int $limit = 10): array
    {
        try {
            if (! Schema::hasTable('failed_jobs')) {
                return ['total' => 0, 'recent' => []];
            }

            $total = (int) DB::table('failed_jobs')->count();
            if ($total === 0) {
                return ['total' => 0, 'recent' => []];
            }

            $rows = DB::table('failed_jobs')
                ->select(['uuid', 'connection', 'queue', 'payload', 'exception', 'failed_at'])
                ->orderByDesc('failed_at')
                ->orderByDesc('id')
                ->limit($limit)
                ->get();

            $recent = [];
            foreach ($rows as $row) {
                $recent[] = [
                    'uuid' => (string) ($row->uuid ?? '-'),
                    'job' => $this->extractJobName((string) ($row->payload ?? '')),
                    'queue' => (string) ($row->queue ?? 'default'),
                    'connection' => (string) ($row->connection ?? '-'),
                    'failed_at' => (string) ($row->failed_at ?? '-'),
                    'error_summary' => self::sanitizeMessage($this->extractFirstExceptionLine((string) ($row->exception ?? ''))),
                ];
            }

            return [
                'total' => $total,
                'recent' => $recent,
            ];
        } catch (\Throwable) {
            return ['total' => 0, 'recent' => []];
        }
    }

    /**
     * Kumpulkan status konfigurasi non-sensitif untuk halaman Sistem & Integrasi.
     *
     * @return array<string, mixed>
     */
    public function getSystemConfigFlags(): array
    {
        $clients = array_filter(
            (array) config('cms_api.clients', []),
            static fn ($secret, $consId): bool => filled($consId) && filled($secret),
            ARRAY_FILTER_USE_BOTH,
        );

        $doctors = Doctor::query()
            ->select(['id', 'is_active', 'bio', 'specializations', 'education', 'certifications'])
            ->get();

        $activeDoctors = $doctors->where('is_active', true);
        $completeActiveDoctors = $activeDoctors->filter(fn (Doctor $doctor): bool => $doctor->is_profile_complete)->count();

        $mediaDisk = (string) config('filesystems.media_disk', 's3');
        $privateDisk = (string) config('filesystems.dynamic_form_private_disk', 's3_private');
        $publicBucket = trim((string) config("filesystems.disks.{$mediaDisk}.bucket", ''));
        $privateBucket = trim((string) config("filesystems.disks.{$privateDisk}.bucket", ''));
        $publicEndpoint = trim((string) config("filesystems.disks.{$mediaDisk}.endpoint", ''));
        $privateEndpoint = trim((string) config("filesystems.disks.{$privateDisk}.endpoint", ''));
        $privateBucketIsolated = $privateBucket !== ''
            && ($privateBucket !== $publicBucket || ($privateEndpoint !== '' && $privateEndpoint !== $publicEndpoint));

        $poliConnection = (string) config('regonline.db_connection', 'sqlsrv');
        $poliDriver = (string) config("database.connections.{$poliConnection}.driver", 'sqlsrv');
        $poliHost = trim((string) config("database.connections.{$poliConnection}.host", ''));
        $poliDatabase = trim((string) config("database.connections.{$poliConnection}.database", ''));
        $poliSqlsrvConfigured = $poliDriver === 'sqlite'
            ? $poliDatabase !== ''
            : ($poliHost !== '' && $poliDatabase !== '');

        $poliTotal = Schema::hasTable('regonline_poli_references') ? PoliReference::query()->count() : 0;
        $poliActive = Schema::hasTable('regonline_poli_references') ? PoliReference::query()->active()->count() : 0;

        return [
            'webhook_configured' => filled(config('web_frontend.webhook_url'))
                && filled(config('web_frontend.cons_id'))
                && filled(config('web_frontend.secret_key')),
            'webhook_timeout' => (int) config('web_frontend.timeout', 5),
            'public_url_configured' => filled(config('web_frontend.public_url')),
            'cms_api_clients_count' => count($clients),
            'rs_api_enabled' => (bool) config('rsapi.enabled', true),
            'rs_api_blacklist_specialties' => array_values((array) config('rsapi.blacklist_specialties', [])),
            'media_disk' => $mediaDisk,
            'private_disk' => $privateDisk,
            'private_bucket_isolated' => $privateBucketIsolated,
            'cache_store' => (string) config('cache.default', 'database'),
            'queue_connection' => (string) config('queue.default', 'database'),
            'app_timezone' => (string) config('app.timezone', 'Asia/Jakarta'),
            'total_doctors_count' => $doctors->count(),
            'active_doctors_count' => $activeDoctors->count(),
            'complete_doctors_count' => $completeActiveDoctors,
            'poli_sync_enabled' => (bool) config('regonline.enabled', true),
            'poli_sqlsrv_configured' => $poliSqlsrvConfigured,
            'poli_pdo_sqlsrv_loaded' => extension_loaded('pdo_sqlsrv'),
            'poli_references_total' => $poliTotal,
            'poli_references_active' => $poliActive,
        ];
    }

    /**
     * Sanitasi defensif pada array metadata (dipakai oleh AuditLogsPage sebelum ditampilkan).
     *
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>
     */
    public static function sanitizeMetadata(array $metadata): array
    {
        $clean = [];

        foreach ($metadata as $key => $value) {
            $keyString = (string) $key;
            $lowerKey = strtolower($keyString);

            $isSensitive = false;
            foreach (self::SENSITIVE_METADATA_FRAGMENTS as $fragment) {
                if (str_contains($lowerKey, $fragment)) {
                    $isSensitive = true;
                    break;
                }
            }

            if ($isSensitive) {
                $clean[$keyString] = '[REDACTED]';

                continue;
            }

            if (is_array($value)) {
                $clean[$keyString] = self::sanitizeMetadata($value);
            } elseif (is_string($value)) {
                $clean[$keyString] = self::sanitizeMessage($value, 240);
            } else {
                $clean[$keyString] = $value;
            }
        }

        return $clean;
    }

    /**
     * Bersihkan string error/pesan dari potensi kredensial URL, token panjang, email, dan nomor telepon.
     */
    public static function sanitizeMessage(string $message, int $maxLength = 180): string
    {
        $singleLine = trim((string) preg_replace('/\s+/', ' ', $message));

        if ($singleLine === '') {
            return '-';
        }

        // Samarkan kredensial inline pada URL (https://user:pass@host -> https://[redacted]@host)
        $singleLine = (string) preg_replace('#(https?://)[^/\s@]+@#i', '$1[redacted]@', $singleLine);
        // Samarkan query string URL agar token/signature tidak ikut terbaca
        $singleLine = (string) preg_replace('#(https?://[^\s?]+)\?[^\s]+#i', '$1?[redacted]', $singleLine);
        // Samarkan pola Bearer token atau key=value sensitif
        $singleLine = (string) preg_replace('/\b(Bearer\s+)[A-Za-z0-9._\-]+/i', '$1[redacted]', $singleLine);
        $singleLine = (string) preg_replace('/\b(secret|token|password|api[_-]?key|signature)\s*[:=]\s*\S+/i', '$1=[redacted]', $singleLine);
        // Samarkan nomor telepon panjang (>= 9 digit)
        $singleLine = (string) preg_replace('/\b(?:\+62|62|0)\d{8,14}\b/', '[redacted-phone]', $singleLine);

        return Str::limit($singleLine, $maxLength, '...');
    }

    private function extractJobName(string $rawPayload): string
    {
        if ($rawPayload === '') {
            return 'UnknownJob';
        }

        $decoded = json_decode($rawPayload, true);
        if (! is_array($decoded)) {
            return 'UnknownJob';
        }

        $displayName = $decoded['displayName'] ?? $decoded['job'] ?? 'UnknownJob';

        return is_string($displayName) && trim($displayName) !== ''
            ? class_basename($displayName)
            : 'UnknownJob';
    }

    private function extractFirstExceptionLine(string $exception): string
    {
        $trimmed = trim($exception);
        if ($trimmed === '') {
            return '-';
        }

        $lines = preg_split('/\r\n|\r|\n/', $trimmed);

        return trim((string) ($lines[0] ?? '-'));
    }
}
