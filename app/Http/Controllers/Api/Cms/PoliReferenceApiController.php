<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Cms;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\Cms\PoliReferenceResource;
use App\Models\PoliReference;
use App\Support\ApiCacheInvalidator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use OpenApi\Attributes as OA;

class PoliReferenceApiController extends Controller
{
    #[OA\Get(
        path: '/cms/api/v1/poli-references',
        summary: 'Get RegOnline clinic references mirrored from dbo.ref_poli_online',
        security: [['HmacAuth' => []]],
        tags: ['Doctors'],
        description: 'Returns clinic reference entries mirrored from SQL Server dbo.ref_poli_online. Supports optional ?active_only=1.'
    )]
    #[OA\Parameter(name: 'active_only', in: 'query', required: false, schema: new OA\Schema(type: 'integer', enum: [0, 1]))]
    #[OA\Response(response: 200, description: 'Successful operation')]
    public function index(Request $request): JsonResponse
    {
        $activeOnly = filter_var($request->query('active_only', false), FILTER_VALIDATE_BOOLEAN);
        $ttlSeconds = max(60, (int) config('regonline.cache_ttl_seconds', 21600));
        $cacheKey = ApiCacheInvalidator::poliReferenceListKey($activeOnly);

        /** @var array{items: list<array{code: string, name: string, is_active: bool}>, meta: array{total: int, active_count: int, inactive_count: int, synced_at: ?string, source: ?string}} $payload */
        $payload = Cache::remember($cacheKey, now()->addSeconds($ttlSeconds), static function () use ($activeOnly, $request): array {
            $all = PoliReference::query()->ordered()->get();
            $activeCount = $all->where('is_active', true)->count();
            $totalCount = $all->count();
            $maxSyncedAt = $all->max('synced_at');
            $sources = $all
                ->pluck('source')
                ->filter(static fn (mixed $value): bool => is_string($value) && trim($value) !== '')
                ->map(static fn (string $value): string => trim($value))
                ->unique()
                ->values();
            $source = match ($sources->count()) {
                0 => null,
                1 => $sources->first(),
                default => 'mixed',
            };

            $filtered = $activeOnly ? $all->where('is_active', true)->values() : $all->values();
            $items = PoliReferenceResource::collection($filtered)->resolve($request);

            return [
                'items' => array_values($items),
                'meta' => [
                    'total' => $totalCount,
                    'active_count' => $activeCount,
                    'inactive_count' => max(0, $totalCount - $activeCount),
                    'synced_at' => $maxSyncedAt !== null
                        ? Carbon::parse($maxSyncedAt)->timezone((string) config('app.timezone', 'Asia/Jakarta'))->toIso8601String()
                        : null,
                    'source' => $source,
                ],
            ];
        });

        return response()->json([
            'success' => true,
            'status_code' => 200,
            'message' => 'Data retrieved successfully.',
            'data' => $payload['items'],
            'meta' => $payload['meta'],
        ]);
    }
}
