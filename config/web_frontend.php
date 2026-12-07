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

    // Batas waktu pendek ketika QUEUE_CONNECTION=sync agar kegagalan atau kelambatan Web Frontend
    // tidak pernah menahan worker PHP-CGI/FPM mendekati gateway timeout.
    'sync_timeout' => max(1, (int) env('WEB_FRONTEND_WEBHOOK_SYNC_TIMEOUT', 2)),

    'sync_connect_timeout' => max(1, (int) env('WEB_FRONTEND_WEBHOOK_SYNC_CONNECT_TIMEOUT', 1)),

    // Tunda eksekusi webhook sync hingga setelah respons HTTP terkirim (efektif pada PHP-FPM).
    'dispatch_after_response_on_sync' => filter_var(env('WEB_FRONTEND_WEBHOOK_AFTER_RESPONSE_ON_SYNC', true), FILTER_VALIDATE_BOOLEAN),

    // Saat QUEUE_CONNECTION=sync (lingkungan lokal), kegagalan HTTP webhook tidak
    // menjatuhkan request simpan konten di Filament (tetap dicatat di log & telemetri).
    'fail_silently_on_sync' => filter_var(env('WEB_FRONTEND_WEBHOOK_FAIL_SILENTLY_ON_SYNC', true), FILTER_VALIDATE_BOOLEAN),

    // Ambang usia antrean tertahan (detik) sebelum monitor menandai worker berpotensi tidak aktif.
    'pending_jobs_stale_seconds' => max(30, (int) env('QUEUE_PENDING_STALE_SECONDS', 120)),

    // Kredensial penandatanganan token pratinjau draf (stateless HMAC-SHA256, fallback ke webhook secret).
    'preview_secret' => env('WEB_FRONTEND_PREVIEW_SECRET') ?: env('WEB_FRONTEND_WEBHOOK_SECRET'),

    'preview_ttl_minutes' => max(1, (int) env('WEB_FRONTEND_PREVIEW_TTL_MINUTES', 15)),

    'preview_path' => '/'.ltrim((string) env('WEB_FRONTEND_PREVIEW_PATH', '/preview'), '/'),

    'module_paths' => [
        'news' => env('WEB_FRONTEND_PATH_NEWS', '/news'),
        'articles' => env('WEB_FRONTEND_PATH_ARTICLES', '/articles'),
        'promotions' => env('WEB_FRONTEND_PATH_PROMOTIONS', '/promotions'),
        'facility_services' => env('WEB_FRONTEND_PATH_FACILITIES', '/fasilitas'),
        'room_facilities' => env('WEB_FRONTEND_PATH_ROOMS', '/ruang-perawatan'),
    ],

    // Modul tanpa rute detail /{slug} di rs-elisabeth-web diarahkan ke halaman index dengan deep-link query param.
    'module_query_params' => [
        'promotions' => 'promo',
        'facility_services' => 'facility',
    ],

    // Path relatif survei kepuasan pasien statis pada rs-elisabeth-web untuk generator QR Code Dasbor.
    'questionnaire_paths' => [
        'rawat-jalan' => '/'.ltrim((string) env('WEB_FRONTEND_PATH_SURVEY_RAWAT_JALAN', '/kuesioner/rawat-jalan'), '/'),
        'rawat-inap' => '/'.ltrim((string) env('WEB_FRONTEND_PATH_SURVEY_RAWAT_INAP', '/kuesioner/rawat-inap'), '/'),
        'igd' => '/'.ltrim((string) env('WEB_FRONTEND_PATH_SURVEY_IGD', '/kuesioner/igd'), '/'),
    ],
];
