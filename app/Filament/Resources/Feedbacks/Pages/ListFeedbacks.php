<?php

declare(strict_types=1);

namespace App\Filament\Resources\Feedbacks\Pages;

use App\Exceptions\ExportAbortedException;
use App\Filament\Resources\Feedbacks\FeedbackResource;
use App\Models\Feedback;
use App\Models\User;
use App\Services\Export\ExecutivePdfPeriodResolver;
use App\Services\Export\FeedbackExecutivePdfService;
use App\Services\Export\FeedbackExportService;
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

class ListFeedbacks extends ListRecords
{
    protected static string $resource = FeedbackResource::class;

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
                ->visible(fn (): bool => Gate::allows('export', Feedback::class))
                ->authorize(fn (): bool => Gate::allows('export', Feedback::class))
                ->modalHeading(__('Unduh Laporan Eksekutif SLA & Kritik Saran (PDF)'))
                ->modalDescription(__('Menghasilkan ringkasan mutu A4 siap akreditasi (kepatuhan SLA, prioritas, unit PIC, dan kategori keluhan) tanpa identitas pribadi pasien.'))
                ->modalSubmitActionLabel(__('Unduh PDF'))
                ->schema([
                    Select::make('period_preset')
                        ->label(__('Periode Laporan'))
                        ->options(fn (): array => ExecutivePdfPeriodResolver::options())
                        ->default(ExecutivePdfPeriodResolver::PRESET_ACTIVE_FILTERS)
                        ->live()
                        ->required()
                        ->native(false),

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
                        ->content(__('Isi dokumen PDF tetap baku Bahasa Indonesia untuk keseragaman akreditasi RS, bebas PII pasien dan catatan internal, serta tercatat pada Log Audit.')),
                ])
                ->action(function (array $data) {
                    /** @var User $actor */
                    $actor = Auth::user();
                    $query = $this->getFilteredTableQuery();

                    try {
                        return app(FeedbackExecutivePdfService::class)->export(
                            tableFilteredQuery: $query,
                            actor: $actor,
                            periodPreset: (string) ($data['period_preset'] ?? ExecutivePdfPeriodResolver::PRESET_ACTIVE_FILTERS),
                            customFrom: filled($data['date_from'] ?? null) ? (string) $data['date_from'] : null,
                            customTo: filled($data['date_to'] ?? null) ? (string) $data['date_to'] : null,
                            includeSignature: (bool) ($data['include_signature'] ?? true),
                            safeTableFilters: $this->extractSafeFilterContext(),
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
                ->visible(fn (): bool => Gate::allows('export', Feedback::class))
                ->authorize(fn (): bool => Gate::allows('export', Feedback::class))
                ->modalHeading(__('Ekspor Data Kritik & Saran'))
                ->modalDescription(__('Ekspor otomatis mengikuti seluruh filter aktif tabel saat ini. Header file selalu baku Bahasa Indonesia dan setiap ekspor dicatat ke Log Audit tanpa PII.'))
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

                    Checkbox::make('anonymized')
                        ->label(__('Mode Anonim (Sembunyikan Nama Pelapor, Nama Pasien, dan Nomor Telepon)'))
                        ->helperText(__('Aktifkan untuk menghasilkan lampiran siap presentasi rapat manajemen atau akreditasi tanpa identitas pribadi pasien.'))
                        ->default(false),

                    Placeholder::make('internal_note_notice')
                        ->hiddenLabel()
                        ->content(fn (): string => Auth::user()?->isSuperAdmin()
                            ? __('Sebagai Super Admin, kolom Catatan Internal akan disertakan secara otomatis.')
                            : __('Kolom Catatan Internal tidak disertakan (eksklusif Super Admin).')),
                ])
                ->action(function (array $data) {
                    /** @var User $actor */
                    $actor = Auth::user();
                    $query = $this->getFilteredTableQuery();

                    try {
                        return app(FeedbackExportService::class)->export(
                            filteredQuery: $query,
                            actor: $actor,
                            format: (string) ($data['format'] ?? 'xlsx'),
                            anonymized: (bool) ($data['anonymized'] ?? false),
                            safeFilters: $this->extractSafeFilterContext(),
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
     * Hanya catat filter terstruktur non-PII (JANGAN pernah menyalin teks bebas tableSearch ke audit_logs).
     *
     * @return array<string, mixed>
     */
    private function extractSafeFilterContext(): array
    {
        $filters = (array) ($this->tableFilters ?? []);

        return array_filter([
            'status' => filled($filters['status']['value'] ?? null) ? (string) $filters['status']['value'] : null,
            'priority' => filled($filters['priority']['value'] ?? null) ? (string) $filters['priority']['value'] : null,
            'assigned_unit' => filled($filters['assigned_unit']['value'] ?? null) ? (string) $filters['assigned_unit']['value'] : null,
            'sla_status' => filled($filters['sla_status']['value'] ?? null) ? (string) $filters['sla_status']['value'] : null,
            'unresolved' => (bool) ($filters['unresolved']['isActive'] ?? false) ?: null,
            'date_from' => filled($filters['submitted_at']['from'] ?? null) ? (string) $filters['submitted_at']['from'] : null,
            'date_to' => filled($filters['submitted_at']['until'] ?? null) ? (string) $filters['submitted_at']['until'] : null,
            'has_search_query' => filled($this->tableSearch),
        ], static fn ($value): bool => $value !== null);
    }
}
