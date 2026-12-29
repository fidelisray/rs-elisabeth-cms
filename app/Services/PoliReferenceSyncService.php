<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLog;
use App\Models\PoliReference;
use App\Support\ApiCacheInvalidator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

/**
 * Layanan sinkronisasi read-only mirror referensi poliklinik RegOnline (dbo.ref_poli_online)
 * dari SQL Server internal RS ke tabel PostgreSQL regonline_poli_references.
 */
class PoliReferenceSyncService
{
    private const SOURCE_MANUAL_JSON = 'manual_json_import';

    /**
     * Tarik data terbaru dari SQL Server dbo.ref_poli_online secara read-only.
     *
     * @return array{
     *     status: string,
     *     source: string,
     *     total: int,
     *     active: int,
     *     inactive: int,
     *     created: int,
     *     updated: int,
     *     removed: int,
     *     unchanged: int,
     *     webhook_dispatched: bool,
     *     error_summary: ?string
     * }
     */
    public function syncFromSqlServer(string $trigger = 'schedule', bool $force = false): array
    {
        $sourceTable = (string) config('regonline.source_table', 'dbo.ref_poli_online');

        if (! (bool) config('regonline.enabled', true)) {
            $result = $this->emptyResult('disabled', $sourceTable);
            IntegrationTelemetryService::recordPoliSyncResult($result);

            return $result;
        }

        $connection = (string) config('regonline.db_connection', 'sqlsrv');
        $driver = (string) config("database.connections.{$connection}.driver", 'sqlsrv');
        $host = trim((string) config("database.connections.{$connection}.host", ''));
        $database = trim((string) config("database.connections.{$connection}.database", ''));

        if ($driver === 'sqlsrv' && ($host === '' || $database === '')) {
            $result = $this->emptyResult('unconfigured', $sourceTable, 'Konfigurasi koneksi SQL Server belum lengkap.');
            IntegrationTelemetryService::recordPoliSyncResult($result);
            $this->dispatchFailureAlert($result);

            return $result;
        }

        if ($driver === 'sqlite' && $database === '') {
            $result = $this->emptyResult('unconfigured', $sourceTable, 'Konfigurasi database sumber belum lengkap.');
            IntegrationTelemetryService::recordPoliSyncResult($result);
            $this->dispatchFailureAlert($result);

            return $result;
        }

        if ($driver === 'sqlsrv' && ! extension_loaded('pdo_sqlsrv')) {
            $result = $this->emptyResult('failed', $sourceTable, 'Ekstensi PHP pdo_sqlsrv belum aktif pada server CMS.');
            Log::error('PoliReferenceSyncService: Ekstensi pdo_sqlsrv tidak tersedia.');
            IntegrationTelemetryService::recordPoliSyncResult($result);
            $this->dispatchFailureAlert($result);

            return $result;
        }

        try {
            // Query SELECT murni (read-only) agar tidak pernah memodifikasi tabel sumber RegOnline.
            $rawRows = DB::connection($connection)
                ->table($sourceTable)
                ->select(['kode_poli', 'nama_poli', 'isActive'])
                ->orderBy('nama_poli')
                ->orderBy('kode_poli')
                ->get()
                ->all();
        } catch (Throwable $e) {
            $summary = IntegrationTelemetryService::sanitizeMessage($e->getMessage());
            $result = $this->emptyResult('failed', $sourceTable, $summary);

            Log::error('PoliReferenceSyncService: Gagal membaca sumber referensi poli.', [
                'connection' => $connection,
                'exception_type' => get_class($e),
                'error' => $summary,
            ]);

            IntegrationTelemetryService::recordPoliSyncResult($result);
            $this->dispatchFailureAlert($result);

            return $result;
        }

        $items = $this->normalizeItems($rawRows);

        if ($items === []) {
            $result = $this->emptyResult(
                'failed',
                $sourceTable,
                'Sumber mengembalikan 0 baris poliklinik valid. Mirror eksisting dipertahankan.'
            );

            Log::warning('PoliReferenceSyncService: Safety guard aktif (0 baris valid); mirror tidak diubah.');
            IntegrationTelemetryService::recordPoliSyncResult($result);
            $this->dispatchFailureAlert($result);

            return $result;
        }

        $guardReason = $force ? null : $this->dropGuardReason($items);

        if ($guardReason !== null) {
            $result = $this->emptyResult(
                'failed',
                $sourceTable,
                __('Safety guard aktif: :reason Data sebelumnya dipertahankan; jalankan poli:sync --force jika perubahan memang valid.', ['reason' => $guardReason])
            );

            Log::warning('PoliReferenceSyncService: Safety guard penurunan drastis aktif; mirror tidak diubah.', ['reason' => $guardReason]);
            IntegrationTelemetryService::recordPoliSyncResult($result);
            $this->dispatchFailureAlert($result);

            return $result;
        }

        $result = $this->reconcileItems($items, $sourceTable);
        IntegrationTelemetryService::recordPoliSyncResult($result);

        $hasDiff = ($result['created'] + $result['updated'] + $result['removed']) > 0;
        if ($trigger === 'manual' || $hasDiff || $force) {
            AuditLog::record('poli_references.synced', null, [
                'trigger' => $trigger,
                'forced' => $force,
                'source' => $sourceTable,
                'total' => $result['total'],
                'active' => $result['active'],
                'created' => $result['created'],
                'updated' => $result['updated'],
                'removed' => $result['removed'],
                'unchanged' => $result['unchanged'],
                'webhook_dispatched' => $result['webhook_dispatched'],
            ]);
        }

        return $result;
    }

