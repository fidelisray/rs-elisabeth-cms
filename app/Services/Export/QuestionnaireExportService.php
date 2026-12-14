<?php

declare(strict_types=1);

namespace App\Services\Export;

use App\Exceptions\ExportAbortedException;
use App\Models\AuditLog;
use App\Models\QuestionnaireResponse;
use App\Models\User;
use App\Services\FeedbackService;
use App\Services\QuestionnaireMonthlyMatrixService;
use App\Support\QuestionnaireDefinition;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\EmptyCell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Border;
use OpenSpout\Common\Entity\Style\BorderPart;
use OpenSpout\Common\Entity\Style\CellAlignment;
use OpenSpout\Common\Entity\Style\CellVerticalAlignment;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options as XlsxOptions;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Ekspor teraudit untuk Kuesioner Kepuasan Pasien (IGD, Rawat Jalan, Rawat Inap).
 *
 * - Format XLSX: 1 workbook multi-sheet terpadu:
 *   Sheet 1 "Matriks Bulanan" (format Marketing 14 kolom Jan-Des + 13 Dimensi + Baris n + Formula Aktif),
 *   Sheet 2 "Demografi & Likert" (ringkasan demografi tahunan + distribusi 4 skala & skor Likert 1-4),
 *   Sheet 3-5 Data Mentah per unit ("IGD", "Rawat Jalan", "Rawat Inap" atau 1 unit terfilter).
 * - Format CSV: tabel datar UTF-8 BOM untuk olah data mentah cepat.
 */
class QuestionnaireExportService
{
    private const MONTH_COLUMNS = [
        1 => 'B',
        2 => 'C',
        3 => 'D',
        4 => 'E',
        5 => 'F',
        6 => 'G',
        7 => 'H',
        8 => 'I',
        9 => 'J',
        10 => 'K',
        11 => 'L',
        12 => 'M',
    ];

    public function __construct(
        private readonly SpreadsheetExportWriter $writer,
        private readonly FeedbackService $feedbackService,
        private readonly QuestionnaireMonthlyMatrixService $matrixService,
    ) {}

    /**
     * @param  Builder<QuestionnaireResponse>  $filteredQuery
     * @param  array<string, mixed>  $safeFilters
     *
     * @throws ExportAbortedException
     */
    public function export(
        Builder $filteredQuery,
        User $actor,
        string $format = 'xlsx',
        ?string $selectedUnit = null,
        array $safeFilters = [],
        ?int $matrixYear = null,
        ?string $sourceFilter = null,
        bool $includeBaseline = true,
    ): BinaryFileResponse|StreamedResponse {
        Gate::forUser($actor)->authorize('export', QuestionnaireResponse::class);

        $normalizedFormat = $format === 'csv' ? 'csv' : 'xlsx';
        $unit = (is_string($selectedUnit) && array_key_exists($selectedUnit, QuestionnaireResponse::TYPES))
            ? $selectedUnit
            : null;
        $timezone = (string) config('app.timezone', 'Asia/Jakarta');
        $resolvedYear = $matrixYear ?? (int) now($timezone)->year;

        $count = (clone $filteredQuery)->count();

        if ($normalizedFormat === 'csv') {
            $this->writer->enforceGuards($actor->id, $count);
        } else {
            $matrixReport = $this->matrixService->buildAnnualReport(
                year: $resolvedYear,
                unit: $unit,
                source: $sourceFilter,
                includeBaseline: $includeBaseline,
            );
            $effectiveGuardCount = $count > 0 ? $count : ($matrixReport['summary']['has_any_data'] ? 1 : 0);
            $this->writer->enforceGuards($actor->id, $effectiveGuardCount);
        }

        AuditLog::record('report.exported', null, [
            'module' => 'questionnaires',
            'format' => $normalizedFormat,
            'row_count' => $count,
            'matrix_year' => $normalizedFormat === 'xlsx' ? $resolvedYear : null,
            'include_baseline' => $normalizedFormat === 'xlsx' ? $includeBaseline : null,
            'filters' => $safeFilters,
        ]);

        $unitSlug = $unit ?? 'semua';
        $filename = 'kuesioner-kepuasan-'.$unitSlug.'-'.now($timezone)->format('Ymd-His').'.'.$normalizedFormat;

        if ($normalizedFormat === 'csv') {
            return $this->exportCsv($filename, $filteredQuery, $unit, $timezone);
        }

        return $this->exportMultiSheetWorkbook(
            filename: $filename,
            filteredQuery: $filteredQuery,
            unit: $unit,
            matrixReport: $matrixReport,
            timezone: $timezone,
        );
    }

