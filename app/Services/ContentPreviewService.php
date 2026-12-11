<?php

declare(strict_types=1);

namespace App\Services;

use App\Http\Resources\Api\Cms\ArticleResource;
use App\Http\Resources\Api\Cms\FacilityServiceResource;
use App\Http\Resources\Api\Cms\NewsResource;
use App\Http\Resources\Api\Cms\PromotionResource;
use App\Http\Resources\Api\Cms\RoomFacilityResource;
use App\Http\Resources\Api\Cms\SiteThemeResource;
use App\Models\Article;
use App\Models\FacilityService;
use App\Models\News;
use App\Models\Promotion;
use App\Models\RoomFacility;
use App\Models\SiteTheme;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Layanan pembangun URL Pratinjau Web (Live & Draft bertoken HMAC-SHA256 stateless)
 * untuk 5 modul konten publik menuju rs-elisabeth-web.
 */
class ContentPreviewService
{
    /**
     * @var array<string, array{model: class-string<Model>, resource: class-string<JsonResource>}>
     */
    public const MODULES = [
        'news' => [
            'model' => News::class,
            'resource' => NewsResource::class,
        ],
        'articles' => [
            'model' => Article::class,
            'resource' => ArticleResource::class,
        ],
        'promotions' => [
            'model' => Promotion::class,
            'resource' => PromotionResource::class,
        ],
        'facility_services' => [
            'model' => FacilityService::class,
            'resource' => FacilityServiceResource::class,
        ],
        'room_facilities' => [
            'model' => RoomFacility::class,
            'resource' => RoomFacilityResource::class,
        ],
        'site_themes' => [
            'model' => SiteTheme::class,
            'resource' => SiteThemeResource::class,
        ],
    ];

    public function isSupportedModule(string $module): bool
    {
        return array_key_exists($module, self::MODULES);
    }

    public function resolvePublicBaseUrl(): ?string
    {
        $configured = trim((string) config('web_frontend.public_url', ''));
        if ($configured !== '') {
            $parsed = parse_url($configured);
            $scheme = strtolower((string) ($parsed['scheme'] ?? ''));

            if (is_array($parsed) && in_array($scheme, ['http', 'https'], true) && ! empty($parsed['host'])) {
                return rtrim($configured, '/');
            }
        }

        $webhookUrl = trim((string) config('web_frontend.webhook_url', ''));
        if ($webhookUrl === '') {
            return null;
        }

        $parsed = parse_url($webhookUrl);
        $scheme = strtolower((string) ($parsed['scheme'] ?? ''));

        if (! is_array($parsed) || ! in_array($scheme, ['http', 'https'], true) || empty($parsed['host'])) {
            return null;
        }

        $base = $scheme.'://'.$parsed['host'];
        if (! empty($parsed['port'])) {
            $base .= ':'.$parsed['port'];
        }

        return $base;
    }

    public function publicationState(string $module, Model $record, ?Carbon $now = null): string
    {
        if ($record instanceof News || $record instanceof Article) {
            return $record->publicationState($now);
        }

        if ($record instanceof SiteTheme) {
            return $record->publicationState($now);
        }

        if ($record instanceof Promotion) {
            if (! (bool) $record->is_active) {
                return 'draft';
            }

            $today = Promotion::today();
            if ($record->start_date && $record->start_date->toDateString() > $today) {
                return 'scheduled';
            }
            if ($record->end_date && $record->end_date->toDateString() < $today) {
                return 'draft';
            }

            return 'published';
        }

        return (bool) $record->getAttribute('is_active') ? 'published' : 'draft';
    }

    /**
     * Susun metadata URL pratinjau untuk satu bahasa (id atau en).
     *
     * @return array{
     *     locale: string,
     *     url: ?string,
     *     is_draft: bool,
     *     publication_state: string,
     *     expires_at: ?Carbon,
     *     reason: ?string
     * }
     */
    public function buildPreviewLink(string $module, Model $record, string $locale = 'id', ?Carbon $now = null): array
    {
        $normalizedLocale = in_array($locale, ['id', 'en'], true) ? $locale : 'id';
        $state = $this->publicationState($module, $record, $now);
        $isDraft = $state !== 'published';
        $baseUrl = $this->resolvePublicBaseUrl();

        if ($baseUrl === null) {
            return [
                'locale' => $normalizedLocale,
                'url' => null,
                'is_draft' => $isDraft,
                'publication_state' => $state,
                'expires_at' => null,
                'reason' => 'missing_public_url',
            ];
        }

        if (! $isDraft && $module !== 'site_themes') {
            $slug = $this->extractTranslatedSlug($record, $normalizedLocale);
            if ($slug === null) {
                return [
                    'locale' => $normalizedLocale,
                    'url' => null,
                    'is_draft' => false,
                    'publication_state' => $state,
                    'expires_at' => null,
                    'reason' => 'missing_slug',
                ];
            }

            $modulePath = '/'.ltrim((string) config("web_frontend.module_paths.{$module}", '/'.$module), '/');
            $queryParam = config("web_frontend.module_query_params.{$module}");

            if (is_string($queryParam) && trim($queryParam) !== '') {
                $query = [$queryParam => $slug];
                if ($normalizedLocale === 'en') {
                    $query['lang'] = 'en';
                }
                $liveUrl = $baseUrl.$modulePath.'?'.http_build_query($query);
            } else {
                $liveUrl = $baseUrl.$modulePath.'/'.rawurlencode($slug);
                if ($normalizedLocale === 'en') {
                    $liveUrl .= '?'.http_build_query(['lang' => 'en']);
                }
            }

            return [
                'locale' => $normalizedLocale,
                'url' => $liveUrl,
                'is_draft' => false,
                'publication_state' => $state,
                'expires_at' => null,
                'reason' => null,
            ];
        }

        $signed = $this->signDraftToken($module, (int) $record->getKey(), $normalizedLocale, $now);
        if ($signed === null) {
            return [
                'locale' => $normalizedLocale,
                'url' => null,
                'is_draft' => true,
                'publication_state' => $state,
                'expires_at' => null,
                'reason' => 'missing_preview_secret',
            ];
        }

        $previewPath = '/'.ltrim((string) config('web_frontend.preview_path', '/preview'), '/');
        $queryParams = [
            'module' => $module,
            'id' => (int) $record->getKey(),
            'lang' => $normalizedLocale,
            'token' => $signed['token'],
        ];

        if ($module === 'site_themes') {
            $queryParams['page'] = 'home';
        }

        $query = http_build_query($queryParams);

        return [
            'locale' => $normalizedLocale,
            'url' => $baseUrl.$previewPath.'?'.$query,
            'is_draft' => $isDraft,
            'publication_state' => $state,
            'expires_at' => $signed['expires_at'],
            'reason' => null,
        ];
    }

