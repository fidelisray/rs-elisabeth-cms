<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Entri kronologis tindak lanjut keluhan pasien bersifat append-only (tidak boleh diubah atau dihapus).
 */
class FeedbackFollowup extends Model
{
    public $timestamps = false;

    protected $table = 'feedback_followups';

    protected $fillable = [
        'feedback_id',
        'actor_user_id',
        'actor_name',
        'status_from',
        'status_to',
        'priority_from',
        'priority_to',
        'assigned_unit_from',
        'assigned_unit_to',
        'sla_due_at_from',
        'sla_due_at_to',
        'note',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'sla_due_at_from' => 'datetime',
            'sla_due_at_to' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('FeedbackFollowup bersifat append-only dan tidak dapat diubah.');
        });

        static::deleting(static function (): never {
            throw new LogicException('FeedbackFollowup bersifat append-only dan tidak dapat dihapus.');
        });
    }

    /**
     * @return BelongsTo<Feedback, $this>
     */
    public function feedback(): BelongsTo
    {
        return $this->belongsTo(Feedback::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
