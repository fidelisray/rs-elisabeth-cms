<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\GuardsHardDelete;
use App\Models\Concerns\TracksAuditUsers;
use App\Services\QuestionnaireAnalyticsService;
use App\Services\QuestionnaireMonthlyMatrixService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Snapshot agregat bulanan historis (mis. impor Excel Marketing sebelum sistem live)
 * yang dipakai hanya untuk bulan tanpa data live agar tidak terjadi penghitungan ganda.
 */
class QuestionnaireMonthlyBaseline extends Model
{
    use GuardsHardDelete {
        GuardsHardDelete::forceDelete insteadof SoftDeletes;
        GuardsHardDelete::forceDeleteQuietly insteadof SoftDeletes;
    }
    use SoftDeletes;
    use TracksAuditUsers;

    protected $table = 'questionnaire_monthly_baselines';

    protected $fillable = [
        'year',
        'month',
        'questionnaire_type',
        'question_code',
        'positive_percent',
        'respondent_count',
        'positive_count',
        'source_note',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'month' => 'integer',
            'positive_percent' => 'float',
            'respondent_count' => 'integer',
            'positive_count' => 'integer',
        ];
    }

    protected static function boot(): void
    {
        parent::boot();

        $invalidate = static function (): void {
            QuestionnaireAnalyticsService::invalidateCache();
            QuestionnaireMonthlyMatrixService::invalidateCache();
        };

        static::saved($invalidate);
        static::deleted($invalidate);
        static::restored($invalidate);
    }
}
