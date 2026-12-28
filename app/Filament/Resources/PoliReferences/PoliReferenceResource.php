<?php

declare(strict_types=1);

namespace App\Filament\Resources\PoliReferences;

use App\Enums\AdminNavigationGroup;
use App\Filament\Resources\PoliReferences\Pages\ListPoliReferences;
use App\Filament\Resources\PoliReferences\Tables\PoliReferencesTable;
use App\Models\PoliReference;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class PoliReferenceResource extends Resource
{
    protected static ?string $model = PoliReference::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::DoctorsLibrary;

    protected static ?int $navigationSort = 3;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getNavigationLabel(): string
    {
        return __('Referensi Poli Online');
    }

    public static function getModelLabel(): string
    {
        return __('model.poli_reference');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Referensi Poli Online');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return PoliReferencesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPoliReferences::route('/'),
        ];
    }
}
