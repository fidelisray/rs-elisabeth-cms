<?php

declare(strict_types=1);

namespace App\Filament\Resources\Questionnaires\Pages;

use App\Exceptions\ExportAbortedException;
use App\Filament\Resources\Questionnaires\QuestionnaireResource;
use App\Filament\Widgets\QuestionnaireCategoryChartWidget;
use App\Filament\Widgets\QuestionnaireSatisfactionChartWidget;
use App\Models\QuestionnaireResponse;
use App\Models\User;
use App\Services\Export\ExecutivePdfPeriodResolver;
use App\Services\Export\QuestionnaireExecutivePdfService;
use App\Services\Export\QuestionnaireExportService;
use App\Services\QuestionnaireBaselineImportService;
use App\Services\QuestionnaireMonthlyMatrixService;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Throwable;

class ListQuestionnaires extends ListRecords
{
    protected static string $resource = QuestionnaireResource::class;

    /**
     * @return array<class-string>
     */
    protected function getHeaderWidgets(): array
    {
        return [
            QuestionnaireSatisfactionChartWidget::class,
            QuestionnaireCategoryChartWidget::class,
        ];
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return 1;
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('monthlyAnalytics')
                ->label(__('Analisa Bulanan'))
                ->icon(Heroicon::OutlinedTableCells)
                ->color('gray')
                ->outlined()
                ->url(fn (): string => QuestionnaireResource::getUrl('analytics'))
                ->visible(fn (): bool => Gate::allows('viewAny', QuestionnaireResponse::class)),

            Action::make('importBaseline')
                ->label(__('Impor Baseline'))
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->color('gray')
                ->outlined()
                ->visible(fn (): bool => Auth::user()?->isSuperAdmin() === true)
                ->authorize(fn (): bool => Auth::user()?->isSuperAdmin() === true)
                ->modalHeading(__('Impor Baseline Bulanan dari Excel Marketing'))
                ->modalDescription(__('Mengimpor persentase capaian bulanan (Jan-Des) dari file Excel (.xlsx) format Departemen Marketing untuk melengkapi bulan historis sebelum sistem aktif.'))
                ->modalSubmitActionLabel(__('Mulai Impor'))
                ->schema([
                    FileUpload::make('baseline_file')
                        ->label(__('Berkas Excel (.xlsx)'))
                        ->storeFiles(false)
                        ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
                        ->maxSize(5120)
                        ->required(),

                    Select::make('year')
                        ->label(__('Tahun Baseline'))
                        ->options(fn (): array => $this->buildImportYearOptions())
                        ->default(fn (): int => (int) now((string) config('app.timezone', 'Asia/Jakarta'))->year)
                        ->required()
                        ->native(false),

                    Checkbox::make('overwrite')
                        ->label(__('Timpa angka baseline yang sudah ada untuk tahun & bulan yang sama'))
                        ->default(false),

                    Placeholder::make('baseline_import_notice')
                        ->hiddenLabel()
                        ->content(__('Prioritas Live-First: jika pada bulan tertentu sudah ada respons live dari pasien, sistem otomatis menggunakan data live dan tidak pernah menggandakan hitungan.')),
                ])
                ->action(function (array $data): void {
                    /** @var User $actor */
                    $actor = Auth::user();
                    if (! $actor->isSuperAdmin()) {
                        abort(403);
                    }

                    $uploaded = $data['baseline_file'] ?? null;
                    $fullPath = $uploaded instanceof TemporaryUploadedFile
                        ? ($uploaded->getRealPath() ?: $uploaded->path())
                        : (is_string($uploaded) && is_file($uploaded) ? $uploaded : '');

                    if ($fullPath === '' || ! is_file($fullPath)) {
                        Notification::make()
                            ->danger()
                            ->title(__('Impor baseline gagal'))
                            ->body(__('Berkas Excel tidak ditemukan.'))
                            ->send();

                        return;
                    }

                    try {
                        $summary = app(QuestionnaireBaselineImportService::class)->importFromXlsx(
                            filePath: $fullPath,
                            year: (int) ($data['year'] ?? now((string) config('app.timezone', 'Asia/Jakarta'))->year),
                            actor: $actor,
                            overwrite: (bool) ($data['overwrite'] ?? false),
                            dryRun: false,
                            sourceNote: 'panel_excel_import',
                        );

                        Notification::make()
                            ->success()
                            ->title(__('Impor baseline selesai'))
                            ->body(__('Tersimpan :imported baris, dilewati :skipped baris untuk tahun :year.', [
                                'imported' => $summary['rows_imported'],
                                'skipped' => $summary['rows_skipped'],
                                'year' => $summary['year'],
                            ]))
                            ->send();
                    } catch (InvalidArgumentException $e) {
                        Notification::make()
                            ->warning()
                            ->title(__('Format berkas baseline tidak sesuai'))
                            ->body($e->getMessage())
                            ->send();
                    } catch (Throwable) {
                        Notification::make()
                            ->danger()
                            ->title(__('Impor baseline gagal'))
                            ->body(__('Terjadi kesalahan saat membaca berkas Excel. Pastikan format sesuai template rekap bulanan Marketing.'))
                            ->send();
                    } finally {
                        if ($uploaded instanceof TemporaryUploadedFile) {
                            $uploaded->delete();
                        }
                    }
                }),

            Action::make('exportPdf')
                ->label(__('Laporan PDF'))
                ->icon(Heroicon::OutlinedDocumentChartBar)
                ->color('gray')
                ->outlined()
                ->visible(fn (): bool => Gate::allows('export', QuestionnaireResponse::class))
                ->authorize(fn (): bool => Gate::allows('export', QuestionnaireResponse::class))
                ->modalHeading(__('Unduh Laporan Eksekutif Kepuasan Pasien (PDF)'))
                ->modalDescription(__('Pilih Laporan Eksekutif Periode (A4 Portrait lengkap 5 bagian & 45 butir) atau Matriks Capaian Tahunan Jan-Des (A4 Landscape format Marketing).'))
                ->modalSubmitActionLabel(__('Unduh PDF'))
                ->fillForm(function (): array {
                    $filters = (array) ($this->tableFilters ?? []);
                    $activeUnit = filled($filters['questionnaire_type']['value'] ?? null)
                        ? (string) $filters['questionnaire_type']['value']
                        : 'all';
                    $activeSource = filled($filters['source']['value'] ?? null)
                        ? (string) $filters['source']['value']
                        : 'all';

                    return [
                        'report_type' => 'period_executive',
                        'period_preset' => ExecutivePdfPeriodResolver::PRESET_ACTIVE_FILTERS,
                        'unit_scope' => $activeUnit,
                        'matrix_year' => $this->resolveDefaultMatrixYear(),
                        'matrix_unit' => $activeUnit,
                        'matrix_source' => $activeSource,
                        'include_baseline' => true,
                        'include_signature' => true,
                    ];
                })
                ->schema([
                    Select::make('report_type')
                        ->label(__('Mode Laporan PDF'))
                        ->options(fn (): array => [
                            'period_executive' => __('Laporan Eksekutif Periode (A4 Portrait)'),
                            'annual_matrix' => __('Matriks Capaian Tahunan Jan-Des (A4 Landscape)'),
                        ])
                        ->default('period_executive')
                        ->live()
                        ->required()
                        ->native(false),

                    Select::make('period_preset')
                        ->label(__('Periode Laporan'))
                        ->options(fn (): array => ExecutivePdfPeriodResolver::options())
                        ->default(ExecutivePdfPeriodResolver::PRESET_ACTIVE_FILTERS)
                        ->live()
                        ->visible(fn (Get $get): bool => $get('report_type') !== 'annual_matrix')
                        ->required(fn (Get $get): bool => $get('report_type') !== 'annual_matrix')
                        ->native(false),

                    Select::make('unit_scope')
                        ->label(__('Cakupan Unit Layanan'))
                        ->options(fn (): array => array_merge(
                            ['all' => __('Semua Layanan (IGD, Rawat Jalan, Rawat Inap)')],
                            QuestionnaireResponse::TYPES,
                        ))
                        ->default('all')
                        ->native(false)
                        ->visible(fn (Get $get): bool => $get('report_type') !== 'annual_matrix'
                            && $get('period_preset') !== ExecutivePdfPeriodResolver::PRESET_ACTIVE_FILTERS),

                    DatePicker::make('date_from')
                        ->label(__('Dari Tanggal'))
                        ->native(false)
                        ->visible(fn (Get $get): bool => $get('report_type') !== 'annual_matrix'
                            && $get('period_preset') === ExecutivePdfPeriodResolver::PRESET_CUSTOM)
                        ->required(fn (Get $get): bool => $get('report_type') !== 'annual_matrix'
                            && $get('period_preset') === ExecutivePdfPeriodResolver::PRESET_CUSTOM),

                    DatePicker::make('date_to')
                        ->label(__('Sampai Tanggal'))
                        ->native(false)
                        ->afterOrEqual('date_from')
                        ->visible(fn (Get $get): bool => $get('report_type') !== 'annual_matrix'
                            && $get('period_preset') === ExecutivePdfPeriodResolver::PRESET_CUSTOM)
                        ->required(fn (Get $get): bool => $get('report_type') !== 'annual_matrix'
                            && $get('period_preset') === ExecutivePdfPeriodResolver::PRESET_CUSTOM),

                    Select::make('matrix_year')
                        ->label(__('Tahun Matriks'))
                        ->options(fn (): array => $this->buildAvailableYearOptions())
                        ->default(fn (): int => $this->resolveDefaultMatrixYear())
                        ->visible(fn (Get $get): bool => $get('report_type') === 'annual_matrix')
                        ->required(fn (Get $get): bool => $get('report_type') === 'annual_matrix')
                        ->native(false),

                    Select::make('matrix_unit')
                        ->label(__('Cakupan Unit Layanan'))
                        ->options(fn (): array => array_merge(
                            ['all' => __('Semua Layanan (IGD, Rawat Jalan, Rawat Inap)')],
                            QuestionnaireResponse::TYPES,
                        ))
                        ->default('all')
                        ->visible(fn (Get $get): bool => $get('report_type') === 'annual_matrix')
                        ->native(false),

                    Select::make('matrix_source')
                        ->label(__('Kanal Pengisian'))
                        ->options(fn (): array => [
                            'all' => __('Semua Kanal'),
                            'qr_barcode' => __('Kode QR'),
                            'web_public' => __('Website'),
                        ])
                        ->default('all')
                        ->visible(fn (Get $get): bool => $get('report_type') === 'annual_matrix')
                        ->native(false),

                    Checkbox::make('include_baseline')
                        ->label(__('Sertakan data baseline historis pada bulan yang belum memiliki respons live'))
                        ->default(true)
                        ->visible(fn (Get $get): bool => $get('report_type') === 'annual_matrix'),

                    Checkbox::make('include_signature')
                        ->label(__('Sertakan blok tanda tangan pengesahan (Komite Mutu / Direktur RS)'))
                        ->default(true),

                    Placeholder::make('pdf_privacy_notice')
                        ->hiddenLabel()
                        ->content(__('Isi dokumen PDF tetap baku Bahasa Indonesia untuk keseragaman akreditasi RS, bebas saran teks bebas/PII pasien, serta tercatat pada Log Audit.')),
                ])
                ->action(function (array $data) {
                    /** @var User $actor */
                    $actor = Auth::user();
                    $reportType = (string) ($data['report_type'] ?? 'period_executive');

                    try {
                        if ($reportType === 'annual_matrix') {
                            $matrixUnit = ($data['matrix_unit'] ?? 'all') === 'all' ? null : (string) $data['matrix_unit'];
                            $matrixSource = (string) ($data['matrix_source'] ?? 'all');

                            return app(QuestionnaireExecutivePdfService::class)->exportAnnualMatrix(
                                year: (int) ($data['matrix_year'] ?? $this->resolveDefaultMatrixYear()),
                                actor: $actor,
                                selectedUnit: $matrixUnit,
                                sourceFilter: $matrixSource,
                                includeBaseline: (bool) ($data['include_baseline'] ?? true),
                                includeSignature: (bool) ($data['include_signature'] ?? true),
                            );
                        }

                        $query = $this->getFilteredTableQuery();
                        $filters = (array) ($this->tableFilters ?? []);
                        $tableUnit = filled($filters['questionnaire_type']['value'] ?? null)
                            ? (string) $filters['questionnaire_type']['value']
                            : null;
                        $preset = (string) ($data['period_preset'] ?? ExecutivePdfPeriodResolver::PRESET_ACTIVE_FILTERS);
                        $selectedUnit = $preset === ExecutivePdfPeriodResolver::PRESET_ACTIVE_FILTERS
                            ? $tableUnit
                            : (($data['unit_scope'] ?? 'all') === 'all' ? null : (string) $data['unit_scope']);

                        return app(QuestionnaireExecutivePdfService::class)->export(
                            tableFilteredQuery: $query,
                            actor: $actor,
                            periodPreset: $preset,
                            customFrom: filled($data['date_from'] ?? null) ? (string) $data['date_from'] : null,
                            customTo: filled($data['date_to'] ?? null) ? (string) $data['date_to'] : null,
                            selectedUnit: $selectedUnit,
                            includeSignature: (bool) ($data['include_signature'] ?? true),
                            safeTableFilters: $this->extractSafeFilterContext($tableUnit),
                        );
                    } catch (ExportAbortedException $e) {
                        Notification::make()
                            ->warning()
                            ->title($e->title)
                            ->body($e->getMessage())
                            ->send();

                        return null;
                    }
                }),

            Action::make('exportData')
                ->label(__('Ekspor Data'))
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('primary')
                ->visible(fn (): bool => Gate::allows('export', QuestionnaireResponse::class))
                ->authorize(fn (): bool => Gate::allows('export', QuestionnaireResponse::class))
                ->modalHeading(__('Ekspor Data Kuesioner Kepuasan'))
                ->modalDescription(__('Excel (.xlsx) menghasilkan 1 workbook terpadu berisi Matriks Bulanan Jan-Des (formula aktif), Demografi & Likert 1-4, serta sheet data mentah per unit. CSV menghasilkan data mentah datar.'))
                ->modalSubmitActionLabel(__('Unduh Berkas'))
                ->schema([
                    Select::make('format')
                        ->label(__('Format Berkas'))
                        ->options(fn (): array => [
                            'xlsx' => __('Excel (.xlsx) — Direkomendasikan'),
                            'csv' => __('CSV (UTF-8)'),
                        ])
                        ->default('xlsx')
                        ->live()
                        ->required()
                        ->native(false),

                    Select::make('matrix_year')
                        ->label(__('Tahun Matriks Bulanan'))
                        ->options(fn (): array => $this->buildAvailableYearOptions())
                        ->default(fn (): int => $this->resolveDefaultMatrixYear())
                        ->visible(fn (Get $get): bool => $get('format') !== 'csv')
                        ->required(fn (Get $get): bool => $get('format') !== 'csv')
                        ->native(false),

                    Checkbox::make('include_baseline')
                        ->label(__('Sertakan data baseline historis pada bulan yang belum memiliki respons live'))
                        ->default(true)
                        ->visible(fn (Get $get): bool => $get('format') !== 'csv'),

                    Placeholder::make('audit_export_notice')
                        ->hiddenLabel()
                        ->content(__('Header kolom dan skala pertanyaan tetap baku Bahasa Indonesia (siap olah Pivot Table). Setiap ekspor dicatat ke Log Audit.')),
                ])
                ->action(function (array $data) {
                    /** @var User $actor */
                    $actor = Auth::user();
                    $query = $this->getFilteredTableQuery();
                    $filters = (array) ($this->tableFilters ?? []);
                    $selectedUnit = filled($filters['questionnaire_type']['value'] ?? null)
                        ? (string) $filters['questionnaire_type']['value']
                        : null;
                    $selectedSource = filled($filters['source']['value'] ?? null)
                        ? (string) $filters['source']['value']
                        : null;

                    try {
                        return app(QuestionnaireExportService::class)->export(
                            filteredQuery: $query,
                            actor: $actor,
                            format: (string) ($data['format'] ?? 'xlsx'),
                            selectedUnit: $selectedUnit,
                            safeFilters: $this->extractSafeFilterContext($selectedUnit),
                            matrixYear: (int) ($data['matrix_year'] ?? $this->resolveDefaultMatrixYear()),
                            sourceFilter: $selectedSource,
                            includeBaseline: (bool) ($data['include_baseline'] ?? true),
                        );
                    } catch (ExportAbortedException $e) {
                        Notification::make()
                            ->warning()
                            ->title($e->title)
                            ->body($e->getMessage())
                            ->send();

                        return null;
                    }
                }),
        ];
    }

    /**
     * @return array<int, string>
     */
    private function buildAvailableYearOptions(): array
    {
        $options = [];
        foreach (app(QuestionnaireMonthlyMatrixService::class)->availableYears() as $year) {
            $options[$year] = (string) $year;
        }

        return $options;
    }

    /**
     * @return array<int, string>
     */
    private function buildImportYearOptions(): array
    {
        $currentYear = (int) now((string) config('app.timezone', 'Asia/Jakarta'))->year;
        $options = [];
        for ($yr = $currentYear + 1; $yr >= $currentYear - 4; $yr--) {
            $options[$yr] = (string) $yr;
        }

        return $options;
    }

    private function resolveDefaultMatrixYear(): int
    {
        $years = app(QuestionnaireMonthlyMatrixService::class)->availableYears();

        return $years[0] ?? (int) now((string) config('app.timezone', 'Asia/Jakarta'))->year;
    }

    /**
     * @return array<string, mixed>
     */
    private function extractSafeFilterContext(?string $selectedUnit): array
    {
        $filters = (array) ($this->tableFilters ?? []);

        return array_filter([
            'questionnaire_type' => $selectedUnit,
            'source' => filled($filters['source']['value'] ?? null) ? (string) $filters['source']['value'] : null,
            'date_from' => filled($filters['submitted_at']['from'] ?? null) ? (string) $filters['submitted_at']['from'] : null,
            'date_to' => filled($filters['submitted_at']['until'] ?? null) ? (string) $filters['submitted_at']['until'] : null,
            'has_search_query' => filled($this->tableSearch),
        ], static fn ($value): bool => $value !== null);
    }
}
