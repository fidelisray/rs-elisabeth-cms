<?php

namespace App\Models;

use App\Models\Concerns\GuardsHardDelete;
use App\Models\Concerns\TracksAuditUsers;
use App\Observers\WebFrontendWebhookObserver;
use App\Support\ApiCacheInvalidator;
use App\Traits\ConvertsImagesToWebp;
use App\Traits\HasCmsTranslations;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

#[ObservedBy([WebFrontendWebhookObserver::class])]
class Promotion extends Model
{
    use ConvertsImagesToWebp;
    use GuardsHardDelete {
        GuardsHardDelete::forceDelete insteadof SoftDeletes;
        GuardsHardDelete::forceDeleteQuietly insteadof SoftDeletes;
    }
    use HasCmsTranslations;
    use HasFactory;
    use SoftDeletes;
    use TracksAuditUsers;

    public array $translatable = [
        'title',
        'slug',
        'shorts',
        'description',
    ];

    /**
     * Kolom-kolom yang menyimpan path gambar dan akan dikonversi ke WebP.
     */
    protected function getWebpFields(): array
    {
        return ['image_path'];
    }

    protected $fillable = [
        'promotion_category_id',
        'title',
        'slug',
        'shorts',
        'description',
        'price_items',
        'image_path',
        'start_date',
        'end_date',
        'is_active',
        'is_featured',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    /**
     * Tipe data konversi (Casting).
     */
    protected $casts = [
        'promotion_category_id' => 'integer',
        'price_items' => 'array',
        'is_active' => 'boolean',
        'is_featured' => 'boolean',
        'start_date' => 'date',
        'end_date' => 'date',
    ];

    /**
     * @return BelongsTo<PromotionCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(PromotionCategory::class, 'promotion_category_id');
    }

    /**
     * Normalisasi daftar harga paket untuk respons API sesuai locale aktif (fallback ke ID).
     *
     * @return list<array{label: string, price: string}>
     */
    public function localizedPriceItems(?string $locale = null): array
    {
        if (! is_array($this->price_items)) {
            return [];
        }

        $targetLocale = $locale ?? app()->getLocale();
        $normalized = [];

        foreach ($this->price_items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $price = trim((string) ($item['price'] ?? ''));
            $labelId = trim((string) ($item['label_id'] ?? $item['label'] ?? ''));
            $labelEn = trim((string) ($item['label_en'] ?? ''));
            $label = $targetLocale === 'en' && $labelEn !== '' ? $labelEn : ($labelId !== '' ? $labelId : $labelEn);

            if ($label === '' || $price === '') {
                continue;
            }

            $normalized[] = [
                'label' => $label,
                'price' => $price,
            ];
        }

        return $normalized;
    }

    /**
     * Tanggal "hari ini" menurut zona waktu aplikasi (APP_TIMEZONE, Asia/Jakarta),
     * dalam format Y-m-d. Dipakai untuk filter dan untuk cache key agar cache
     * otomatis berganti saat pergantian hari.
     */
    public static function today(): string
    {
        return Carbon::now(config('app.timezone'))->toDateString();
    }

    /**
     * Promo yang sedang tayang pada tanggal tertentu (K-12):
     * aktif DAN (start_date kosong ATAU sudah mulai) DAN (end_date kosong ATAU belum berakhir).
     *
     * - start_date kosong = langsung berlaku.
     * - end_date kosong = tanpa batas akhir (tayang sampai dinonaktifkan manual).
     * - Batas bersifat inklusif: promo yang berakhir hari ini masih tampil sampai tengah malam.
     *
     * @param  Builder<Promotion>  $query
     * @return Builder<Promotion>
     */
    public function scopeActiveOn(Builder $query, ?string $date = null): Builder
    {
        $date ??= self::today();

        return $query
            ->where('is_active', true)
            ->where(fn (Builder $q) => $q->whereNull('start_date')->orWhereDate('start_date', '<=', $date))
            ->where(fn (Builder $q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $date));
    }

    /**
     * The "booted" method of the model.
     */
    protected static function booted(): void
    {
        static::saving(function (self $model): void {
            // Unset row unggulan lain sebelum insert/update agar partial unique index promotions_single_featured_unique tidak bentrok.
            if ($model->is_featured && $model->deleted_at === null) {
                $query = static::query()->where('is_featured', true);

                if ($model->exists && $model->getKey() !== null) {
                    $query->whereKeyNot($model->getKey());
                }

                $query->update(['is_featured' => false]);
            }
        });

        static::saved(function (self $model): void {
            ApiCacheInvalidator::forgetForModule('promotions');
        });

        static::deleted(function ($model) {
            ApiCacheInvalidator::forgetForModule('promotions');
        });
    }
}
