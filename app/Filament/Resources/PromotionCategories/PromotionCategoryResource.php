<?php

declare(strict_types=1);

namespace App\Filament\Resources\PromotionCategories;

use App\Enums\AdminNavigationGroup;
use App\Filament\Concerns\FormatsBilingualRecordTitle;
use App\Filament\Resources\PromotionCategories\Pages\CreatePromotionCategory;
use App\Filament\Resources\PromotionCategories\Pages\EditPromotionCategory;
use App\Filament\Resources\PromotionCategories\Pages\ListPromotionCategories;
use App\Filament\Support\AccessibleTableColumns;
use App\Filament\Support\BilingualTableColumns;
use App\Filament\Support\ContentTrashActions;
use App\Filament\Support\FieldInfoHint;
use App\Filament\Support\GlobalSearchMeta;
use App\Models\PromotionCategory;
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

class PromotionCategoryResource extends Resource
{
    use FormatsBilingualRecordTitle;
    use Translatable;

    protected static ?string $model = PromotionCategory::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::MarketingEditorial;

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'promotion-categories';

    protected static ?string $recordTitleAttribute = 'name';

    protected static int $globalSearchResultsLimit = GlobalSearchMeta::RESULTS_LIMIT;

    protected static ?int $globalSearchSort = 4;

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
        if (! $record instanceof PromotionCategory) {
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
        return __('Kategori Promosi');
    }

    public static function getModelLabel(): string
    {
        return __('Kategori Promosi');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Kategori Promosi');
    }

    /**
     * @return Builder<PromotionCategory>
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withCount('promotions');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Nama Kategori Promosi (Dwibahasa)'))
                    ->columnSpanFull()
                    ->columns(2)
                    ->schema([
                        TextInput::make('name.id')
                            ->label(__('Nama Kategori (Indonesia)'))
                            ->required()
                            ->maxLength(150)
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (Set $set, Get $get, ?string $operation, ?string $state): void {
                                if (($operation === 'create' || empty($get('slug'))) && filled($state)) {
                                    $set('slug', Str::slug($state));
                                }
                            }),

                        TextInput::make('name.en')
                            ->label(__('Nama Kategori (English)'))
                            ->maxLength(150)
                            ->hint(FieldInfoHint::make(
                                fn (): string => __('Opsional. Jika kosong, website berbahasa Inggris memakai nama Bahasa Indonesia.'),
                                fn (): string => __('Nama Kategori (English)'),
                            )),
                    ]),

                Section::make(__('Pengaturan & Urutan Tampil'))
                    ->columnSpanFull()
                    ->columns(3)
                    ->schema([
                        TextInput::make('slug')
                            ->label(__('Slug / Kode Kategori'))
                            ->required()
                            ->maxLength(120)
                            ->unique(table: 'promotion_categories', column: 'slug', ignoreRecord: true)
                            ->alphaDash()
                            ->hint(FieldInfoHint::make(
                                fn (): string => __('Otomatis dibuat dari nama kategori dan dipakai sebagai link filter promo di website.'),
                                fn (): string => __('Slug / Kode Kategori'),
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
                ApiCacheInvalidator::forModule('promotions');
            })
            ->columns([
                TextColumn::make('sort_order')
                    ->label(__('Urutan'))
                    ->sortable()
                    ->alignCenter(),

                TextColumn::make('name')
                    ->label(__('Nama Kategori'))
                    ->getStateUsing(fn (PromotionCategory $record): string => AccessibleTableColumns::indonesianPrimary($record, 'name'))
                    ->description(fn (PromotionCategory $record): ?string => AccessibleTableColumns::englishSubtitle($record, 'name'))
                    ->searchable()
                    ->sortable(query: TranslatedContentOrder::column('name')),

                TextColumn::make('slug')
                    ->label(__('Slug'))
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('promotions_count')
                    ->label(__('Jumlah Promosi'))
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
                    ->visible(fn (PromotionCategory $record): bool => ! $record->trashed()),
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
            'index' => ListPromotionCategories::route('/'),
            'create' => CreatePromotionCategory::route('/create'),
            'edit' => EditPromotionCategory::route('/{record}/edit'),
        ];
    }
}