    /**
     * @param  Builder<QuestionnaireResponse>  $filteredQuery
     */
    private function exportCsv(
        string $filename,
        Builder $filteredQuery,
        ?string $unit,
        string $timezone,
    ): StreamedResponse {
        $orderedQuery = (clone $filteredQuery)
            ->reorder()
            ->orderByDesc('submitted_at')
            ->orderByDesc('id');

        if ($unit !== null) {
            $headers = $this->singleUnitHeaders($unit);
            $rows = function () use ($orderedQuery, $unit, $timezone): Generator {
                /** @var QuestionnaireResponse $record */
                foreach ($orderedQuery->cursor() as $record) {
                    yield $this->mapSingleUnitRow($record, $unit, $timezone);
                }
            };

            return $this->writer->streamCsv($filename, $headers, $rows());
        }

        $combinedColumns = $this->allUnitsQuestionColumns();
        $headers = array_merge(
            $this->baseHeaders(),
            array_map(static fn (array $col): string => $col['header'], $combinedColumns),
            ['Saran'],
        );

        $rows = function () use ($orderedQuery, $combinedColumns, $timezone): Generator {
            /** @var QuestionnaireResponse $record */
            foreach ($orderedQuery->cursor() as $record) {
                yield $this->mapCombinedRow($record, $combinedColumns, $timezone);
            }
        };

        return $this->writer->streamCsv($filename, $headers, $rows());
    }

