<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CrmLeadSourceType;
use App\Enums\CrmLeadStatus;
use App\Models\Concerns\GuardsHardDelete;
use App\Models\Concerns\TracksAuditUsers;
use App\Services\DashboardKpiService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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

        static::saved(static fn () => DashboardKpiService::invalidateCache());
        static::deleted(static fn () => DashboardKpiService::invalidateCache());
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