    /**
     * Impor snapshot JSON referensi poliklinik (format { "items": [...] } atau array langsung).
     * Berkas yang menghilangkan sebagian besar poli ditolak seperti pada sinkronisasi, kecuali $force bernilai true.
     *
     * @param  array<int|string, mixed>  $rawPayload
     * @return array{
     *     status: string,
     *     source: string,
     *     total: int,
     *     active: int,
     *     inactive: int,
     *     created: int,
     *     updated: int,
     *     removed: int,
     *     unchanged: int,
     *     webhook_dispatched: bool,
     *     error_summary: ?string
     * }
     */
    public function importFromJson(array $rawPayload, string $source = self::SOURCE_MANUAL_JSON, bool $force = false): array
    {
        $rawItems = isset($rawPayload['items']) && is_array($rawPayload['items'])
            ? $rawPayload['items']
            : (array_is_list($rawPayload) ? $rawPayload : null);

        if (! is_array($rawItems)) {
            throw new InvalidArgumentException(__('Format JSON snapshot harus berupa daftar poliklinik atau objek dengan kunci "items".'));
        }

        $items = $this->normalizeItems($rawItems);
        if ($items === []) {
            throw new InvalidArgumentException(__('Berkas snapshot tidak memuat data poliklinik yang valid.'));
        }

        $guardReason = $force ? null : $this->dropGuardReason($items);
        if ($guardReason !== null) {
            Log::warning('PoliReferenceSyncService: Safety guard menolak impor snapshot; mirror tidak diubah.', ['reason' => $guardReason]);

            throw new InvalidArgumentException(__('Safety guard aktif: :reason Data sebelumnya dipertahankan; ulangi impor dengan opsi paksa jika berkas memang benar.', ['reason' => $guardReason]));
        }

        $safeSource = mb_substr(trim($source) !== '' ? trim($source) : self::SOURCE_MANUAL_JSON, 0, 64);
        $result = $this->reconcileItems($items, $safeSource);
        IntegrationTelemetryService::recordPoliSyncResult($result);

        AuditLog::record('poli_references.imported_json', null, [
            'forced' => $force,
            'source' => $safeSource,
            'total' => $result['total'],
            'active' => $result['active'],
            'created' => $result['created'],
            'updated' => $result['updated'],
            'removed' => $result['removed'],
            'unchanged' => $result['unchanged'],
            'webhook_dispatched' => $result['webhook_dispatched'],
        ]);

        return $result;
    }

