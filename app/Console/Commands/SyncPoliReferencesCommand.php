<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\PoliReferenceSyncService;
use Illuminate\Console\Command;
use InvalidArgumentException;
use JsonException;

class SyncPoliReferencesCommand extends Command
{
    protected $signature = 'poli:sync
        {--status : Tampilkan status koneksi, driver pdo_sqlsrv, dan ringkasan mirror referensi poli}
        {--import= : Impor berkas JSON snapshot referensi poli (format poli_references.json)}
        {--force : Lewati safety guard penurunan drastis poli bila perubahan di sumber atau berkas --import memang valid}';

    protected $description = 'Sinkronisasi read-only mirror referensi poliklinik RegOnline (dbo.ref_poli_online) ke database CMS';

    public function handle(PoliReferenceSyncService $syncService): int
    {
        if ($this->option('status')) {
            return $this->renderStatus($syncService);
        }

        $importPath = $this->option('import');
        if (is_string($importPath) && trim($importPath) !== '') {
            return $this->handleImport($syncService, trim($importPath));
        }

        $this->info('Memulai sinkronisasi referensi poliklinik dari sumber RegOnline...');
        $result = $syncService->syncFromSqlServer('console', force: (bool) $this->option('force'));

        if ($result['status'] !== 'success') {
            $this->error("Sinkronisasi berstatus {$result['status']}: ".($result['error_summary'] ?? 'Periksa konfigurasi sumber data.'));

            return self::FAILURE;
        }

        $this->info('Sinkronisasi referensi poliklinik selesai.');
        $this->table(
            ['Total', 'Aktif', 'Nonaktif', 'Baru', 'Diubah', 'Dihapus', 'Tetap', 'Webhook'],
            [[
                $result['total'],
                $result['active'],
                $result['inactive'],
                $result['created'],
                $result['updated'],
                $result['removed'],
                $result['unchanged'],
                $result['webhook_dispatched'] ? 'Dikirim' : 'Tidak ada diff',
            ]]
        );

        return self::SUCCESS;
    }

    private function renderStatus(PoliReferenceSyncService $syncService): int
    {
        $diagnostics = $syncService->getDiagnostics();

        $this->table(
            ['Parameter', 'Nilai'],
            [
                ['Sinkronisasi Aktif', $diagnostics['enabled'] ? 'Ya' : 'Tidak'],
                ['Koneksi', "{$diagnostics['connection']} ({$diagnostics['driver']})"],
                ['Konfigurasi Sumber', $diagnostics['configured'] ? 'Lengkap' : 'Belum lengkap'],
                ['Ekstensi pdo_sqlsrv', $diagnostics['pdo_sqlsrv_loaded'] ? 'Aktif' : 'Tidak aktif'],
                ['Total Poli (Mirror)', (string) $diagnostics['total_count']],
                ['Aktif / Nonaktif', "{$diagnostics['active_count']} aktif / {$diagnostics['inactive_count']} nonaktif"],
                ['Sinkronisasi Terakhir', $diagnostics['last_synced_at'] ?? '-'],
            ]
        );

        return self::SUCCESS;
    }

    private function handleImport(PoliReferenceSyncService $syncService, string $path): int
    {
        if (! is_file($path) || ! is_readable($path)) {
            $this->error("Berkas snapshot tidak ditemukan atau tidak dapat dibaca: {$path}");

            return self::FAILURE;
        }

        $raw = file_get_contents($path);
        if (! is_string($raw) || trim($raw) === '') {
            $this->error('Berkas snapshot kosong.');

            return self::FAILURE;
        }

        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            if (! is_array($decoded)) {
                $this->error('Format JSON snapshot harus berupa array atau objek dengan kunci "items".');

                return self::FAILURE;
            }

            $result = $syncService->importFromJson($decoded, 'manual_json_import', force: (bool) $this->option('force'));
        } catch (JsonException|InvalidArgumentException $e) {
            $this->error('Gagal mengimpor snapshot JSON: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info("Impor snapshot selesai: {$result['total']} poli ({$result['active']} aktif, {$result['inactive']} nonaktif).");
        $this->line("Perubahan: +{$result['created']} baru, {$result['updated']} diubah, {$result['removed']} dihapus, {$result['unchanged']} tetap.");

        return self::SUCCESS;
    }
}
