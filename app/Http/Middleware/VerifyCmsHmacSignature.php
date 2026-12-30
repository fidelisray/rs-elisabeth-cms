<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

class VerifyCmsHmacSignature
{
    /**
     * Memvalidasi request API CMS menggunakan algoritma HMAC-SHA256
     * berdasarkan standar industri (mirip mekanisme BPJS / Medin).
     */
    public function handle(Request $request, Closure $next): Response
    {
        $credentials = $this->extractCredentials($request);
        $consId = $credentials['cons_id'];
        $timestamp = $credentials['timestamp'];
        $signature = $credentials['signature'];
        $contentSha256Header = $credentials['content_sha256'];

        // 1. Cek keberadaan semua header wajib
        if ($consId === null || $timestamp === null || $signature === null) {
            return $this->unauthorizedResponse('Missing required headers: X-Cons-ID, X-Timestamp, X-Signature.');
        }

        // 2. Cek apakah Cons-ID terdaftar di config
        $clients = config('cms_api.clients', []);
        if (! array_key_exists($consId, $clients) || empty($clients[$consId])) {
            return $this->unauthorizedResponse('Unknown Client ID.');
        }

        $secretKey = $clients[$consId];

        // 3. Validasi format & Timestamp Drift (Mencegah Replay Attack)
        if (! ctype_digit($timestamp)) {
            return $this->unauthorizedResponse('Invalid X-Timestamp format.');
        }

        $toleranceMinutes = config('cms_api.tolerance_minutes', 5);
        $serverTime = time();
        $clientTime = (int) $timestamp;

        $diffMinutes = abs($serverTime - $clientTime) / 60;

        if ($diffMinutes > $toleranceMinutes) {
            return $this->unauthorizedResponse('Timestamp expired or drifted beyond tolerance.');
        }

        // 4. Hitung dan verifikasi Signature
        // GET/HEAD (tanpa body): base64(hmac_sha256({timestamp}{consId}, secret)).
        // POST multipart upload (/forms/{slug}/uploads): base64(hmac_sha256({timestamp}{consId}{X-Content-SHA256}, secret)),
        //   disertai verifikasi hash_file('sha256', ...) pada berkas yang diterima.
        // POST/PUT/PATCH/DELETE lainnya: base64(hmac_sha256({timestamp}{consId}{rawBody}, secret)).
        if ($this->isDynamicFormMultipartUpload($request, $contentSha256Header)) {
            $contentSha256 = $contentSha256Header ?? '';

            if (preg_match('/^[a-f0-9]{64}$/i', $contentSha256) !== 1) {
                return $this->unauthorizedResponse('Missing or invalid X-Content-SHA256 header.');
            }

            $files = Arr::flatten($request->allFiles());
            if (count($files) > 1) {
                return $this->unauthorizedResponse('Only a single file per upload request is allowed.');
            }

            if (count($files) === 1) {
                $uploadedFile = $files[0];
                $realPath = $uploadedFile instanceof UploadedFile && $uploadedFile->isValid()
                    ? $uploadedFile->getRealPath()
                    : false;
                $actualSha256 = is_string($realPath) && $realPath !== '' ? hash_file('sha256', $realPath) : false;

                if ($actualSha256 === false || ! hash_equals(strtolower($contentSha256), strtolower($actualSha256))) {
                    return $this->unauthorizedResponse('Uploaded file content SHA-256 mismatch.');
                }
            } elseif (! hash_equals(strtolower($contentSha256), hash('sha256', ''))) {
                return $this->unauthorizedResponse('Empty upload SHA-256 mismatch.');
            }

            $signedBody = $contentSha256;
        } else {
            $signedBody = in_array($request->method(), ['GET', 'HEAD'], true) ? '' : $request->getContent();
        }

        $expectedSignatureRaw = hash_hmac('sha256', $timestamp.$consId.$signedBody, $secretKey, true);
        $expectedSignature = base64_encode($expectedSignatureRaw);

        // Gunakan hash_equals untuk mencegah Timing Attack
        if (! hash_equals($expectedSignature, $signature)) {
            return $this->unauthorizedResponse('Invalid signature.');
        }

        // 5. Batas laju per klien. Sengaja dihitung DI SINI, setelah signature terbukti valid,
        //    bukan lewat middleware throttle terpisah: Laravel mengurutkan ulang middleware
        //    throttle ke depan, sehingga request yang gagal HMAC ikut menghabiskan kuota.
        //    Cons-ID bukan rahasia; tanpa ini penyerang yang memalsukan signature dapat
        //    mengunci klien sah dengan 429.
        $limiterKey = 'cms-api:'.$consId;
        $maxAttempts = (int) config('cms_api.rate_limit_per_minute', 60);

        if (RateLimiter::tooManyAttempts($limiterKey, $maxAttempts)) {
            return response()->json([
                'success' => false,
                'status_code' => 429,
                'message' => 'Too many requests.',
                'errors' => null,
            ], Response::HTTP_TOO_MANY_REQUESTS, [
                'Retry-After' => RateLimiter::availableIn($limiterKey),
                'X-RateLimit-Limit' => $maxAttempts,
                'X-RateLimit-Remaining' => 0,
            ]);
        }

        RateLimiter::hit($limiterKey, 60);

        return $next($request);
    }

