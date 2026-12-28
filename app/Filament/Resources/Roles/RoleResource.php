<?php

declare(strict_types=1);

namespace App\Filament\Resources\Roles;

use App\Filament\Resources\Roles\Pages\CreateRole;
use App\Filament\Resources\Roles\Pages\EditRole;
use App\Filament\Resources\Roles\Pages\ListRoles;
use App\Filament\Resources\Roles\Pages\ViewRole;
use App\Models\Role;
use BezhanSalleh\FilamentShield\Resources\Roles\RoleResource as BaseRoleResource;
use BezhanSalleh\FilamentShield\Support\Utils;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Unique;
use Override;

/**
 * Manajemen Peran (RBAC) berbasis Filament Shield dengan pengerasan khusus RS Elisabeth:
 * - Menyembunyikan input bebas guard_name dan menguncinya ke guard autentikasi 'web'.
 * - Menampilkan 5 izin khusus operasional & ekspor dengan label dwibahasa ID/EN.
 * - Baris role super_admin bersifat View-only (Edit & Delete diblokir oleh RolePolicy).
 */
class RoleResource extends BaseRoleResource
{
    /**
     * Label dwibahasa dinamis untuk seluruh izin khusus pada tab Izin Khusus.
     *
     * @return array<string, string>
     */
    public static function customPermissionLabels(): array
    {
        return [
            'View:SystemMonitor' => __('Akses Monitor Sistem & Integrasi'),
            'Trigger:WebCacheInvalidation' => __('Jalankan Invalidasi Cache Web Manual'),
            'Export:Feedback' => __('Ekspor Data Kritik & Saran (CSV/XLSX)'),
            'Export:QuestionnaireResponse' => __('Ekspor Data Kuesioner Kepuasan (CSV/XLSX)'),
            'Export:DynamicFormSubmission' => __('Ekspor Respons Formulir Kustom (CSV/XLSX)'),
            'Export:CrmLead' => __('Ekspor Data Prospek Pasien (CSV/XLSX)'),
            'Sync:PoliReference' => __('Sinkronisasi Referensi Poli Online'),
        ];
    }

    #[Override]
    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make()
                    ->schema([
                        Section::make()
                            ->schema([
                                TextInput::make('name')
                                    ->label(__('filament-shield::filament-shield.field.name'))
                                    ->unique(
                                        ignoreRecord: true,
                                        modifyRuleUsing: fn (Unique $rule): Unique => $rule->where('guard_name', Role::DEFAULT_GUARD),
                                    )
                                    ->required()
                                    ->maxLength(255),

                                Hidden::make('guard_name')
                                    ->default(Role::DEFAULT_GUARD),

                                static::getSelectAllFormComponent(),
                            ])
                            ->columns([
                                'sm' => 2,
                            ])
                            ->columnSpanFull(),
                    ])
                    ->columnSpanFull(),
                static::getShieldFormComponents(),
            ]);
    }

    #[Override]
    public static function getTabFormComponentForCustomPermissions(): Component
    {
        $options = static::customPermissionLabels();
        $count = count($options);

        return Tab::make('custom_permissions')
            ->label(__('Izin Khusus'))
            ->visible(fn (): bool => Utils::isCustomPermissionTabEnabled() && $count > 0)
            ->badge($count)
            ->schema([
                static::getCheckboxListFormComponent(
                    name: 'custom_permissions_tab',
                    options: $options,
                    searchable: false,
                ),
            ]);
    }

    #[Override]
    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->weight(FontWeight::Medium)
                    ->label(__('filament-shield::filament-shield.column.name'))
                    ->formatStateUsing(fn (string $state): string => Str::headline($state))
                    ->searchable(),
                TextColumn::make('guard_name')
                    ->badge()
                    ->label(__('filament-shield::filament-shield.column.guard_name'))
                    ->formatStateUsing(fn (?string $state): string => $state === Role::DEFAULT_GUARD
                        ? (string) $state
                        : __(':guard (Tidak valid)', ['guard' => (string) $state]))
                    ->color(fn (?string $state): string => $state === Role::DEFAULT_GUARD ? 'success' : 'danger'),
                TextColumn::make('permissions_count')
                    ->badge()
                    ->label(__('filament-shield::filament-shield.column.permissions'))
                    ->counts('permissions')
                    ->color('primary'),
                TextColumn::make('updated_at')
                    ->label(__('filament-shield::filament-shield.column.updated_at'))
                    ->dateTime(),
            ])
            ->checkIfRecordIsSelectableUsing(fn (Role $record): bool => $record->name !== Role::SUPER_ADMIN)
            ->filters([])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                DeleteBulkAction::make(),
            ]);
    }

    #[Override]
    public static function getPages(): array
    {
        return [
            'index' => ListRoles::route('/'),
            'create' => CreateRole::route('/create'),
            'view' => ViewRole::route('/{record}'),
            'edit' => EditRole::route('/{record}/edit'),
        ];
    }
}
