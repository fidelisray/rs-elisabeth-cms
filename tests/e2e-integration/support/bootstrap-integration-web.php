<?php

declare(strict_types=1);

/**
 * Bootstrap database SQLite & cache terisolasi untuk rs-elisabeth-web
 * khusus Dual-Server Playwright Integration Testing.
 *
 * ATURAN KEAMANAN:
 * - Hanya berjalan saat APP_ENV=testing dan PLAYWRIGHT_INTEGRATION_BOOTSTRAP=1.
 * - Menolak keras menyentuh rs_elisabeth_web_db atau PostgreSQL.
 */

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;

$webDir = (string) (getenv('PLAYWRIGHT_INTEGRATION_WEB_DIR') ?: '');
$appEnv = (string) (getenv('APP_ENV') ?: '');
$bootstrapFlag = (string) (getenv('PLAYWRIGHT_INTEGRATION_BOOTSTRAP') ?: '');
$dbConnection = (string) (getenv('DB_CONNECTION') ?: '');
$dbDatabase = (string) (getenv('DB_DATABASE') ?: '');
$poliSnapshotPath = (string) (getenv('REGONLINE_POLI_SNAPSHOT_PATH') ?: '');

if ($webDir === '' || ! is_dir($webDir)) {
    fwrite(STDERR, "[Integration WEB Bootstrap] ABORTED: PLAYWRIGHT_INTEGRATION_WEB_DIR is missing.\n");
    exit(1);
}

if ($appEnv !== 'testing' || $bootstrapFlag !== '1') {
    fwrite(STDERR, "[Integration WEB Bootstrap] ABORTED: Requires APP_ENV=testing and PLAYWRIGHT_INTEGRATION_BOOTSTRAP=1.\n");
    exit(1);
}

if ($dbDatabase === '' || str_contains(strtolower($dbDatabase), 'rs_elisabeth_web_db') || $dbConnection !== 'sqlite') {
    fwrite(STDERR, "[Integration WEB Bootstrap] ABORTED: Refusing to touch non-isolated database ({$dbConnection}:{$dbDatabase}).\n");
    exit(1);
}

$dbDir = dirname($dbDatabase);
if (! is_dir($dbDir)) {
    mkdir($dbDir, 0775, true);
}
if (file_exists($dbDatabase)) {
    unlink($dbDatabase);
}
touch($dbDatabase);

// Tulis snapshot referensi poli aktif RegOnline agar slot jadwal bookable dapat diuji tanpa SQL Server.
if ($poliSnapshotPath !== '') {
    $snapDir = dirname($poliSnapshotPath);
    if (! is_dir($snapDir)) {
        mkdir($snapDir, 0775, true);
    }
    file_put_contents($poliSnapshotPath, json_encode([
        'updated_at' => gmdate('c'),
        'source' => 'playwright_integration_fixture',
        'items' => [
            ['code' => 'PL-01', 'name' => 'Klinik Penyakit Dalam', 'is_active' => true],
            ['code' => 'PL-02', 'name' => 'Klinik Jantung', 'is_active' => true],
        ],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
}

require $webDir.'/vendor/autoload.php';

/** @var Application $app */
$app = require $webDir.'/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

if ($app->environment() !== 'testing' || config('database.default') !== 'sqlite') {
    fwrite(STDERR, "[Integration WEB Bootstrap] ABORTED: Resolved Laravel env/connection mismatch.\n");
    exit(1);
}

if (Artisan::call('migrate:fresh', ['--force' => true]) !== 0) {
    fwrite(STDERR, Artisan::output());
    exit(1);
}

// Tanamkan data jadwal MedInfras deterministik ke cache SQLite terisolasi milik WEB
// agar /dokter berjalan tanpa akses SIMRS eksternal, sementara profil & status is_active
// tetap 100% ditarik live dari API CMS (http://127.0.0.1:8011/api/v1/cms/doctors).
$specialties = [
    (object) ['Code' => 'KSM-01', 'Name' => 'PENYAKIT DALAM'],
    (object) ['Code' => 'KSM-02', 'Name' => 'JANTUNG DAN PEMBULUH DARAH'],
];

$allDoctors = [
    [
        'ParamedicCode' => 'INT-DOC-001',
        'ParamedicName' => 'dr. Maria Elisabeth Integrasi, Sp.PD',
        'SpecialityCode' => 'KSM-01',
        'SpecialtyName' => 'Penyakit Dalam',
        'ServiceUnitCode' => 'PL-01',
        'ServiceUnitName' => 'Klinik Penyakit Dalam',
        'DayNumber' => 1,
        'ListTimeSchedule' => [
            ['StartTime' => '08:00', 'EndTime' => '11:00', 'Session' => 1],
        ],
    ],
    [
        'ParamedicCode' => 'INT-DOC-001',
        'ParamedicName' => 'dr. Maria Elisabeth Integrasi, Sp.PD',
        'SpecialityCode' => 'KSM-01',
        'SpecialtyName' => 'Penyakit Dalam',
        'ServiceUnitCode' => 'PL-01',
        'ServiceUnitName' => 'Klinik Penyakit Dalam',
        'DayNumber' => 3,
        'ListTimeSchedule' => [
            ['StartTime' => '14:00', 'EndTime' => '17:00', 'Session' => 1],
        ],
    ],
    [
        'ParamedicCode' => 'INT-DOC-002',
        'ParamedicName' => 'dr. Yosef Pratama Integrasi, Sp.JP',
        'SpecialityCode' => 'KSM-02',
        'SpecialtyName' => 'Jantung dan Pembuluh Darah',
        'ServiceUnitCode' => 'PL-02',
        'ServiceUnitName' => 'Klinik Jantung',
        'DayNumber' => 2,
        'ListTimeSchedule' => [
            ['StartTime' => '09:00', 'EndTime' => '12:00', 'Session' => 1],
        ],
    ],
    [
        'ParamedicCode' => 'INT-DOC-OFF',
        'ParamedicName' => 'dr. Nonaktif Integrasi, Sp.PD',
        'SpecialityCode' => 'KSM-01',
        'SpecialtyName' => 'Penyakit Dalam',
        'ServiceUnitCode' => 'PL-01',
        'ServiceUnitName' => 'Klinik Penyakit Dalam',
        'DayNumber' => 4,
        'ListTimeSchedule' => [
            ['StartTime' => '08:00', 'EndTime' => '10:00', 'Session' => 1],
        ],
    ],
];

Cache::put('specialty_list_', $specialties, now()->addHours(12));
Cache::forever('specialty_list_fallback', $specialties);
Cache::put('all_doctors_list', $allDoctors, now()->addHours(12));

echo "[Integration WEB Bootstrap] Isolated WEB SQLite database & deterministic doctor schedule cache initialized.\n";
