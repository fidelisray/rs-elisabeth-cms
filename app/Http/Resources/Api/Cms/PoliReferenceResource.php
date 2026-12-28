<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\Cms;

use App\Models\PoliReference;
use Illuminate\Http\Request;

/**
 * @mixin PoliReference
 */
class PoliReferenceResource extends BaseCmsResource
{
    /**
     * @return array{code: string, name: string, is_active: bool}
     */
    public function toArray(Request $request): array
    {
        return [
            'code' => (string) $this->code,
            'name' => (string) $this->name,
            'is_active' => (bool) $this->is_active,
        ];
    }
}
