<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Riwayat aktivitas kronologis prospek pasien (masuk, perubahan status pipeline,
 * pembaruan catatan tindak lanjut, dan penugasan PIC Marketing).
 * Catatan internal tidak pernah disalin ke AuditLog maupun laravel.log.
 */
class LeadActivity extends Model
{
    public const TYPE_RECEIVED = 'received';

    public const TYPE_STATUS_CHANGED = 'status_changed';

    public const TYPE_NOTE_UPDATED = 'note_updated';

    public const TYPE_PIC_ASSIGNED = 'pic_assigned';

    protected $table = 'lead_activities';

    protected $fillable = [
        'lead_id',
        'type',
        'from_status',
        'to_status',
        'note',
        'user_id',
        'created_at',
        'updated_at',
    ];

    protected function casts(): array
    {
        return [
            'lead_id' => 'integer',
            'user_id' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<CrmLead, $this>
     */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(CrmLead::class, 'lead_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
