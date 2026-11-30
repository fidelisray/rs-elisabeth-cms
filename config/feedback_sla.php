<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Target Durasi SLA per Prioritas Keluhan (dalam jam)
    |--------------------------------------------------------------------------
    */
    'hours_by_priority' => [
        'critical' => (int) env('FEEDBACK_SLA_CRITICAL_HOURS', 24),
        'high' => (int) env('FEEDBACK_SLA_HIGH_HOURS', 48),
        'medium' => (int) env('FEEDBACK_SLA_MEDIUM_HOURS', 72),
        'low' => (int) env('FEEDBACK_SLA_LOW_HOURS', 168),
    ],

    /*
    |--------------------------------------------------------------------------
    | Ambang Peringatan "Mendekati SLA" per Prioritas (jam sebelum tenggat)
    |--------------------------------------------------------------------------
    */
    'approaching_hours_by_priority' => [
        'critical' => (int) env('FEEDBACK_SLA_CRITICAL_APPROACHING_HOURS', 6),
        'high' => (int) env('FEEDBACK_SLA_HIGH_APPROACHING_HOURS', 12),
        'medium' => (int) env('FEEDBACK_SLA_MEDIUM_APPROACHING_HOURS', 24),
        'low' => (int) env('FEEDBACK_SLA_LOW_APPROACHING_HOURS', 24),
    ],
];
