<?php

declare(strict_types=1);

namespace App\Filament\Resources\SiteThemes;

use App\Enums\AdminNavigationGroup;
use App\Filament\Resources\SiteThemes\Pages\CreateSiteTheme;
use App\Filament\Resources\SiteThemes\Pages\EditSiteTheme;
use App\Filament\Resources\SiteThemes\Pages\ListSiteThemes;
use App\Filament\Resources\SiteThemes\Schemas\SiteThemeForm;
use App\Filament\Resources\SiteThemes\Tables\SiteThemesTable;
use App\Models\SiteTheme;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Gate;
use Throwable;
use UnitEnum;

class SiteThemeResource extends Resource
{
    protected static ?string $model = SiteTheme::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static string|UnitEnum|null $navigationGroup = AdminNavigationGroup::MarketingEditorial;

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'site-themes';

    protected static ?string $recordTitleAttribute = 'name';

    public static function getNavigationLabel(): string
    {
        return __('Tema Website');
    }

    public static function getModelLabel(): string
    {
        return __('model.site_theme');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Tema Website');
    }

    public static function getNavigationBadge(): ?string
    {
        try {
            return SiteTheme::query()->currentlyActive()->exists() ? __('Aktif') : null;
        } catch (Throwable) {
            return null;
        }
    }

    public static function getNavigationBadgeColor(): string|array|null
    {
        return 'success';
    }

    public static function form(Schema $schema): Schema
    {
        return SiteThemeForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SiteThemesTable::configure($table);
    }

    public static function makeBumpVersionAction(): Action
    {
        return Action::make('bumpCampaignVersion')
            ->label(__('Tampilkan Ulang Modal'))
            ->icon(Heroicon::OutlinedArrowPath)
            ->color('warning')
            ->visible(fn (SiteTheme $record): bool => ! $record->trashed() && Gate::allows('update', $record))
            ->authorize(fn (SiteTheme $record): bool => Gate::allows('update', $record))
            ->requiresConfirmation()
            ->modalHeading(__('Tampilkan Ulang Modal Ucapan?'))
            ->modalDescription(__('Tindakan ini akan menaikkan versi kampanye (campaign_version) sehingga pengunjung yang sebelumnya sudah menutup modal ucapan akan melihatnya kembali pada kunjungan berikutnya.'))
            ->modalSubmitActionLabel(__('Naikkan Versi & Tampilkan Ulang'))
            ->action(function (SiteTheme $record): void {
                $nextVersion = $record->bumpCampaignVersion();

                Notification::make()
                    ->success()
                    ->title(__('Versi kampanye berhasil dinaikkan'))
                    ->body(__('Versi kampanye diperbarui menjadi :version dan cache website telah disegarkan.', [
                        'version' => $nextVersion,
                    ]))
                    ->send();
            });
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSiteThemes::route('/'),
            'create' => CreateSiteTheme::route('/create'),
            'edit' => EditSiteTheme::route('/{record}/edit'),
        ];
    }
}