    /**
     * @param  Builder<QuestionnaireResponse>  $filteredQuery
     * @param  array<string, mixed>  $matrixReport
     */
    private function exportMultiSheetWorkbook(
        string $filename,
        Builder $filteredQuery,
        ?string $unit,
        array $matrixReport,
        string $timezone,
    ): BinaryFileResponse {
        return $this->writer->downloadStyledWorkbook(
            $filename,
            function (XlsxWriter $writer, XlsxOptions $options) use ($filteredQuery, $unit, $matrixReport, $timezone): void {
                // Sheet 1: Matriks Analisa Bulanan Marketing (format 14 kolom + formula aktif).
                $this->writeMonthlyMatrixSheet($writer, $options, $matrixReport);

                // Sheet 2: Ringkasan Demografi & Skor Likert 1-4 tahunan.
                $this->writeDemographicsAndLikertSheet($writer, $matrixReport);

                // Sheet 3+: Data Mentah Responden per unit (mengikuti filter tabel aktif).
                $rawUnits = $unit !== null
                    ? [$unit => QuestionnaireResponse::TYPES[$unit]]
                    : QuestionnaireResponse::TYPES;

                $headerStyle = (new Style)->setFontBold();

                foreach ($rawUnits as $typeKey => $typeLabel) {
                    $sheet = $writer->addNewSheetAndMakeItCurrent();
                    $sheet->setName($typeLabel);

                    $headers = array_map(
                        fn (string $header): string => (string) $this->writer->sanitizeCell($header),
                        $this->singleUnitHeaders($typeKey),
                    );
                    $writer->addRow(Row::fromValues($headers, $headerStyle));

                    $unitQuery = (clone $filteredQuery)
                        ->where('questionnaire_type', $typeKey)
                        ->reorder()
                        ->orderByDesc('submitted_at')
                        ->orderByDesc('id');

                    /** @var QuestionnaireResponse $record */
                    foreach ($unitQuery->cursor() as $record) {
                        $rowValues = $this->mapSingleUnitRow($record, $typeKey, $timezone);
                        $writer->addRow(Row::fromValues(array_map($this->writer->sanitizeCell(...), $rowValues)));
                    }
                }
            },
        );
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function writeMonthlyMatrixSheet(XlsxWriter $writer, XlsxOptions $options, array $report): void
    {
        $sheet = $writer->getCurrentSheet();
        $sheet->setName('Matriks Bulanan');
        $sheet->setColumnWidth(68.0, 1);
        $sheet->setColumnWidthForRange(8.5, 2, 13);
        $sheet->setColumnWidth(12.5, 14);

        $thinBorder = new Border(
            new BorderPart(Border::TOP, 'CBD5E1', Border::WIDTH_THIN, Border::STYLE_SOLID),
            new BorderPart(Border::BOTTOM, 'CBD5E1', Border::WIDTH_THIN, Border::STYLE_SOLID),
            new BorderPart(Border::LEFT, 'CBD5E1', Border::WIDTH_THIN, Border::STYLE_SOLID),
            new BorderPart(Border::RIGHT, 'CBD5E1', Border::WIDTH_THIN, Border::STYLE_SOLID),
        );

        $headerStyle = (new Style)
            ->setFontBold()
            ->setFontSize(10)
            ->setBackgroundColor('E2E8F0')
            ->setCellAlignment(CellAlignment::CENTER)
            ->setCellVerticalAlignment(CellVerticalAlignment::CENTER)
            ->setBorder($thinBorder);

        $unitHeaderStyle = (new Style)
            ->setFontBold()
            ->setFontSize(10)
            ->setBackgroundColor('D0CECE')
            ->setCellAlignment(CellAlignment::LEFT)
            ->setBorder($thinBorder);

        $dimHeaderStyle = (new Style)
            ->setFontBold()
            ->setFontSize(10)
            ->setBackgroundColor('E5E7EB')
            ->setCellAlignment(CellAlignment::LEFT)
            ->setBorder($thinBorder);

        $statementStyle = (new Style)
            ->setFontSize(10)
            ->setShouldWrapText(true)
            ->setCellAlignment(CellAlignment::LEFT)
            ->setCellVerticalAlignment(CellVerticalAlignment::CENTER)
            ->setBorder($thinBorder);

        $monthPctStyle = (new Style)
            ->setFontSize(10)
            ->setFormat('0%')
            ->setCellAlignment(CellAlignment::RIGHT)
            ->setCellVerticalAlignment(CellVerticalAlignment::CENTER)
            ->setBorder($thinBorder);

        $annualPctStyle = (new Style)
            ->setFontBold()
            ->setFontSize(10)
            ->setFormat('0.0%')
            ->setCellAlignment(CellAlignment::RIGHT)
            ->setCellVerticalAlignment(CellVerticalAlignment::CENTER)
            ->setBorder($thinBorder);

        $countLabelStyle = (new Style)
            ->setFontBold()
            ->setFontSize(9)
            ->setBackgroundColor('F8FAFC')
            ->setCellAlignment(CellAlignment::LEFT)
            ->setBorder($thinBorder);

        $countValueStyle = (new Style)
            ->setFontBold()
            ->setFontSize(9)
            ->setFormat('#,##0')
            ->setBackgroundColor('F8FAFC')
            ->setCellAlignment(CellAlignment::RIGHT)
            ->setBorder($thinBorder);

        $avgLabelStyle = (new Style)
            ->setFontBold()
            ->setFontSize(10)
            ->setBackgroundColor('F1F5F9')
            ->setCellAlignment(CellAlignment::LEFT)
            ->setBorder($thinBorder);

        $avgValueStyle = (new Style)
            ->setFontBold()
            ->setFontSize(10)
            ->setFormat('0.0%')
            ->setBackgroundColor('F1F5F9')
            ->setCellAlignment(CellAlignment::RIGHT)
            ->setBorder($thinBorder);

        $year = (int) $report['year'];

        // Row 1 & Row 2: Header 2 lapis (A1:A2, B1:N1).
        $row1Cells = [new StringCell('PERNYATAAN', $headerStyle), new StringCell("RESPOND POSITIF (%) - TAHUN {$year}", $headerStyle)];
        for ($c = 2; $c <= 13; $c++) {
            $row1Cells[] = new EmptyCell(null, $headerStyle);
        }
        $writer->addRow(new Row($row1Cells));

        $row2Cells = [new EmptyCell(null, $headerStyle)];
        foreach (QuestionnaireMonthlyMatrixService::MONTH_LABELS as $label) {
            $row2Cells[] = new StringCell($label, $headerStyle);
        }
        $row2Cells[] = new StringCell('RATA-RATA', $headerStyle);
        $writer->addRow(new Row($row2Cells));

        $options->mergeCells(0, 1, 0, 2, 0);
        $options->mergeCells(1, 1, 13, 1, 0);

        $rowNum = 2;

        foreach ($report['units'] as $unitBlock) {
            // Baris Header Unit (merge A:N).
            $rowNum++;
            $writer->addRow($this->mergedBannerRow((string) $unitBlock['report_header'], $unitHeaderStyle));
            $options->mergeCells(0, $rowNum, 13, $rowNum, 0);

            // Baris Jumlah Responden (n) per bulan + Total tahunan.
            $rowNum++;
            $nRowNum = $rowNum;
            $nCells = [new StringCell('Jumlah Responden (n)', $countLabelStyle)];
            for ($m = 1; $m <= 12; $m++) {
                $nVal = $unitBlock['month_respondent_counts'][$m] ?? null;
                $nCells[] = $nVal !== null
                    ? new NumericCell((int) $nVal, $countValueStyle)
                    : new EmptyCell(null, $countValueStyle);
            }
            $nCells[] = new FormulaCell(
                "=IF(COUNT(B{$nRowNum}:M{$nRowNum})=0,\"\",SUM(B{$nRowNum}:M{$nRowNum}))",
                $countValueStyle,
                $unitBlock['total_respondents'] > 0 ? (int) $unitBlock['total_respondents'] : null,
            );
            $writer->addRow(new Row($nCells));

            $useWeightedFormula = ! (bool) $unitBlock['has_unweighted_baseline_months'];
            $dimensionRowRanges = [];

            foreach ($unitBlock['dimensions'] as $dim) {
                $rowNum++;
                $writer->addRow($this->mergedBannerRow((string) $dim['label'], $dimHeaderStyle));
                $options->mergeCells(0, $rowNum, 13, $rowNum, 0);

                $rangeStart = $rowNum + 1;
                foreach ($dim['items'] as $item) {
                    $rowNum++;
                    $cells = [new StringCell((string) $this->writer->sanitizeCell((string) $item['statement']), $statementStyle)];

                    for ($m = 1; $m <= 12; $m++) {
                        $val = $item['months'][$m] ?? null;
                        $cells[] = $val !== null
                            ? new NumericCell(round(((float) $val) / 100.0, 4), $monthPctStyle)
                            : new EmptyCell(null, $monthPctStyle);
                    }

                    $annualRatio = $item['annual_percent'] !== null
                        ? round(((float) $item['annual_percent']) / 100.0, 4)
                        : null;

                    $annualFormula = $useWeightedFormula
                        ? "=IF(SUM(B{$nRowNum}:M{$nRowNum})=0,\"\",SUMPRODUCT(B{$rowNum}:M{$rowNum},B{$nRowNum}:M{$nRowNum})/SUM(B{$nRowNum}:M{$nRowNum}))"
                        : "=IF(COUNT(B{$rowNum}:M{$rowNum})=0,\"\",AVERAGE(B{$rowNum}:M{$rowNum}))";

                    $cells[] = new FormulaCell($annualFormula, $annualPctStyle, $annualRatio);
                    $writer->addRow(new Row($cells));
                }
                $rangeEnd = $rowNum;
                if ($rangeEnd >= $rangeStart) {
                    $dimensionRowRanges[] = [$rangeStart, $rangeEnd];
                }
            }

            // Baris Rata-rata Unit: formula mengabaikan bulan kosong (tidak pernah menampilkan 0.0% palsu).
            $rowNum++;
            $avgCells = [new StringCell('Rata-rata', $avgLabelStyle)];
            for ($m = 1; $m <= 12; $m++) {
                $colLetter = self::MONTH_COLUMNS[$m];
                $rangeList = $this->buildRangeList($colLetter, $dimensionRowRanges);
                $monthAvgRatio = $unitBlock['monthly_averages'][$m] !== null
                    ? round(((float) $unitBlock['monthly_averages'][$m]) / 100.0, 4)
                    : null;

                $avgCells[] = new FormulaCell(
                    "=IF(COUNT({$rangeList})=0,\"\",AVERAGE({$rangeList}))",
                    $avgValueStyle,
                    $monthAvgRatio,
                );
            }

            $annualRangeList = $this->buildRangeList('N', $dimensionRowRanges);
            $unitAnnualRatio = $unitBlock['annual_average'] !== null
                ? round(((float) $unitBlock['annual_average']) / 100.0, 4)
                : null;
            $avgCells[] = new FormulaCell(
                "=IF(COUNT({$annualRangeList})=0,\"\",AVERAGE({$annualRangeList}))",
                $avgValueStyle,
                $unitAnnualRatio,
            );
            $writer->addRow(new Row($avgCells));
        }

        // Catatan metodologi & sumber baseline di baris paling bawah sheet.
        if (! empty($report['summary']['has_baseline_data'])) {
            $monthLabels = array_map(
                static fn (int $m): string => QuestionnaireMonthlyMatrixService::MONTH_LABELS[$m] ?? (string) $m,
                (array) ($report['summary']['baseline_months'] ?? []),
            );
            $rowNum++;
            $noteStyle = (new Style)->setFontItalic()->setFontSize(9);
            $noteText = 'Catatan: Bulan '.implode(', ', $monthLabels).' menyertakan data impor baseline historis untuk bulan yang belum memiliki respons live CMS.';
            $writer->addRow(new Row([new StringCell($noteText, $noteStyle)]));
            $options->mergeCells(0, $rowNum, 13, $rowNum, 0);
        }
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function writeDemographicsAndLikertSheet(XlsxWriter $writer, array $report): void
    {
        $sheet = $writer->addNewSheetAndMakeItCurrent();
        $sheet->setName('Demografi & Likert');
        $sheet->setColumnWidth(48.0, 1);
        $sheet->setColumnWidth(22.0, 2);
        $sheet->setColumnWidthForRange(14.0, 3, 9);

        $titleStyle = (new Style)->setFontBold()->setFontSize(11)->setBackgroundColor('E2E8F0');
        $sectionStyle = (new Style)->setFontBold()->setFontSize(10)->setBackgroundColor('D0CECE');
        $headerStyle = (new Style)->setFontBold()->setFontSize(9)->setBackgroundColor('F1F5F9');

        $year = (int) $report['year'];
        $writer->addRow(Row::fromValues(["RINGKASAN DEMOGRAFI & SKOR LIKERT (1-4) - TAHUN {$year}"], $titleStyle));
        $writer->addRow(Row::fromValues(['Total Respons Live', (int) $report['summary']['total_live_responses'], 'Rata-rata Likert Keseluruhan', $report['summary']['overall_average_label'] ?? '-']));
        $writer->addRow(Row::fromValues([]));

        // Bagian 1: Demografi Global Tahun Berjalan.
        $writer->addRow(Row::fromValues(['1. PROFIL DEMOGRAFI & KANAL RESPONDEN LIVE'], $sectionStyle));
        $writer->addRow(Row::fromValues(['Kategori', 'Kelompok', 'Jumlah (n)', 'Persentase (%)'], $headerStyle));

        foreach ([
            'Cara Bayar' => $report['demographics']['payment'] ?? [],
            'Kelompok Usia' => $report['demographics']['age'] ?? [],
            'Jenis Kelamin' => $report['demographics']['gender'] ?? [],
            'Sumber Pengisian' => $report['demographics']['source'] ?? [],
        ] as $groupName => $rows) {
            if ($rows === []) {
                $writer->addRow(Row::fromValues([$groupName, 'Belum ada data', 0, 0.0]));

                continue;
            }
            foreach ($rows as $row) {
                $writer->addRow(Row::fromValues([
                    $groupName,
                    (string) $row['label'],
                    (int) $row['count'],
                    (float) $row['percent'],
                ]));
            }
        }

        $writer->addRow(Row::fromValues([]));

        // Bagian 2: Rincian Distribusi 4 Skala & Skor Likert 1-4 per Unit & 13 Dimensi.
        $writer->addRow(Row::fromValues(['2. RINCIAN SKOR LIKERT (1-4) & DISTRIBUSI 4 SKALA PER UNIT'], $sectionStyle));

        foreach ($report['units'] as $unitBlock) {
            $writer->addRow(Row::fromValues([
                $unitBlock['report_header'].' (Respons Live: '.$unitBlock['live_respondents'].')',
            ], $sectionStyle));
            $writer->addRow(Row::fromValues([
                'Dimensi / Pernyataan',
                'Skor 1 (n / %)',
                'Skor 2 (n / %)',
                'Skor 3 (n / %)',
                'Skor 4 (n / %)',
                'Rata-rata (1-4)',
                'Positif (%)',
            ], $headerStyle));

            foreach ($unitBlock['dimensions'] as $dim) {
                $writer->addRow(Row::fromValues([(string) $dim['label']], (new Style)->setFontBold()->setBackgroundColor('F8FAFC')));
                foreach ($dim['items'] as $item) {
                    $likert = $item['likert'];
                    $writer->addRow(Row::fromValues([
                        (string) $this->writer->sanitizeCell((string) $item['statement']),
                        sprintf('%d (%d%%)', $likert['counts'][1]['count'], $likert['counts'][1]['percent']),
                        sprintf('%d (%d%%)', $likert['counts'][2]['count'], $likert['counts'][2]['percent']),
                        sprintf('%d (%d%%)', $likert['counts'][3]['count'], $likert['counts'][3]['percent']),
                        sprintf('%d (%d%%)', $likert['counts'][4]['count'], $likert['counts'][4]['percent']),
                        $likert['average_score'] ?? '-',
                        $likert['positive_percent'] !== null ? (int) $likert['positive_percent'] : '-',
                    ]));
                }
            }

            $sum = $unitBlock['likert_summary'];
            $writer->addRow(Row::fromValues([
                'Total / Rata-rata Unit',
                sprintf('%d (%d%%)', $sum['counts'][1]['count'], $sum['counts'][1]['percent']),
                sprintf('%d (%d%%)', $sum['counts'][2]['count'], $sum['counts'][2]['percent']),
                sprintf('%d (%d%%)', $sum['counts'][3]['count'], $sum['counts'][3]['percent']),
                sprintf('%d (%d%%)', $sum['counts'][4]['count'], $sum['counts'][4]['percent']),
                $sum['average_score'] ?? '-',
                $sum['positive_percent'] !== null ? (int) $sum['positive_percent'] : '-',
            ], $headerStyle));
            $writer->addRow(Row::fromValues([]));
        }
    }

    /**
     * @param  list<array{0: int, 1: int}>  $ranges
     */
    private function buildRangeList(string $colLetter, array $ranges): string
    {
        return implode(',', array_map(
            static fn (array $r): string => "{$colLetter}{$r[0]}:{$colLetter}{$r[1]}",
            $ranges,
        ));
    }

    private function mergedBannerRow(string $text, Style $style): Row
    {
        /** @var list<Cell> $cells */
        $cells = [new StringCell($text, $style)];
        for ($i = 1; $i <= 13; $i++) {
            $cells[] = new EmptyCell(null, $style);
        }

        return new Row($cells);
    }

    /**
     * @return list<string>
     */
    private function baseHeaders(): array
    {
        return [
            'ID Respons',
            'Waktu Kirim',
            'Unit Layanan',
            'Kelompok Usia',
            'Jenis Kelamin',
            'Cara Bayar',
            'Skor Kepuasan (%)',
        ];
    }

    /**
     * @return list<string>
     */
    public function singleUnitHeaders(string $unit): array
    {
        $questionLabels = array_map(
            static fn (string $code): string => QuestionnaireDefinition::label($code),
            array_keys(QuestionnaireDefinition::QUESTIONS[$unit] ?? []),
        );

        return array_merge($this->baseHeaders(), $questionLabels, ['Saran']);
    }

    /**
     * @return list<array{unit: string, code: string, header: string}>
     */
    private function allUnitsQuestionColumns(): array
    {
        $columns = [];
        foreach (QuestionnaireResponse::TYPES as $typeKey => $typeLabel) {
            foreach (array_keys(QuestionnaireDefinition::QUESTIONS[$typeKey] ?? []) as $code) {
                $columns[] = [
                    'unit' => $typeKey,
                    'code' => $code,
                    'header' => "[{$typeLabel}] ".QuestionnaireDefinition::label($code),
                ];
            }
        }

        return $columns;
    }

    /**
     * @return list<mixed>
     */
    private function mapSingleUnitRow(QuestionnaireResponse $record, string $unit, string $timezone): array
    {
        $ratings = (array) ($record->ratings ?? []);
        $row = $this->mapBaseValues($record, $ratings, $timezone);

        foreach (array_keys(QuestionnaireDefinition::QUESTIONS[$unit] ?? []) as $code) {
            $row[] = (string) ($ratings[$code] ?? '');
        }

        $row[] = (string) ($record->suggestions ?? '');

        return $row;
    }

    /**
     * @param  list<array{unit: string, code: string, header: string}>  $columns
     * @return list<mixed>
     */
    private function mapCombinedRow(QuestionnaireResponse $record, array $columns, string $timezone): array
    {
        $ratings = (array) ($record->ratings ?? []);
        $row = $this->mapBaseValues($record, $ratings, $timezone);

        foreach ($columns as $col) {
            $row[] = $record->questionnaire_type === $col['unit']
                ? (string) ($ratings[$col['code']] ?? '')
                : '';
        }

        $row[] = (string) ($record->suggestions ?? '');

        return $row;
    }

    /**
     * @param  array<string, mixed>  $ratings
     * @return list<mixed>
     */
    private function mapBaseValues(QuestionnaireResponse $record, array $ratings, string $timezone): array
    {
        $score = $this->feedbackService->calculateResponseScore($ratings);
        $submittedAt = $record->submitted_at
            ? $record->submitted_at->copy()->timezone($timezone)->format('Y-m-d H:i:s')
            : '';

        return [
            (int) $record->id,
            $submittedAt,
            QuestionnaireResponse::TYPES[$record->questionnaire_type] ?? (string) $record->questionnaire_type,
            (string) ($record->age_group ?? ''),
            (string) ($record->gender ?? ''),
            (string) ($record->payment_method ?? ''),
            (int) $score['percent'],
        ];
    }
}
