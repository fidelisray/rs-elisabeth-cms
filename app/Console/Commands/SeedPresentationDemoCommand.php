<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\FeedbackService;
use Database\Seeders\PresentationDemoSeeder;
use Illuminate\Console\Command;
use RuntimeException;

class SeedPresentationDemoCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'demo:presentation-seed
                            {--allow-production : Izinkan eksekusi pada APP_ENV=production (khusus server pre-production presentasi)}
                            {--refresh : Bersihkan (soft-delete) data demo lama terlebih dahulu lalu isi ulang data segar hingga hari ini}
                            {--all : Sekaligus isi 8 modul konten CMS (Banner, Artikel, Berita, Promo, Fasilitas, Kamar, Perpustakaan Online, Dynamic Forms)}
                            {--no-webhook : Lewati pengiriman webhook pembatalan cache ke Web Frontend saat menggunakan --all}';

    /**
     * @var string
     */
    protected $description = 'Mengisi data simulasi presentasi Direksi (Feedback + SLA, Kuesioner IGD/Rawat Jalan/Rawat Inap lintas 4 periode grafik, & Prospek Pasien) secara idempoten dan aman.';

    public function handle(FeedbackService $feedbackService): int
    {
        $allowProduction = (bool) $this->option('allow-production');
        $refresh = (bool) $this->option('refresh');

        try {
            PresentationDemoSeeder::assertSafeEnvironment($allowProduction);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($refresh) {
            $cleared = PresentationDemoSeeder::clearDemoData($allowProduction);
            $this->warn(sprintf(
                'Mode --refresh: %d kuesioner, %d kritik & saran, dan %d prospek demo lama telah dibersihkan (soft-delete).',
                $cleared['questionnaires'],
                $cleared['feedbacks'],
                $cleared['crm_leads'],
            ));
        }

        $result = PresentationDemoSeeder::seedDemoData($allowProduction);

        $this->info('Data simulasi presentasi Direksi siap digunakan.');
        $this->table(
            ['Modul', 'Baru Dibuat', 'Total Demo Aktif', 'Status'],
            [
                [
                    'Kuesioner Kepuasan (IGD, Rawat Jalan, Rawat Inap)',
                    $result['created']['questionnaires'],
                    $result['active']['questionnaires'],
                    $result['skipped']['questionnaires'] ? 'Sudah ada (dilewati)' : 'Berhasil diisi',
                ],
                [
                    'Kritik & Saran (+ Timeline Follow-up)',
                    $result['created']['feedbacks'],
                    $result['active']['feedbacks'],
                    $result['skipped']['feedbacks'] ? 'Sudah ada (dilewati)' : 'Berhasil diisi',
                ],
                [
                    'Prospek Pasien (+ Timeline Aktivitas)',
                    $result['created']['crm_leads'],
                    $result['active']['crm_leads'],
                    $result['skipped']['crm_leads'] ? 'Sudah ada (dilewati)' : 'Berhasil diisi',
                ],
            ],
        );

        $fbSummary = $feedbackService->getFeedbackSummary();
        $this->table(
            ['Ringkasan Analitik Aktif', 'Nilai'],
            [
                ['Kepuasan Rawat Jalan', $feedbackService->getSatisfactionPercent('rawat-jalan').'%'],
                ['Kepuasan Rawat Inap', $feedbackService->getSatisfactionPercent('rawat-inap').'%'],
                ['Kepuasan IGD', $feedbackService->getSatisfactionPercent('igd').'%'],
                [
                    'Kritik & Saran (Baru / Diproses / Selesai)',
                    sprintf('%d / %d / %d (Total %d)', $fbSummary['baru'], $fbSummary['diproses'], $fbSummary['selesai'], $fbSummary['total']),
                ],
                [
                    'SLA Aktif (Sesuai / Mendekati / Lewat SLA / Kritis Terbuka)',
                    sprintf('%d / %d / %d / %d', $fbSummary['sla_on_track'], $fbSummary['sla_approaching'], $fbSummary['sla_breached'], $fbSummary['critical_open']),
                ],
            ],
        );

        $this->line('Untuk membersihkan seluruh data simulasi pasca-presentasi, jalankan: php artisan demo:presentation-clear'.($allowProduction ? ' --allow-production' : '').($this->option('all') ? ' --all' : ''));

        if ((bool) $this->option('all')) {
            $this->newLine();

            $cmsExitCode = $this->call('demo:cms-content-seed', array_filter([
                '--allow-production' => $allowProduction,
                '--refresh' => $refresh,
                '--no-webhook' => (bool) $this->option('no-webhook'),
            ]));

            if ($cmsExitCode !== self::SUCCESS) {
                return $cmsExitCode;
            }
        }

        return self::SUCCESS;
    }
}
