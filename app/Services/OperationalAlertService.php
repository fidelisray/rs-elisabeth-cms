<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\FeedbackPriority;
use App\Models\Feedback;
use App\Models\Role;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;

/**
 * Layanan alerting operasional proaktif 100% mandiri (Lonceng Filament + Windows Desktop)
 * tanpa pihak ketiga dan tanpa pernah menyertakan PII pasien atau kredensial rahasia.
 */
class OperationalAlertService
{
    public const CACHE_KEY_LAST_FAILED_JOB_ID = 'ops_alert:last_failed_job_id';

    public function __construct(
        private readonly IntegrationTelemetryService $telemetry,
    ) {}

    public static function userCanReceiveDesktopAlerts(?User $user): bool
    {
        if ($user === null || ! $user->is_active) {
            return false;
        }

        return $user->isSuperAdmin() || $user->can('View:SystemMonitor');
    }

    /**
     * Kirim alert saat sinkronisasi dokter SIMRS gagal atau parsial.
     *
     * @param  array<string, mixed>  $result
     */
    public function notifyDoctorSyncIssue(array $result): int
    {
        if (! $this->isOperational()) {
            return 0;
        }

        $status = (string) ($result['status'] ?? 'unknown');
        if (! in_array($status, ['failed', 'partial'], true)) {
            return 0;
        }

        $failedSpecialties = array_values(array_filter(array_map('strval', (array) ($result['failed_specialties'] ?? []))));
        $fingerprint = 'doctor_sync:'.$status.':'.hash('sha256', implode(',', $failedSpecialties));
        $cooldown = (int) config('ops_alerts.cooldown_minutes.doctor_sync', 30);

        if (! $this->acquireCooldown($fingerprint, $cooldown)) {
            return 0;
        }

        $recipients = $this->resolveTechnicalRecipients();
        if ($recipients->isEmpty()) {
            return 0;
        }

        $isFailed = $status === 'failed';
        $title = $isFailed
            ? __('Sinkronisasi Dokter SIMRS Gagal')
            : __('Sinkronisasi Dokter SIMRS Parsial');

        $sampleCodes = array_slice($failedSpecialties, 0, 5);
        $codesSummary = $sampleCodes !== []
            ? implode(', ', $sampleCodes).(count($failedSpecialties) > 5 ? ' (+'.(count($failedSpecialties) - 5).')' : '')
            : '-';

        $body = $isFailed
            ? __('Penarikan jadwal dokter SIMRS tidak menghasilkan data valid. Periksa koneksi API internal RS dan status Sistem & Integrasi.')
            : __('Sebagian spesialisasi gagal disinkronkan (:count spesialisasi: :codes).', [
                'count' => count($failedSpecialties),
                'codes' => $codesSummary,
            ]);

        $this->sendFilamentDatabaseNotification(
            recipients: $recipients,
            title: $title,
            body: $body,
            level: $isFailed ? 'danger' : 'warning',
            actionLabel: __('Buka Sistem & Integrasi'),
            actionUrl: '/admin/system-monitor',
        );

        return $recipients->count();
    }

    /**
     * Kirim alert saat sinkronisasi referensi poli RegOnline (dbo.ref_poli_online) gagal atau belum terkonfigurasi.
     *
     * @param  array<string, mixed>  $result
     */
    public function notifyPoliSyncIssue(array $result): int
    {
        if (! $this->isOperational()) {
            return 0;
        }

        $status = (string) ($result['status'] ?? 'unknown');
        if (! in_array($status, ['failed', 'unconfigured'], true)) {
            return 0;
        }

        $isUnconfigured = $status === 'unconfigured';
        $safeError = IntegrationTelemetryService::sanitizeMessage((string) ($result['error_summary'] ?? '-'), 160);
        $fingerprint = $isUnconfigured
            ? 'poli_sync:unconfigured'
            : 'poli_sync:failed:'.hash('sha256', $safeError);
        $cooldown = $isUnconfigured
            ? (int) config('ops_alerts.cooldown_minutes.poli_sync_unconfigured', 360)
            : (int) config('ops_alerts.cooldown_minutes.poli_sync', 60);

        if (! $this->acquireCooldown($fingerprint, $cooldown)) {
            return 0;
        }

        $recipients = $this->resolveTechnicalRecipients();
        if ($recipients->isEmpty()) {
            return 0;
        }

        $title = $isUnconfigured
            ? __('Sinkronisasi Referensi Poli Belum Dikonfigurasi')
            : __('Sinkronisasi Referensi Poli Gagal');

        $body = $isUnconfigured
            ? __('Mirror lokal tidak diperbarui otomatis karena konfigurasi koneksi SQL Server RegOnline belum lengkap. Lengkapi koneksi atau gunakan Impor Snapshot JSON sementara.')
            : __('Mirror lokal dipertahankan. Periksa koneksi SQL Server RegOnline atau gunakan Impor Snapshot JSON. Ringkasan: :error', [
                'error' => $safeError,
            ]);

        $this->sendFilamentDatabaseNotification(
            recipients: $recipients,
            title: $title,
            body: $body,
            level: $isUnconfigured ? 'warning' : 'danger',
            actionLabel: __('Buka Referensi Poli Online'),
            actionUrl: '/admin/poli-references',
        );

        return $recipients->count();
    }

