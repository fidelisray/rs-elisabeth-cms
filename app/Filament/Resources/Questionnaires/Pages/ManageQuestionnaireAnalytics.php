<?php

declare(strict_types=1);

namespace App\Filament\Resources\Questionnaires\Pages;

use App\Exceptions\ExportAbortedException;
use App\Filament\Resources\Questionnaires\QuestionnaireResource;
use App\Models\QuestionnaireResponse;
use App\Models\User;
use App\Services\Export\QuestionnaireExecutivePdfService;
use App\Services\Export\QuestionnaireExportService;
use App\Services\QuestionnaireBaselineImportService;
use App\Services\QuestionnaireMonthlyMatrixService;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithPagination;
use Throwable;

class ManageQuestionnaireAnalytics extends Page
{
    use WithPagination;

    protected static string $resource = QuestionnaireResource::class;

    protected string $view = 'filament.resources.questionnaires.pages.manage-questionnaire-analytics';

    public int $year = 2026;

    public string $unit = 'all';

    public string $source = 'all';

    public bool $includeBaseline = true;

    public string $activeTab = 'matrix';

    public string $suggestionMonth = 'all';

    public string $suggestionSearch = '';

    public static function canAccess(array $parameters = []): bool
    {
        return Gate::allows('viewAny', QuestionnaireResponse::class);
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);

