<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\SendCacheInvalidationWebhookJob;
use App\Models\Article;
use App\Models\AuditLog;
use App\Models\News;
use App\Models\SiteTheme;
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
        $dueArticleIds = $this->claimDueRecords(Article::class, 'is_active', true, $now);
        $startedThemeIds = $this->claimDueSiteThemes('starts_at', 'start_notified_at', $now);
        $endedThemeIds = $this->claimDueSiteThemes('ends_at', 'end_notified_at', $now);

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

        if ($startedThemeIds !== [] || $endedThemeIds !== []) {
            ApiCacheInvalidator::forgetForModule('site_themes');
            SendCacheInvalidationWebhookJob::dispatch('site_themes');
            AuditLog::record('site_theme.schedule_transitioned', null, [
                'module' => 'site_themes',
                'started_ids' => $startedThemeIds,
                'ended_ids' => $endedThemeIds,
            ]);
        }

        $themeTransitionCount = count($startedThemeIds) + count($endedThemeIds);
        $this->info(sprintf(
            'Scheduled publish check complete: %d news, %d articles activated, %d site theme transitions.',
            count($dueNewsIds),
            count($dueArticleIds),
            $themeTransitionCount,
        ));

        return self::SUCCESS;
    }

    /**
     * Tandai transisi jadwal tema (starts_at / ends_at) secara atomik agar webhook terkirim tepat 1 kali.
     *
     * @return list<int>
     */
    private function claimDueSiteThemes(string $scheduleColumn, string $notifiedColumn, Carbon $now): array
    {
        return DB::transaction(static function () use ($scheduleColumn, $notifiedColumn, $now): array {
            $ids = SiteTheme::query()
                ->where('is_active', true)
                ->whereNotNull($scheduleColumn)
                ->where($scheduleColumn, '<=', $now)
                ->whereNull($notifiedColumn)
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->values()
                ->all();

            if ($ids === []) {
                return [];
            }

            SiteTheme::query()
                ->whereIn('id', $ids)
                ->whereNull($notifiedColumn)
                ->update([$notifiedColumn => $now]);

            return $ids;
        });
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
