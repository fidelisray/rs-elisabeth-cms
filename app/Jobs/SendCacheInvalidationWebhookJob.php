<?php

namespace App\Jobs;

use App\Services\OperationalAlertService;
use App\Services\WebFrontendWebhookService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SendCacheInvalidationWebhookJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const LAST_INVALIDATED_CACHE_PREFIX = 'webhook:last_invalidated_at:';

    /**
     * Jumlah maksimum percobaan jika eksekusi gagal.
     */
    public int $tries = 3;

    /**
     * Jeda waktu sebelum percobaan ulang (detik).
     */
    public int $backoff = 5;

    /**
     * Batas waktu eksekusi job (detik), di bawah retry_after koneksi database.
     */
    public int $timeout = 15;

    /**
     * Waktu (microtime) job ini dibuat; dipakai untuk melewati job usang
     * bila invalidasi yang lebih baru untuk modul yang sama sudah berhasil.
     */
    public float $dispatchedAt;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public string $module,
        public string $event = 'content.updated',
        public ?string $slug = null,
        ?float $dispatchedAt = null
    ) {
        $this->dispatchedAt = $dispatchedAt ?? microtime(true);
    }

    public static function dispatchForApplication(
        string $module,
        string $event = 'content.updated',
        ?string $slug = null,
    ): void {
        $useAfterResponse = config('queue.default') === 'sync'
            && ! app()->runningInConsole()
            && ! app()->runningUnitTests()
            && (bool) config('web_frontend.dispatch_after_response_on_sync', true);

        if ($useAfterResponse) {
            DB::afterCommit(static function () use ($module, $event, $slug): void {
                self::dispatchAfterResponse($module, $event, $slug);
            });

            return;
        }

        self::dispatch($module, $event, $slug)->afterCommit();
    }

    /**
     * Execute the job.
     */
    public function handle(WebFrontendWebhookService $service): void
    {
        if ($this->isSupersededByNewerInvalidation()) {
            Log::info('Web Frontend Webhook - Dilewati karena invalidasi yang lebih baru sudah terkirim.', [
                'module' => $this->module,
                'event' => $this->event,
            ]);

            return;
        }

        $startedAt = microtime(true);
        $isSyncExecution = $this->isRunningSynchronously();

        try {
            $delivered = $service->dispatch(
                module: $this->module,
                event: $this->event,
                slug: $this->slug,
                timeoutSeconds: $isSyncExecution ? (int) config('web_frontend.sync_timeout', 2) : null,
                connectTimeoutSeconds: $isSyncExecution ? (int) config('web_frontend.sync_connect_timeout', 1) : null,
            );
        } catch (\Throwable $e) {
            if ($this->shouldFailSilentlyOnSync()) {
                return;
            }

            throw $e;
        }

        if ($delivered) {
            Cache::put(self::LAST_INVALIDATED_CACHE_PREFIX.$this->module, $startedAt, now()->addDay());
        }
    }

    /**
     * Tangani kegagalan final (setelah seluruh percobaan retry habis).
     * Memberi jejak audit yang jelas di log & failed_jobs.
     */
    public function failed(\Throwable $exception): void
    {
        Log::error('Web Frontend Webhook - Job gagal setelah retry habis.', [
            'module' => $this->module,
            'event' => $this->event,
            'slug' => $this->slug,
            'exception' => $exception->getMessage(),
        ]);

        try {
            app(OperationalAlertService::class)->notifyWebhookFailure(
                module: $this->module,
                event: $this->event,
                errorSummary: $exception->getMessage(),
            );
        } catch (\Throwable) {
            // Pastikan handler failed() tidak melempar pengecualian sekunder.
        }
    }

    private function isSupersededByNewerInvalidation(): bool
    {
        foreach (array_unique([$this->module, 'all']) as $key) {
            $lastStartedAt = Cache::get(self::LAST_INVALIDATED_CACHE_PREFIX.$key);

            if (is_numeric($lastStartedAt) && (float) $lastStartedAt > $this->dispatchedAt) {
                return true;
            }
        }

        return false;
    }

    private function isRunningSynchronously(): bool
    {
        return $this->job === null || $this->job->getConnectionName() === 'sync';
    }

    private function shouldFailSilentlyOnSync(): bool
    {
        if (! (bool) config('web_frontend.fail_silently_on_sync', true)) {
            return false;
        }

        return $this->isRunningSynchronously();
    }
}
