<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Trait bersama publikasi terjadwal 2 lapis (FR-11 Lanjutan) untuk News & Article:
 * - Toggle OFF = draft
 * - Toggle ON + published_at null atau <= now(WIB) = published
 * - Toggle ON + published_at > now(WIB) = scheduled
 */
trait HasScheduledPublication
{
    abstract public static function publishedFlagColumn(): string;

    public static function bootHasScheduledPublication(): void
    {
        static::saving(function (Model $model): void {
            $flagColumn = static::publishedFlagColumn();
            $isEnabled = (bool) $model->getAttribute($flagColumn);
            $publishedAt = $model->getAttribute('published_at');
            $now = now((string) config('app.timezone', 'Asia/Jakarta'));

            if (! $isEnabled) {
                if ($publishedAt instanceof Carbon && $publishedAt->greaterThan($now)) {
                    $model->setAttribute('scheduled_notified_at', null);
                }

                return;
            }

            if ($publishedAt instanceof Carbon && $publishedAt->greaterThan($now)) {
                $model->setAttribute('scheduled_notified_at', null);
            } elseif (
                $publishedAt instanceof Carbon
                && $model->getAttribute('scheduled_notified_at') === null
                && ($model->isDirty($flagColumn) || $model->isDirty('published_at') || ! $model->exists)
            ) {
                // Konten langsung tayang lewat simpan normal sudah ditangani WebFrontendWebhookObserver.
                $model->setAttribute('scheduled_notified_at', $now);
            }
        });
    }

    /**
     * Konten yang layak tampil di website publik (toggle ON dan tidak dijadwalkan di masa depan).
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopePublishedLive(Builder $query, ?Carbon $now = null): Builder
    {
        $reference = ($now ? $now->copy() : now())->timezone((string) config('app.timezone', 'Asia/Jakarta'));

        return $query
            ->where(static::publishedFlagColumn(), true)
            ->where(static function (Builder $nested) use ($reference): void {
                $nested->whereNull('published_at')
                    ->orWhere('published_at', '<=', $reference);
            });
    }

    /**
     * Konten terjadwal (toggle ON dan published_at masih di masa depan).
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeScheduledPending(Builder $query, ?Carbon $now = null): Builder
    {
        $reference = ($now ? $now->copy() : now())->timezone((string) config('app.timezone', 'Asia/Jakarta'));

        return $query
            ->where(static::publishedFlagColumn(), true)
            ->whereNotNull('published_at')
            ->where('published_at', '>', $reference);
    }

    /**
     * Urutkan konten publik berdasarkan waktu tayang efektif (COALESCE(published_at, created_at) DESC).
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeOrderByEffectivePublishDate(Builder $query): Builder
    {
        return $query
            ->orderByRaw('COALESCE(published_at, created_at) DESC')
            ->orderByDesc('id');
    }

    public function publicationState(?Carbon $now = null): string
    {
        if (! (bool) $this->getAttribute(static::publishedFlagColumn())) {
            return 'draft';
        }

        $publishedAt = $this->getAttribute('published_at');
        $reference = ($now ? $now->copy() : now())->timezone((string) config('app.timezone', 'Asia/Jakarta'));

        if ($publishedAt instanceof Carbon && $publishedAt->greaterThan($reference)) {
            return 'scheduled';
        }

        return 'published';
    }

    public function isLivePublished(?Carbon $now = null): bool
    {
        return $this->publicationState($now) === 'published';
    }
}
