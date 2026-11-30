<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Web Frontend Webhook Cache Invalidation & Public URL Configuration
    |--------------------------------------------------------------------------
    |
    | Konfigurasi webhook untuk memicu invalidasi cache (Zero-Delay Cache Invalidation)
    | pada modul Web Frontend ('rs-elisabeth-web') secara instan via HMAC SHA-256,
    | serta URL dasar publik Web Frontend untuk tautan berbagi dan QR Code formulir.
    |
    */

    'public_url' => env('WEB_FRONTEND_PUBLIC_URL'),

    'webhook_url' => env('WEB_FRONTEND_WEBHOOK_URL'),

    // Kredensial webhook WAJIB disediakan terpisah dari kredensial outbound CMS_API_*.
    // Identitas di sini adalah identitas CMS sebagai pengirim (arah CMS -> Web).
    'cons_id' => env('WEB_FRONTEND_WEBHOOK_CONSID'),

    'secret_key' => env('WEB_FRONTEND_WEBHOOK_SECRET'),

    'timeout' => (int) env('WEB_FRONTEND_WEBHOOK_TIMEOUT', 5),

    // Kredensial penandatanganan token pratinjau draf (stateless HMAC-SHA256, fallback ke webhook secret).
    'preview_secret' => env('WEB_FRONTEND_PREVIEW_SECRET') ?: env('WEB_FRONTEND_WEBHOOK_SECRET'),

    'preview_ttl_minutes' => max(1, (int) env('WEB_FRONTEND_PREVIEW_TTL_MINUTES', 15)),

    'preview_path' => '/'.ltrim((string) env('WEB_FRONTEND_PREVIEW_PATH', '/preview'), '/'),

    'module_paths' => [
        'news' => env('WEB_FRONTEND_PATH_NEWS', '/berita'),
        'articles' => env('WEB_FRONTEND_PATH_ARTICLES', '/artikel'),
        'promotions' => env('WEB_FRONTEND_PATH_PROMOTIONS', '/promo'),
        'facility_services' => env('WEB_FRONTEND_PATH_FACILITIES', '/layanan'),
        'room_facilities' => env('WEB_FRONTEND_PATH_ROOMS', '/kamar-rawat-inap'),
    ],
];