    /**
     * Ringkasan diagnostik non-sensitif (tanpa host, nama DB, maupun kredensial).
     *
     * @return array{
     *     enabled: bool,
     *     connection: string,
     *     driver: string,
     *     configured: bool,
     *     pdo_sqlsrv_loaded: bool,
     *     total_count: int,
     *     active_count: int,
     *     inactive_count: int,
     *     last_synced_at: ?string
     * }
     */
    public function getDiagnostics(): array
    {
        $connection = (string) config('regonline.db_connection', 'sqlsrv');
        $driver = (string) config("database.connections.{$connection}.driver", 'sqlsrv');
        $host = trim((string) config("database.connections.{$connection}.host", ''));
        $database = trim((string) config("database.connections.{$connection}.database", ''));

        $configured = $driver === 'sqlite'
            ? $database !== ''
            : ($host !== '' && $database !== '');

        $total = PoliReference::query()->count();
        $active = PoliReference::query()->active()->count();
        $lastSyncedAt = PoliReference::query()->max('synced_at');

        return [
            'enabled' => (bool) config('regonline.enabled', true),
            'connection' => $connection,
            'driver' => $driver,
            'configured' => $configured,
            'pdo_sqlsrv_loaded' => extension_loaded('pdo_sqlsrv'),
            'total_count' => $total,
            'active_count' => $active,
            'inactive_count' => max(0, $total - $active),
            'last_synced_at' => is_string($lastSyncedAt) && trim($lastSyncedAt) !== ''
                ? Carbon::parse($lastSyncedAt)->timezone((string) config('app.timezone', 'Asia/Jakarta'))->toIso8601String()
                : null,
        ];
    }

    /**
     * Alasan data baru tidak wajar untuk menggantikan mirror, atau null bila aman.
     * Kode aktif dibandingkan satu per satu agar status yang salah baca dan kode yang berganti ikut tertahan
     * walaupun jumlah barisnya tetap.
     *
     * @param  list<array{code: string, name: string, is_active: bool}>  $items
     */
    private function dropGuardReason(array $items): ?string
    {
        $existing = PoliReference::query()->pluck('is_active', 'code');
        if ($existing->count() < max(1, (int) config('regonline.drop_guard_min_existing', 10))) {
            return null;
        }

        $maxDropPercent = max(1, min(99, (int) config('regonline.drop_guard_max_drop_percent', 50)));

        $dropPercent = (($existing->count() - count($items)) / $existing->count()) * 100;
        if ($dropPercent >= $maxDropPercent) {
            return __('jumlah poli turun drastis dari :existing menjadi :incoming (:percent%, batas :limit%).', [
                'existing' => $existing->count(),
                'incoming' => count($items),
                'percent' => number_format($dropPercent, 1),
                'limit' => $maxDropPercent,
            ]);
        }

        $activeCodes = $existing->filter()->keys()->map(static fn (int|string $code): string => (string) $code);
        if ($activeCodes->isEmpty()) {
            return null;
        }

        $incomingActiveCodes = array_column(array_filter($items, static fn (array $item): bool => $item['is_active']), 'code');
        $lostCount = $activeCodes->diff($incomingActiveCodes)->count();
        $lostPercent = ($lostCount / $activeCodes->count()) * 100;

        if ($lostPercent < $maxDropPercent) {
            return null;
        }

        return __(':lost dari :active poli aktif tidak lagi aktif di data baru (:percent%, batas :limit%).', [
            'lost' => $lostCount,
            'active' => $activeCodes->count(),
            'percent' => number_format($lostPercent, 1),
            'limit' => $maxDropPercent,
        ]);
    }

