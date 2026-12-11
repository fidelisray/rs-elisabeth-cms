<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Database\Seeders\CmsContentDemoSeeder;
use Illuminate\Console\Command;
use RuntimeException;

class SeedCmsContentDemoCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'demo:cms-content-seed
                            {--allow-production : Izinkan eksekusi pada APP_ENV=production (khusus server pre-production presentasi)}
                            {--refresh : Bersihkan (soft-delete) konten demo CMS lama lalu isi ulang data segar hingga hari ini}
                            {--no-webhook : Lewati pengiriman webhook pembatalan cache ke Web Frontend (mode offline)}';

    /**
     * @var string
     */
    protected $description = 'Mengisi data simulasi presentasi manajemen untuk 8 modul konten CMS (Banner, Artikel, Berita, Promo, Fasilitas, Kamar Rawat Inap, Perpustakaan Online PDF, & Dynamic Forms) secara idempoten.';

    public function handle(): int
    {
        $allowProduction = (bool) $this->option('allow-production');
        $refresh = (bool) $this->option('refresh');
        $dispatchWebhook = ! (bool) $this->option('no-webhook');

        try {
            CmsContentDemoSeeder::assertSafeEnvironment($allowProduction);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($refresh) {
            $cleared = CmsContentDemoSeeder::clearDemoData(
                allowProduction: $allowProduction,
                purgeMedia: false,
                dispatchWebhook: false,
            );
            $totalCleared = array_sum($cleared['deleted']);
            $this->warn("Mode --refresh: {$totalCleared} baris konten demo CMS lama telah dibersihkan (soft-delete) sebelum pengisian ulang.");
        }

        $result = CmsContentDemoSeeder::seedDemoData(
            allowProduction: $allowProduction,
            dispatchWebhook: $dispatchWebhook,
        );

        $this->info('Data simulasi konten CMS untuk presentasi Manajemen siap digunakan.');
        $this->table(
            ['Modul CMS', 'Diisi / Dipulihkan', 'Total Demo Aktif', 'Status'],
            [
                [
                    'Banner Promotions',
                    $result['created']['banner_promotions'],
                    $result['active']['banner_promotions'],
                    $result['skipped']['banner_promotions'] ? 'Sudah ada (dilewati)' : 'Berhasil diisi',
                ],
                [
                    'Articles (6 Live, 1 Terjadwal, 1 Draf)',
                    $result['created']['articles'],
                    $result['active']['articles'],
                    $result['skipped']['articles'] ? 'Sudah ada (dilewati)' : 'Berhasil diisi',
                ],
                [
                    'News (6 Live, 1 Terjadwal, 1 Draf)',
                    $result['created']['news'],
                    $result['active']['news'],
                    $result['skipped']['news'] ? 'Sudah ada (dilewati)' : 'Berhasil diisi',
                ],
                [
                    'Promotions (5 Aktif, 1 Akan Datang, 1 Draf)',
                    $result['created']['promotions'],
                    $result['active']['promotions'],
                    $result['skipped']['promotions'] ? 'Sudah ada (dilewati)' : 'Berhasil diisi',
                ],
                [
                    'Facility Services',
                    $result['created']['facility_services'],
                    $result['active']['facility_services'],
                    $result['skipped']['facility_services'] ? 'Sudah ada (dilewati)' : 'Berhasil diisi',
                ],
                [
                    'Inpatient Rooms (RoomFacility)',
                    $result['created']['room_facilities'],
                    $result['active']['room_facilities'],
                    $result['skipped']['room_facilities'] ? 'Sudah ada (dilewati)' : 'Berhasil diisi',
                ],
                [
                    'Online Library (PDF Asli DomPDF)',
                    $result['created']['online_libraries'],
                    $result['active']['online_libraries'],
                    $result['skipped']['online_libraries'] ? 'Sudah ada (dilewati)' : 'Berhasil diisi',
                ],
                [
                    'Dynamic Forms (Questionnaire + Feedback)',
                    $result['created']['dynamic_forms'],
                    $result['active']['dynamic_forms'],
                    $result['skipped']['dynamic_forms'] ? 'Sudah ada (dilewati)' : 'Berhasil diisi',
                ],
                [
                    'Dynamic Form Submissions (Terindeks)',
                    $result['created']['dynamic_form_submissions'],
                    $result['active']['dynamic_form_submissions'],
                    $result['skipped']['dynamic_forms'] ? 'Sudah ada (dilewati)' : 'Berhasil diisi',
                ],
            ],
        );

        $webhookStatus = $result['webhook']['status'];
        if ($webhookStatus === 'failed') {
            $this->warn('Webhook: '.$result['webhook']['message']);
        } else {
            $this->line('Webhook: '.$result['webhook']['message']);
        }

        $clearCmd = 'php artisan demo:cms-content-clear'.($allowProduction ? ' --allow-production' : '');
        $this->line("Untuk membersihkan konten demo CMS pasca-presentasi, jalankan: {$clearCmd} (tambahkan --purge-media bila ingin menghapus aset {modul}/demo-presentation/* dari media disk).");

        return self::SUCCESS;
    }
}
