<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CrmLeadSourceType;
use App\Enums\CrmLeadStatus;
use App\Models\Concerns\GuardsHardDelete;
use App\Models\Concerns\TracksAuditUsers;
use App\Services\DashboardKpiService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * Prospek & permintaan informasi pasien dari website publik (FR-14).
 * Data kontak (full_name, phone_number, email, message) tidak pernah dicetak ke log/audit/Dasbor.
 */
class CrmLead extends Model
{
    use GuardsHardDelete {
        GuardsHardDelete::forceDelete insteadof SoftDeletes;
        GuardsHardDelete::forceDeleteQuietly insteadof SoftDeletes;
    }
    use HasFactory;
    use SoftDeletes;
    use TracksAuditUsers;

    protected $table = 'crm_leads';

    protected $fillable = [
        'lead_code',
        'full_name',
        'phone_number',
        'email',
        'message',
        'source_type',
        'source_id',
        'lead_topic_id',
        'source_title_snapshot',
        'utm_source',
        'utm_campaign',
        'locale',
        'source_channel',
        'status',
        'assigned_to_user_id',
        'follow_up_note',
        'submitted_at',
        'contacted_at',
        'qualified_at',
        'converted_at',
        'closed_at',
        'created_by',
        'updated_by',
        'deleted_by',
    ];

    protected function casts(): array
    {
        return [
            'source_id' => 'integer',
            'lead_topic_id' => 'integer',
            'assigned_to_user_id' => 'integer',
            'submitted_at' => 'datetime',
            'contacted_at' => 'datetime',
            'qualified_at' => 'datetime',
            'converted_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (self $model): void {
            if (! filled($model->lead_code)) {
                $model->lead_code = self::generateLeadCode();
            }
            if (! filled($model->status) || CrmLeadStatus::tryFrom((string) $model->status) === null) {
                $model->status = CrmLeadStatus::New->value;
            }
            if (! filled($model->source_type) || CrmLeadSourceType::tryFrom((string) $model->source_type) === null) {
                $model->source_type = CrmLeadSourceType::General->value;
            }
            if ($model->submitted_at === null) {
                $model->submitted_at = now((string) config('app.timezone', 'Asia/Jakarta'));
            }
        });

        static::created(function (self $model): void {
            $receivedAt = $model->submitted_at ?? $model->created_at ?? now((string) config('app.timezone', 'Asia/Jakarta'));

            $model->activities()->create([
                'type' => LeadActivity::TYPE_RECEIVED,
                'from_status' => null,
                'to_status' => CrmLeadStatus::New->value,
                'note' => null,
                'user_id' => null,
                'created_at' => $receivedAt,
                'updated_at' => $receivedAt,
            ]);
        });

        static::saved(static fn () => DashboardKpiService::invalidateCache());
        static::deleted(static fn () => DashboardKpiService::invalidateCache());
        static::restored(function (self $model): void {
            DashboardKpiService::invalidateCache();

            AuditLog::record('content.restored', $model, [
                'module' => $model->getTable(),
                'lead_code' => $model->lead_code,
                'source' => app()->runningInConsole() ? 'console' : 'panel',
            ]);
        });
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to_user_id');
    }

    /**
     * @return BelongsTo<CrmLeadTopic, $this>
     */
    public function leadTopic(): BelongsTo
    {
        return $this->belongsTo(CrmLeadTopic::class, 'lead_topic_id');
    }

    /**
     * @return HasMany<LeadActivity, $this>
     */
    public function activities(): HasMany
    {
        return $this->hasMany(LeadActivity::class, 'lead_id')
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    /**
     * Query user aktif yang berwenang mengelola prospek pasien (Update:CrmLead atau super_admin).
     * Opsional mempertahankan PIC lama apabila data historis sudah terpasang sebelum pencabutan izin.
     *
     * @return Builder<User>
     */
    public static function eligiblePicUsersQuery(?int $includeCurrentUserId = null): Builder
    {
        return User::query()
            ->where(function (Builder $outer) use ($includeCurrentUserId): void {
                $outer->where(function (Builder $eligible): void {
                    $eligible->where('is_active', true)
                        ->where(function (Builder $authorized): void {
                            $authorized->whereHas('roles', static function (Builder $roleQuery): void {
                                $roleQuery->where('guard_name', Role::DEFAULT_GUARD)
                                    ->where(static function (Builder $roleAuth): void {
                                        $roleAuth->where('name', Role::SUPER_ADMIN)
                                            ->orWhereHas('permissions', static function (Builder $permQuery): void {
                                                $permQuery->where('name', 'Update:CrmLead')
                                                    ->where('guard_name', Role::DEFAULT_GUARD);
                                            });
                                    });
                            })->orWhereHas('permissions', static function (Builder $permQuery): void {
                                $permQuery->where('name', 'Update:CrmLead')
                                    ->where('guard_name', Role::DEFAULT_GUARD);
                            });
                        });
                });

                if ($includeCurrentUserId !== null) {
                    $outer->orWhere($outer->getModel()->getQualifiedKeyName(), $includeCurrentUserId);
                }
            })
            ->orderBy('name');
    }

    public function statusEnum(): CrmLeadStatus
    {
        return CrmLeadStatus::tryFrom((string) $this->status) ?? CrmLeadStatus::New;
    }

    public function sourceTypeEnum(): CrmLeadSourceType
    {
        return CrmLeadSourceType::tryFrom((string) $this->source_type) ?? CrmLeadSourceType::General;
    }

    public static function generateLeadCode(): string
    {
        $datePart = now((string) config('app.timezone', 'Asia/Jakarta'))->format('Ymd');

        do {
            $candidate = 'LD-'.$datePart.'-'.strtoupper(Str::random(6));
        } while (self::withTrashed()->where('lead_code', $candidate)->exists());

        return $candidate;
    }

    public function whatsappUrl(): ?string
    {
        $digits = preg_replace('/[^0-9]/', '', (string) $this->phone_number);
        if (! is_string($digits) || strlen($digits) < 9) {
            return null;
        }

        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        }

        $topic = filled($this->source_title_snapshot)
            ? trim((string) $this->source_title_snapshot)
            : $this->sourceTypeEnum()->bakuLabel();

        $code = filled($this->lead_code) ? trim((string) $this->lead_code) : '-';

        $message = sprintf(
            'Halo, kami dari Tim Layanan Pelanggan RS St. Elisabeth Semarang menindaklanjuti permintaan informasi Anda terkait %s (Kode Referensi: %s). Ada yang dapat kami bantu?',
            $topic,
            $code,
        );

        return 'https://wa.me/'.$digits.'?text='.rawurlencode($message);
    }
}
