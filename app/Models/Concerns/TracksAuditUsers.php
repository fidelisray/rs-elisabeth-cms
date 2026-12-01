<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/**
 * Trait audit aktor Hybrid Enterprise untuk 13 model domain:
 * mengisi FK nullable (*_by_user_id) sekaligus snapshot string (*_by) secara seragam.
 */
trait TracksAuditUsers
{
    public function initializeTracksAuditUsers(): void
    {
        $this->mergeFillable([
            'created_by_user_id',
            'updated_by_user_id',
            'deleted_by_user_id',
            'created_by',
            'updated_by',
            'deleted_by',
        ]);
    }

    public static function bootTracksAuditUsers(): void
    {
        static::creating(function (Model $model): void {
            $actor = Auth::user();
            $isUser = $actor instanceof User;

            if (! filled($model->getAttribute('created_by'))) {
                $model->setAttribute('created_by', $isUser ? $actor->email : 'system');
                if ($isUser && $model->getAttribute('created_by_user_id') === null) {
                    $model->setAttribute('created_by_user_id', $actor->getKey());
                }
            } elseif (
                $isUser
                && $model->getAttribute('created_by_user_id') === null
                && ! in_array((string) $model->getAttribute('created_by'), ['api_public', 'system', 'console'], true)
            ) {
                $model->setAttribute('created_by_user_id', $actor->getKey());
            }
        });

        static::updating(function (Model $model): void {
            $actor = Auth::user();
            $isUser = $actor instanceof User;

            $model->setAttribute('updated_by', $isUser ? $actor->email : 'system');
            $model->setAttribute('updated_by_user_id', $isUser ? $actor->getKey() : null);
        });

        static::deleting(function (Model $model): void {
            if (method_exists($model, 'isForceDeleting') && $model->isForceDeleting()) {
                return;
            }

            $actor = Auth::user();
            $isUser = $actor instanceof User;

            $model->setAttribute('deleted_by', $isUser ? $actor->email : 'system');
            $model->setAttribute('deleted_by_user_id', $isUser ? $actor->getKey() : null);
            $model->saveQuietly();
        });
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function deleter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by_user_id');
    }
}
