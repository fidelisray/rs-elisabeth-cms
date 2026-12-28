<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Penarikan data dokter dari SIMRS MedInfras, setiap hari pukul 04:00 WIB.
// Satu lock mencakup sinkronisasi dan warm-up; warm-up hanya setelah sync sukses.
Schedule::command('dokter:refresh')
    ->when(fn () => config('rsapi.enabled', true))
    ->cron('0 4 * * *')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping()
    ->onOneServer();

// Bersihkan unggahan sementara form dinamis yang kedaluwarsa setiap hari pukul 02:30 WIB.
Schedule::command('app:dynamic-forms:cleanup-uploads')
    ->dailyAt('02:30')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping()
    ->onOneServer();

// Invalidasi cache & kirim webhook tepat 1 kali saat Berita atau Artikel terjadwal memasuki waktu tayang WIB.
Schedule::command('app:content:publish-scheduled')
    ->everyMinute()
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping()
    ->onOneServer();

// Bersihkan catatan failed_jobs yang lebih lama dari 7 hari setiap Minggu pukul 03:00 WIB.
Schedule::command('queue:prune-failed --hours=168')
    ->weeklyOn(0, '03:00')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping()
    ->onOneServer();

// Periksa kesehatan antrean tertahan, failed_jobs baru, dan eskalasi SLA keluhan Kritis/Tinggi tiap 15 menit.
Schedule::command('app:ops:check-alerts')
    ->everyFifteenMinutes()
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping()
    ->onOneServer();

// Bersihkan riwayat notifikasi in-app lama setiap Minggu pukul 03:15 WIB.
Schedule::command('app:ops:prune-notifications')
    ->weeklyOn(0, '03:15')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping()
    ->onOneServer();

// Sinkronisasi read-only mirror referensi poliklinik RegOnline (dbo.ref_poli_online) setiap jam.
Schedule::command('poli:sync')
    ->when(function (): bool {
        if (! (bool) config('regonline.enabled', true)) {
            return false;
        }

        $connection = (string) config('regonline.db_connection', 'sqlsrv');
        $driver = (string) config("database.connections.{$connection}.driver", 'sqlsrv');
        $host = trim((string) config("database.connections.{$connection}.host", ''));
        $database = trim((string) config("database.connections.{$connection}.database", ''));

        return $driver === 'sqlite' ? $database !== '' : ($host !== '' && $database !== '');
    })
    ->hourly()
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping()
    ->onOneServer();
