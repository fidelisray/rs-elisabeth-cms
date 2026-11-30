<?php

namespace App\Models;

use App\Enums\FeedbackPriority;
use App\Enums\FeedbackSlaStatus;
use App\Enums\HospitalComplaintUnit;
use App\Models\Concerns\GuardsHardDelete;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * Kritik dan saran pasien. Data pribadi: hanya dibaca role yang berwenang.
 */
class Feedback extends Model
{
    use GuardsHardDelete {
        GuardsHardDelete::forceDelete insteadof SoftDeletes;
        GuardsHardDelete::forceDeleteQuietly insteadof SoftDeletes;
    }
    use HasFactory;
    use SoftDeletes;

    public const STATUSES = ['baru', 'diproses', 'selesai'];

    protected $table = 'feedbacks';

    protected $fillable = [
        'ticket_number',
        'reporter_name',
        'relation_to_patient',
        'relation_other',
        'patient_name',
        'phone_number',
        'categories',
        'category_other',
        'complaint_detail',
        'expected_solution',
        'locale',
        'source',
        'submitted_at',
        'status',
        'priority',
        'assigned_unit',
        'assigned_unit_other',
        'sla_due_at',
        'resolved_at',
        'internal_note',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    protected function casts(): array
    {
        return [
            'categories' => 'array',
            'submitted_at' => 'datetime',
            'sla_due_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function (self $model): void {
            $model->created_by = Auth::user()?->email ?? 'system';

            if (! filled($model->priority) || FeedbackPriority::tryFrom((string) $model->priority) === null) {
                $model->priority = FeedbackPriority::Medium->value;
            }

            if ($model->sla_due_at === null) {
                $baseTime = $model->submitted_at instanceof Carbon
                    ? $model->submitted_at->copy()
                    : now((string) config('app.timezone', 'Asia/Jakarta'));

                $model->sla_due_at = $baseTime->addHours($model->priorityEnum()->slaHours());
            }

            if ($model->status === 'selesai' && $model->resolved_at === null) {
                $model->resolved_at = now((string) config('app.timezone', 'Asia/Jakarta'));
            }
        });

        static::updating(function (self $model): void {
            $model->updated_by = Auth::user()?->email ?? 'system';
        });
    }

    /**
     * @return HasMany<FeedbackFollowup, $this>
     */
    public function followups(): HasMany
    {
        return $this->hasMany(FeedbackFollowup::class)
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    public function priorityEnum(): FeedbackPriority
    {
        return FeedbackPriority::tryFrom((string) ($this->priority ?? '')) ?? FeedbackPriority::Medium;
    }

    public function formattedAssignedUnit(bool $baku = false): ?string
    {
        return HospitalComplaintUnit::formatDisplay($this->assigned_unit, $this->assigned_unit_other, $baku);
    }

    public function slaStatus(?Carbon $now = null): FeedbackSlaStatus
    {
        if ($this->sla_due_at === null) {
            return FeedbackSlaStatus::Unscheduled;
        }

        if ($this->status === 'selesai') {
            $resolvedAt = $this->resolved_at ?? $this->updated_at;
            if ($resolvedAt === null) {
                return FeedbackSlaStatus::ResolvedOnTime;
            }

            return $resolvedAt->lessThanOrEqualTo($this->sla_due_at)
                ? FeedbackSlaStatus::ResolvedOnTime
                : FeedbackSlaStatus::ResolvedLate;
        }

        $referenceNow = $now ?? now((string) config('app.timezone', 'Asia/Jakarta'));

        if ($this->sla_due_at->lessThan($referenceNow)) {
            return FeedbackSlaStatus::Breached;
        }

        $approachingCutoff = $referenceNow->copy()->addHours($this->priorityEnum()->approachingHours());

        if ($this->sla_due_at->lessThanOrEqualTo($approachingCutoff)) {
            return FeedbackSlaStatus::Approaching;
        }

        return FeedbackSlaStatus::OnTrack;
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeSlaBreached(Builder $query, ?Carbon $now = null): Builder
    {
        $referenceNow = $now ?? now((string) config('app.timezone', 'Asia/Jakarta'));

        return $query
            ->whereIn('status', ['baru', 'diproses'])
            ->whereNotNull('sla_due_at')
            ->where('sla_due_at', '<', $referenceNow);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeSlaApproaching(Builder $query, ?Carbon $now = null): Builder
    {
        $referenceNow = $now ?? now((string) config('app.timezone', 'Asia/Jakarta'));

        return $query
            ->whereIn('status', ['baru', 'diproses'])
            ->whereNotNull('sla_due_at')
            ->where('sla_due_at', '>=', $referenceNow)
            ->where(function (Builder $nested) use ($referenceNow): void {
                foreach (FeedbackPriority::cases() as $priority) {
                    $cutoff = $referenceNow->copy()->addHours($priority->approachingHours());
                    $nested->orWhere(function (Builder $branch) use ($priority, $cutoff): void {
                        $branch
                            ->where('priority', $priority->value)
                            ->where('sla_due_at', '<=', $cutoff);
                    });
                }
            });
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeSlaOnTrack(Builder $query, ?Carbon $now = null): Builder
    {
        $referenceNow = $now ?? now((string) config('app.timezone', 'Asia/Jakarta'));

        return $query
            ->whereIn('status', ['baru', 'diproses'])
            ->whereNotNull('sla_due_at')
            ->where(function (Builder $nested) use ($referenceNow): void {
                foreach (FeedbackPriority::cases() as $priority) {
                    $cutoff = $referenceNow->copy()->addHours($priority->approachingHours());
                    $nested->orWhere(function (Builder $branch) use ($priority, $cutoff): void {
                        $branch
                            ->where('priority', $priority->value)
                            ->where('sla_due_at', '>', $cutoff);
                    });
                }
            });
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeSlaResolvedOnTime(Builder $query): Builder
    {
        return $query
            ->where('status', 'selesai')
            ->whereNotNull('sla_due_at')
            ->whereNotNull('resolved_at')
            ->whereColumn('resolved_at', '<=', 'sla_due_at');
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeSlaResolvedLate(Builder $query): Builder
    {
        return $query
            ->where('status', 'selesai')
            ->whereNotNull('sla_due_at')
            ->whereNotNull('resolved_at')
            ->whereColumn('resolved_at', '>', 'sla_due_at');
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeFilterBySlaStatus(Builder $query, string $slaStatus, ?Carbon $now = null): Builder
    {
        return match ($slaStatus) {
            FeedbackSlaStatus::Breached->value => $query->slaBreached($now),
            FeedbackSlaStatus::Approaching->value => $query->slaApproaching($now),
            FeedbackSlaStatus::OnTrack->value => $query->slaOnTrack($now),
            FeedbackSlaStatus::ResolvedOnTime->value => $query->slaResolvedOnTime(),
            FeedbackSlaStatus::ResolvedLate->value => $query->slaResolvedLate(),
            default => $query,
        };
    }
}