    /**
     * Kirim alert saat job webhook cache invalidation gagal setelah retry habis.
     */
    public function notifyWebhookFailure(string $module, string $event, string $errorSummary): int
    {
        if (! $this->isOperational()) {
            return 0;
        }

        $safeModule = trim($module) !== '' ? trim($module) : 'all';
        $safeError = IntegrationTelemetryService::sanitizeMessage($errorSummary, 140);
        $fingerprint = 'webhook_failed:'.$safeModule.':'.$event;
        $cooldown = (int) config('ops_alerts.cooldown_minutes.failed_jobs', 30);

        if (! $this->acquireCooldown($fingerprint, $cooldown)) {
            return 0;
        }

        $recipients = $this->resolveTechnicalRecipients();
        if ($recipients->isEmpty()) {
            return 0;
        }

        $this->sendFilamentDatabaseNotification(
            recipients: $recipients,
            title: __('Pengiriman Webhook Website Gagal'),
            body: __('Webhook invalidasi cache untuk modul :module gagal setelah percobaan ulang habis. Ringkasan: :error', [
                'module' => $safeModule,
                'error' => $safeError,
            ]),
            level: 'danger',
            actionLabel: __('Periksa Antrean & Webhook'),
            actionUrl: '/admin/system-monitor',
        );

        return $recipients->count();
    }

    /**
     * Pemeriksaan berkala kesehatan antrean (antrean tertahan & failed_jobs baru).
     *
     * @return array{stalled_alerts: int, failed_job_alerts: int}
     */
    public function checkAndNotifyQueueHealth(): array
    {
        $sent = ['stalled_alerts' => 0, 'failed_job_alerts' => 0];

        if (! $this->isOperational()) {
            return $sent;
        }

        $recipients = $this->resolveTechnicalRecipients();
        if ($recipients->isEmpty()) {
            return $sent;
        }

        // 1. Deteksi antrean tertahan / worker berhenti.
        $pending = $this->telemetry->getPendingJobsSummary();
        if (($pending['is_stalled'] ?? false) === true && (int) ($pending['total'] ?? 0) > 0) {
            $cooldown = (int) config('ops_alerts.cooldown_minutes.stalled_queue', 30);
            if ($this->acquireCooldown('queue_stalled', $cooldown)) {
                $ageMinutes = max(1, (int) round(((int) ($pending['oldest_age_seconds'] ?? 0)) / 60));
                $this->sendFilamentDatabaseNotification(
                    recipients: $recipients,
                    title: __('Antrean Background Job Tertahan'),
                    body: __(':count antrean belum diproses selama ~:minutes menit. Periksa apakah container queue worker aktif.', [
                        'count' => (int) $pending['total'],
                        'minutes' => $ageMinutes,
                    ]),
                    level: 'warning',
                    actionLabel: __('Buka Sistem & Integrasi'),
                    actionUrl: '/admin/system-monitor',
                );
                $sent['stalled_alerts'] = $recipients->count();
            }
        }

        // 2. Deteksi baris failed_jobs baru dari jenis job apa pun.
        $latestFailed = $this->telemetry->getLatestFailedJobSnapshot();
        if ($latestFailed !== null) {
            $latestId = (int) $latestFailed['id'];
            $lastSeenId = (int) Cache::get(self::CACHE_KEY_LAST_FAILED_JOB_ID, 0);

            if ($latestId > $lastSeenId) {
                Cache::forever(self::CACHE_KEY_LAST_FAILED_JOB_ID, $latestId);

                $cooldown = (int) config('ops_alerts.cooldown_minutes.failed_jobs', 30);
                if ($this->acquireCooldown('failed_jobs_new', $cooldown)) {
                    $totalFailed = $this->telemetry->getFailedJobsCount();
                    $this->sendFilamentDatabaseNotification(
                        recipients: $recipients,
                        title: __('Antrean Gagal Baru Terdeteksi'),
                        body: __('Terdapat :count antrean gagal. Terbaru: :job (:error).', [
                            'count' => $totalFailed,
                            'job' => $latestFailed['job'],
                            'error' => IntegrationTelemetryService::sanitizeMessage((string) $latestFailed['error_summary'], 120),
                        ]),
                        level: 'danger',
                        actionLabel: __('Lihat Antrean Gagal'),
                        actionUrl: '/admin/system-monitor',
                    );
                    $sent['failed_job_alerts'] = $recipients->count();
                }
            }
        }

        return $sent;
    }

