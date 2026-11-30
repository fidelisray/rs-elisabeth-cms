<?php

declare(strict_types=1);

namespace App\Filament\Resources\Questionnaires\Pages;

use App\Exceptions\ExportAbortedException;
use App\Filament\Resources\Questionnaires\QuestionnaireResource;
use App\Filament\Widgets\QuestionnaireSatisfactionChartWidget;
use App\Models\QuestionnaireResponse;
use App\Models\User;
use App\Services\Export\ExecutivePdfPeriodResolver;
use App\Services\Export\QuestionnaireExecutivePdfService;
use App\Services\Export\QuestionnaireExportService;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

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
            Action::make('exportPdf')
                ->label(__('Laporan PDF'))
                ->icon(Heroicon::OutlinedDocumentChartBar)
                ->color('gray')
                ->outlined()
                ->visible(fn (): bool => Gate::allows('export', QuestionnaireResponse::class))
                ->authorize(fn (): bool => Gate::allows('export', QuestionnaireResponse::class))
                ->modalHeading(__('Unduh Laporan Eksekutif Kepuasan Pasien (PDF)'))
                ->modalDescription(__('Menghasilkan ringkasan mutu A4 siap akreditasi (perbandingan skor unit IGD/Rawat Jalan/Rawat Inap, tren kepuasan, demografi, serta 3 aspek tertinggi dan perlu perhatian).'))
                ->modalSubmitActionLabel(__('Unduh PDF'))
                ->fillForm(function (): array {
                    $filters = (array) ($this->tableFilters ?? []);
                    $activeUnit = filled($filters['questionnaire_type']['value'] ?? null)
                        ? (string) $filters['questionnaire_type']['value']
                        : 'all';

                    return [
                        'period_preset' => ExecutivePdfPeriodResolver::PRESET_ACTIVE_FILTERS,
                        'unit_scope' => $activeUnit,
                        'include_signature' => true,
                    ];
                })
                ->schema([
                    Select::make('period_preset')
                        ->label(__('Periode Laporan'))
                        ->options(fn (): array => ExecutivePdfPeriodResolver::options())
                        ->default(ExecutivePdfPeriodResolver::PRESET_ACTIVE_FILTERS)
                        ->live()
                        ->required()
                        ->native(false),

                    Select::make('unit_scope')
                        ->label(__('Cakupan Unit Layanan'))
                        ->options(fn (): array => array_merge(
                            ['all' => __('Semua Layanan (IGD, Rawat Jalan, Rawat Inap)')],
                            QuestionnaireResponse::TYPES,
                        ))
                        ->default('all')
                        ->native(false)
                        ->visible(fn (Get $get): bool => $get('period_preset') !== ExecutivePdfPeriodResolver::PRESET_ACTIVE_FILTERS),

                    DatePicker::make('date_from')
                        ->label(__('Dari Tanggal'))
                        ->native(false)
                        ->visible(fn (Get $get): bool => $get('period_preset') === ExecutivePdfPeriodResolver::PRESET_CUSTOM)
                        ->required(fn (Get $get): bool => $get('period_preset') === ExecutivePdfPeriodResolver::PRESET_CUSTOM),

                    DatePicker::make('date_to')
                        ->label(__('Sampai Tanggal'))
                        ->native(false)
                        ->afterOrEqual('date_from')
                        ->visible(fn (Get $get): bool => $get('period_preset') === ExecutivePdfPeriodResolver::PRESET_CUSTOM)
                        ->required(fn (Get $get): bool => $get('period_preset') === ExecutivePdfPeriodResolver::PRESET_CUSTOM),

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
                    $query = $this->getFilteredTableQuery();
                    $filters = (array) ($this->tableFilters ?? []);
                    $tableUnit = filled($filters['questionnaire_type']['value'] ?? null)
                        ? (string) $filters['questionnaire_type']['value']
                        : null;
                    $preset = (string) ($data['period_preset'] ?? ExecutivePdfPeriodResolver::PRESET_ACTIVE_FILTERS);
                    $selectedUnit = $preset === ExecutivePdfPeriodResolver::PRESET_ACTIVE_FILTERS
                        ? $tableUnit
                        : (($data['unit_scope'] ?? 'all') === 'all' ? null : (string) $data['unit_scope']);

                    try {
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
                ->modalDescription(__('Ekspor otomatis mengikuti filter layanan dan rentang tanggal aktif tabel. Jika semua layanan dipilih, berkas Excel (.xlsx) otomatis dipisahkan ke 3 worksheet (IGD, Rawat Jalan, Rawat Inap).'))
                ->modalSubmitActionLabel(__('Unduh Berkas'))
                ->schema([
                    Select::make('format')
                        ->label(__('Format Berkas'))
                        ->options(fn (): array => [
                            'xlsx' => __('Excel (.xlsx) — Direkomendasikan'),
                            'csv' => __('CSV (UTF-8)'),
                        ])
                        ->default('xlsx')
                        ->required()
                        ->native(false),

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

                    try {
                        return app(QuestionnaireExportService::class)->export(
                            filteredQuery: $query,
                            actor: $actor,
                            format: (string) ($data['format'] ?? 'xlsx'),
                            selectedUnit: $selectedUnit,
                            safeFilters: $this->extractSafeFilterContext($selectedUnit),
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
    private function extractSafeFilterContext(?string $selectedUnit): array
    {
        $filters = (array) ($this->tableFilters ?? []);

        return array_filter([
            'questionnaire_type' => $selectedUnit,
            'date_from' => filled($filters['submitted_at']['from'] ?? null) ? (string) $filters['submitted_at']['from'] : null,
            'date_to' => filled($filters['submitted_at']['until'] ?? null) ? (string) $filters['submitted_at']['until'] : null,
            'has_search_query' => filled($this->tableSearch),
        ], static fn ($value): bool => $value !== null);
    }
}
