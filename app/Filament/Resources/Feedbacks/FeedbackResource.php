<?php

namespace App\Filament\Resources\Feedbacks;

use App\Actions\FollowUpFeedback;
use App\Enums\AdminNavigationGroup;
use App\Enums\FeedbackPriority;
use App\Enums\FeedbackSlaStatus;
use App\Enums\HospitalComplaintUnit;
use App\Filament\Resources\Feedbacks\Pages\ListFeedbacks;
use App\Filament\Resources\Feedbacks\Pages\ViewFeedback;
use App\Filament\Resources\Feedbacks\Support\FeedbackPresenter;
use App\Filament\Support\GlobalSearchMeta;
use App\Filament\Support\SubmissionSourcePresenter;
use App\Models\Feedback;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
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
use Illuminate\Validation\ValidationException;

class FeedbackResource extends Resource
{
    protected static ?string $model = Feedback::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static string|\UnitEnum|null $navigationGroup = AdminNavigationGroup::PatientFeedback;

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'ticket_number';

    protected static int $globalSearchResultsLimit = GlobalSearchMeta::RESULTS_LIMIT;

    protected static ?int $globalSearchSort = 12;

    /**
     * Search only by non-PII ticket number so patient names/phones are never exposed in Global Search.
     *
     * @return array<string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        return ['ticket_number'];
    }

    /**
     * @return Builder<Feedback>
     */
    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return parent::getGlobalSearchEloquentQuery()
            ->select(['id', 'ticket_number', 'priority', 'assigned_unit', 'status', 'sla_due_at', 'resolved_at', 'submitted_at']);
    }

    /**
     * @return array<string, string>
     */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        if (! $record instanceof Feedback) {
            return [];
        }

        return [
            __('Prioritas') => $record->priorityEnum()->label(),
            __('Unit Tujuan') => $record->formattedAssignedUnit() ?? '-',
            __('Status') => self::statusLabel($record->status),
            __('Status SLA') => $record->slaStatus()->label(),
        ];
    }

    public static function getGlobalSearchResultUrl(Model $record): ?string
    {
        return GlobalSearchMeta::safeResourceUrl(static::class, $record);
    }

    protected static bool $hasTitleCaseModelLabel = false;

    public static function getNavigationLabel(): string
    {
        return __('Kritik & Saran');
    }

    public static function getModelLabel(): string
    {
        return __('model.feedback');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Kritik & Saran');
    }

    /**
     * @return array<string, string>
     */
    public static function statusOptions(): array
    {
        return [
            'baru' => __('Baru'),
            'diproses' => __('Diproses'),
            'selesai' => __('Selesai'),
        ];
    }

    public static function statusLabel(?string $status): string
    {
        return self::statusOptions()[$status ?? ''] ?? (string) $status;
    }

    public static function statusColor(?string $status): string
    {
        return match ($status) {
            'baru' => 'warning',
            'diproses' => 'info',
            'selesai' => 'success',
            default => 'gray',
        };
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('ticket_number')->label(__('Tiket'))->searchable()->sortable(),
            TextColumn::make('reporter_name')->label(__('Pelapor'))->searchable(),
            TextColumn::make('patient_name')->label(__('Pasien'))->searchable(),
            TextColumn::make('priority')
                ->label(__('Prioritas'))
                ->badge()
                ->formatStateUsing(fn (Feedback $record): string => $record->priorityEnum()->label())
                ->color(fn (Feedback $record): string => $record->priorityEnum()->color())
                ->sortable(),
            TextColumn::make('assigned_unit')
                ->label(__('Unit Tujuan'))
                ->state(fn (Feedback $record): string => $record->formattedAssignedUnit() ?? '-')
                ->toggleable(),
            TextColumn::make('status')
                ->label(__('Status'))
                ->badge()
                ->formatStateUsing(fn (?string $state): string => self::statusLabel($state))
                ->color(fn (?string $state): string => self::statusColor($state)),
            TextColumn::make('sla_status')
                ->label(__('Status SLA'))
                ->badge()
                ->state(fn (Feedback $record): string => $record->slaStatus()->label())
                ->color(fn (Feedback $record): string => $record->slaStatus()->color())
                ->tooltip(fn (Feedback $record): ?string => $record->sla_due_at
                    ? __('Target SLA: :time WIB', ['time' => $record->sla_due_at->format('d M Y H:i')])
                    : null),
            TextColumn::make('submitted_at')->label(__('Dikirim'))->dateTime('d M Y H:i')->sortable(),
        ])->filters([
            SelectFilter::make('status')
                ->label(__('Status'))
                ->options(fn (): array => self::statusOptions()),
            SelectFilter::make('priority')
                ->label(__('Prioritas'))
                ->options(fn (): array => FeedbackPriority::options()),
            SelectFilter::make('assigned_unit')
                ->label(__('Unit Tujuan'))
                ->options(fn (): array => HospitalComplaintUnit::options()),
            SelectFilter::make('sla_status')
                ->label(__('Status SLA'))
                ->options(fn (): array => FeedbackSlaStatus::options())
                ->query(function (Builder $query, array $data): Builder {
                    $value = $data['value'] ?? null;
                    if (! filled($value)) {
                        return $query;
                    }

                    return $query->filterBySlaStatus((string) $value);
                }),
            Filter::make('unresolved')
                ->label(__('Belum Selesai (Baru & Diproses)'))
                ->query(fn (Builder $query): Builder => $query->whereIn('status', ['baru', 'diproses'])),
            Filter::make('submitted_at')
                ->label(__('Rentang Tanggal Kirim'))
                ->schema([
                    DatePicker::make('from')->label(__('Dari Tanggal')),
                    DatePicker::make('until')->label(__('Sampai Tanggal')),
                ])
                ->query(function (Builder $query, array $data): Builder {
                    return $query
                        ->when(
                            filled($data['from'] ?? null),
                            fn (Builder $q): Builder => $q->whereDate('submitted_at', '>=', (string) $data['from']),
                        )
                        ->when(
                            filled($data['until'] ?? null),
                            fn (Builder $q): Builder => $q->whereDate('submitted_at', '<=', (string) $data['until']),
                        );
                }),
        ])->defaultSort('submitted_at', 'desc')
            ->recordActions([ViewAction::make()])
            ->paginationPageOptions([10, 25, 50]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->extraAttributes(['class' => 'rse-lead-infolist'])
            ->components([
                Section::make(__('Progres Penanganan'))
                    ->extraAttributes(['class' => 'rse-lead-section rse-lead-stepper-section'])
                    ->schema([
                        ViewEntry::make('status_stepper')
                            ->hiddenLabel()
                            ->view('filament.resources.feedbacks.components.status-stepper'),
                    ]),

                Grid::make(['default' => 1, 'lg' => 3])
                    ->extraAttributes(['class' => 'rse-lead-grid'])
                    ->schema([
                        Grid::make(1)
                            ->columnSpan(['default' => 1, 'lg' => 2])
                            ->extraAttributes(['class' => 'rse-lead-col rse-lead-col-left'])
                            ->schema([
                                Section::make(__('Uraian Keluhan & Harapan Solusi'))
                                    ->extraAttributes(['class' => 'rse-lead-section rse-lead-message-section'])
                                    ->schema([
                                        TextEntry::make('complaint_detail')
                                            ->hiddenLabel()
                                            ->placeholder('-')
                                            ->extraEntryWrapperAttributes(['class' => 'rse-lead-message-quote']),

                                        TextEntry::make('expected_solution')
                                            ->label(__('Solusi yang diharapkan'))
                                            ->placeholder('-')
                                            ->extraEntryWrapperAttributes(['class' => 'rse-fb-solution-entry']),
                                    ]),

                                Section::make(__('Identitas Pelapor & Pasien'))
                                    ->columns(['default' => 1, 'sm' => 2])
                                    ->extraAttributes(['class' => 'rse-lead-section rse-lead-contact-section'])
                                    ->schema([
                                        TextEntry::make('reporter_name')
                                            ->label(__('Pelapor'))
                                            ->placeholder('-')
                                            ->extraEntryWrapperAttributes(['class' => 'rse-lead-time-entry']),

                                        TextEntry::make('patient_name')
                                            ->label(__('Pasien'))
                                            ->placeholder('-')
                                            ->extraEntryWrapperAttributes(['class' => 'rse-lead-time-entry']),

                                        TextEntry::make('relation_to_patient')
                                            ->label(__('Hubungan dengan pasien'))
                                            ->state(fn (Feedback $record): string => FeedbackPresenter::formattedRelation($record))
                                            ->extraEntryWrapperAttributes(['class' => 'rse-lead-time-entry']),

                                        TextEntry::make('phone_number')
                                            ->label(__('Telepon'))
                                            ->placeholder('-')
                                            ->extraEntryWrapperAttributes(['class' => 'rse-lead-contact-entry'])
                                            ->afterContent(fn (Feedback $record): ?Action => filled($record->phone_number)
                                                ? Action::make('copyFeedbackPhone')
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
                                    ]),

                                Section::make(__('Riwayat tindak lanjut'))
                                    ->extraAttributes(['class' => 'rse-lead-section rse-lead-activity-section'])
                                    ->schema([
                                        ViewEntry::make('followup_timeline')
                                            ->hiddenLabel()
                                            ->view('filament.resources.feedbacks.components.followup-timeline'),
                                    ]),
                            ]),

                        Grid::make(1)
                            ->columnSpan(['default' => 1, 'lg' => 1])
                            ->extraAttributes(['class' => 'rse-lead-col rse-lead-col-right'])
                            ->schema([
                                Section::make(__('Status Penanganan & SLA'))
                                    ->extraAttributes(['class' => 'rse-lead-section rse-lead-followup-section'])
                                    ->headerActions([
                                        Action::make('editFeedbackFollowUp')
                                            ->label(__('Ubah'))
                                            ->link()
                                            ->color('primary')
                                            ->visible(fn (Feedback $record): bool => Gate::allows('update', $record))
                                            ->extraAttributes([
                                                'class' => 'rse-lead-edit-link',
                                                'data-rse-feedback-edit-trigger' => 'true',
                                            ])
                                            ->alpineClickHandler("\$wire.mountAction('followUp')"),
                                    ])
                                    ->schema([
                                        TextEntry::make('status')
                                            ->label(__('Status'))
                                            ->badge()
                                            ->inlineLabel()
                                            ->formatStateUsing(fn (?string $state): string => self::statusLabel($state))
                                            ->color(fn (?string $state): string => self::statusColor($state))
                                            ->extraEntryWrapperAttributes(['class' => 'rse-lead-kv-entry']),

                                        TextEntry::make('priority')
                                            ->label(__('Prioritas'))
                                            ->badge()
                                            ->inlineLabel()
                                            ->state(fn (Feedback $record): string => $record->priorityEnum()->label())
                                            ->color(fn (Feedback $record): string => $record->priorityEnum()->color())
                                            ->extraEntryWrapperAttributes(['class' => 'rse-lead-kv-entry']),

                                        TextEntry::make('assigned_unit')
                                            ->label(__('Unit Tujuan'))
                                            ->inlineLabel()
                                            ->state(fn (Feedback $record): string => $record->formattedAssignedUnit() ?? __('Belum ditetapkan'))
                                            ->extraEntryWrapperAttributes(['class' => 'rse-lead-kv-entry']),

                                        TextEntry::make('sla_status')
                                            ->label(__('Status SLA'))
                                            ->badge()
                                            ->inlineLabel()
                                            ->state(fn (Feedback $record): string => $record->slaStatus()->label())
                                            ->color(fn (Feedback $record): string => $record->slaStatus()->color())
                                            ->extraEntryWrapperAttributes(['class' => 'rse-lead-kv-entry']),

                                        TextEntry::make('sla_due_at')
                                            ->label(__('Target SLA'))
                                            ->inlineLabel()
                                            ->formatStateUsing(fn (mixed $state, Feedback $record): ?string => $record->sla_due_at
                                                ? FeedbackPresenter::formatDateTime($record->sla_due_at, 'd M Y, H:i').' WIB'
                                                : null)
                                            ->placeholder('-')
                                            ->extraEntryWrapperAttributes(['class' => 'rse-lead-kv-entry']),

                                        TextEntry::make('resolved_at')
                                            ->label(__('Waktu Selesai'))
                                            ->inlineLabel()
                                            ->formatStateUsing(fn (mixed $state, Feedback $record): ?string => $record->resolved_at
                                                ? FeedbackPresenter::formatDateTime($record->resolved_at, 'd M Y, H:i').' WIB'
                                                : null)
                                            ->placeholder('-')
                                            ->extraEntryWrapperAttributes(['class' => 'rse-lead-kv-entry rse-lead-kv-entry--last']),

                                        TextEntry::make('internal_note')
                                            ->label(__('Catatan internal terakhir'))
                                            ->placeholder(__('Belum ada catatan.'))
                                            ->visible(fn (): bool => Auth::user()?->isSuperAdmin() === true)
                                            ->extraEntryWrapperAttributes(['class' => 'rse-lead-note-entry']),
                                    ]),

                                Section::make(__('Kategori & Informasi Laporan'))
                                    ->extraAttributes(['class' => 'rse-lead-section rse-lead-attribution-section'])
                                    ->schema([
                                        ViewEntry::make('categories_chips')
                                            ->hiddenLabel()
                                            ->view('filament.resources.feedbacks.components.categories-chips'),

                                        TextEntry::make('ticket_number')
                                            ->label(__('Tiket'))
                                            ->inlineLabel()
                                            ->extraEntryWrapperAttributes(['class' => 'rse-lead-kv-entry']),

                                        TextEntry::make('submitted_at')
                                            ->label(__('Dikirim'))
                                            ->inlineLabel()
                                            ->formatStateUsing(fn (mixed $state, Feedback $record): string => FeedbackPresenter::formatDateTime($record->submitted_at ?? $record->created_at) ?? '-')
                                            ->extraEntryWrapperAttributes(['class' => 'rse-lead-kv-entry']),

                                        TextEntry::make('locale')
                                            ->label(__('Bahasa'))
                                            ->inlineLabel()
                                            ->formatStateUsing(fn (?string $state): string => filled($state) ? strtoupper((string) $state) : '-')
                                            ->extraEntryWrapperAttributes(['class' => 'rse-lead-kv-entry']),

                                        TextEntry::make('source')
                                            ->label(__('Sumber'))
                                            ->badge()
                                            ->color(fn (?string $state): string => SubmissionSourcePresenter::color($state))
                                            ->inlineLabel()
                                            ->formatStateUsing(fn (?string $state): string => SubmissionSourcePresenter::label($state))
                                            ->extraEntryWrapperAttributes(['class' => 'rse-lead-kv-entry rse-lead-kv-entry--last']),
                                    ]),
                            ]),
                    ]),
            ]);
    }

    public static function makeFollowUpAction(): Action
    {
        return Action::make('followUp')
            ->label(__('Tindak lanjut'))
            ->color('primary')
            ->authorize(fn (Feedback $record): bool => Gate::allows('update', $record))
            ->visible(fn (Feedback $record): bool => Gate::allows('update', $record))
            ->modalWidth(Width::TwoExtraLarge)
            ->extraModalWindowAttributes(['class' => 'rse-pipeline-modal rse-feedback-modal'])
            ->modalHeading(__('Tindak lanjut keluhan pasien'))
            ->modalDescription(fn (Feedback $record): string => trim((string) $record->reporter_name) !== ''
                ? $record->reporter_name.' · '.$record->ticket_number
                : (string) $record->ticket_number)
            ->modalFooterActionsAlignment(Alignment::End)
            ->modalCancelActionLabel(__('Batal'))
            ->modalSubmitActionLabel(__('Simpan tindak lanjut'))
            ->schema([
                ToggleButtons::make('status')
                    ->label(__('Status'))
                    ->options(fn (): array => self::statusOptions())
                    ->live()
                    ->required()
                    ->extraAttributes(['class' => 'rse-pipeline-toggle-buttons rse-pipeline-toggle-buttons--cols-3']),

                ToggleButtons::make('priority')
                    ->label(__('Prioritas'))
                    ->options(fn (): array => FeedbackPriority::options())
                    ->live()
                    ->afterStateUpdated(function (?string $state, Set $set, Feedback $record): void {
                        $priority = FeedbackPriority::tryFrom((string) ($state ?? ''));
                        if (! $priority) {
                            return;
                        }

                        $timezone = (string) config('app.timezone', 'Asia/Jakarta');
                        $baseTime = ($record->submitted_at ?? $record->created_at ?? now($timezone))->copy();

                        $set('sla_due_at', $baseTime->addHours($priority->slaHours())->format('Y-m-d H:i:s'));
                    })
                    ->required()
                    ->extraAttributes(['class' => 'rse-pipeline-toggle-buttons rse-pipeline-toggle-buttons--cols-4']),

                Grid::make(['default' => 1, 'sm' => 2])
                    ->schema([
                        Select::make('assigned_unit')
                            ->label(__('Unit Tujuan'))
                            ->options(fn (): array => HospitalComplaintUnit::options())
                            ->searchable()
                            ->live()
                            ->placeholder(__('Pilih instalasi atau unit tujuan')),

                        DateTimePicker::make('sla_due_at')
                            ->label(__('Target SLA'))
                            ->seconds(false)
                            ->helperText(fn (Get $get): string => __(
                                'Otomatis :hours jam sejak tiket masuk (dapat diubah manual).',
                                ['hours' => (FeedbackPriority::tryFrom((string) ($get('priority') ?? '')) ?? FeedbackPriority::Medium)->slaHours()],
                            )),
                    ]),

                TextInput::make('assigned_unit_other')
                    ->label(__('Detail unit lainnya'))
                    ->maxLength(150)
                    ->visible(fn (Get $get): bool => $get('assigned_unit') === HospitalComplaintUnit::Lainnya->value)
                    ->required(fn (Get $get): bool => $get('assigned_unit') === HospitalComplaintUnit::Lainnya->value),

                Textarea::make('internal_note')
                    ->label(__('Catatan tindak lanjut baru'))
                    ->rows(4)
                    ->placeholder(__('Tulis hasil koordinasi, progres penanganan, atau ringkasan penyelesaian...'))
                    ->helperText(fn (Get $get, Feedback $record): string => $get('status') === 'selesai' && $record->status !== 'selesai'
                        ? __('Wajib diisi sebagai ringkasan atau catatan penyelesaian.')
                        : __('Opsional untuk perubahan status Baru atau Diproses.'))
                    ->required(fn (Get $get, Feedback $record): bool => $get('status') === 'selesai' && $record->status !== 'selesai')
                    ->maxLength(5000)
                    ->hint(fn (): HtmlString => new HtmlString(
                        '<span class="rse-pipeline-char-counter" data-rse-feedback-note-counter x-data="{ count: 0 }" x-on:rse-feedback-note-input.window="count = $event.detail" aria-live="polite"><span x-text="count">0</span>/5000</span>'
                    ))
                    ->extraInputAttributes([
                        'x-on:input' => '$dispatch(\'rse-feedback-note-input\', $el.value.length)',
                        'x-init' => '$nextTick(() => $dispatch(\'rse-feedback-note-input\', $el.value.length))',
                    ]),
            ])
            ->fillForm(fn (Feedback $record): array => [
                'status' => $record->status,
                'priority' => $record->priorityEnum()->value,
                'assigned_unit' => $record->assigned_unit,
                'assigned_unit_other' => $record->assigned_unit_other,
                'sla_due_at' => $record->sla_due_at?->format('Y-m-d H:i:s'),
                'internal_note' => '',
            ])
            ->action(function (Feedback $record, array $data, Action $action, mixed $livewire = null): void {
                try {
                    app(FollowUpFeedback::class)->handle($record, $data);
                } catch (ValidationException $exception) {
                    $firstError = collect($exception->errors())->flatten()->first();

                    Notification::make()
                        ->title(__('Tindak lanjut belum dapat disimpan'))
                        ->body(is_string($firstError) ? $firstError : $exception->getMessage())
                        ->warning()
                        ->send();

                    $action->halt();

                    return;
                }

                $record->refresh()->load(['categoryItems', 'followups']);

                if ($livewire instanceof ViewFeedback) {
                    $livewire->record = $record;
                    $livewire->refreshFormData([
                        'status',
                        'priority',
                        'assigned_unit',
                        'assigned_unit_other',
                        'sla_due_at',
                        'resolved_at',
                        'internal_note',
                    ]);
                }

                Notification::make()
                    ->title(__('Tindak lanjut disimpan'))
                    ->success()
                    ->send();
            });
    }

    public static function getPages(): array
    {
        return ['index' => ListFeedbacks::route('/'), 'view' => ViewFeedback::route('/{record}')];
    }
}
