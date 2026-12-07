<?php

namespace App\Filament\Resources\Users;

use App\Enums\AdminNavigationGroup;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\Schemas\UserForm;
use App\Filament\Resources\Users\Tables\UsersTable;
use App\Filament\Support\GlobalSearchMeta;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|\UnitEnum|null $navigationGroup = AdminNavigationGroup::AccessControl;

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    protected static int $globalSearchResultsLimit = GlobalSearchMeta::RESULTS_LIMIT;

    protected static ?int $globalSearchSort = 15;

    /**
     * @return array<string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'email'];
    }

    /**
     * @return Builder<User>
     */
    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return parent::getGlobalSearchEloquentQuery()
            ->with('roles:id,name');
    }

    /**
     * @return array<string, string>
     */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        if (! $record instanceof User) {
            return [];
        }

        $roles = $record->roles->isNotEmpty()
            ? $record->roles->pluck('name')->implode(', ')
            : '-';

        return [
            __('Email') => (string) $record->email,
            __('Peran') => $roles,
            __('Status') => GlobalSearchMeta::activeFlagLabel((bool) $record->is_active),
        ];
    }

    public static function getGlobalSearchResultUrl(Model $record): ?string
    {
        return GlobalSearchMeta::safeResourceUrl(static::class, $record);
    }

    public static function getNavigationLabel(): string
    {
        return __('Manajemen Pengguna');
    }

    public static function getModelLabel(): string
    {
        return __('model.user');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Pengguna');
    }

    /**
     * Hanya Super Admin yang dapat melihat dan mengakses menu ini.
     */
    public static function canAccess(): bool
    {
        return Auth::check() && Auth::user()->isSuperAdmin();
    }

    public static function form(Schema $schema): Schema
    {
        return UserForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return UsersTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUsers::route('/'),
            'create' => CreateUser::route('/create'),
            'edit' => EditUser::route('/{record}/edit'),
        ];
    }
}
