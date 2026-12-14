<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLog;
use App\Models\QuestionnaireMonthlyBaseline;
use App\Models\User;
use App\Support\QuestionnaireDefinition;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;

/**
 * Mengimpor file Excel (.xlsx) rekap capaian bulanan Departemen Marketing
 * ke tabel questionnaire_monthly_baselines agar tahun berjalan menyambung tanpa celah.
 */
class QuestionnaireBaselineImportService
{
    /**
     * @return array{
     *     year: int,
     *     dry_run: bool,
     *     rows_parsed: int,
     *     rows_imported: int,
     *     rows_skipped: int,
     *     units_covered: list<string>,
     *     months_covered: list<int>,
     *     unmatched_statements: list<string>
     * }
     */
    public function importFromXlsx(
        string $filePath,
        int $year,
        ?User $actor = null,
        bool $overwrite = false,
        bool $dryRun = false,
        string $sourceNote = 'excel_import',
    ): array {
        if ($year < 2020 || $year > 2100) {
            throw new InvalidArgumentException("Tahun baseline tidak valid: {$year}.");
        }

        if (! is_file($filePath) || ! is_readable($filePath)) {
            throw new InvalidArgumentException('Berkas Excel tidak ditemukan atau tidak dapat dibaca.');
        }

        $parsed = $this->parseWorkbook($filePath);
        $records = $parsed['records'];

        if ($records === []) {
            throw new InvalidArgumentException('Tidak ditemukan baris pernyataan survei valid pada berkas Excel.');
        }

        $imported = 0;
        $skipped = 0;
        $unitsSet = [];
        $monthsSet = [];

        if (! $dryRun) {
            DB::transaction(function () use ($records, $year, $overwrite, $sourceNote, &$imported, &$skipped, &$unitsSet, &$monthsSet): void {
                foreach ($records as $item) {
                    $key = [
                        'year' => $year,
                        'month' => $item['month'],
                        'questionnaire_type' => $item['unit'],
                        'question_code' => $item['code'],
                    ];

                    $existing = QuestionnaireMonthlyBaseline::query()->where($key)->first();
                    if ($existing !== null && ! $overwrite) {
                        $skipped++;

                        continue;
                    }

                    QuestionnaireMonthlyBaseline::query()->updateOrCreate($key, [
                        'positive_percent' => $item['positive_percent'],
                        'respondent_count' => $item['respondent_count'],
                        'positive_count' => $item['positive_count'],
                        'source_note' => $sourceNote,
                    ]);

                    $imported++;
                    $unitsSet[$item['unit']] = true;
                    $monthsSet[$item['month']] = true;
                }
            });

            QuestionnaireAnalyticsService::invalidateCache();
            QuestionnaireMonthlyMatrixService::invalidateCache();

            $unitsCovered = array_keys($unitsSet);
            sort($unitsCovered);
            $monthsCovered = array_keys($monthsSet);
            sort($monthsCovered);

            AuditLog::record('questionnaire_baseline.imported', null, [
                'year' => $year,
                'rows_parsed' => count($records),
                'rows_imported' => $imported,
                'rows_skipped' => $skipped,
                'units_covered' => $unitsCovered,
                'months_covered' => $monthsCovered,
                'overwrite' => $overwrite,
                'actor_id' => $actor?->id,
            ]);
        } else {
            foreach ($records as $item) {
                $unitsSet[$item['unit']] = true;
                $monthsSet[$item['month']] = true;
            }
            $imported = count($records);
            $unitsCovered = array_keys($unitsSet);
            sort($unitsCovered);
            $monthsCovered = array_keys($monthsSet);
            sort($monthsCovered);
        }

        return [
            'year' => $year,
            'dry_run' => $dryRun,
            'rows_parsed' => count($records),
            'rows_imported' => $imported,
            'rows_skipped' => $skipped,
            'units_covered' => $unitsCovered,
            'months_covered' => $monthsCovered,
            'unmatched_statements' => $parsed['unmatched'],
        ];
    }

