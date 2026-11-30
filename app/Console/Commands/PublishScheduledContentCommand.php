<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\SendCacheInvalidationWebhookJob;
use App\Models\Article;
use App\Models\AuditLog;
use App\Models\News;
use App\Support\ApiCacheInvalidator;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Memicu invalidasi cache API lokal dan webhook Web Frontend tepat 1 kali
 * untuk Berita & Artikel terjadwal yang baru melewati waktu published_at (WIB).
 */
class PublishScheduledContentCommand extends Command
{
    protected $signature = 'app:content:publish-scheduled';

    protected $description = 'Invalidate cache and dispatch webhook once for newly due scheduled News and Articles.';

    public function handle(): int
    {
        $now = now((string) config('app.timezone', 'Asia/Jakarta'));

        $dueNewsIds = $this->claimDueRecords(News::class, 'is_published', true, $now);
        $dueArticleIds = $this->claimDueRecords(Article::class, 'is_active', 'yes', $now);

        if ($dueNewsIds !== []) {
            ApiCacheInvalidator::forgetForModule('news');
            SendCacheInvalidationWebhookJob::dispatch('news');
            AuditLog::record('content.scheduled_published', null, [
                'module' => 'news',
                'count' => count($dueNewsIds),
                'record_ids' => $dueNewsIds,
            ]);
        }

        if ($dueArticleIds !== []) {
            ApiCacheInvalidator::forgetForModule('articles');
            SendCacheInvalidationWebhookJob::dispatch('articles');
            AuditLog::record('content.scheduled_published', null, [
                'module' => 'articles',
                'count' => count($dueArticleIds),
                'record_ids' => $dueArticleIds,
            ]);
        }

        $total = count($dueNewsIds) + count($dueArticleIds);
        $this->info(sprintf(
            'Scheduled publish check complete: %d news, %d articles activated.',
            count($dueNewsIds),
            count($dueArticleIds),
        ));

        return self::SUCCESS;
    }

    /**
     * Tandai konten jatuh tempo secara atomik agar tidak memicu webhook ganda.
     *
     * @param  class-string<News|Article>  $modelClass
     * @return list<int>
     */
    private function claimDueRecords(string $modelClass, string $activeColumn, bool|string $activeValue, Carbon $now): array
    {
        return DB::transaction(static function () use ($modelClass, $activeColumn, $activeValue, $now): array {
            $ids = $modelClass::query()
                ->where($activeColumn, $activeValue)
                ->whereNotNull('published_at')
                ->where('published_at', '<=', $now)
                ->whereNull('scheduled_notified_at')
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->values()
                ->all();

            if ($ids === []) {
                return [];
            }

            $modelClass::query()
                ->whereIn('id', $ids)
                ->whereNull('scheduled_notified_at')
                ->update(['scheduled_notified_at' => $now]);

            return $ids;
        });
    }
}