    /**
     * Ekstrak kredensial HMAC dari header klasik (X-Cons-ID, X-Timestamp, X-Signature, X-Content-SHA256)
     * atau fallback utuh dari header standar Authorization: CmsHmac ... (anti mixed-source smuggling).
     *
     * @return array{cons_id: ?string, timestamp: ?string, signature: ?string, content_sha256: ?string}
     */
    private function extractCredentials(Request $request): array
    {
        $headerConsId = trim((string) $request->header('X-Cons-ID', ''));
        $headerTimestamp = trim((string) $request->header('X-Timestamp', ''));
        $headerSignature = trim((string) $request->header('X-Signature', ''));
        $headerSha256 = trim((string) $request->header('X-Content-SHA256', ''));

        $authHeader = trim((string) $request->header('Authorization', ''));
        $hasAuthHeader = $authHeader !== '';
        $authParams = $hasAuthHeader ? $this->parseAuthorizationCmsHmac($authHeader) : null;

        if ($headerConsId !== '' && $headerTimestamp !== '' && $headerSignature !== '') {
            $contentSha256 = $headerSha256 !== '' ? $headerSha256 : null;

            if ($contentSha256 === null && $authParams !== null && isset($authParams['sha256'])) {
                $authMatchesClassic = (! isset($authParams['cons_id']) || $authParams['cons_id'] === $headerConsId)
                    && (! isset($authParams['timestamp']) || $authParams['timestamp'] === $headerTimestamp)
                    && (! isset($authParams['signature']) || hash_equals($authParams['signature'], $headerSignature));

                if ($authMatchesClassic) {
                    $contentSha256 = $authParams['sha256'];
                }
            }

            return [
                'cons_id' => $headerConsId,
                'timestamp' => $headerTimestamp,
                'signature' => $headerSignature,
                'content_sha256' => $contentSha256,
            ];
        }

        if (
            $authParams !== null
            && isset($authParams['cons_id'], $authParams['timestamp'], $authParams['signature'])
        ) {
            if ($headerConsId !== '' && $headerConsId !== $authParams['cons_id']) {
                return $this->emptyCredentials();
            }

            if ($headerTimestamp !== '' && $headerTimestamp !== $authParams['timestamp']) {
                return $this->emptyCredentials();
            }

            if ($headerSignature !== '' && ! hash_equals($authParams['signature'], $headerSignature)) {
                return $this->emptyCredentials();
            }

            if (
                $headerSha256 !== ''
                && isset($authParams['sha256'])
                && ! hash_equals(strtolower($authParams['sha256']), strtolower($headerSha256))
            ) {
                return $this->emptyCredentials();
            }

            return [
                'cons_id' => $authParams['cons_id'],
                'timestamp' => $authParams['timestamp'],
                'signature' => $authParams['signature'],
                'content_sha256' => $authParams['sha256'] ?? ($headerSha256 !== '' ? $headerSha256 : null),
            ];
        }

        return $this->emptyCredentials();
    }

    /**
     * @return array{cons_id: ?string, timestamp: ?string, signature: ?string, content_sha256: ?string}
     */
    private function emptyCredentials(): array
    {
        return [
            'cons_id' => null,
            'timestamp' => null,
            'signature' => null,
            'content_sha256' => null,
        ];
    }

    /**
     * Parse header Authorization dengan skema ketat `CmsHmac`.
     * Format: `Authorization: CmsHmac cons_id=<ID>, timestamp=<UNIX_SEC>, signature=<BASE64>[, sha256=<64_HEX>]`
     *
     * @return array<string, string>|null
     */
    private function parseAuthorizationCmsHmac(string $header): ?array
    {
        if (preg_match('/^CmsHmac\s+(.+)$/i', trim($header), $matches) !== 1) {
            return null;
        }

        $allowedKeys = ['cons_id', 'timestamp', 'signature', 'sha256'];
        $parsed = [];

        foreach (explode(',', $matches[1]) as $segment) {
            $trimmed = trim($segment);
            if ($trimmed === '' || ! str_contains($trimmed, '=')) {
                return null;
            }

            // Limit 2 agar padding Base64 (`=` / `==`) pada signature tetap utuh.
            [$rawKey, $rawValue] = explode('=', $trimmed, 2);
            $key = strtolower(trim($rawKey));
            $value = trim($rawValue);

            if ($key === '' || ! in_array($key, $allowedKeys, true) || array_key_exists($key, $parsed)) {
                return null;
            }

            if (strlen($value) >= 2 && str_starts_with($value, '"') && str_ends_with($value, '"')) {
                $value = substr($value, 1, -1);
            }

            if ($value === '') {
                return null;
            }

            $parsed[$key] = $value;
        }

        return $parsed === [] ? null : $parsed;
    }

    private function isDynamicFormMultipartUpload(Request $request, ?string $contentSha256 = null): bool
    {
        if (! $request->isMethod('POST')) {
            return false;
        }

        $isUploadRoute = $request->routeIs('cms.api.*.forms.uploads')
            || ($request->route() === null && $request->is('api/v*/forms/*/uploads'));

        if (! $isUploadRoute) {
            return false;
        }

        $contentType = strtolower((string) $request->header('Content-Type', ''));

        return str_starts_with($contentType, 'multipart/form-data')
            || $request->allFiles() !== []
            || $request->hasHeader('X-Content-SHA256')
            || ($contentSha256 !== null && $contentSha256 !== '');
    }

    /**
     * Kembalikan respon 401 baku
     */
    private function unauthorizedResponse(string $message): Response
    {
        return response()->json([
            'success' => false,
            'status_code' => 401,
            'message' => 'Unauthorized access.',
            'errors' => $message,
        ], Response::HTTP_UNAUTHORIZED);
    }
}
