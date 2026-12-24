<?php

declare(strict_types=1);

namespace App\Filament\Resources\CrmLeads;

use App\Actions\UpdateCrmLeadPipeline;
use App\Enums\AdminNavigationGroup;
use App\Enums\CrmLeadSourceType;
use App\Enums\CrmLeadStatus;
use App\Filament\Resources\CrmLeads\Pages\ListCrmLeads;
use App\Filament\Resources\CrmLeads\Pages\ViewCrmLead;
use App\Filament\Resources\CrmLeads\Support\CrmLeadPresenter;
use App\Filament\Support\ContentTrashActions;
use App\Filament\Support\GlobalSearchMeta;
use App\Filament\Support\SubmissionSourcePresenter;
use App\Models\CrmLead;
use App\Models\CrmLeadTopic;
use App\Models\User;
use App\Services\DashboardKpiService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\ToggleButtons;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;
use UnitEnum;

class CrmLeadResource extends Resource
{
    protected static ?string $model = CrmLead::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::PatientFeedback;

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'crm-leads';

    protected static ?string $recordTitleAttribute = 'lead_code';

    protected static int $globalSearchResultsLimit = GlobalSearchMeta::RESULTS_LIMIT;

    protected static ?int $globalSearchSort = 13;

    /**
     * Search only non-PII lead code and content/topic snapshot so visitor contacts stay out of Global Search.
     *
     * @return array<string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        return ['lead_code', 'source_title_snapshot'];
    }

    /**
     * @return Builder<CrmLead>
     */
    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return CrmLead::query()
            ->with(['leadTopic:id,name,slug'])
            ->select(['id', 'lead_code', 'source_type', 'source_title_snapshot', 'lead_topic_id', 'status']);
    }

    /**
     * @return array<string, string>
     */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        if (! $record instanceof CrmLead) {
            return [];
        }

        $topic = filled($record->source_title_snapshot)
            ? Str::limit(trim((string) $record->source_title_snapshot), 60, '...')
            : ($record->leadTopic?->displayLabel() ?? '-');

        return [
            __('Sumber Konten') => $record->sourceTypeEnum()->label(),
            __('Topik Prospek') => $topic,
            __('Status') => $record->statusEnum()->label(),
        ];
    }

    public static function getGlobalSearchResultUrl(Model $record): ?string
    {
        return GlobalSearchMeta::safeResourceUrl(static::class, $record);
    }

    protected static bool $hasTitleCaseModelLabel = false;

    public static function getNavigationLabel(): string
    {
        return __('Prospek Pasien');
    }

    public static function getModelLabel(): string
    {
        return __('model.crm_lead');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Prospek Pasien');
    }

    public static function getNavigationBadge(): ?string
    {
        try {
            $newCount = app(DashboardKpiService::class)->getNewCrmLeadsCount();

            return $newCount > 0 ? (string) $newCount : null;
        } catch (Throwable) {
            return null;
        }
    }

    public static function getNavigationBadgeColor(): string|array|null
    {
        return 'info';
    }

    /**
     * @return Builder<CrmLead>
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['assignedUser:id,name,email', 'leadTopic:id,name,slug']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordUrl(ContentTrashActions::recordUrl(static::class))
            ->columns([
                TextColumn::make('lead_code')
                    ->label(__('Kode'))
                    ->searchable()
                    ->sortable()
                    ->copyable(),

                TextColumn::make('full_name')
                    ->label(__('Nama Prospek'))
                    ->description(fn (CrmLead $record): string => $record->phone_number)
                    ->searchable(['full_name', 'phone_number', 'email']),

                TextColumn::make('source_type')
                    ->label(__('Sumber Konten'))
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => CrmLeadSourceType::tryFrom((string) $state)?->label() ?? '-')
                    ->color(fn (?string $state): string => CrmLeadSourceType::tryFrom((string) $state)?->color() ?? 'gray')
                    ->description(fn (CrmLead $record): ?string => $record->source_title_snapshot),

                TextColumn::make('status')
                    ->label(__('Status Pipeline'))
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => CrmLeadStatus::tryFrom((string) $state)?->label() ?? '-')
                    ->color(fn (?string $state): string => CrmLeadStatus::tryFrom((string) $state)?->color() ?? 'gray'),

                TextColumn::make('assignedUser.name')
                    ->label(__('PIC Marketing'))
                    ->placeholder(__('Belum Ditugaskan'))
                    ->sortable(),

                TextColumn::make('submitted_at')
                    ->label(__('Waktu Masuk'))
                    ->dateTime('d M Y, H:i')
                    ->sortable(),
            ])
            ->defaultSort('submitted_at', 'desc')
            ->filters([
                ContentTrashActions::trashedFilter(),

                SelectFilter::make('status')
                    ->label(__('Status Pipeline'))
                    ->options(fn (): array => CrmLeadStatus::options()),

                SelectFilter::make('source_type')
                    ->label(__('Sumber Konten'))
                    ->options(fn (): array => CrmLeadSourceType::options()),

                SelectFilter::make('lead_topic_id')
                    ->label(__('Topik Prospek'))
                    ->options(fn (): array => CrmLeadTopic::query()
                        ->orderBy('sort_order')
                        ->orderBy('id')
                        ->get()
                        ->mapWithKeys(fn (CrmLeadTopic $topic): array => [$topic->id => $topic->displayLabel('id')])
                        ->all()),

                SelectFilter::make('assigned_to_user_id')
                    ->label(__('PIC Marketing'))
                    ->options(fn (): array => CrmLead::eligiblePicUsersQuery()
                        ->pluck('name', 'id')
                        ->all()),

                Filter::make('submitted_at')
                    ->label(__('Rentang Tanggal Masuk'))
                    ->schema([
                        DatePicker::make('from')->label(__('Dari Tanggal')),
                        DatePicker::make('until')->label(__('Sampai Tanggal')),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when($data['from'] ?? null, fn (Builder $q, $date): Builder => $q->whereDate('submitted_at', '>=', $date))
                            ->when($data['until'] ?? null, fn (Builder $q, $date): Builder => $q->whereDate('submitted_at', '<=', $date));
                    }),
            ])
            ->recordActions([
                ViewAction::make()
                    ->visible(fn (CrmLead $record): bool => ! $record->trashed()),
                self::makePipelineAction(),
                Action::make('whatsapp')
                    ->label(__('WhatsApp'))
                    ->icon(Heroicon::OutlinedPhone)
                    ->color('success')
                    ->url(fn (CrmLead $record): ?string => $record->whatsappUrl())
                    ->openUrlInNewTab()
                    ->visible(fn (CrmLead $record): bool => ! $record->trashed() && $record->whatsappUrl() !== null),
                DeleteAction::make()
                    ->visible(fn (CrmLead $record): bool => ! $record->trashed() && Gate::allows('delete', $record)),
                ContentTrashActions::restoreAction(),
                ContentTrashActions::forceDeleteAction(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    ContentTrashActions::restoreBulkAction(),
                    ContentTrashActions::forceDeleteBulkAction(),
                ]),
            ])
            ->checkIfRecordIsSelectableUsing(fn (): bool => Auth::user()?->hasRole('super_admin') ?? false)
            ->paginationPageOptions([10, 25, 50]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->extraAttributes(['class' => 'rse-lead-infolist'])
            ->components([
                Section::make(__('Progres Pipeline'))
                    ->extraAttributes(['class' => 'rse-lead-section rse-lead-stepper-section'])
                    ->schema([
                        ViewEntry::make('pipeline_stepper')
                            ->hiddenLabel()
                            ->view('filament.resources.crm-leads.components.pipeline-stepper'),
                    ]),

                Grid::make(['default' => 1, 'lg' => 3])
                    ->extraAttributes(['class' => 'rse-lead-grid'])
                    ->schema([
                        Grid::make(1)
                            ->columnSpan(['default' => 1, 'lg' => 2])
                            ->extraAttributes(['class' => 'rse-lead-col rse-lead-col-left'])
                            ->schema([
                                Section::make(__('Pesan Permintaan'))
                                    ->extraAttributes(['class' => 'rse-lead-section rse-lead-message-section'])
                                    ->schema([
                                        TextEntry::make('message')
                                            ->hiddenLabel()
                                            ->placeholder('-')
                                            ->extraEntryWrapperAttributes(['class' => 'rse-lead-message-quote']),
                                    ]),

                                Section::make(__('Kontak Prospek'))
                                    ->columns(['default' => 1, 'sm' => 2])
                                    ->extraAttributes(['class' => 'rse-lead-section rse-lead-contact-section'])
                                    ->schema([
                                        TextEntry::make('phone_number')
                                            ->label(__('Nomor Telepon'))
                                            ->placeholder('-')
                                            ->extraEntryWrapperAttributes(['class' => 'rse-lead-contact-entry'])
                                            ->afterContent(fn (CrmLead $record): ?Action => filled($record->phone_number)
                                                ? Action::make('copyPhone')
                                                    ->label(__('Salin'))
                                                    ->link()
                                                    ->color('info')
                                                    ->extraAttributes([
                                                        'class' => 'rse-lead-copy-btn',
                                                        'data-copy-value' => (string) $record->phone_number,
                                                        'data-copy-message' => __('Disalin'),
                                                        'aria-label' => __('Salin nomor telepon'),
                                                    ])
                                                    ->alpineClickHandler('window.rseCopyToClipboard($el.dataset.copyValue, $el.dataset.copyMessage)')
                                                : null),

                                        TextEntry::make('email')
                                            ->label(__('Alamat Email'))
                                            ->placeholder('-')
                                            ->extraEntryWrapperAttributes(['class' => 'rse-lead-contact-entry'])
                                            ->afterContent(fn (CrmLead $record): ?Action => filled($record->email)
                                                ? Action::make('copyEmail')
                                                    ->label(__('Salin'))
                                                    ->link()
                                                    ->color('info')
                                                    ->extraAttributes([
                                                        'class' => 'rse-lead-copy-btn',
                                                        'data-copy-value' => (string) $record->email,
                                                        'data-copy-message' => __('Disalin'),
                                                        'aria-label' => __('Salin alamat email'),
                                                    ])
                                                    ->alpineClickHandler('window.rseCopyToClipboard($el.dataset.copyValue, $el.dataset.copyMessage)')
                                                : null),

                                        TextEntry::make('source_channel')
                                            ->label(__('Kanal Masuk'))
                                            ->badge()
                                            ->color(fn (?string $state): string => SubmissionSourcePresenter::color($state))
                                            ->formatStateUsing(fn (?string $state): string => SubmissionSourcePresenter::label($state))
                                            ->placeholder('-')
                                            ->extraEntryWrapperAttributes(['class' => 'rse-lead-channel-entry']),

                                        TextEntry::make('submitted_at')
                                            ->label(__('Waktu Masuk'))
                                            ->formatStateUsing(fn (mixed $state, CrmLead $record): string => CrmLeadPresenter::formatDateTime($record->submitted_at ?? $record->created_at) ?? '-')
                                            ->extraEntryWrapperAttributes(['class' => 'rse-lead-time-entry']),
                                    ]),

                                Section::make(__('Riwayat Aktivitas'))
                                    ->extraAttributes(['class' => 'rse-lead-section rse-lead-activity-section'])
                                    ->schema([
                                        ViewEntry::make('activity_timeline')
                                            ->hiddenLabel()
                                            ->view('filament.resources.crm-leads.components.activity-timeline'),
                                    ]),
                            ]),

                        Grid::make(1)
                            ->columnSpan(['default' => 1, 'lg' => 1])
                            ->extraAttributes(['class' => 'rse-lead-col rse-lead-col-right'])
                            ->schema([
                                Section::make(__('Tindak Lanjut'))
                                    ->extraAttributes(['class' => 'rse-lead-section rse-lead-followup-section'])
                                    ->headerActions([
                                        Action::make('editFollowUpPipeline')
                                            ->label(__('Ubah'))
                                            ->link()
                                            ->color('primary')
                                            ->visible(fn (CrmLead $record): bool => ! $record->trashed() && Gate::allows('update', $record))
                                            ->extraAttributes([
                                                'class' => 'rse-lead-edit-link',
                                                'data-rse-lead-edit-trigger' => 'true',
                                            ])
                                            ->alpineClickHandler("\$wire.mountAction('updatePipeline')"),
                                    ])
                                    ->schema([
                                        TextEntry::make('assignedUser.name')
                                            ->label(__('PIC Marketing'))
                                            ->placeholder('-')
                                            ->inlineLabel()
                                            ->extraEntryWrapperAttributes(['class' => 'rse-lead-kv-entry']),

                                        TextEntry::make('contacted_at')
                                            ->label(__('Waktu Dihubungi'))
                                            ->formatStateUsing(fn (mixed $state, CrmLead $record): ?string => CrmLeadPresenter::formatDateTime($record->contacted_at, 'd M, H:i'))
                                            ->placeholder('-')
                                            ->inlineLabel()
                                            ->extraEntryWrapperAttributes(['class' => 'rse-lead-kv-entry']),

                                        TextEntry::make('closed_at')
                                            ->label(__('Waktu Ditutup'))
                                            ->formatStateUsing(fn (mixed $state, CrmLead $record): ?string => CrmLeadPresenter::formatDateTime($record->closed_at, 'd M, H:i'))
                                            ->placeholder('-')
                                            ->inlineLabel()
                                            ->extraEntryWrapperAttributes(['class' => 'rse-lead-kv-entry rse-lead-kv-entry--last']),

                                        TextEntry::make('follow_up_note')
                                            ->label(__('Catatan'))
                                            ->placeholder(__('Belum ada catatan tindak lanjut.'))
                                            ->extraEntryWrapperAttributes(['class' => 'rse-lead-note-entry']),
                                    ]),

                                Section::make(__('Atribusi Konten & Kampanye'))
                                    ->extraAttributes(['class' => 'rse-lead-section rse-lead-attribution-section'])
                                    ->schema([
                                        TextEntry::make('source_type')
                                            ->label(__('Sumber Konten'))
                                            ->badge()
                                            ->inlineLabel()
                                            ->formatStateUsing(fn (?string $state): string => CrmLeadSourceType::tryFrom((string) $state)?->label() ?? '-')
                                            ->color(fn (?string $state): string => CrmLeadSourceType::tryFrom((string) $state)?->color() ?? 'gray')
                                            ->extraEntryWrapperAttributes(['class' => 'rse-lead-kv-entry rse-lead-source-entry']),

                                        ViewEntry::make('attribution_details')
                                            ->hiddenLabel()
                                            ->view('filament.resources.crm-leads.components.attribution-fields'),
                                    ]),
                            ]),
                    ]),
            ]);
    }

    public static function makePipelineAction(): Action
    {
        return Action::make('updatePipeline')
            ->label(__('Perbarui Pipeline'))
            ->icon(Heroicon::OutlinedArrowPath)
            ->color('primary')
            ->visible(fn (CrmLead $record): bool => ! $record->trashed() && Gate::allows('update', $record))
            ->authorize(fn (CrmLead $record): bool => Gate::allows('update', $record))
            ->modalWidth(Width::ExtraLarge)
            ->extraModalWindowAttributes(['class' => 'rse-pipeline-modal'])
            ->modalHeading(__('Perbarui Pipeline'))
            ->modalDescription(fn (CrmLead $record): string => $record->full_name.' · '.$record->lead_code)
            ->modalFooterActionsAlignment(Alignment::End)
            ->modalCancelActionLabel(__('Batal'))
            ->modalSubmitActionLabel(__('Simpan Perubahan'))
            ->fillForm(fn (CrmLead $record): array => [
                'status' => $record->status,
                'assigned_to_user_id' => $record->assigned_to_user_id,
                'follow_up_note' => $record->follow_up_note,
            ])
            ->schema([
                ToggleButtons::make('status')
                    ->label(__('Status Pipeline'))
                    ->options(fn (): array => CrmLeadStatus::pipelineOptions())
                    ->required()
                    ->extraAttributes(['class' => 'rse-pipeline-toggle-buttons']),

                Select::make('assigned_to_user_id')
                    ->label(__('PIC Marketing'))
                    ->options(fn (CrmLead $record): array => CrmLead::eligiblePicUsersQuery($record->assigned_to_user_id)
                        ->pluck('name', 'id')
                        ->all())
                    ->searchable()
                    ->nullable()
                    ->placeholder(__('Belum Ditugaskan')),

                Textarea::make('follow_up_note')
                    ->label(__('Catatan Tindak Lanjut'))
                    ->rows(4)
                    ->maxLength(UpdateCrmLeadPipeline::MAX_NOTE_LENGTH)
                    ->placeholder(__('Catat hasil kontak, penawaran paket, atau rencana tindak lanjut berikutnya...'))
                    ->helperText(__('Waktu dihubungi dan terkonversi dicatat otomatis saat status berubah.'))
                    ->hint(fn (CrmLead $record): HtmlString => new HtmlString(
                        '<span class="rse-pipeline-char-counter" data-rse-note-counter x-data="{ count: '
                        .mb_strlen((string) ($record->follow_up_note ?? ''))
                        .' }" x-on:rse-pipeline-note-input.window="count = $event.detail" aria-live="polite"><span x-text="count">'
                        .mb_strlen((string) ($record->follow_up_note ?? ''))
                        .'</span>/'.UpdateCrmLeadPipeline::MAX_NOTE_LENGTH.'</span>'
                    ))
                    ->extraInputAttributes([
                        'x-on:input' => '$dispatch(\'rse-pipeline-note-input\', $el.value.length)',
                        'x-init' => '$nextTick(() => $dispatch(\'rse-pipeline-note-input\', $el.value.length))',
                    ]),
            ])
            ->action(function (CrmLead $record, array $data, Action $action, mixed $livewire = null): void {
                /** @var User $actor */
                $actor = Auth::user();

                try {
                    $updated = app(UpdateCrmLeadPipeline::class)->execute(
                        lead: $record,
                        actor: $actor,
                        status: (string) ($data['status'] ?? $record->status),
                        assignedToUserId: filled($data['assigned_to_user_id'] ?? null) ? (int) $data['assigned_to_user_id'] : null,
                        followUpNote: isset($data['follow_up_note']) ? (string) $data['follow_up_note'] : null,
                    );

                    $record->refresh()->load([
                        'assignedUser:id,name,email',
                        'leadTopic:id,name,slug',
                        'activities.user:id,name',
                    ]);

                    if ($livewire instanceof ViewCrmLead) {
                        $livewire->record = $updated;
                    }

                    Notification::make()
                        ->success()
                        ->title(__('Pipeline diperbarui'))
                        ->send();
                } catch (ValidationException $e) {
                    Notification::make()
                        ->warning()
                        ->title(__('Perubahan belum dapat disimpan'))
                        ->body(collect($e->errors())->flatten()->first() ?: $e->getMessage())
                        ->send();

                    $action->halt();
                }
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCrmLeads::route('/'),
            'view' => ViewCrmLead::route('/{record}'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }
}
