<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureApiDocsEnabled
{
    /**
     * Menutup penuh endpoint Swagger UI & spesifikasi OpenAPI (404) saat dinonaktifkan
     * pada lingkungan produksi (L5_SWAGGER_ENABLED=false).
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! (bool) config('l5-swagger.enabled', false)) {
            abort(404);
        }

        return $next($request);
    }
}