    /**
     * @param  array<int, array{code: string, name: string, is_active: bool}>  $items
     * @return array{
     *     status: string,
     *     source: string,
     *     total: int,
     *     active: int,
     *     inactive: int,
     *     created: int,
     *     updated: int,
     *     removed: int,
     *     unchanged: int,
     *     webhook_dispatched: bool,
     *     error_summary: ?string
     * }
     */
    private function reconcileItems(array $items, string $source): array
    {
        $now = now((string) config('app.timezone', 'Asia/Jakarta'));
        $created = 0;
        $updated = 0;
        $removed = 0;
        $unchanged = 0;

        DB::transaction(function () use ($items, $source, $now, &$created, &$updated, &$removed, &$unchanged): void {
            $existingByCode = PoliReference::query()->get()->keyBy('code');
            $incomingCodes = [];

            foreach ($items as $item) {
                $code = $item['code'];
                $incomingCodes[] = $code;

                /** @var PoliReference|null $existing */
                $existing = $existingByCode->get($code);

                if ($existing === null) {
                    PoliReference::query()->create([
                        'code' => $code,
                        'name' => $item['name'],
                        'is_active' => $item['is_active'],
                        'source' => $source,
                        'synced_at' => $now,
                    ]);
                    $created++;

                    continue;
                }

                $changed = $existing->name !== $item['name']
                    || (bool) $existing->is_active !== $item['is_active']
                    || $existing->source !== $source;

                if ($changed) {
                    $existing->update([
                        'name' => $item['name'],
                        'is_active' => $item['is_active'],
                        'source' => $source,
                        'synced_at' => $now,
                    ]);
                    $updated++;
                } else {
                    $existing->timestamps = false;
                    $existing->forceFill(['synced_at' => $now])->save();
                    $unchanged++;
                }
            }

            $codesToRemove = $existingByCode->keys()->diff($incomingCodes)->values()->all();
            if ($codesToRemove !== []) {
                $removed = PoliReference::query()->whereIn('code', $codesToRemove)->delete();
            }
        });

        $webhookDispatched = false;
        if (($created + $updated + $removed) > 0) {
            ApiCacheInvalidator::forModule('poli_references');
            $webhookDispatched = true;
        } elseif ($unchanged > 0) {
            // Segarkan cache API lokal CMS agar meta.synced_at terbaru langsung terbaca tanpa memicu webhook ke website.
            ApiCacheInvalidator::forgetForModule('poli_references');
        }

        $activeCount = count(array_filter($items, static fn (array $item): bool => $item['is_active']));
        $totalCount = count($items);

        return [
            'status' => 'success',
            'source' => $source,
            'total' => $totalCount,
            'active' => $activeCount,
            'inactive' => max(0, $totalCount - $activeCount),
            'created' => $created,
            'updated' => $updated,
            'removed' => $removed,
            'unchanged' => $unchanged,
            'webhook_dispatched' => $webhookDispatched,
            'error_summary' => null,
        ];
    }

    /**
     * @param  array<int, mixed>  $rawItems
     * @return list<array{code: string, name: string, is_active: bool}>
     */
    private function normalizeItems(array $rawItems): array
    {
        $normalized = [];
        $seen = [];

        foreach ($rawItems as $entry) {
            if (is_object($entry)) {
                $entry = (array) $entry;
            }

            if (! is_array($entry)) {
                continue;
            }

            $code = trim((string) ($entry['code'] ?? $entry['kode_poli'] ?? ''));
            $name = trim((string) ($entry['name'] ?? $entry['nama_poli'] ?? ''));

            if ($code === '' || $name === '' || mb_strlen($code) > 50 || isset($seen[$code])) {
                continue;
            }

            $seen[$code] = true;
            $rawActive = $entry['is_active'] ?? $entry['isActive'] ?? false;
            $isActive = is_bool($rawActive)
                ? $rawActive
                : in_array(strtolower(trim((string) $rawActive)), ['y', '1', 'true'], true);

            $normalized[] = [
                'code' => $code,
                'name' => mb_substr($name, 0, 255),
                'is_active' => $isActive,
            ];
        }

        usort($normalized, static function (array $a, array $b): int {
            $byName = strcmp($a['name'], $b['name']);

            return $byName !== 0 ? $byName : strcmp($a['code'], $b['code']);
        });

        return $normalized;
    }

    /**
     * @return array{
     *     status: string,
     *     source: string,
     *     total: int,
     *     active: int,
     *     inactive: int,
     *     created: int,
     *     updated: int,
     *     removed: int,
     *     unchanged: int,
     *     webhook_dispatched: bool,
     *     error_summary: ?string
     * }
     */
    private function emptyResult(string $status, string $source, ?string $errorSummary = null): array
    {
        return [
            'status' => $status,
            'source' => $source,
            'total' => 0,
            'active' => 0,
            'inactive' => 0,
            'created' => 0,
            'updated' => 0,
            'removed' => 0,
            'unchanged' => 0,
            'webhook_dispatched' => false,
            'error_summary' => $errorSummary,
        ];
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function dispatchFailureAlert(array $result): void
    {
        try {
            app(OperationalAlertService::class)->notifyPoliSyncIssue($result);
        } catch (Throwable) {
            // Jangan gagalkan alur sinkronisasi bila pengiriman notifikasi bermasalah.
        }
    }
}
