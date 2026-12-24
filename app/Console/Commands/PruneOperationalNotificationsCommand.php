<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\OperationalAlertService;
use Illuminate\Console\Command;

class PruneOperationalNotificationsCommand extends Command
{
    protected $signature = 'app:ops:prune-notifications';

    protected $description = 'Bersihkan notifikasi in-app operasional lama sesuai masa retensi konfigurasi.';

    public function handle(OperationalAlertService $alertService): int
    {
        $deleted = $alertService->pruneOldNotifications();

        $this->info(sprintf('Pembersihan notifikasi selesai: %d baris lama dihapus.', $deleted));

        return self::SUCCESS;
    }
}
