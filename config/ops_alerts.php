<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Alerting Operasional Proaktif (In-App Filament + Windows Desktop)
    |--------------------------------------------------------------------------
    | Seluruh notifikasi operasional berjalan 100% mandiri tanpa pihak ketiga
    | (tanpa SMTP, Telegram, WhatsApp, maupun layanan push eksternal) dan wajib
    | bebas PII pasien.
    */
    'enabled' => filter_var(env('OPS_ALERTS_ENABLED', true), FILTER_VALIDATE_BOOLEAN),

    // Interval polling (detik) untuk bridge Windows Desktop Notification di browser admin.
    'desktop_polling_seconds' => max(15, (int) env('OPS_ALERTS_DESKTOP_POLL_SECONDS', 60)),

    // Jeda anti-spam (menit) untuk sidik jari alert yang sama.
    'cooldown_minutes' => [
        'doctor_sync' => max(5, (int) env('OPS_ALERTS_COOLDOWN_DOCTOR_SYNC_MINUTES', 30)),
        'poli_sync' => max(5, (int) env('OPS_ALERTS_COOLDOWN_POLI_SYNC_MINUTES', 60)),
        'poli_sync_unconfigured' => max(30, (int) env('OPS_ALERTS_COOLDOWN_POLI_SYNC_UNCONFIGURED_MINUTES', 360)),
        'failed_jobs' => max(5, (int) env('OPS_ALERTS_COOLDOWN_FAILED_JOBS_MINUTES', 30)),
        'stalled_queue' => max(5, (int) env('OPS_ALERTS_COOLDOWN_STALLED_QUEUE_MINUTES', 30)),
        'sla_approaching' => max(30, (int) env('OPS_ALERTS_COOLDOWN_SLA_APPROACHING_MINUTES', 240)),
        'sla_breached' => max(30, (int) env('OPS_ALERTS_COOLDOWN_SLA_BREACHED_MINUTES', 360)),
    ],

    // Prioritas keluhan pasien yang dipantau untuk eskalasi SLA proaktif.
    'sla_priorities' => ['critical', 'high'],

    // Retensi otomatis tabel notifications (hari) oleh jadwal mingguan.
    'prune_read_days' => max(7, (int) env('OPS_ALERTS_PRUNE_READ_DAYS', 30)),
    'prune_unread_days' => max(14, (int) env('OPS_ALERTS_PRUNE_UNREAD_DAYS', 90)),
];
