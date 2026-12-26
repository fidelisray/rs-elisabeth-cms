<?php

use App\Support\CmsApiClients;

return [
    /*
    |--------------------------------------------------------------------------
    | CMS API Tolerance
    |--------------------------------------------------------------------------
    | Toleransi perbedaan waktu (dalam menit) antara timestamp client
    | dan timestamp server. Mencegah Replay Attack.
    */
    'tolerance_minutes' => (int) env('CMS_API_TOLERANCE_MINUTES', 5),

    /*
    |--------------------------------------------------------------------------
    | CMS API Rate Limit
    |--------------------------------------------------------------------------
    | Batas request per menit untuk setiap klien (dihitung per X-Cons-ID).
    | Dipasang SETELAH verifikasi HMAC, sehingga request tanpa signature valid
    | ditolak 401 tanpa menghabiskan kuota klien yang sah.
    */
    'rate_limit_per_minute' => (int) env('CMS_API_RATE_LIMIT', 300),

    /*
    |--------------------------------------------------------------------------
    | CMS API Rate Limit per IP
    |--------------------------------------------------------------------------
    | Batas per IP untuk SEMUA request termasuk yang gagal HMAC. Lebih longgar
    | dari batas per klien karena beberapa klien bisa berbagi satu IP (NAT/proxy).
    */
    'rate_limit_per_ip_per_minute' => (int) env('CMS_API_RATE_LIMIT_PER_IP', 600),

    /*
    |--------------------------------------------------------------------------
    | CMS API Max Page
    |--------------------------------------------------------------------------
    | Batas atas parameter ?page. Nilai di atas batas dijepit, sehingga
    | parameter ini tidak bisa dipakai membuat key cache tanpa batas.
    */
    'max_page' => (int) env('CMS_API_MAX_PAGE', 1000),

    /*
    |--------------------------------------------------------------------------
    | CMS API Unpaginated Collection Safety Caps
    |--------------------------------------------------------------------------
    | Batas atas defensif untuk endpoint koleksi non-paginasi agar payload JSON
    | dan cache tidak membengkak tak terkendali bila ratusan konten aktif menumpuk.
    */
    'collection_limits' => [
        'banner_promotions' => max(1, (int) env('CMS_API_MAX_BANNER_PROMOTIONS', 20)),
        'facilities' => max(1, (int) env('CMS_API_MAX_FACILITIES', 100)),
        'room_facilities' => max(1, (int) env('CMS_API_MAX_ROOM_FACILITIES', 100)),
    ],

    /*
    |--------------------------------------------------------------------------
    | CMS API Clients
    |--------------------------------------------------------------------------
    | Daftar klien yang diizinkan mengakses API CMS.
    | Struktur: 'Cons-ID' => 'Secret-Key'
    |
    | Klien tambahan (misal: aplikasi mobile atau proyek RS lain) dapat
    | ditambahkan lewat CMS_API_CLIENTS_JSON di .env tanpa rebuild image.
    */
    'clients' => CmsApiClients::resolve(
        is_string(env('CMS_API_CONSID_WEB')) ? env('CMS_API_CONSID_WEB') : null,
        is_string(env('CMS_API_SECRET_WEB')) ? env('CMS_API_SECRET_WEB') : null,
        is_string(env('CMS_API_CLIENTS_JSON')) ? env('CMS_API_CLIENTS_JSON') : null,
    ),
];
