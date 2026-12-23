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
];