    /**
     * @return array{
     *     records: list<array{
     *         unit: string,
     *         code: string,
     *         month: int,
     *         positive_percent: float,
     *         respondent_count: ?int,
     *         positive_count: ?int
     *     }>,
     *     unmatched: list<string>
     * }
     */
    private function parseWorkbook(string $filePath): array
    {
        $lookup = $this->buildStatementLookup();
        $dimensionLookup = $this->buildDimensionLookup();

        $reader = new XlsxReader;
        $reader->open($filePath);

        $records = [];
        $unmatched = [];
        $currentUnit = null;
        $unitMonthRespondentCounts = [];

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $cells = $row->toArray();
                    if ($cells === []) {
                        continue;
                    }

                    $firstCol = $this->normalizeText((string) ($cells[0] ?? ''));
                    if ($firstCol === '') {
                        continue;
                    }

                    $detectedUnit = $this->detectUnitHeader($firstCol);
                    if ($detectedUnit !== null) {
                        $currentUnit = $detectedUnit;
                        $unitMonthRespondentCounts[$currentUnit] ??= [];

                        continue;
                    }

                    if ($currentUnit === null) {
                        continue;
                    }

                    // Tangkap baris Jumlah Responden (n) bila tersedia pada workbook ekspor CMS.
                    if (str_starts_with($firstCol, 'jumlah responden')) {
                        for ($m = 1; $m <= 12; $m++) {
                            $rawN = $cells[$m] ?? null;
                            if (is_numeric($rawN) && (int) $rawN > 0) {
                                $unitMonthRespondentCounts[$currentUnit][$m] = (int) $rawN;
                            }
                        }

                        continue;
                    }

                    if ($firstCol === 'rata-rata' || $firstCol === 'pernyataan' || isset($dimensionLookup[$currentUnit][$firstCol])) {
                        continue;
                    }

                    $matchedCode = $lookup[$currentUnit][$firstCol] ?? null;
                    if ($matchedCode === null) {
                        if ($this->hasAnyPercentageInMonths($cells)) {
                            $unmatched[] = trim((string) ($cells[0] ?? ''));
                        }

                        continue;
                    }

                    for ($m = 1; $m <= 12; $m++) {
                        $percent = $this->parsePercentageValue($cells[$m] ?? null);
                        if ($percent === null) {
                            continue;
                        }

                        $nCount = $unitMonthRespondentCounts[$currentUnit][$m] ?? null;
                        $posCount = ($nCount !== null && $nCount > 0)
                            ? (int) round(($percent / 100.0) * $nCount)
                            : null;

                        $records[] = [
                            'unit' => $currentUnit,
                            'code' => $matchedCode,
                            'month' => $m,
                            'positive_percent' => round($percent, 2),
                            'respondent_count' => $nCount,
                            'positive_count' => $posCount,
                        ];
                    }
                }

                // Hanya proses worksheet pertama (Matriks Bulanan Marketing).
                break;
            }
        } finally {
            $reader->close();
        }

        return [
            'records' => $records,
            'unmatched' => array_values(array_unique($unmatched)),
        ];
    }

    /**
     * @return array<string, array<string, string>>
     */
    private function buildStatementLookup(): array
    {
        $map = [];

        foreach (QuestionnaireMonthlyMatrixService::UNIT_ORDER as $unitKey) {
            foreach (array_keys(QuestionnaireDefinition::QUESTIONS[$unitKey] ?? []) as $code) {
                $candidates = [
                    QuestionnaireDefinition::statement($unitKey, $code),
                    QuestionnaireDefinition::label($code),
                    QuestionnaireDefinition::QUESTION_PROMPTS[$unitKey][$code] ?? '',
                    $code,
                ];

                foreach ($candidates as $text) {
                    $normalized = $this->normalizeText($text);
                    if ($normalized !== '') {
                        $map[$unitKey][$normalized] = $code;
                    }
                }
            }
        }

        return $map;
    }

    /**
     * @return array<string, array<string, true>>
     */
    private function buildDimensionLookup(): array
    {
        $map = [];
        foreach (QuestionnaireDefinition::DIMENSIONS as $unitKey => $dims) {
            foreach ($dims as $dim) {
                $map[$unitKey][$this->normalizeText($dim['label'])] = true;
            }
        }

        return $map;
    }

    private function detectUnitHeader(string $normalized): ?string
    {
        return match ($normalized) {
            'rawat jalan', 'poliklinik rawat jalan' => 'rawat-jalan',
            'rawat inap', 'ruang rawat inap' => 'rawat-inap',
            'instalasi gawat darurat', 'igd', 'unit gawat darurat', 'instalasi gawat darurat (igd)' => 'igd',
            default => null,
        };
    }

    /**
     * @param  array<int, mixed>  $cells
     */
    private function hasAnyPercentageInMonths(array $cells): bool
    {
        for ($m = 1; $m <= 12; $m++) {
            if ($this->parsePercentageValue($cells[$m] ?? null) !== null) {
                return true;
            }
        }

        return false;
    }

    private function parsePercentageValue(mixed $raw): ?float
    {
        if ($raw === null) {
            return null;
        }

        if (is_int($raw) || is_float($raw)) {
            $val = (float) $raw;
            if ($val < 0.0 || $val > 100.0) {
                return null;
            }

            // Excel menyimpan format 0% sebagai rasio desimal 0..1 (mis. 0.97 -> 97%).
            return $val <= 1.0 ? $val * 100.0 : $val;
        }

        if (! is_string($raw)) {
            return null;
        }

        $trimmed = trim($raw);
        if ($trimmed === '' || $trimmed === '-') {
            return null;
        }

        $hasPercentSign = str_ends_with($trimmed, '%');
        $clean = str_replace(['%', ',', ' '], ['', '.', ''], $trimmed);
        if (! is_numeric($clean)) {
            return null;
        }

        $val = (float) $clean;
        if ($val < 0.0 || $val > 100.0) {
            return null;
        }

        if ($hasPercentSign) {
            return $val;
        }

        return $val <= 1.0 ? $val * 100.0 : $val;
    }

    private function normalizeText(string $text): string
    {
        $clean = trim((string) preg_replace('/\s+/', ' ', $text));
        $clean = (string) preg_replace('/^\d+[\.\)]\s*/', '', $clean);
        $clean = rtrim($clean, '?.:');

        return mb_strtolower($clean, 'UTF-8');
    }
}
