<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\PoliReferenceFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Mirror read-only referensi poliklinik RegOnline (dbo.ref_poli_online).
 */
class PoliReference extends Model
{
    /** @use HasFactory<PoliReferenceFactory> */
    use HasFactory;

    protected $table = 'regonline_poli_references';

    protected $fillable = [
        'code',
        'name',
        'is_active',
        'source',
        'synced_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'synced_at' => 'immutable_datetime',
        ];
    }

    /**
     * @param  Builder<PoliReference>  $query
     * @return Builder<PoliReference>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * @param  Builder<PoliReference>  $query
     * @return Builder<PoliReference>
     */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('name')->orderBy('code');
    }
}
