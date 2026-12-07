<?php

declare(strict_types=1);

namespace App\Filament\Resources\CrmLeads;

use App\Actions\UpdateCrmLeadPipeline;
use App\Enums\AdminNavigationGroup;
use App\Enums\CrmLeadSourceType;
use App\Enums\CrmLeadStatus;
use App\Filament\Resources\CrmLeads\Pages\ListCrmLeads;
use App\Filament\Resources\CrmLeads\Pages\ViewCrmLead;
use App\Filament\Support\ContentTrashActions;
use App\Filament\Support\GlobalSearchMeta;
use App\Models\CrmLead;
use App\Models\CrmLeadTopic;
use App\Models\User;
use App\Services\DashboardKpiService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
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
                    ->options(fn (): array => User::query()
                        ->where('is_active', true)
                        ->orderBy('name')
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
                ViewAction::make(),
                self::makePipelineAction(),
                Action::make('whatsapp')
                    ->label(__('WhatsApp'))
                    ->icon(Heroicon::OutlinedPhone)
                    ->color('success')
                    ->url(fn (CrmLead $record): ?string => $record->whatsappUrl())
                    ->openUrlInNewTab()
                    ->visible(fn (CrmLead $record): bool => $record->whatsappUrl() !== null),
                ContentTrashActions::restoreAction(),
                ContentTrashActions::forceDeleteAction(),
            ])
            ->paginationPageOptions([10, 25, 50]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Informasi Prospek & Kontak'))
                    ->columns(2)
                    ->schema([
                        TextEntry::make('lead_code')->label(__('Kode Prospek'))->copyable(),
                        TextEntry::make('submitted_at')->label(__('Waktu Masuk'))->dateTime('d M Y, H:i'),
                        TextEntry::make('full_name')->label(__('Nama Lengkap')),
                        TextEntry::make('phone_number')->label(__('Nomor Telepon'))->copyable(),
                        TextEntry::make('email')->label(__('Alamat Email'))->placeholder('-'),
                        TextEntry::make('source_channel')->label(__('Kanal Masuk'))->badge()->color('gray'),
                    ]),

                Section::make(__('Atribusi Konten & Kampanye'))
                    ->columns(2)
                    ->schema([
                        TextEntry::make('source_type')
                            ->label(__('Sumber Konten'))
                            ->badge()
                            ->formatStateUsing(fn (?string $state): string => CrmLeadSourceType::tryFrom((string) $state)?->label() ?? '-')
                            ->color(fn (?string $state): string => CrmLeadSourceType::tryFrom((string) $state)?->color() ?? 'gray'),
                        TextEntry::make('source_title_snapshot')->label(__('Judul Konten Sumber'))->placeholder('-'),
                        TextEntry::make('leadTopic.name')
                            ->label(__('Topik Prospek'))
                            ->formatStateUsing(fn (mixed $state, CrmLead $record): string => $record->leadTopic?->displayLabel() ?? '-')
                            ->placeholder('-'),
                        TextEntry::make('utm_source')->label('UTM Source')->placeholder('-'),
                        TextEntry::make('utm_campaign')->label('UTM Campaign')->placeholder('-'),
                        TextEntry::make('message')->label(__('Pesan Permintaan'))->columnSpanFull(),
                    ]),

                Section::make(__('Status Pipeline & Tindak Lanjut Marketing'))
                    ->columns(2)
                    ->schema([
                        TextEntry::make('status')
                            ->label(__('Status Pipeline'))
                            ->badge()
                            ->formatStateUsing(fn (?string $state): string => CrmLeadStatus::tryFrom((string) $state)?->label() ?? '-')
                            ->color(fn (?string $state): string => CrmLeadStatus::tryFrom((string) $state)?->color() ?? 'gray'),
                        TextEntry::make('assignedUser.name')->label(__('PIC Marketing'))->placeholder(__('Belum Ditugaskan')),
                        TextEntry::make('contacted_at')->label(__('Waktu Dihubungi'))->dateTime('d M Y, H:i')->placeholder('-'),
                        TextEntry::make('converted_at')->label(__('Waktu Terkonversi'))->dateTime('d M Y, H:i')->placeholder('-'),
                        TextEntry::make('closed_at')->label(__('Waktu Ditutup'))->dateTime('d M Y, H:i')->placeholder('-'),
                        TextEntry::make('follow_up_note')->label(__('Catatan Tindak Lanjut'))->placeholder(__('Belum ada catatan tindak lanjut.'))->columnSpanFull(),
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
            ->modalHeading(__('Perbarui Pipeline Prospek Pasien'))
            ->modalSubmitActionLabel(__('Simpan Perubahan'))
            ->fillForm(fn (CrmLead $record): array => [
                'status' => $record->status,
                'assigned_to_user_id' => $record->assigned_to_user_id,
                'follow_up_note' => $record->follow_up_note,
            ])
            ->schema([
                Select::make('status')
                    ->label(__('Status Pipeline'))
                    ->options(fn (): array => CrmLeadStatus::options())
                    ->required()
                    ->native(false),

                Select::make('assigned_to_user_id')
                    ->label(__('PIC Marketing'))
                    ->options(fn (): array => User::query()
                        ->where('is_active', true)
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->searchable()
                    ->nullable()
                    ->placeholder(__('Belum Ditugaskan')),

                Textarea::make('follow_up_note')
                    ->label(__('Catatan Tindak Lanjut'))
                    ->rows(4)
                    ->maxLength(2000)
                    ->placeholder(__('Catat hasil kontak, penawaran paket, atau rencana tindak lanjut berikutnya...')),
            ])
            ->action(function (CrmLead $record, array $data): void {
                /** @var User $actor */
                $actor = Auth::user();

                try {
                    app(UpdateCrmLeadPipeline::class)->execute(
                        lead: $record,
                        actor: $actor,
                        status: (string) ($data['status'] ?? $record->status),
                        assignedToUserId: filled($data['assigned_to_user_id'] ?? null) ? (int) $data['assigned_to_user_id'] : null,
                        followUpNote: isset($data['follow_up_note']) ? (string) $data['follow_up_note'] : null,
                    );

                    Notification::make()
                        ->success()
                        ->title(__('Pipeline prospek diperbarui'))
                        ->send();
                } catch (ValidationException $e) {
                    Notification::make()
                        ->warning()
                        ->title(__('Perubahan belum dapat disimpan'))
                        ->body(collect($e->errors())->flatten()->first() ?: $e->getMessage())
                        ->send();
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
