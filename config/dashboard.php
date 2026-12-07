<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Interval Live Polling Widget Dasbor (Livewire wire:poll)
    |--------------------------------------------------------------------------
    | Suffix ".visible" menjeda polling otomatis saat tab browser tidak aktif.
    | Set string kosong ('') pada DASHBOARD_POLLING_INTERVAL untuk menonaktifkan.
    */
    'polling_interval' => (string) env('DASHBOARD_POLLING_INTERVAL', '60s.visible'),
];
