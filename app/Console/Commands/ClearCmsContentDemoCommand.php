<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Database\Seeders\CmsContentDemoSeeder;
use Illuminate\Console\Command;
use RuntimeException;

class ClearCmsContentDemoCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'demo:cms-content-clear
                            {--allow-production : Izinkan eksekusi pada APP_ENV=production (khusus server pre-production presentasi)}
                            {--purge-media : Hapus seluruh objek media demo pada sub-prefix {modul}/demo-presentation/* (serta sisa prefix lama demo-presentation/*) di MEDIA_DISK}
                            {--no-webhook : Lewati pengiriman webhook pembatalan cache ke Web Frontend (mode offline)}';

    /**
     * @var string
     */
    protected $description = 'Membersihkan (soft-delete) khusus data simulasi 8 modul konten CMS tanpa menyentuh konten asli dan tetap mematuhi HardDeleteGuard.';

    public function handle(): int
    {
        $allowProduction = (bool) $this->option('allow-production');
        $purgeMedia = (bool) $this->option('purge-media');
        $dispatchWebhook = ! (bool) $this->option('no-webhook');

        try {
            CmsContentDemoSeeder::assertSafeEnvironment($allowProduction);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $result = CmsContentDemoSeeder::clearDemoData(
            allowProduction: $allowProduction,
            purgeMedia: $purgeMedia,
            dispatchWebhook: $dispatchWebhook,
        );

        $deleted = $result['deleted'];
        $total = array_sum($deleted);

        $this->table(
            ['Modul CMS', 'Data Demo Dibersihkan (Soft-Delete)'],
            [
                ['Banner Promotions', $deleted['banner_promotions']],
                ['Articles', $deleted['articles']],
                ['News', $deleted['news']],
                ['Promotions', $deleted['promotions']],
                ['Facility Services', $deleted['facility_services']],
                ['Inpatient Rooms', $deleted['room_facilities']],
                ['Online Library', $deleted['online_libraries']],
                ['Dynamic Forms', $deleted['dynamic_forms']],
                ['Dynamic Form Submissions', $deleted['dynamic_form_submissions']],
            ],
        );

        if ($purgeMedia) {
            $this->info(sprintf(
                'Pembersihan media (--purge-media): %d berkas pada sub-prefix {modul}/demo-presentation/* telah dihapus dari media disk.',
                $result['purged_media_files'],
            ));
        }

        if ($total === 0) {
            $this->info('Tidak ditemukan konten demo CMS aktif yang perlu dibersihkan.');
        } else {
            $this->info("Berhasil membersihkan {$total} baris konten demo CMS (soft-delete). Konten non-demo tetap utuh.");
        }

        $webhookStatus = $result['webhook']['status'];
        if ($webhookStatus === 'failed') {
            $this->warn('Webhook: '.$result['webhook']['message']);
        } else {
            $this->line('Webhook: '.$result['webhook']['message']);
        }

        return self::SUCCESS;
    }
}
