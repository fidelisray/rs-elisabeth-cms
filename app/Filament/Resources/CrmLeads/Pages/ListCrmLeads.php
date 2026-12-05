<?php

declare(strict_types=1);

namespace App\Filament\Resources\CrmLeads\Pages;

use App\Exceptions\ExportAbortedException;
use App\Filament\Resources\CrmLeads\CrmLeadResource;
use App\Filament\Resources\CrmLeads\Widgets\CrmLeadConversionStatsWidget;
use App\Models\CrmLead;
use App\Models\User;
use App\Services\Export\CrmLeadExportService;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class ListCrmLeads extends ListRecords
{
    protected static string $resource = CrmLeadResource::class;

    /**
     * @return array<class-string>
     */
    protected function getHeaderWidgets(): array
    {
        return [
            CrmLeadConversionStatsWidget::class,
        ];
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportData')
                ->label(__('Ekspor Data'))
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('primary')
                ->visible(fn (): bool => Gate::allows('export', CrmLead::class))
                ->authorize(fn (): bool => Gate::allows('export', CrmLead::class))
                ->modalHeading(__('Ekspor Data Prospek Pasien'))
                ->modalDescription(__('Ekspor otomatis mengikuti filter aktif tabel saat ini. Header kolom selalu baku Bahasa Indonesia dan setiap ekspor dicatat ke Log Audit tanpa PII.'))
                ->modalSubmitActionLabel(__('Unduh Berkas'))
                ->schema([
                    Select::make('format')
                        ->label(__('Format Berkas'))
                        ->options(fn (): array => [
                            'xlsx' => __('Excel (.xlsx)'),
                            'csv' => __('CSV (UTF-8)'),
                        ])
                        ->default('xlsx')
                        ->required()
                        ->native(false),

                    Checkbox::make('anonymized')
                        ->label(__('Mode Anonim (Sembunyikan Nama Prospek, Nomor Telepon, dan Email)'))
                        ->helperText(__('Aktifkan untuk menghasilkan lampiran evaluasi kampanye tanpa identitas pribadi prospek.'))
                        ->default(false),

                    Placeholder::make('audit_lead_export_notice')
                        ->hiddenLabel()
                        ->content(__('Setiap ekspor dicatat ke Log Audit tanpa menyalin nama, nomor telepon, email, maupun pesan prospek.')),
                ])
                ->action(function (array $data) {
                    /** @var User $actor */
                    $actor = Auth::user();
                    $query = $this->getFilteredTableQuery();

                    try {
                        return app(CrmLeadExportService::class)->export(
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
     * @return array<string, mixed>
     */
    private function extractSafeFilterContext(): array
    {
        $filters = (array) ($this->tableFilters ?? []);

        return array_filter([
            'status' => filled($filters['status']['value'] ?? null) ? (string) $filters['status']['value'] : null,
            'source_type' => filled($filters['source_type']['value'] ?? null) ? (string) $filters['source_type']['value'] : null,
            'lead_topic_id' => filled($filters['lead_topic_id']['value'] ?? null) ? (int) $filters['lead_topic_id']['value'] : null,
            'assigned_to_user_id' => filled($filters['assigned_to_user_id']['value'] ?? null) ? (int) $filters['assigned_to_user_id']['value'] : null,
            'date_from' => filled($filters['submitted_at']['from'] ?? null) ? (string) $filters['submitted_at']['from'] : null,
            'date_to' => filled($filters['submitted_at']['until'] ?? null) ? (string) $filters['submitted_at']['until'] : null,
            'has_search_query' => filled($this->tableSearch),
        ], static fn ($value): bool => $value !== null);
    }
}
