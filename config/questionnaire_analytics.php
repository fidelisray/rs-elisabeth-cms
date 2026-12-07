<?php

declare(strict_types=1);

$rawTarget = env('QUESTIONNAIRE_SATISFACTION_TARGET');
$parsedTarget = is_numeric($rawTarget) && (int) $rawTarget > 0
    ? min(100, (int) $rawTarget)
    : null;

return [
    /*
    |--------------------------------------------------------------------------
    | Interval Live Polling Grafik (Livewire wire:poll)
    |--------------------------------------------------------------------------
    | Suffix ".visible" menjeda polling otomatis saat tab browser tidak aktif.
    */
    'polling_interval' => (string) env('QUESTIONNAIRE_CHART_POLL_INTERVAL', '30s.visible'),

    'dashboard_polling_interval' => (string) env('QUESTIONNAIRE_DASHBOARD_POLL_INTERVAL', '60s.visible'),

    /*
    |--------------------------------------------------------------------------
    | TTL Cache Agregasi Analitik (detik)
    |--------------------------------------------------------------------------
    | Cache otomatis diinvalidasi instan setiap respons kuesioner masuk atau berubah.
    */
    'cache_ttl_seconds' => max(5, (int) env('QUESTIONNAIRE_ANALYTICS_CACHE_TTL', 60)),

    /*
    |--------------------------------------------------------------------------
    | Jendela Waktu Rolling (WIB / Asia/Jakarta)
    |--------------------------------------------------------------------------
    */
    'windows' => [
        'day_dashboard' => 14,
        'day_resource' => 30,
        'week' => 12,
        'month' => 12,
        'year' => 5,
    ],

    /*
    |--------------------------------------------------------------------------
    | Garis Referensi Target Mutu Kepuasan (Dormant / Siap Pakai)
    |--------------------------------------------------------------------------
    | Default null (tersembunyi). Set QUESTIONNAIRE_SATISFACTION_TARGET=80 di .env
    | kapan saja manajemen memerlukan garis acuan SPM pada grafik.
    */
    'target_satisfaction_percent' => $parsedTarget,
];