    /**
     * Pemeriksaan berkala SLA keluhan pasien prioritas Kritis & Tinggi (0 PII, khusus super_admin).
     *
     * @return array{breached_notified: int, approaching_notified: int}
     */
    public function checkAndNotifyFeedbackSla(): array
    {
        $result = ['breached_notified' => 0, 'approaching_notified' => 0];

        if (! $this->isOperational()) {
            return $result;
        }

        $recipients = $this->resolveSlaRecipients();
        if ($recipients->isEmpty()) {
            return $result;
        }

        $priorities = array_values((array) config('ops_alerts.sla_priorities', [
            FeedbackPriority::Critical->value,
            FeedbackPriority::High->value,
        ]));
        $now = now((string) config('app.timezone', 'Asia/Jakarta'));

        $breachedCooldown = (int) config('ops_alerts.cooldown_minutes.sla_breached', 360);
        $approachingCooldown = (int) config('ops_alerts.cooldown_minutes.sla_approaching', 240);

        // Hanya mengambil kolom non-PII: id, ticket_number, priority, sla_due_at.
        $breachedTickets = Feedback::query()
            ->without('categoryItems')
            ->select(['id', 'ticket_number', 'priority', 'sla_due_at'])
            ->whereIn('priority', $priorities)
            ->slaBreached($now)
            ->orderBy('sla_due_at')
            ->limit(25)
            ->get()
            ->filter(fn (Feedback $ticket): bool => $this->acquireCooldown('sla:breached:'.$ticket->id, $breachedCooldown))
            ->values();

        if ($breachedTickets->isNotEmpty()) {
            $sampleTickets = $breachedTickets
                ->take(3)
                ->map(static fn (Feedback $ticket): string => sprintf(
                    '%s (%s)',
                    filled($ticket->ticket_number) ? (string) $ticket->ticket_number : '#'.$ticket->id,
                    $ticket->priorityEnum()->label(),
                ))
                ->implode(', ');

            $extraSuffix = $breachedTickets->count() > 3
                ? ' (+'.($breachedTickets->count() - 3).')'
                : '';

            $targetUrl = $breachedTickets->count() === 1
                ? '/admin/feedbacks/'.$breachedTickets->first()->id
                : '/admin/feedbacks';

            $this->sendFilamentDatabaseNotification(
                recipients: $recipients,
                title: __('Keluhan Pasien Melewati Batas SLA'),
                body: __(':count keluhan prioritas Kritis/Tinggi melewati tenggat SLA: :tickets.', [
                    'count' => $breachedTickets->count(),
                    'tickets' => $sampleTickets.$extraSuffix,
                ]),
                level: 'danger',
                actionLabel: __('Tindak Lanjuti Keluhan'),
                actionUrl: $targetUrl,
            );

            $result['breached_notified'] = $breachedTickets->count();
        }

        $approachingTickets = Feedback::query()
            ->without('categoryItems')
            ->select(['id', 'ticket_number', 'priority', 'sla_due_at'])
            ->whereIn('priority', $priorities)
            ->slaApproaching($now)
            ->orderBy('sla_due_at')
            ->limit(25)
            ->get()
            ->filter(fn (Feedback $ticket): bool => $this->acquireCooldown('sla:approaching:'.$ticket->id, $approachingCooldown))
            ->values();

        if ($approachingTickets->isNotEmpty()) {
            $sampleTickets = $approachingTickets
                ->take(3)
                ->map(static fn (Feedback $ticket): string => sprintf(
                    '%s (%s)',
                    filled($ticket->ticket_number) ? (string) $ticket->ticket_number : '#'.$ticket->id,
                    $ticket->priorityEnum()->label(),
                ))
                ->implode(', ');

            $extraSuffix = $approachingTickets->count() > 3
                ? ' (+'.($approachingTickets->count() - 3).')'
                : '';

            $targetUrl = $approachingTickets->count() === 1
                ? '/admin/feedbacks/'.$approachingTickets->first()->id
                : '/admin/feedbacks';

            $this->sendFilamentDatabaseNotification(
                recipients: $recipients,
                title: __('Keluhan Pasien Mendekati Batas SLA'),
                body: __(':count keluhan prioritas Kritis/Tinggi mendekati tenggat SLA: :tickets.', [
                    'count' => $approachingTickets->count(),
                    'tickets' => $sampleTickets.$extraSuffix,
                ]),
                level: 'warning',
                actionLabel: __('Tinjau Keluhan'),
                actionUrl: $targetUrl,
            );

            $result['approaching_notified'] = $approachingTickets->count();
        }

        return $result;
    }

