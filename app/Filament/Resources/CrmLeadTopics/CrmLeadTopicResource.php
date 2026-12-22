<?php

declare(strict_types=1);

namespace App\Filament\Resources\CrmLeadTopics;

use App\Enums\AdminNavigationGroup;
use App\Filament\Concerns\FormatsBilingualRecordTitle;
use App\Filament\Resources\CrmLeadTopics\Pages\CreateCrmLeadTopic;
use App\Filament\Resources\CrmLeadTopics\Pages\EditCrmLeadTopic;
use App\Filament\Resources\CrmLeadTopics\Pages\ListCrmLeadTopics;
use App\Filament\Support\AccessibleTableColumns;
use App\Filament\Support\BilingualTableColumns;
use App\Filament\Support\ContentTrashActions;
use App\Filament\Support\FieldInfoHint;
use App\Filament\Support\GlobalSearchMeta;
use App\Models\CrmLeadTopic;
use App\Support\ApiCacheInvalidator;
use App\Support\TranslatedContentOrder;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use LaraZeus\SpatieTranslatable\Resources\Concerns\Translatable;
use UnitEnum;

class CrmLeadTopicResource extends Resource
{
    use FormatsBilingualRecordTitle;
    use Translatable;

    protected static ?string $model = CrmLeadTopic::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::PatientFeedback;

    protected static ?int $navigationSort = 6;

    protected static ?string $slug = 'crm-lead-topics';

    protected static ?string $recordTitleAttribute = 'name';

    protected static int $globalSearchResultsLimit = GlobalSearchMeta::RESULTS_LIMIT;

    protected static ?int $globalSearchSort = 11;

    /**
     * @return array<string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'slug'];
    }

    /**
     * @return array<string, string>
     */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        if (! $record instanceof CrmLeadTopic) {
            return [];
        }

        return [
            __('Status') => GlobalSearchMeta::activeFlagLabel((bool) $record->is_active),
            __('Slug') => (string) $record->slug,
        ];
    }

    public static function getGlobalSearchResultUrl(Model $record): ?string
    {
        return GlobalSearchMeta::safeResourceUrl(static::class, $record);
    }

    protected static bool $hasTitleCaseModelLabel = false;

    public static function getNavigationLabel(): string
    {
        return __('Topik Prospek');
    }

    public static function getModelLabel(): string
    {
        return __('Topik Prospek');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Topik Prospek');
    }

    /**
     * @return Builder<CrmLeadTopic>
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withCount('leads');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Nama Topik (Dwibahasa)'))
                    ->columnSpanFull()
                    ->columns(2)
                    ->schema([
                        TextInput::make('name.id')
                            ->label(__('Nama Topik (Indonesia)'))
                            ->required()
                            ->maxLength(150)
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (Set $set, Get $get, ?string $operation, ?string $state): void {
                                if (($operation === 'create' || empty($get('slug'))) && filled($state)) {
                                    $set('slug', Str::slug($state));
                                }
                            }),

                        TextInput::make('name.en')
                            ->label(__('Nama Topik (English)'))
                            ->maxLength(150)
                            ->hint(FieldInfoHint::make(
                                fn (): string => __('Opsional. Jika kosong, website berbahasa Inggris memakai nama Bahasa Indonesia.'),
                                fn (): string => __('Nama Topik (English)'),
                            )),
                    ]),

                Section::make(__('Pengaturan & Urutan Tampil'))
                    ->columnSpanFull()
                    ->columns(3)
                    ->schema([
                        TextInput::make('slug')
                            ->label(__('Slug / Kode Topik'))
                            ->required()
                            ->maxLength(120)
                            ->unique(table: 'crm_lead_topics', column: 'slug', ignoreRecord: true)
                            ->alphaDash()
                            ->hint(FieldInfoHint::make(
                                fn (): string => __('Otomatis dibuat dari nama topik untuk menandai kategori prospek di website.'),
                                fn (): string => __('Slug / Kode Topik'),
                            )),

                        TextInput::make('sort_order')
                            ->label(__('Urutan Tampil'))
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->default(0)
                            ->required(),

                        Toggle::make('is_active')
                            ->label(__('Aktif di Website'))
                            ->default(true)
                            ->inline(false),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordUrl(ContentTrashActions::recordUrl(static::class))
            ->reorderable('sort_order')
            ->defaultSort('sort_order', 'asc')
            ->afterReordering(function (): void {
                ApiCacheInvalidator::forModule('lead_topics');
            })
            ->columns([
                TextColumn::make('sort_order')
                    ->label(__('Urutan'))
                    ->sortable()
                    ->alignCenter(),

                TextColumn::make('name')
                    ->label(__('Nama Topik'))
                    ->getStateUsing(fn (CrmLeadTopic $record): string => AccessibleTableColumns::indonesianPrimary($record, 'name'))
                    ->description(fn (CrmLeadTopic $record): ?string => AccessibleTableColumns::englishSubtitle($record, 'name'))
                    ->searchable()
                    ->sortable(query: TranslatedContentOrder::column('name')),

                TextColumn::make('slug')
                    ->label(__('Slug'))
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('leads_count')
                    ->label(__('Jumlah Prospek'))
                    ->badge()
                    ->color('info')
                    ->sortable(),

                BilingualTableColumns::contentLanguageBadge(['name']),

                IconColumn::make('is_active')
                    ->boolean()
                    ->label(__('Aktif')),

                TextColumn::make('updated_at')
                    ->label(__('Diperbarui'))
                    ->dateTime('d M Y, H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                ContentTrashActions::trashedFilter(),
                TernaryFilter::make('is_active')
                    ->label(__('Status Publikasi'))
                    ->trueLabel(__('Aktif'))
                    ->falseLabel(__('Nonaktif'))
                    ->placeholder(__('Semua')),
            ])
            ->recordActions([
                EditAction::make()
                    ->visible(fn (CrmLeadTopic $record): bool => ! $record->trashed()),
                ContentTrashActions::restoreAction(),
                ContentTrashActions::forceDeleteAction(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    ContentTrashActions::restoreBulkAction(),
                    ContentTrashActions::forceDeleteBulkAction(),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCrmLeadTopics::route('/'),
            'create' => CreateCrmLeadTopic::route('/create'),
            'edit' => EditCrmLeadTopic::route('/{record}/edit'),
        ];
    }
}
