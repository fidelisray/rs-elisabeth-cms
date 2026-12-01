<?php

namespace App\Models;

use App\Models\Concerns\GuardsHardDelete;
use App\Models\Concerns\HasScheduledPublication;
use App\Models\Concerns\TracksAuditUsers;
use App\Observers\WebFrontendWebhookObserver;
use App\Support\ApiCacheInvalidator;
use App\Traits\ConvertsImagesToWebp;
use App\Traits\HasCmsTranslations;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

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
    use HasScheduledPublication;
    use SoftDeletes;
    use TracksAuditUsers;

    public array $translatable = [
        'title',
        'slug',
        'shorts',
        'content',
        'tags',
    ];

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
        'created_by_user_id',
        'updated_by_user_id',
        'deleted_by_user_id',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'views' => 'integer',
            'published_at' => 'datetime',
            'scheduled_notified_at' => 'datetime',
        ];
    }

    public static function publishedFlagColumn(): string
    {
        return 'is_active';
    }

    protected static function booted(): void
    {
        static::saved(function (): void {
            ApiCacheInvalidator::forgetForModule('articles');
        });

        static::deleted(function (): void {
            ApiCacheInvalidator::forgetForModule('articles');
        });
    }
}
