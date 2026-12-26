<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Aws\S3\S3Client;
use Illuminate\Console\Command;
use Throwable;

/**
 * Artisan command non-destruktif untuk menyalin objek antar bucket MinIO (server-side copy).
 *
 * Dirancang untuk mempermudah cutover dari bucket staging (-staging) ke bucket final
 * langsung dari container aplikasi tanpa perlu memasang binary mc di server produksi.
 */
class CopyMinioBucketCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'storage:copy-minio-bucket
        {source : Nama bucket sumber (mis. rs-web-cms-media-bucket-staging)}
        {target : Nama bucket tujuan (mis. rs-web-cms-media-bucket)}
        {--disk=s3 : Disk konfigurasi MinIO yang digunakan (s3 atau s3_private)}
        {--exclude=livewire-tmp,demo-presentation : Daftar prefix top-level dipisah koma yang dilewati}
        {--overwrite : Timpa objek yang sudah ada di bucket tujuan}
        {--dry-run : Simulasi tanpa menyalin objek ke bucket tujuan}';

    /**
     * The console command description.
     */
    protected $description = 'Menyalin objek antar bucket MinIO secara server-side dan non-destruktif (mendukung --dry-run).';

    /**
     * Encode nilai header S3 CopySource per segmen path agar spasi dan karakter khusus tetap valid.
     */
    public static function encodeCopySource(string $bucket, string $key): string
    {
        $segments = array_map(
            static fn (string $segment): string => rawurlencode($segment),
            explode('/', ltrim($key, '/'))
        );

        return rawurlencode($bucket).'/'.implode('/', $segments);
    }

    /**
     * @return list<string>
     */
    public static function parseExcludedPrefixes(string $raw): array
    {
        $prefixes = [];

        foreach (explode(',', $raw) as $part) {
            $normalized = trim($part, " \t\n\r\0\x0B/");
            if ($normalized !== '') {
                $prefixes[] = $normalized;
            }
        }

        return array_values(array_unique($prefixes));
    }

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $source = trim((string) $this->argument('source'));
        $target = trim((string) $this->argument('target'));
        $disk = trim((string) $this->option('disk'));
        $overwrite = (bool) $this->option('overwrite');
        $dryRun = (bool) $this->option('dry-run');
        $excludedPrefixes = self::parseExcludedPrefixes((string) $this->option('exclude'));

        if ($source === '' || $target === '') {
            $this->error('Nama bucket sumber dan tujuan wajib diisi.');

            return Command::FAILURE;
        }

        if ($source === $target) {
            $this->error('Bucket sumber dan bucket tujuan tidak boleh sama.');

            return Command::FAILURE;
        }

        $diskConfig = (array) config("filesystems.disks.{$disk}", []);
        if (($diskConfig['driver'] ?? null) !== 's3') {
            $this->error("Disk '{$disk}' tidak valid atau bukan disk S3/MinIO.");

            return Command::FAILURE;
        }

        $endpoint = trim((string) ($diskConfig['endpoint'] ?? ''));
        $region = trim((string) ($diskConfig['region'] ?? 'us-east-1')) ?: 'us-east-1';
        $key = trim((string) ($diskConfig['key'] ?? ''));
        $secret = trim((string) ($diskConfig['secret'] ?? ''));
        $usePathStyle = (bool) ($diskConfig['use_path_style_endpoint'] ?? true);

        if ($endpoint === '' || $key === '' || $secret === '') {
            $this->error("Konfigurasi kredensial/endpoint untuk disk '{$disk}' tidak lengkap.");

            return Command::FAILURE;
        }

        $s3 = $this->createS3Client([
            'endpoint' => $endpoint,
            'region' => $region,
            'key' => $key,
            'secret' => $secret,
            'use_path_style' => $usePathStyle,
        ]);

        try {
            if (! $s3->doesBucketExist($source)) {
                $this->error("Bucket sumber '{$source}' tidak ditemukan.");

                return Command::FAILURE;
            }

            if (! $s3->doesBucketExist($target)) {
                $this->error("Bucket tujuan '{$target}' tidak ditemukan. Jalankan php artisan storage:setup-minio terlebih dahulu.");

                return Command::FAILURE;
            }
        } catch (Throwable $e) {
            $this->error('Gagal memeriksa bucket MinIO: '.$e->getMessage());

            return Command::FAILURE;
        }

        $existingTargetKeys = [];
        if (! $overwrite) {
            try {
                $targetPaginator = $s3->getPaginator('ListObjectsV2', ['Bucket' => $target]);
                foreach ($targetPaginator as $page) {
                    foreach ((array) ($page['Contents'] ?? []) as $object) {
                        $existingKey = (string) ($object['Key'] ?? '');
                        if ($existingKey !== '') {
                            $existingTargetKeys[$existingKey] = true;
                        }
                    }
                }
            } catch (Throwable $e) {
                $this->error("Gagal membaca daftar objek pada bucket tujuan '{$target}': ".$e->getMessage());

                return Command::FAILURE;
            }
        }

        $scanned = 0;
        $copied = 0;
        $wouldCopy = 0;
        $skippedExisting = 0;
        $skippedExcluded = 0;
        $failed = 0;

        try {
            $sourcePaginator = $s3->getPaginator('ListObjectsV2', ['Bucket' => $source]);
            foreach ($sourcePaginator as $page) {
                foreach ((array) ($page['Contents'] ?? []) as $object) {
                    $objectKey = (string) ($object['Key'] ?? '');
                    if ($objectKey === '') {
                        continue;
                    }

                    $scanned++;

                    if ($this->isExcludedKey($objectKey, $excludedPrefixes)) {
                        $skippedExcluded++;

                        continue;
                    }

                    if (! $overwrite && isset($existingTargetKeys[$objectKey])) {
                        $skippedExisting++;

                        continue;
                    }

                    if ($dryRun) {
                        $wouldCopy++;
                        $this->line("[DRY-RUN] Akan menyalin: {$objectKey}");

                        continue;
                    }

                    try {
                        $s3->copyObject([
                            'Bucket' => $target,
                            'Key' => $objectKey,
                            'CopySource' => self::encodeCopySource($source, $objectKey),
                        ]);
                        $copied++;
                    } catch (Throwable $e) {
                        $failed++;
                        $this->error("Gagal menyalin '{$objectKey}': ".$e->getMessage());
                    }
                }
            }
        } catch (Throwable $e) {
            $this->error("Gagal membaca daftar objek pada bucket sumber '{$source}': ".$e->getMessage());

            return Command::FAILURE;
        }

        $modeLabel = $dryRun ? 'DRY-RUN' : 'SALIN SELESAI';
        $this->info("[{$modeLabel}] {$source} -> {$target} (disk: {$disk})");
        $this->line("  - Dipindai (scanned)       : {$scanned}");
        if ($dryRun) {
            $this->line("  - Akan disalin (would_copy): {$wouldCopy}");
        } else {
            $this->line("  - Tersalin (copied)        : {$copied}");
        }
        $this->line("  - Dilewati (sudah ada)     : {$skippedExisting}");
        $this->line("  - Dilewati (excluded)      : {$skippedExcluded}");
        $this->line("  - Gagal (failed)           : {$failed}");

        return $failed > 0 ? Command::FAILURE : Command::SUCCESS;
    }

    /**
     * @param  array{endpoint: string, region: string, key: string, secret: string, use_path_style: bool}  $diskConfig
     */
    protected function createS3Client(array $diskConfig): S3Client
    {
        return new S3Client([
            'version' => 'latest',
            'region' => $diskConfig['region'],
            'endpoint' => $diskConfig['endpoint'],
            'use_path_style_endpoint' => $diskConfig['use_path_style'],
            'retries' => 1,
            'http' => [
                'connect_timeout' => 5,
                'timeout' => 30,
            ],
            'credentials' => [
                'key' => $diskConfig['key'],
                'secret' => $diskConfig['secret'],
            ],
        ]);
    }

    /**
     * @param  list<string>  $excludedPrefixes
     */
    private function isExcludedKey(string $objectKey, array $excludedPrefixes): bool
    {
        if ($excludedPrefixes === []) {
            return false;
        }

        $normalizedKey = ltrim($objectKey, '/');

        foreach ($excludedPrefixes as $prefix) {
            if ($normalizedKey === $prefix || str_starts_with($normalizedKey, $prefix.'/')) {
                return true;
            }
        }

        return false;
    }
}
