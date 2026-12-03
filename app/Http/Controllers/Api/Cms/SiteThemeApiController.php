<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Cms;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\Cms\SiteThemeResource;
use App\Models\SiteTheme;
use App\Support\ApiCacheInvalidator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use OpenApi\Attributes as OA;

class SiteThemeApiController extends Controller
{
    private const DEFAULT_CACHE_TTL_SECONDS = 1800;

    #[OA\Get(
        path: '/api/v1/cms/site-theme',
        summary: 'Get currently active site theme configuration',
        security: [['HmacAuth' => []]],
        tags: ['Site Theme'],
        description: 'Returns the currently active thematic UI campaign (or null when using default hospital theme) along with Asia/Jakarta timezone and next schedule transition timestamp.'
    )]
    #[OA\Response(response: 200, description: 'Successful operation')]
    public function show(Request $request): JsonResponse
    {
        $timezone = SiteTheme::appTimezone();
        $now = now($timezone);
        $cacheKey = ApiCacheInvalidator::keyForModule('site_themes', 'id');

        $cached = Cache::get($cacheKey);
        if (is_array($cached) && ! $this->isCachedPayloadExpired($cached, $now, $timezone)) {
            return response()->json($cached);
        }

        $resolved = SiteTheme::resolveCurrentAndNextTransition($now);
        $theme = $resolved['theme'];
        $nextTransition = $resolved['next_transition_at'];

        $payload = [
            'success' => true,
            'status_code' => 200,
            'message' => 'Data retrieved successfully.',
            'data' => $theme !== null
                ? (new SiteThemeResource($theme))->resolve($request)
                : null,
            'meta' => [
                'timezone' => $timezone,
                'next_transition_at' => $nextTransition?->copy()->setTimezone($timezone)->toIso8601String(),
            ],
        ];

        $ttlSeconds = $this->resolveCacheTtlSeconds($now, $nextTransition);
        if ($ttlSeconds > 0) {
            Cache::put($cacheKey, $payload, $ttlSeconds);
        }

        return response()->json($payload);
    }

    /**
     * @param  array<string, mixed>  $cached
     */
    private function isCachedPayloadExpired(array $cached, Carbon $now, string $timezone): bool
    {
        $rawNextTransition = $cached['meta']['next_transition_at'] ?? null;
        if (! is_string($rawNextTransition) || trim($rawNextTransition) === '') {
            return false;
        }

        try {
            $transitionAt = Carbon::parse($rawNextTransition, $timezone)->setTimezone($timezone);

            return $now->greaterThanOrEqualTo($transitionAt);
        } catch (\Throwable) {
            return true;
        }
    }

    private function resolveCacheTtlSeconds(Carbon $now, ?Carbon $nextTransition): int
    {
        if ($nextTransition === null) {
            return self::DEFAULT_CACHE_TTL_SECONDS;
        }

        $diffSeconds = (int) $now->diffInSeconds($nextTransition, false);
        if ($diffSeconds <= 0) {
            return 0;
        }

        return max(1, min(self::DEFAULT_CACHE_TTL_SECONDS, $diffSeconds));
    }
}
