<?php

namespace App\Filament\Resources\Promotions;

use App\Enums\AdminNavigationGroup;
use App\Filament\Concerns\FormatsBilingualRecordTitle;
use App\Filament\Resources\Promotions\Pages\CreatePromotion;
use App\Filament\Resources\Promotions\Pages\EditPromotion;
use App\Filament\Resources\Promotions\Pages\ListPromotions;
use App\Filament\Resources\Promotions\Schemas\PromotionForm;
use App\Filament\Resources\Promotions\Tables\PromotionsTable;
use App\Filament\Support\GlobalSearchMeta;
use App\Models\Promotion;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LaraZeus\SpatieTranslatable\Resources\Concerns\Translatable;

class PromotionResource extends Resource
{
    use FormatsBilingualRecordTitle;
    use Translatable;

    protected static ?string $model = Promotion::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    protected static string|\UnitEnum|null $navigationGroup = AdminNavigationGroup::MarketingEditorial;

    protected static ?int $navigationSort = 4;

    protected static ?string $recordTitleAttribute = 'title';

    protected static int $globalSearchResultsLimit = GlobalSearchMeta::RESULTS_LIMIT;

    protected static ?int $globalSearchSort = 3;

    /**
     * @return array<string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        return ['title', 'slug'];
    }

    /**
     * @return array<string, string>
     */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        if (! $record instanceof Promotion) {
            return [];
        }

        return GlobalSearchMeta::contentDetails(
            $record,
            GlobalSearchMeta::promotionStatusLabel($record),
            ['title', 'slug', 'shorts', 'description'],
        );
    }

    public static function getGlobalSearchResultUrl(Model $record): ?string
    {
        return GlobalSearchMeta::safeResourceUrl(static::class, $record);
    }

    public static function getNavigationLabel(): string
    {
        return __('Promosi');
    }

    public static function getModelLabel(): string
    {
        return __('model.promotion');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Promosi');
    }

    /**
     * @return Builder<Promotion>
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['category:id,name,slug']);
    }

    public static function form(Schema $schema): Schema
    {
        return PromotionForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PromotionsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPromotions::route('/'),
            'create' => CreatePromotion::route('/create'),
            'edit' => EditPromotion::route('/{record}/edit'),
        ];
    }
}
