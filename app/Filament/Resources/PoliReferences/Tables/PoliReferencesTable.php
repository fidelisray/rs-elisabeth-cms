<?php

declare(strict_types=1);

namespace App\Filament\Resources\PoliReferences\Tables;

use App\Filament\Resources\PoliReferences\Pages\ListPoliReferences;
use App\Models\PoliReference;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;

class PoliReferencesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')
                    ->label(__('Kode Poli'))
                    ->searchable()
                    ->sortable()
                    ->copyable()
                    ->weight('medium'),

                TextColumn::make('name')
                    ->label(__('Nama Poliklinik'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('is_active')
                    ->label(__('Booking Online'))
                    ->badge()
                    ->formatStateUsing(static fn (bool $state): string => $state ? __('Aktif') : __('Nonaktif'))
                    ->icon(static fn (bool $state): Heroicon => $state ? Heroicon::OutlinedCheckCircle : Heroicon::OutlinedXCircle)
                    ->color(static fn (bool $state): string => $state ? 'success' : 'gray')
                    ->sortable(),

                TextColumn::make('source')
                    ->label(__('Sumber Data'))
                    ->formatStateUsing(static fn (?string $state): string => match ($state) {
                        'manual_json_import' => __('Impor JSON Darurat'),
                        default => (string) ($state ?: 'dbo.ref_poli_online'),
                    })
                    ->toggleable(),

                TextColumn::make('synced_at')
                    ->label(__('Terakhir Sinkron'))
                    ->dateTime('d M Y, H:i')
                    ->sortable()
                    ->placeholder('-'),
            ])
            ->defaultSort('name', 'asc')
            ->recordUrl(null)
            ->filters([
                TernaryFilter::make('is_active')
                    ->label(__('Status Booking Online'))
                    ->trueLabel(__('Aktif Saja'))
                    ->falseLabel(__('Nonaktif Saja')),
            ])
            ->recordActions([])
            ->toolbarActions([])
            ->emptyStateHeading(__('Belum ada data referensi poliklinik'))
            ->emptyStateDescription(__('Mirror lokal belum terisi. Jalankan sinkronisasi dari sumber RegOnline atau impor berkas snapshot JSON darurat.'))
            ->emptyStateActions([
                ListPoliReferences::makeSyncAction('emptyStateSync')
                    ->visible(static fn (): bool => Auth::user()?->can('sync', PoliReference::class) ?? false),
            ]);
    }
}
