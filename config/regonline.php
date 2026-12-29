<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Sinkronisasi Referensi Poliklinik RegOnline (dbo.ref_poli_online)
    |--------------------------------------------------------------------------
    | CMS bertindak sebagai persistent read-only mirror dari SQL Server RS
    | agar rs-elisabeth-web di cPanel eksternal tidak perlu koneksi SQL Server.
    */
    'enabled' => filter_var(env('REGONLINE_POLI_SYNC_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
    'db_connection' => env('REGONLINE_POLI_DB_CONNECTION', 'sqlsrv'),
    'source_table' => 'dbo.ref_poli_online',
    'cache_ttl_seconds' => max(60, (int) env('REGONLINE_POLI_CACHE_TTL', 21600)),
    'drop_guard_min_existing' => max(1, (int) env('REGONLINE_POLI_DROP_GUARD_MIN_EXISTING', 10)),
    'drop_guard_max_drop_percent' => max(1, min(99, (int) env('REGONLINE_POLI_DROP_GUARD_MAX_DROP_PERCENT', 50))),
];
