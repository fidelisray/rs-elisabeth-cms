<?php

namespace App\Jobs;

use App\Services\WebFrontendWebhookService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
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

        try {
            $delivered = $service->dispatch($this->module, $this->event, $this->slug);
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

    private function shouldFailSilentlyOnSync(): bool
    {
        if (! (bool) config('web_frontend.fail_silently_on_sync', true)) {
            return false;
        }

        return $this->job === null || $this->job->getConnectionName() === 'sync';
    }
}