    /**
     * @return array{token: string, expires_at: Carbon}|null
     */
    public function signDraftToken(string $module, int $recordId, string $locale = 'id', ?Carbon $now = null): ?array
    {
        if (! $this->isSupportedModule($module) || $recordId <= 0) {
            return null;
        }

        $secret = $this->resolvePreviewSecret();
        if ($secret === null) {
            return null;
        }

        $ttlMinutes = max(1, (int) config('web_frontend.preview_ttl_minutes', 15));
        $issuedAt = ($now ? $now->copy() : now())->timezone((string) config('app.timezone', 'Asia/Jakarta'));
        $expiresAt = $issuedAt->copy()->addMinutes($ttlMinutes);

        $payload = [
            'module' => $module,
            'id' => $recordId,
            'locale' => in_array($locale, ['id', 'en'], true) ? $locale : 'id',
            'exp' => $expiresAt->getTimestamp(),
            'nonce' => Str::random(12),
        ];

        $encodedPayload = $this->base64UrlEncode(json_encode($payload, JSON_THROW_ON_ERROR));
        $signature = $this->base64UrlEncode(hash_hmac('sha256', $encodedPayload, $secret, true));

        return [
            'token' => $encodedPayload.'.'.$signature,
            'expires_at' => $expiresAt,
        ];
    }

    /**
     * Verifikasi token pratinjau draf HMAC-SHA256 secara stateless (constant-time).
     *
     * @return array{module: string, id: int, locale: string, exp: int}|null
     */
    public function verifyDraftToken(string $token, string $expectedModule, int $expectedRecordId, ?Carbon $now = null): ?array
    {
        $secret = $this->resolvePreviewSecret();
        if ($secret === null || ! str_contains($token, '.')) {
            return null;
        }

        $parts = explode('.', $token, 2);
        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            return null;
        }

        [$encodedPayload, $providedSig] = $parts;
        $expectedSig = $this->base64UrlEncode(hash_hmac('sha256', $encodedPayload, $secret, true));

        if (! hash_equals($expectedSig, $providedSig)) {
            return null;
        }

        $decodedRaw = $this->base64UrlDecode($encodedPayload);
        if ($decodedRaw === null) {
            return null;
        }

        $payload = json_decode($decodedRaw, true);
        if (! is_array($payload)) {
            return null;
        }

        $module = (string) ($payload['module'] ?? '');
        $id = (int) ($payload['id'] ?? 0);
        $locale = (string) ($payload['locale'] ?? 'id');
        $exp = (int) ($payload['exp'] ?? 0);

        $currentTimestamp = ($now ? $now->copy() : now())->getTimestamp();

        if ($module !== $expectedModule || $id !== $expectedRecordId || $exp < $currentTimestamp) {
            return null;
        }

        return [
            'module' => $module,
            'id' => $id,
            'locale' => in_array($locale, ['id', 'en'], true) ? $locale : 'id',
            'exp' => $exp,
        ];
    }

    public function findRecord(string $module, int $id): ?Model
    {
        if (! $this->isSupportedModule($module) || $id <= 0) {
            return null;
        }

        /** @var class-string<Model> $modelClass */
        $modelClass = self::MODULES[$module]['model'];

        $query = $modelClass::query();
        if ($module === 'promotions') {
            $query->with(['category']);
        }

        return $query->find($id);
    }

    public function makeResource(string $module, Model $record): JsonResource
    {
        /** @var class-string<JsonResource> $resourceClass */
        $resourceClass = self::MODULES[$module]['resource'];

        return new $resourceClass($record);
    }

    private function resolvePreviewSecret(): ?string
    {
        $secret = trim((string) (config('web_frontend.preview_secret') ?: config('web_frontend.secret_key') ?: ''));

        return $secret !== '' ? $secret : null;
    }

    private function extractTranslatedSlug(Model $record, string $locale): ?string
    {
        if (method_exists($record, 'getTranslation')) {
            $slug = trim((string) $record->getTranslation('slug', $locale, false));

            return $slug !== '' ? $slug : null;
        }

        $raw = $record->getAttribute('slug');
        if (is_array($raw)) {
            $slug = trim((string) ($raw[$locale] ?? ''));

            return $slug !== '' ? $slug : null;
        }

        $slug = trim((string) $raw);

        return $slug !== '' ? $slug : null;
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function base64UrlDecode(string $data): ?string
    {
        $remainder = strlen($data) % 4;
        if ($remainder > 0) {
            $data .= str_repeat('=', 4 - $remainder);
        }

        $decoded = base64_decode(strtr($data, '-_', '+/'), true);

        return is_string($decoded) ? $decoded : null;
    }
}
