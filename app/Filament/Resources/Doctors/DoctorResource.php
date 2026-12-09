<?php

namespace App\Filament\Resources\Doctors;

use App\Enums\AdminNavigationGroup;
use App\Filament\Resources\Doctors\Pages\EditDoctor;
use App\Filament\Resources\Doctors\Pages\ListDoctors;
use App\Filament\Resources\Doctors\Schemas\DoctorForm;
use App\Filament\Resources\Doctors\Tables\DoctorTable;
use App\Filament\Support\BilingualTableColumns;
use App\Filament\Support\GlobalSearchMeta;
use App\Models\Doctor;
use App\Services\DashboardKpiService;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use LaraZeus\SpatieTranslatable\Resources\Concerns\Translatable;
use Throwable;

class DoctorResource extends Resource
{
    use Translatable;

    protected static ?string $model = Doctor::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAcademicCap;

    protected static ?string $recordTitleAttribute = 'name';

    protected static int $globalSearchResultsLimit = GlobalSearchMeta::RESULTS_LIMIT;

    protected static ?int $globalSearchSort = 8;

    /**
     * @return array<string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'specialty_name', 'service_unit_name', 'paramedic_code'];
    }

    /**
     * @return array<string, string>
     */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        if (! $record instanceof Doctor) {
            return [];
        }

        $stats = BilingualTableColumns::evaluateDoctorProfile($record);

        return [
            __('Spesialisasi') => filled($record->specialty_name) ? (string) $record->specialty_name : '-',
            __('Poliklinik') => filled($record->service_unit_name) ? (string) $record->service_unit_name : '-',
            __('Kelengkapan Profil') => "ID {$stats['id_filled']}/3 · EN {$stats['en_filled']}/3",
        ];
    }

    public static function getGlobalSearchResultUrl(Model $record): ?string
    {
        return GlobalSearchMeta::safeResourceUrl(static::class, $record);
    }

    protected static string|\UnitEnum|null $navigationGroup = AdminNavigationGroup::DoctorsLibrary;

    protected static ?int $navigationSort = 1;

    public static function getNavigationLabel(): string
    {
        return __('Profil Dokter');
    }

    public static function getModelLabel(): string
    {
        return __('model.doctor');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Profil Dokter');
    }

    public static function getNavigationBadge(): ?string
    {
        try {
            $incomplete = app(DashboardKpiService::class)->getDoctorProfileStats()['incomplete'];

            return $incomplete > 0 ? (string) $incomplete : null;
        } catch (Throwable) {
            return null;
        }
    }

    public static function getNavigationBadgeColor(): string|array|null
    {
        return 'warning';
    }

    /**
     * Menonaktifkan aksi create manual karena seluruh data dokter
     * bersumber dari sinkronisasi SIMRS MedInfras.
     */
    public static function canCreate(): bool
    {
        return false;
    }

    /**
     * Menonaktifkan aksi delete untuk menjaga integritas data master SIMRS.
     */
    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return DoctorForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return DoctorTable::configure($table);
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
            'index' => ListDoctors::route('/'),
            'edit' => EditDoctor::route('/{record}/edit'),
        ];
    }
}
