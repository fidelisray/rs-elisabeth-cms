<?php

$rawProxies = env('TRUSTED_PROXIES');

return [
    /*
    |--------------------------------------------------------------------------
    | Trusted Reverse Proxies
    |--------------------------------------------------------------------------
    | Kosongkan (null) bila cms_nginx diakses langsung tanpa reverse proxy.
    | Isi daftar IP/CIDR proxy RS dipisah koma (mis. 172.16.0.0/12,10.0.0.10)
    | atau '*' bila seluruh trafik terisolasi di belakang load balancer internal.
    */
    'proxies' => is_string($rawProxies) && trim($rawProxies) !== ''
        ? trim($rawProxies)
        : null,

    /*
    |--------------------------------------------------------------------------
    | Host-Aware HTTPS Enforcement
    |--------------------------------------------------------------------------
    | Aktifkan (true) di produksi di belakang OpenResty / Reverse Proxy HTTPS.
    | Memaksa skema HTTPS pada domain publik, namun tetap mengizinkan akses HTTP
    | darurat lewat IP LAN server atau localhost tanpa memicu lockout CSRF 419.
    */
    'force_https' => filter_var(env('APP_FORCE_HTTPS', false), FILTER_VALIDATE_BOOLEAN),
];
