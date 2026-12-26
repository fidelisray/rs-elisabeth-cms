<?php

namespace App\Console\Commands;

use Aws\S3\Exception\S3Exception;
use Aws\S3\S3Client;
use Illuminate\Console\Command;
use Throwable;

/**
 * Artisan command untuk mengonfigurasi bucket MinIO publik & privat secara otomatis.
 *
 * Tugas utama:
 * 1. Bucket publik (s3): membuat bucket bila belum ada dan mengatur Bucket Policy
 *    "public-read" khusus pada daftar prefix folder modul konten publik (PUBLIC_MEDIA_PREFIXES).
 * 2. Bucket privat (s3_private): bila dipisahkan via MINIO_PRIVATE_BUCKET (mode 2 bucket),
 *    membuat bucket bila belum ada dan memastikan tidak ada anonymous Bucket Policy
 *    (deleteBucketPolicy, aman terhadap NoSuchBucketPolicy / 404). Bila masih berbagi
 *    bucket dengan s3 (mode fallback), policy publik bersama TIDAK pernah dihapus dan
 *    peringatan ditampilkan.
 *
 * Cara pakai:
 *   php artisan storage:setup-minio
 */
class SetupMinioStorageCommand extends Command
{
    /**
     * Daftar prefix direktori media publik yang diizinkan public-read pada bucket MinIO.
     * Direktori di luar daftar ini (misal: dynamic-forms/*) otomatis bersifat privat.
     *
     * @var list<string>
     */
    public const PUBLIC_MEDIA_PREFIXES = [
        'articles',
        'banners',
        'facility_services',
        'news',
        'online-libraries',
        'promotions',
        'room_facilities',
        'site-themes',
    ];

    /**
     * The name and signature of the console command.
     */
    protected $signature = 'storage:setup-minio';

    /**
     * The console command description.
     */
    protected $description = 'Membuat bucket MinIO publik & privat (jika belum ada) serta mengatur isolasi Bucket Policy.';

    /**
     * Susun dokumen Bucket Policy S3/MinIO yang membatasi akses baca anonim
     * hanya pada prefix folder modul konten publik.
     *
     * @return array<string, mixed>
     */
    public static function buildPublicReadPolicy(string $bucket): array
    {
        $trimmedBucket = trim($bucket);
        $resources = array_map(
            static fn (string $prefix): string => "arn:aws:s3:::{$trimmedBucket}/{$prefix}/*",
            self::PUBLIC_MEDIA_PREFIXES
        );

        return [
            'Version' => '2012-10-17',
            'Statement' => [
                [
                    'Sid' => 'PublicReadGetObjectForPublicModulesOnly',
                    'Effect' => 'Allow',
                    'Principal' => '*',
                    'Action' => 's3:GetObject',
                    'Resource' => $resources,
                ],
            ],
        ];
    }

    /**
     * Susun rencana konfigurasi efektif untuk bucket publik (s3) dan bucket privat (s3_private).
     *
     * @return array{
     *     public: array{disk: string, bucket: string, endpoint: string, region: string, key: string, secret: string, use_path_style: bool},
     *     private: array{disk: string, bucket: string, endpoint: string, region: string, key: string, secret: string, use_path_style: bool},
     *     is_isolated: bool,
     *     uses_separate_client: bool
     * }
     */
    public static function resolveBucketPlan(): array
    {
        $mediaDisk = (string) config('filesystems.media_disk', 's3');
        $privateDisk = (string) config('filesystems.dynamic_form_private_disk', 's3_private');

        $public = self::extractDiskConfig($mediaDisk);
        $private = self::extractDiskConfig($privateDisk);

        $isIsolated = $private['bucket'] !== ''
            && ($private['bucket'] !== $public['bucket']
                || ($private['endpoint'] !== '' && $private['endpoint'] !== $public['endpoint']));

        $usesSeparateClient = $private['endpoint'] !== $public['endpoint']
            || $private['region'] !== $public['region']
            || $private['key'] !== $public['key']
            || $private['secret'] !== $public['secret'];

        return [
            'public' => $public,
            'private' => $private,
            'is_isolated' => $isIsolated,
            'uses_separate_client' => $usesSeparateClient,
        ];
    }

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $plan = self::resolveBucketPlan();
        $public = $plan['public'];
        $private = $plan['private'];

        if ($public['bucket'] === '' || $public['endpoint'] === '' || $public['key'] === '' || $public['secret'] === '') {
            $this->error('Konfigurasi MinIO publik tidak lengkap. Pastikan MINIO_* sudah diatur di .env.');

            return Command::FAILURE;
        }

        $this->info("Menghubungkan ke MinIO publik: {$public['endpoint']}");
        $this->info("Bucket publik target ({$public['disk']}): {$public['bucket']}");

        $publicS3 = $this->createS3Client($public);

        // Tahap 1: Bucket publik (s3)
        try {
            if (! $publicS3->doesBucketExist($public['bucket'])) {
                $this->warn("Bucket publik '{$public['bucket']}' tidak ditemukan. Membuat bucket baru...");
                $publicS3->createBucket(['Bucket' => $public['bucket']]);
                $this->info("Bucket publik '{$public['bucket']}' berhasil dibuat.");
            } else {
                $this->info("Bucket publik '{$public['bucket']}' sudah ada.");
            }
        } catch (Throwable $e) {
            $this->error('Gagal memeriksa/membuat bucket publik: '.$e->getMessage());

            return Command::FAILURE;
        }

