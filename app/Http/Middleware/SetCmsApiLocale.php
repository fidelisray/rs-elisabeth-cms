<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetCmsApiLocale
{
    /**
     * Menangani bahasa untuk CMS API berdasarkan query string atau header Accept-Language,
     * dengan fallback ke bahasa default ('id').
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $supportedLocales = config('app.supported_locales', ['id', 'en']);
        $fallbackLocale = config('app.fallback_locale', 'id');

        // 1. Prioritas utama: query parameter `lang` atau `locale`
        $requestedLocale = $request->query('lang') ?? $request->query('locale');

        // 2. Prioritas kedua: header Accept-Language bila query param tidak dikirim.
        // Header kosong dianggap tidak dikirim.
        $acceptLanguage = trim((string) $request->header('Accept-Language', ''));
        if (! $requestedLocale && $acceptLanguage !== '') {
            $preferred = $request->getPreferredLanguage($supportedLocales);
            if ($preferred) {
                $requestedLocale = $preferred;
            }
        }

        // 3. Validasi terhadap bahasa yang didukung, jika tidak valid gunakan fallback
        if (! is_string($requestedLocale) || ! in_array(strtolower($requestedLocale), $supportedLocales, true)) {
            $requestedLocale = $fallbackLocale;
        } else {
            $requestedLocale = strtolower($requestedLocale);
        }

        app()->setLocale($requestedLocale);

        $response = $next($request);

        $effectiveLocale = app()->getLocale();
        if (! is_string($effectiveLocale) || ! in_array(strtolower($effectiveLocale), $supportedLocales, true)) {
            $effectiveLocale = $requestedLocale;
        } else {
            $effectiveLocale = strtolower($effectiveLocale);
        }

        // Informasikan bahasa konten aktual yang dikembalikan ke klien via header HTTP
        $response->headers->set('Content-Language', $effectiveLocale);
        $response->headers->set('Vary', 'Accept-Language', false);

        return $response;
    }
}
