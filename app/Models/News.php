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
class News extends Model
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
        'category',
    ];

    protected function getWebpFields(): array
    {
        return ['image_path'];
    }

    protected $fillable = [
        'title',
        'slug',
        'category',
        'author',
        'shorts',
        'content',
        'image_path',
        'is_published',
        'published_at',
        'scheduled_notified_at',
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
            'is_published' => 'boolean',
            'published_at' => 'datetime',
            'scheduled_notified_at' => 'datetime',
        ];
    }

    public static function publishedFlagColumn(): string
    {
        return 'is_published';
    }

    protected static function booted(): void
    {
        static::saved(function (): void {
            ApiCacheInvalidator::forgetForModule('news');
        });

        static::deleted(function (): void {
            ApiCacheInvalidator::forgetForModule('news');
        });
    }
}
