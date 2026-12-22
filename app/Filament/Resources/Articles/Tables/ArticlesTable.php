<?php

namespace App\Filament\Resources\Articles\Tables;

use App\Filament\Resources\Articles\ArticleResource;
use App\Filament\Support\AccessibleTableColumns;
use App\Filament\Support\BilingualTableColumns;
use App\Filament\Support\ContentTrashActions;
use App\Models\Article;
use App\Support\TranslatedContentOrder;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ArticlesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->recordUrl(ContentTrashActions::recordUrl(ArticleResource::class))
            ->columns([
                AccessibleTableColumns::thumbnail('image_path', 80, 50, 'title'),
                TextColumn::make('title')
                    ->label(__('Judul'))
                    ->getStateUsing(fn ($record): string => AccessibleTableColumns::indonesianPrimary($record, 'title'))
                    ->description(fn ($record): ?string => AccessibleTableColumns::englishSubtitle($record, 'title'))
                    ->sortable(query: TranslatedContentOrder::column('title'))
                    ->searchable(),
                TextColumn::make('slug')
                    ->label(__('Identifier'))
                    ->sortable(query: TranslatedContentOrder::column('slug'))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('tags')
                    ->label(__('Kategori'))
                    ->badge()
                    ->searchable(),
                TextColumn::make('author')
                    ->label(__('Penulis'))
                    ->searchable(),
                TextColumn::make('created_at')
                    ->label(__('Dibuat Pada'))
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('views')
                    ->label(__('Dilihat'))
                    ->numeric()
                    ->sortable(),
                BilingualTableColumns::contentLanguageBadge(['title', 'slug', 'shorts', 'content', 'tags']),
                TextColumn::make('publication_state')
                    ->label(__('Publikasi'))
                    ->badge()
                    ->state(fn (Article $record): string => $record->publicationState())
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'scheduled' => __('Terjadwal'),
                        'published' => __('Tayang'),
                        default => __('Draf'),
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'scheduled' => 'info',
                        'published' => 'success',
                        default => 'gray',
                    }),
                TextColumn::make('published_at')
                    ->label(__('Jadwal Tayang'))
                    ->dateTime('d M Y, H:i')
                    ->placeholder(__('Langsung'))
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->label(__('Diperbarui Pada'))
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                ContentTrashActions::trashedFilter(),
                TernaryFilter::make('is_active')
                    ->label(__('Status Publikasi'))
                    ->trueLabel(__('Aktif / Tayang'))
                    ->falseLabel(__('Draf / Nonaktif'))
                    ->placeholder(__('Semua'))
                    ->queries(
                        true: fn (Builder $query): Builder => $query->where('is_active', true),
                        false: fn (Builder $query): Builder => $query->where('is_active', false),
                    ),
                SelectFilter::make('publication_state')
                    ->label(__('Keadaan Jadwal'))
                    ->options(fn (): array => [
                        'published' => __('Tayang'),
                        'scheduled' => __('Terjadwal'),
                        'draft' => __('Draf'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return match ($data['value'] ?? null) {
                            'published' => $query->publishedLive(),
                            'scheduled' => $query->scheduledPending(),
                            'draft' => $query->where('is_active', false),
                            default => $query,
                        };
                    }),
            ])
            ->recordActions([
                EditAction::make()
                    ->visible(fn (Article $record): bool => ! $record->trashed()),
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
