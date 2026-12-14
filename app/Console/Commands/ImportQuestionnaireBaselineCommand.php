<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\QuestionnaireBaselineImportService;
use Illuminate\Console\Command;
use InvalidArgumentException;

class ImportQuestionnaireBaselineCommand extends Command
{
    protected $signature = 'questionnaires:import-baseline
        {file : Path ke berkas Excel (.xlsx) rekap bulanan Departemen Marketing}
        {--year= : Tahun laporan (4 digit, default tahun aktif WIB)}
        {--overwrite : Timpa data baseline yang sudah tersimpan pada bulan & butir yang sama}
        {--dry-run : Simulasikan pembacaan berkas tanpa menulis ke database}';

    protected $description = 'Mengimpor rekap capaian bulanan (Jan-Des) Kuesioner Kepuasan dari Excel Marketing ke tabel baseline historis.';

    public function handle(QuestionnaireBaselineImportService $importer): int
    {
        $file = (string) $this->argument('file');
        $timezone = (string) config('app.timezone', 'Asia/Jakarta');
        $yearOpt = $this->option('year');
        $year = is_numeric($yearOpt) ? (int) $yearOpt : (int) now($timezone)->year;
        $overwrite = (bool) $this->option('overwrite');
        $dryRun = (bool) $this->option('dry-run');

        try {
            $result = $importer->importFromXlsx(
                filePath: $file,
                year: $year,
                actor: null,
                overwrite: $overwrite,
                dryRun: $dryRun,
                sourceNote: 'cli_excel_import',
            );
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $modeLabel = $dryRun ? 'DRY-RUN (tidak ditulis ke DB)' : 'TERSIMPAN';
        $this->info("Impor Baseline Kuesioner Tahun {$result['year']} [{$modeLabel}]");
        $this->line('Baris terbaca  : '.$result['rows_parsed']);
        $this->line('Baris disimpan : '.$result['rows_imported']);
        $this->line('Baris dilewati : '.$result['rows_skipped']);
        $this->line('Unit tercakup  : '.($result['units_covered'] !== [] ? implode(', ', $result['units_covered']) : '-'));
        $this->line('Bulan tercakup : '.($result['months_covered'] !== [] ? implode(', ', $result['months_covered']) : '-'));

        if ($result['unmatched_statements'] !== []) {
            $this->warn('Pernyataan tidak cocok ('.count($result['unmatched_statements']).'):');
            foreach ($result['unmatched_statements'] as $stmt) {
                $this->line(" - {$stmt}");
            }
        }

        return self::SUCCESS;
    }
}
