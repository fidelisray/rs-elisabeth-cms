<?php

namespace App\Models;

use App\Enums\FeedbackPriority;
use App\Enums\FeedbackSlaStatus;
use App\Enums\HospitalComplaintUnit;
use App\Models\Concerns\GuardsHardDelete;
use App\Models\Concerns\TracksAuditUsers;
use App\Services\DashboardKpiService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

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
    use TracksAuditUsers;

    public const STATUSES = ['baru', 'diproses', 'selesai'];

    protected $table = 'feedbacks';

    /**
     * @var list<string>
     */
    protected $with = [
        'categoryItems',
    ];

    /**
     * Buffer sementara kategori sebelum/saat model disimpan ke tabel feedback_categories.
     *
     * @var list<string>|null
     */
    private ?array $pendingCategories = null;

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
            'submitted_at' => 'datetime',
            'sla_due_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (self $model): void {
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

        static::saved(function (self $model): void {
            if ($model->pendingCategories !== null) {
                $categories = $model->pendingCategories;
                $model->pendingCategories = null;
                $model->syncCategories($categories);
            }

            DashboardKpiService::invalidateCache();
        });

        static::deleted(static fn () => DashboardKpiService::invalidateCache());
    }

    /**
     * @return HasMany<FeedbackCategory, $this>
     */
    public function categoryItems(): HasMany
    {
        return $this->hasMany(FeedbackCategory::class)->orderBy('id');
    }

    /**
     * Atribut virtual categories yang terhubung langsung ke tabel ternormalisasi feedback_categories.
     *
     * @return Attribute<list<string>, array<int, mixed>|null>
     */
    protected function categories(): Attribute
    {
        return Attribute::make(
            get: function (): array {
                if ($this->pendingCategories !== null) {
                    return $this->pendingCategories;
                }

                if (! $this->exists) {
                    return [];
                }

                return $this->categoryItems
                    ->pluck('category')
                    ->map(static fn (mixed $item): string => (string) $item)
                    ->values()
                    ->all();
            },
            set: function (mixed $value): array {
                $this->pendingCategories = self::normalizeCategoryList(is_array($value) ? $value : []);

                return [];
            },
        );
    }

    /**
     * Sinkronisasi baris tabel feedback_categories secara idempoten dan memperbarui relasi di memori.
     *
     * @param  array<int, mixed>  $categories
     */
    public function syncCategories(array $categories): void
    {
        $normalized = self::normalizeCategoryList($categories);

        $this->categoryItems()->delete();

        $models = new EloquentCollection;
        if ($normalized !== []) {
            $rows = array_map(
                fn (string $category): array => [
                    'feedback_id' => $this->getKey(),
                    'category' => $category,
                ],
                $normalized,
            );

            FeedbackCategory::query()->insert($rows);

            foreach ($normalized as $category) {
                $item = new FeedbackCategory([
                    'feedback_id' => $this->getKey(),
                    'category' => $category,
                ]);
                $item->exists = true;
                $models->push($item);
            }
        }

        $this->setRelation('categoryItems', $models);
    }

    /**
     * @param  array<int, mixed>  $categories
     * @return list<string>
     */
    private static function normalizeCategoryList(array $categories): array
    {
        $clean = [];
        foreach ($categories as $item) {
            if (! is_string($item)) {
                continue;
            }
            $trimmed = trim($item);
            if ($trimmed !== '' && ! in_array($trimmed, $clean, true)) {
                $clean[] = $trimmed;
            }
        }

        return $clean;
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

    /**
     * Tautan WhatsApp resmi bebas PII pasien/medis (hanya menyertakan Nomor Tiket).
     */
    public function whatsappUrl(): ?string
    {
        $digits = preg_replace('/[^0-9]/', '', (string) $this->phone_number);
        if (! is_string($digits) || strlen($digits) < 9) {
            return null;
        }

        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        }

        $ticket = filled($this->ticket_number) ? trim((string) $this->ticket_number) : '-';

        $message = sprintf(
            'Halo, kami dari Tim Layanan Pelanggan RS St. Elisabeth Semarang menindaklanjuti laporan kritik dan saran Anda (Nomor Tiket: %s). Ada yang dapat kami bantu?',
            $ticket,
        );

        return 'https://wa.me/'.$digits.'?text='.rawurlencode($message);
    }
}
