<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\OperationalAlertService;
use Illuminate\Console\Command;

class CheckOperationalAlertsCommand extends Command
{
    protected $signature = 'app:ops:check-alerts';

    protected $description = 'Periksa antrean tertahan, failed_jobs baru, dan eskalasi SLA keluhan Kritis/Tinggi untuk alert in-app & desktop.';

    public function handle(OperationalAlertService $alertService): int
    {
        $queue = $alertService->checkAndNotifyQueueHealth();
        $sla = $alertService->checkAndNotifyFeedbackSla();

        $this->info(sprintf(
            'Pemeriksaan alert selesai (antrean tertahan: %d, failed jobs: %d, SLA terlewati: %d, SLA mendekati: %d).',
            $queue['stalled_alerts'],
            $queue['failed_job_alerts'],
            $sla['breached_notified'],
            $sla['approaching_notified'],
        ));

        return self::SUCCESS;
    }
}
