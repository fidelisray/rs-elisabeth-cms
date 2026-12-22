<?php

declare(strict_types=1);

namespace App\Filament\Resources\SiteThemes\Tables;

use App\Enums\SiteThemePreset;
use App\Filament\Actions\ContentPreviewAction;
use App\Filament\Resources\SiteThemes\SiteThemeResource;
use App\Filament\Support\ContentTrashActions;
use App\Models\SiteTheme;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class SiteThemesTable
{
    public static function configure(Table $table): Table
    {
        $timezone = SiteTheme::appTimezone();

        return $table
            ->recordUrl(ContentTrashActions::recordUrl(SiteThemeResource::class))
            ->columns([
                TextColumn::make('name')
                    ->label(__('Nama Tema'))
                    ->description(fn (SiteTheme $record): string => $record->campaign_version)
                    ->searchable(['name', 'campaign_version'])
                    ->sortable(),

                TextColumn::make('theme_key')
                    ->label(__('Preset Tema'))
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => SiteThemePreset::tryFrom((string) $state)?->label() ?? (string) $state)
                    ->color(fn (?string $state): string => SiteThemePreset::tryFrom((string) $state)?->badgeColor() ?? 'gray')
                    ->sortable(),

                TextColumn::make('publication_status')
                    ->label(__('Status Tayang'))
                    ->badge()
                    ->state(fn (SiteTheme $record): string => $record->publicationState())
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'published' => __('Tayang Sekarang'),
                        'scheduled' => __('Terjadwal'),
                        'ended' => __('Selesai Tayang'),
                        default => __('Draf'),
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'published' => 'success',
                        'scheduled' => 'warning',
                        default => 'gray',
                    }),

                TextColumn::make('starts_at')
                    ->label(__('Mulai (WIB)'))
                    ->state(fn (SiteTheme $record): string => $record->starts_at !== null
                        ? $record->starts_at->copy()->setTimezone($timezone)->translatedFormat('d M Y, H:i')
                        : __('Langsung mulai'))
                    ->sortable(),

                TextColumn::make('ends_at')
                    ->label(__('Berakhir (WIB)'))
                    ->state(fn (SiteTheme $record): string => $record->ends_at !== null
                        ? $record->ends_at->copy()->setTimezone($timezone)->translatedFormat('d M Y, H:i')
                        : __('Tanpa batas akhir'))
                    ->sortable(),

                TextColumn::make('features_summary')
                    ->label(__('Fitur Aktif'))
                    ->state(function (SiteTheme $record): string {
                        $enabled = [];
                        if ($record->snow_enabled) {
                            $enabled[] = __('Partikel');
                        }
                        if ($record->ornaments_enabled) {
                            $enabled[] = __('Ornamen');
                        }
                        if ($record->greeting_modal_enabled) {
                            $enabled[] = __('Modal');
                        }

                        return $enabled !== [] ? implode(' · ', $enabled) : __('Hanya Palet Tema');
                    }),

                IconColumn::make('is_active')
                    ->label(__('Aktif'))
                    ->boolean()
                    ->sortable(),

                TextColumn::make('updated_at')
                    ->label(__('Diperbarui'))
                    ->dateTime('d M Y, H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('updated_at', 'desc')
            ->filters([
                ContentTrashActions::trashedFilter(),

                TernaryFilter::make('is_active')
                    ->label(__('Status Publikasi'))
                    ->trueLabel(__('Aktif / Tayang'))
                    ->falseLabel(__('Draf / Nonaktif'))
                    ->placeholder(__('Semua')),

                SelectFilter::make('theme_key')
                    ->label(__('Preset Tema'))
                    ->options(fn (): array => SiteThemePreset::filterOptions()),
            ])
            ->recordActions([
                ContentPreviewAction::make('site_themes')
                    ->visible(fn (SiteTheme $record): bool => ! $record->trashed()),
                EditAction::make()
                    ->visible(fn (SiteTheme $record): bool => ! $record->trashed()),
                SiteThemeResource::makeBumpVersionAction(),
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
}
