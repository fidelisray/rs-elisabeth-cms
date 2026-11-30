<?php

namespace App\Models;

use App\Models\Concerns\GuardsHardDelete;
use App\Services\FeedbackService;
use App\Services\QuestionnaireAnalyticsService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;

/**
 * Satu pengisian kuesioner kepuasan pasien.
 */
class QuestionnaireResponse extends Model
{
    use GuardsHardDelete {
        GuardsHardDelete::forceDelete insteadof SoftDeletes;
        GuardsHardDelete::forceDeleteQuietly insteadof SoftDeletes;
    }
    use HasFactory;
    use SoftDeletes;

    /**
     * Jenis kuesioner. Format URL, sama di seluruh kontrak.
     */
    public const TYPES = [
        'igd' => 'IGD',
        'rawat-jalan' => 'Rawat Jalan',
        'rawat-inap' => 'Rawat Inap',
    ];

    protected $table = 'questionnaire_responses';

    protected $fillable = [
        'questionnaire_type',
        'age_group',
        'gender',
        'payment_method',
        'ratings',
        'positive_answers_count',
        'total_answers_count',
        'suggestions',
        'locale',
        'source',
        'submitted_at',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    protected function casts(): array
    {
        return [
            'ratings' => 'array',
            'positive_answers_count' => 'integer',
            'total_answers_count' => 'integer',
            'submitted_at' => 'datetime',
        ];
    }

    protected static function boot()
    {
        parent::boot();

        static::saving(function (self $model): void {
            $ratings = is_array($model->ratings) ? $model->ratings : [];
            $total = 0;
            $positive = 0;

            foreach ($ratings as $scale) {
                $total++;
                if (in_array($scale, FeedbackService::POSITIVE_SCALES, true)) {
                    $positive++;
                }
            }

            $model->positive_answers_count = $positive;
            $model->total_answers_count = $total;
        });

        static::creating(function (self $model): void {
            $model->created_by = Auth::user()?->email ?? 'system';
        });

        static::updating(function (self $model): void {
            $model->updated_by = Auth::user()?->email ?? 'system';
        });

        $invalidate = static function (): void {
            QuestionnaireAnalyticsService::invalidateCache();
        };

        static::created($invalidate);
        static::updated($invalidate);
        static::deleted($invalidate);
        static::restored($invalidate);
    }
}