    /**
     * Kirim notifikasi uji instan (bebas cooldown) untuk memverifikasi Lonceng & Windows Toast.
     */
    public function sendDesktopTestNotification(User $recipient): bool
    {
        if (! Schema::hasTable('notifications')) {
            return false;
        }

        $this->sendFilamentDatabaseNotification(
            recipients: new Collection([$recipient]),
            title: __('Uji Notifikasi Operasional CMS'),
            body: __('Lonceng in-app dan notifikasi desktop Windows berfungsi normal tanpa layanan pihak ketiga.'),
            level: 'info',
            actionLabel: __('Buka Sistem & Integrasi'),
            actionUrl: '/admin/system-monitor',
        );

        return true;
    }

    /**
     * Hapus notifikasi lama dari tabel notifications sesuai retensi konfigurasi.
     */
    public function pruneOldNotifications(): int
    {
        if (! Schema::hasTable('notifications')) {
            return 0;
        }

        $readCutoff = now()->subDays((int) config('ops_alerts.prune_read_days', 30));
        $unreadCutoff = now()->subDays((int) config('ops_alerts.prune_unread_days', 90));

        $deletedRead = DB::table('notifications')
            ->whereNotNull('read_at')
            ->where('read_at', '<', $readCutoff)
            ->delete();

        $deletedUnread = DB::table('notifications')
            ->whereNull('read_at')
            ->where('created_at', '<', $unreadCutoff)
            ->delete();

        return $deletedRead + $deletedUnread;
    }

    private function isOperational(): bool
    {
        return (bool) config('ops_alerts.enabled', true) && Schema::hasTable('notifications');
    }

    private function acquireCooldown(string $fingerprint, int $minutes): bool
    {
        try {
            return Cache::add('ops_alert:cooldown:'.$fingerprint, true, now()->addMinutes(max(1, $minutes)));
        } catch (\Throwable) {
            // Jika cache sementara tidak tersedia, tetap kirim alert agar insiden penting tidak hilang.
            return true;
        }
    }

    /**
     * @return Collection<int, User>
     */
    private function resolveTechnicalRecipients(): Collection
    {
        $hasSuperAdminRole = Role::query()
            ->where('name', 'super_admin')
            ->where('guard_name', Role::DEFAULT_GUARD)
            ->exists();

        $hasMonitorPermission = Permission::query()
            ->where('name', 'View:SystemMonitor')
            ->where('guard_name', Role::DEFAULT_GUARD)
            ->exists();

        if (! $hasSuperAdminRole && ! $hasMonitorPermission) {
            return new Collection;
        }

        return User::query()
            ->where('is_active', true)
            ->where(static function (Builder $query) use ($hasSuperAdminRole, $hasMonitorPermission): void {
                if ($hasSuperAdminRole) {
                    $query->role('super_admin');
                }

                if ($hasMonitorPermission) {
                    $method = $hasSuperAdminRole ? 'orWhere' : 'where';
                    $query->{$method}(static function (Builder $permQuery): void {
                        $permQuery->permission('View:SystemMonitor');
                    });
                }
            })
            ->get();
    }

    /**
     * @return Collection<int, User>
     */
    private function resolveSlaRecipients(): Collection
    {
        $hasSuperAdminRole = Role::query()
            ->where('name', 'super_admin')
            ->where('guard_name', Role::DEFAULT_GUARD)
            ->exists();

        if (! $hasSuperAdminRole) {
            return new Collection;
        }

        return User::query()
            ->where('is_active', true)
            ->role('super_admin')
            ->get();
    }

    /**
     * @param  Collection<int, User>  $recipients
     */
    private function sendFilamentDatabaseNotification(
        Collection $recipients,
        string $title,
        string $body,
        string $level,
        string $actionLabel,
        string $actionUrl,
    ): void {
        $notification = Notification::make()
            ->title($title)
            ->body($body)
            ->actions([
                Action::make('open')
                    ->label($actionLabel)
                    ->url($actionUrl)
                    ->markAsRead(),
            ]);

        match ($level) {
            'danger' => $notification->danger(),
            'warning' => $notification->warning(),
            'success' => $notification->success(),
            default => $notification->info(),
        };

        // Tulis sinkron langsung ke tabel notifications via notifyNow() agar alert "antrean macet"
        // tetap terkirim ke Lonceng & Windows Desktop meskipun queue worker sedang mati/terhenti.
        $databaseNotification = $notification->toDatabase();
        foreach ($recipients as $recipient) {
            $recipient->notifyNow($databaseNotification);
        }
    }
}
