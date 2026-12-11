<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\GuardsHardDelete;
use App\Models\Concerns\TracksAuditUsers;
use App\Observers\WebFrontendWebhookObserver;
use App\Support\ApiCacheInvalidator;
use App\Traits\HasCmsTranslations;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[ObservedBy([WebFrontendWebhookObserver::class])]
class PromotionCategory extends Model
{
    use GuardsHardDelete {
        GuardsHardDelete::forceDelete insteadof SoftDeletes;
        GuardsHardDelete::forceDeleteQuietly insteadof SoftDeletes;
    }
    use HasCmsTranslations;
    use HasFactory;
    use SoftDeletes;
    use TracksAuditUsers;

    protected $table = 'promotion_categories';

    /**
     * @var list<string>
     */
    public array $translatable = [
        'name',
    ];

    protected $fillable = [
        'name',
        'slug',
        'sort_order',
        'is_active',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function getWebhookModuleName(): string
    {
        return 'promotions';
    }

    /**
     * @return HasMany<Promotion, $this>
     */
    public function promotions(): HasMany
    {
        return $this->hasMany(Promotion::class, 'promotion_category_id');
    }

    /**
     * @param  Builder<PromotionCategory>  $query
     * @return Builder<PromotionCategory>
     */
    public function scopeActiveOrdered(Builder $query): Builder
    {
        return $query
            ->where('is_active', true)
            ->orderBy('sort_order', 'asc')
            ->orderBy('id', 'asc');
    }

    public function displayLabel(?string $locale = null): string
    {
        $targetLocale = $locale ?? app()->getLocale();
        $primary = trim((string) $this->getTranslation('name', $targetLocale, false));
        if ($primary !== '') {
            return $primary;
        }

        $fallbackId = trim((string) $this->getTranslation('name', 'id', false));
        if ($fallbackId !== '') {
            return $fallbackId;
        }

        $fallbackEn = trim((string) $this->getTranslation('name', 'en', false));
        if ($fallbackEn !== '') {
            return $fallbackEn;
        }

        return (string) $this->slug;
    }

    protected static function booted(): void
    {
        static::saved(function (): void {
            ApiCacheInvalidator::forgetForModule('promotions');
        });

        static::deleted(function (): void {
            ApiCacheInvalidator::forgetForModule('promotions');
        });
    }
}
