<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Baris kategori keluhan pasien ternormalisasi milik tabel feedback_categories.
 */
class FeedbackCategory extends Model
{
    public $timestamps = false;

    protected $table = 'feedback_categories';

    protected $fillable = [
        'feedback_id',
        'category',
    ];

    /**
     * @return BelongsTo<Feedback, $this>
     */
    public function feedback(): BelongsTo
    {
        return $this->belongsTo(Feedback::class);
    }
}
