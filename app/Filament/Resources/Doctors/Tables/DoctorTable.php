<?php

namespace App\Filament\Resources\Doctors\Tables;

use App\Filament\Support\BilingualTableColumns;
use App\Models\Doctor;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class DoctorTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('paramedic_code')
                    ->label(__('Kode'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('name')
                    ->label(__('Nama Dokter'))
                    ->searchable()
                    ->sortable()
                    ->weight('medium'),

                TextColumn::make('specialty_name')
                    ->label(__('Spesialisasi'))
                    ->badge()
                    ->color('info')
                    ->searchable()
                    ->sortable(),

                BilingualTableColumns::doctorBilingualProgress(),

                IconColumn::make('is_active')
                    ->label(__('Tampil di Web'))
                    ->boolean()
                    ->sortable(),

                TextColumn::make('updated_at')
                    ->label(__('Terakhir Diperbarui'))
                    ->dateTime('d M Y, H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: false),
            ])
            ->defaultSort('name', 'asc')
            ->filters([
                SelectFilter::make('specialty_name')
                    ->label(__('Filter Spesialisasi'))
                    ->options(fn () => Doctor::query()
                        ->whereNotNull('specialty_name')
                        ->distinct()
                        ->orderBy('specialty_name')
                        ->pluck('specialty_name', 'specialty_name')
                        ->toArray()
                    ),

                TernaryFilter::make('is_active')
                    ->label(__('Status Tampil di Web'))
                    ->trueLabel(__('Aktif Saja'))
                    ->falseLabel(__('Nonaktif Saja')),

                TernaryFilter::make('profile_status')
                    ->label(__('Kelengkapan Profil Inti'))
                    ->queries(
                        true: fn (Builder $query) => $query->withCompleteProfile(),
                        false: fn (Builder $query) => $query->withIncompleteProfile(),
                    ),
            ])
            ->recordActions([
                EditAction::make()
                    ->label(__('Kelola Profil')),
            ])
            ->toolbarActions([
                // Tidak ada Bulk Delete (sesuai batasan: no delete)
            ]);
    }
}
