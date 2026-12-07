<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Database\Seeders\PresentationDemoSeeder;
use Illuminate\Console\Command;
use RuntimeException;

class ClearPresentationDemoCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'demo:presentation-clear
                            {--allow-production : Izinkan eksekusi pada APP_ENV=production (khusus server pre-production presentasi)}';

    /**
     * @var string
     */
    protected $description = 'Membersihkan (soft-delete) khusus data simulasi presentasi Direksi tanpa menyentuh data asli dan tetap mematuhi HardDeleteGuard.';

    public function handle(): int
    {
        $allowProduction = (bool) $this->option('allow-production');

        try {
            PresentationDemoSeeder::assertSafeEnvironment($allowProduction);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $cleared = PresentationDemoSeeder::clearDemoData($allowProduction);

        $total = $cleared['questionnaires'] + $cleared['feedbacks'] + $cleared['crm_leads'];

        $this->table(
            ['Modul', 'Data Demo Dibersihkan (Soft-Delete)'],
            [
                ['Kuesioner Kepuasan', $cleared['questionnaires']],
                ['Kritik & Saran', $cleared['feedbacks']],
                ['Prospek Pasien', $cleared['crm_leads']],
            ],
        );

        if ($total === 0) {
            $this->info('Tidak ditemukan data demo presentasi aktif yang perlu dibersihkan.');
        } else {
            $this->info("Berhasil membersihkan {$total} data simulasi presentasi dari Dasbor, Grafik, Tabel, dan Laporan. Data non-demo tetap utuh.");
        }

        return self::SUCCESS;
    }
}