        $policyArray = self::buildPublicReadPolicy($public['bucket']);
        $publicReadPolicy = json_encode($policyArray, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        try {
            $publicS3->putBucketPolicy([
                'Bucket' => $public['bucket'],
                'Policy' => $publicReadPolicy,
            ]);

            $this->info('Bucket Policy publik berhasil diatur ke mode prefix-scoped public-read.');
            $this->info('  - Prefix publik (200 OK): '.implode(', ', array_map(static fn (string $p): string => "{$p}/*", self::PUBLIC_MEDIA_PREFIXES)));
            $this->info('  - Prefix luar whitelist (403 Anonim): dynamic-forms/* dan path lainnya');
        } catch (Throwable $e) {
            $this->error('Gagal mengatur Bucket Policy publik: '.$e->getMessage());

            return Command::FAILURE;
        }

        // Tahap 2: Bucket privat (s3_private)
        if (! $plan['is_isolated']) {
            $this->newLine();
            $this->warn("PERINGATAN: MINIO_PRIVATE_BUCKET belum dipisahkan dari MINIO_BUCKET (berbagi bucket '{$public['bucket']}').");
            $this->warn('Policy bucket bersama tidak dihapus agar media publik tetap aktif. Lampiran dynamic-forms/* sementara hanya mengandalkan proteksi prefix-scoped.');
            $this->warn('Rekomendasi produksi: isi MINIO_PRIVATE_BUCKET dengan bucket terpisah lalu jalankan kembali php artisan storage:setup-minio.');

            return Command::SUCCESS;
        }

        if ($private['bucket'] === '' || $private['endpoint'] === '' || $private['key'] === '' || $private['secret'] === '') {
            $this->error('Konfigurasi MinIO privat tidak lengkap. Pastikan MINIO_PRIVATE_* atau fallback MINIO_* sudah diatur di .env.');

            return Command::FAILURE;
        }

        $this->newLine();
        $this->info("Bucket privat target ({$private['disk']}): {$private['bucket']}");

        $privateS3 = $plan['uses_separate_client']
            ? $this->createS3Client($private)
            : $publicS3;

        try {
            if (! $privateS3->doesBucketExist($private['bucket'])) {
                $this->warn("Bucket privat '{$private['bucket']}' tidak ditemukan. Membuat bucket baru...");
                $privateS3->createBucket(['Bucket' => $private['bucket']]);
                $this->info("Bucket privat '{$private['bucket']}' berhasil dibuat.");
            } else {
                $this->info("Bucket privat '{$private['bucket']}' sudah ada.");
            }
        } catch (Throwable $e) {
            $this->error('Gagal memeriksa/membuat bucket privat: '.$e->getMessage());

            return Command::FAILURE;
        }

        try {
            $privateS3->deleteBucketPolicy([
                'Bucket' => $private['bucket'],
            ]);
            $this->info("Bucket Policy anonim pada bucket privat '{$private['bucket']}' berhasil dihapus (100% Private).");
        } catch (S3Exception $e) {
            if ($e->getAwsErrorCode() === 'NoSuchBucketPolicy' || $e->getStatusCode() === 404) {
                $this->info("Bucket privat '{$private['bucket']}' sudah tanpa policy anonim (100% Private).");
            } else {
                $this->error('Gagal mengunci bucket privat: '.$e->getMessage());

                return Command::FAILURE;
            }
        } catch (Throwable $e) {
            $this->error('Gagal mengunci bucket privat: '.$e->getMessage());

            return Command::FAILURE;
        }

        $this->newLine();
        $this->info('==========================================================');
        $this->info(' Setup MinIO 2 Bucket Terpisah selesai.');
        $this->info(" - Publik (8 prefix read-only) : {$public['bucket']}");
        $this->info(" - Privat (100% Private)       : {$private['bucket']}");
        $this->info('==========================================================');

        return Command::SUCCESS;
    }

    /**
     * @param  array{disk: string, bucket: string, endpoint: string, region: string, key: string, secret: string, use_path_style: bool}  $diskConfig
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
                'timeout' => 10,
            ],
            'credentials' => [
                'key' => $diskConfig['key'],
                'secret' => $diskConfig['secret'],
            ],
        ]);
    }

    /**
     * @return array{disk: string, bucket: string, endpoint: string, region: string, key: string, secret: string, use_path_style: bool}
     */
    private static function extractDiskConfig(string $disk): array
    {
        $cfg = (array) config("filesystems.disks.{$disk}", []);

        return [
            'disk' => $disk,
            'bucket' => trim((string) ($cfg['bucket'] ?? '')),
            'endpoint' => trim((string) ($cfg['endpoint'] ?? '')),
            'region' => trim((string) ($cfg['region'] ?? 'us-east-1')) ?: 'us-east-1',
            'key' => trim((string) ($cfg['key'] ?? '')),
            'secret' => trim((string) ($cfg['secret'] ?? '')),
            'use_path_style' => (bool) ($cfg['use_path_style_endpoint'] ?? true),
        ];
    }
}
