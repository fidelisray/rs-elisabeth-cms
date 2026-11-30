<?php

namespace App\Models;

use App\Models\Concerns\GuardsHardDelete;
use App\Observers\WebFrontendWebhookObserver;
use App\Support\ApiCacheInvalidator;
use App\Traits\ConvertsImagesToWebp;
use App\Traits\HasCmsTranslations;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

#[ObservedBy([WebFrontendWebhookObserver::class])]
class Article extends Model
{
    use ConvertsImagesToWebp;
    use GuardsHardDelete {
        GuardsHardDelete::forceDelete insteadof SoftDeletes;
        GuardsHardDelete::forceDeleteQuietly insteadof SoftDeletes;
    }
    use HasCmsTranslations;
    use HasFactory;
    use SoftDeletes;

    public array $translatable = [
        'title',
        'slug',
        'shorts',
        'content',
        'tags',
    ];

    /**
     * Kolom-kolom yang menyimpan path gambar dan akan dikonversi ke WebP.
     */
    protected function getWebpFields(): array
    {
        return ['image_path'];
    }

    protected $fillable = [
        'title',
        'slug',
        'image_path',
        'shorts',
        'content',
        'tags',
        'author',
        'is_active',
        'published_at',
        'scheduled_notified_at',
        'views',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime',
            'scheduled_notified_at' => 'datetime',
        ];
    }

    /**
     * Artikel yang layak tampil di website publik (is_active='yes' dan tidak dijadwalkan di masa depan).
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopePublishedLive(Builder $query, ?Carbon $now = null): Builder
    {
        $reference = ($now ? $now->copy() : now())->timezone((string) config('app.timezone', 'Asia/Jakarta'));

        return $query
            ->where('is_active', 'yes')
            ->where(static function (Builder $nested) use ($reference): void {
                $nested->whereNull('published_at')
                    ->orWhere('published_at', '<=', $reference);
            });
    }

    /**
     * Artikel terjadwal (is_active='yes' dan published_at masih di masa depan).
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeScheduledPending(Builder $query, ?Carbon $now = null): Builder
    {
        $reference = ($now ? $now->copy() : now())->timezone((string) config('app.timezone', 'Asia/Jakarta'));

        return $query
            ->where('is_active', 'yes')
            ->whereNotNull('published_at')
            ->where('published_at', '>', $reference);
    }

    /**
     * Urutkan artikel publik berdasarkan waktu tayang efektif (COALESCE(published_at, created_at) DESC).
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOrderByEffectivePublishDate(Builder $query): Builder
    {
        return $query
            ->orderByRaw('COALESCE(published_at, created_at) DESC')
            ->orderByDesc('id');
    }

    public function publicationState(?Carbon $now = null): string
    {
        if (! $this->is_active) {
            return 'draft';
        }

        $reference = ($now ? $now->copy() : now())->timezone((string) config('app.timezone', 'Asia/Jakarta'));

        if ($this->published_at instanceof Carbon && $this->published_at->greaterThan($reference)) {
            return 'scheduled';
        }

        return 'published';
    }

    public function isLivePublished(?Carbon $now = null): bool
    {
        return $this->publicationState($now) === 'published';
    }

    /**
     * Interact with the article's is_active status.
     * Maps 'yes'/'no' string to boolean for Filament Toggle.
     */
    protected function isActive(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => $value === 'yes',
            set: fn (?bool $value) => $value ? 'yes' : 'no',
        );
    }

    /**
     * Boot function to automatically fill audit fields and clear cache.
     */
    protected static function boot()
    {
        parent::boot();

        static::saving(function (self $model): void {
            $now = now((string) config('app.timezone', 'Asia/Jakarta'));

            if (! $model->is_active) {
                if ($model->published_at instanceof Carbon && $model->published_at->greaterThan($now)) {
                    $model->scheduled_notified_at = null;
                }

                return;
            }

            if ($model->published_at instanceof Carbon && $model->published_at->greaterThan($now)) {
                $model->scheduled_notified_at = null;
            } elseif ($model->published_at instanceof Carbon && $model->scheduled_notified_at === null && ($model->isDirty('is_active') || $model->isDirty('published_at') || ! $model->exists)) {
                $model->scheduled_notified_at = $now;
            }
        });

        static::creating(function ($model) {
            $model->created_by = Auth::user()?->email ?? 'system';
        });

        static::updating(function ($model) {
            $model->updated_by = Auth::user()?->email ?? 'system';
        });

        static::deleting(function ($model) {
            $model->deleted_by = Auth::user()?->email ?? 'system';
            $model->saveQuietly();
        });

        // Hapus cache API ketika data diubah atau ditambah
        static::saved(function ($model) {
            ApiCacheInvalidator::forgetForModule('articles');
        });

        // Hapus cache API ketika data dihapus
        static::deleted(function ($model) {
            ApiCacheInvalidator::forgetForModule('articles');
        });
    }
}
