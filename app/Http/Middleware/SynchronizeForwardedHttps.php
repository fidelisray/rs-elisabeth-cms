<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

class SynchronizeForwardedHttps
{
    /**
     * Nilai header skema HTTPS yang dikenali dari reverse proxy internal (termasuk OpenResty).
     *
     * @var list<string>
     */
    private const HTTPS_SCHEME_VALUES = ['https', 'on', 'ssl', '1'];

    /**
     * Menyelaraskan status HTTPS request dan skema UrlGenerator di belakang reverse proxy.
     *
     * Berjalan sesudah TrustProxies agar isFromTrustedProxy(), getHost(), dan isSecure()
     * sudah tervalidasi dari config('trustedproxy.proxies'), serta sebelum StartSession
     * agar Symfony Response::prepare() otomatis mengatur atribut Secure pada cookie sesi.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $shouldUseHttps = $request->isSecure();

        if (! $shouldUseHttps && $request->isFromTrustedProxy()) {
            $forwardedScheme = strtolower(trim((string) $request->headers->get('X-Forwarded-Scheme', '')));

            if (in_array($forwardedScheme, self::HTTPS_SCHEME_VALUES, true)) {
                $shouldUseHttps = true;
            }
        }

        if (! $shouldUseHttps && (bool) config('trustedproxy.force_https', false)) {
            $shouldUseHttps = $this->shouldForceHttpsForHost($request->getHost());
        }

        if ($shouldUseHttps) {
            $this->markRequestSecure($request);
            URL::forceScheme('https');
        } else {
            URL::forceScheme(null);
        }

        if (app()->resolved('url')) {
            app('url')->setRequest($request);
        }

        return $next($request);
    }

    private function shouldForceHttpsForHost(string $host): bool
    {
        $normalizedHost = strtolower(trim($host));

        if ($normalizedHost === '' || $normalizedHost === 'localhost' || str_ends_with($normalizedHost, '.localhost')) {
            return false;
        }

        $appUrl = (string) config('app.url', '');
        $appUrlScheme = strtolower((string) parse_url($appUrl, PHP_URL_SCHEME));
        $appUrlHost = strtolower((string) parse_url($appUrl, PHP_URL_HOST));

        if ($appUrlScheme === 'https' && $appUrlHost !== '' && $normalizedHost === $appUrlHost) {
            return true;
        }

        return filter_var(trim($normalizedHost, '[]'), FILTER_VALIDATE_IP) === false;
    }

    private function markRequestSecure(Request $request): void
    {
        $request->server->set('HTTPS', 'on');

        // Symfony Request::isSecure() memprioritaskan header X-Forwarded-Proto ketika
        // request datang dari trusted proxy; selaraskan nilainya bila header tersebut ada.
        if ($request->isFromTrustedProxy() && $request->headers->has('X-Forwarded-Proto')) {
            $request->headers->set('X-Forwarded-Proto', 'https');
        }
    }
}
