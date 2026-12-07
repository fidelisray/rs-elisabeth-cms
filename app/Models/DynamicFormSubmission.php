<?php

namespace App\Models;

use App\Enums\FeedbackTicketStatus;
use App\Models\Concerns\GuardsHardDelete;
use App\Models\Concerns\TracksAuditUsers;
use App\Services\DashboardKpiService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class DynamicFormSubmission extends Model
{
    use GuardsHardDelete {
        GuardsHardDelete::forceDelete insteadof SoftDeletes;
        GuardsHardDelete::forceDeleteQuietly insteadof SoftDeletes;
    }
    use HasFactory;
    use SoftDeletes;
    use TracksAuditUsers;

    protected $fillable = [
        'dynamic_form_id',
        'dynamic_form_version_id',
        'ticket_number',
        'status',
        'internal_note',
        'answers',
        'locale',
        'source',
        'respondent_identifier_hash',
        'submitted_at',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    protected function casts(): array
    {
        return [
            'status' => FeedbackTicketStatus::class,
            'answers' => 'array',
            'submitted_at' => 'datetime',
        ];
    }

    protected static function boot(): void
    {
        parent::boot();

        static::saved(static fn () => DashboardKpiService::invalidateCache());
        static::deleted(static fn () => DashboardKpiService::invalidateCache());
    }

    public function form(): BelongsTo
    {
        return $this->belongsTo(DynamicForm::class, 'dynamic_form_id')->withTrashed();
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(DynamicFormVersion::class, 'dynamic_form_version_id');
    }

    public function indexedAnswers(): HasMany
    {
        return $this->hasMany(DynamicFormSubmissionAnswer::class, 'submission_id');
    }

    public function uploads(): HasMany
    {
        return $this->hasMany(DynamicFormUpload::class, 'submission_id');
    }
}