        $availableYears = app(QuestionnaireMonthlyMatrixService::class)->availableYears();
        $this->year = $availableYears[0] ?? (int) now((string) config('app.timezone', 'Asia/Jakarta'))->year;
    }

    public function getTitle(): string
    {
        return __('Analisa Bulanan Kepuasan Pasien');
    }

    public function getSubheading(): ?string
    {
        return __('Matriks capaian tahunan Jan-Des per 13 dimensi, demografi & skor Likert 1-4, serta tinjauan saran pasien.');
    }

    /**
     * @return array<int|string, string>
     */
    public function getBreadcrumbs(): array
    {
        return [
            QuestionnaireResource::getUrl('index') => QuestionnaireResource::getPluralModelLabel(),
            __('Analisa Bulanan'),
        ];
    }

    public function setActiveTab(string $tab): void
    {
        if (in_array($tab, ['matrix', 'demographics', 'suggestions'], true)) {
            $this->activeTab = $tab;
        }
    }

    public function updatedYear(): void
    {
        $this->resetPage();
    }

    public function updatedUnit(): void
    {
        $this->unit = QuestionnaireMonthlyMatrixService::normalizeUnit($this->unit);
        $this->resetPage();
    }

    public function updatedSource(): void
    {
        $this->source = QuestionnaireMonthlyMatrixService::normalizeSource($this->source);
        $this->resetPage();
    }

    public function updatedSuggestionMonth(): void
    {
        $this->resetPage();
    }

    public function updatedSuggestionSearch(): void
    {
        $this->resetPage();
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('backToList')
                ->label(__('Daftar Respons'))
                ->icon(Heroicon::OutlinedArrowLeft)
                ->color('gray')
                ->outlined()
                ->url(fn (): string => QuestionnaireResource::getUrl('index')),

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
                        ->default(fn (): int => $this->year)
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
                            year: (int) ($data['year'] ?? $this->year),
                            actor: $actor,
                            overwrite: (bool) ($data['overwrite'] ?? false),
                            dryRun: false,
                            sourceNote: 'panel_excel_import',
                        );

                        $this->year = $summary['year'];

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

            Action::make('downloadPdfMatrix')
                ->label(__('Unduh PDF Matriks'))
                ->icon(Heroicon::OutlinedDocumentChartBar)
                ->color('gray')
                ->outlined()
                ->visible(fn (): bool => Gate::allows('export', QuestionnaireResponse::class))
                ->authorize(fn (): bool => Gate::allows('export', QuestionnaireResponse::class))
                ->modalHeading(__('Unduh PDF Matriks Capaian Tahunan'))
                ->modalDescription(__('Menghasilkan laporan A4 Landscape monokrom 14 kolom (Jan-Des + Rata-rata) sesuai filter tahun, unit, dan kanal aktif.'))
                ->modalSubmitActionLabel(__('Unduh PDF'))
                ->schema([
                    Checkbox::make('include_signature')
                        ->label(__('Sertakan blok tanda tangan pengesahan (Komite Mutu / Direktur RS)'))
                        ->default(true),

                    Placeholder::make('matrix_pdf_privacy_notice')
                        ->hiddenLabel()
                        ->content(__('Isi dokumen PDF tetap baku Bahasa Indonesia untuk keseragaman akreditasi RS, bebas saran teks bebas/PII pasien, serta tercatat pada Log Audit.')),
                ])
                ->action(function (array $data) {
                    /** @var User $actor */
                    $actor = Auth::user();

                    try {
                        return app(QuestionnaireExecutivePdfService::class)->exportAnnualMatrix(
                            year: $this->year,
                            actor: $actor,
                            selectedUnit: $this->unit === 'all' ? null : $this->unit,
                            sourceFilter: $this->source,
                            includeBaseline: $this->includeBaseline,
                            includeSignature: (bool) ($data['include_signature'] ?? true),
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

            Action::make('downloadExcelWorkbook')
                ->label(__('Ekspor Excel (.xlsx)'))
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('primary')
                ->visible(fn (): bool => Gate::allows('export', QuestionnaireResponse::class))
                ->authorize(fn (): bool => Gate::allows('export', QuestionnaireResponse::class))
                ->action(function () {
                    /** @var User $actor */
                    $actor = Auth::user();
                    $timezone = (string) config('app.timezone', 'Asia/Jakarta');
                    $yearStart = Carbon::create($this->year, 1, 1, 0, 0, 0, $timezone);
                    $yearEnd = Carbon::create($this->year, 12, 31, 23, 59, 59, $timezone);

                    $query = QuestionnaireResponse::query()
                        ->whereRaw('COALESCE(submitted_at, created_at) >= ?', [$yearStart->toDateTimeString()])
                        ->whereRaw('COALESCE(submitted_at, created_at) <= ?', [$yearEnd->toDateTimeString()]);

                    $selectedUnit = $this->unit === 'all' ? null : $this->unit;
                    if ($selectedUnit !== null) {
                        $query->where('questionnaire_type', $selectedUnit);
                    }
                    if ($this->source !== 'all') {
                        $query->where('source', $this->source);
                    }

                    try {
                        return app(QuestionnaireExportService::class)->export(
                            filteredQuery: $query,
                            actor: $actor,
                            format: 'xlsx',
                            selectedUnit: $selectedUnit,
                            safeFilters: array_filter([
                                'year' => $this->year,
                                'questionnaire_type' => $selectedUnit,
                                'source' => $this->source !== 'all' ? $this->source : null,
                            ], static fn ($v): bool => $v !== null),
                            matrixYear: $this->year,
                            sourceFilter: $this->source,
                            includeBaseline: $this->includeBaseline,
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
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $service = app(QuestionnaireMonthlyMatrixService::class);
        $availableYears = $service->availableYears();
        if (! in_array($this->year, $availableYears, true)) {
            $availableYears[] = $this->year;
            rsort($availableYears);
        }

        $report = $service->buildAnnualReport(
            year: $this->year,
            unit: $this->unit,
            source: $this->source,
            includeBaseline: $this->includeBaseline,
        );

        $suggestionsPaginator = null;
        if ($this->activeTab === 'suggestions') {
            $monthInt = ctype_digit($this->suggestionMonth) ? (int) $this->suggestionMonth : null;
            /** @var LengthAwarePaginator $suggestionsPaginator */
            $suggestionsPaginator = $service->querySuggestions(
                year: $this->year,
                month: $monthInt,
                unit: $this->unit,
                source: $this->source,
                search: $this->suggestionSearch,
            )->paginate(15);
        }

        return [
            'availableYears' => $availableYears,
            'report' => $report,
            'suggestionsPaginator' => $suggestionsPaginator,
            'unitOptions' => array_merge(
                ['all' => __('Semua Unit Layanan')],
                QuestionnaireResponse::TYPES,
            ),
            'sourceOptions' => [
                'all' => __('Semua Kanal'),
                'qr_barcode' => __('Kode QR'),
                'web_public' => __('Website'),
            ],
            'monthOptions' => QuestionnaireMonthlyMatrixService::MONTH_LABELS,
        ];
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
}
