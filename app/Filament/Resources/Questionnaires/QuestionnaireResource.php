<?php

namespace App\Filament\Resources\Questionnaires;

use App\Enums\AdminNavigationGroup;
use App\Filament\Resources\Questionnaires\Pages\ListQuestionnaires;
use App\Filament\Resources\Questionnaires\Pages\ManageQuestionnaireAnalytics;
use App\Filament\Resources\Questionnaires\Pages\ViewQuestionnaire;
use App\Filament\Resources\Questionnaires\Support\QuestionnaireResponsePresenter;
use App\Models\QuestionnaireResponse;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class QuestionnaireResource extends Resource
{
    protected static ?string $model = QuestionnaireResponse::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|\UnitEnum|null $navigationGroup = AdminNavigationGroup::PatientFeedback;

    protected static ?int $navigationSort = 2;

    public static function getNavigationLabel(): string
    {
        return __('Kuesioner Kepuasan');
    }

    public static function getModelLabel(): string
    {
        return __('model.questionnaire');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Kuesioner Kepuasan');
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('id')->label(__('Nomor'))->sortable()->searchable(),
            TextColumn::make('questionnaire_type')->label(__('Layanan'))->formatStateUsing(fn ($state) => QuestionnaireResponse::TYPES[$state] ?? $state)->badge(),
            TextColumn::make('age_group')->label(__('Usia')),
            TextColumn::make('gender')->label(__('Jenis kelamin')),
            TextColumn::make('payment_method')->label(__('Cara bayar')),
            TextColumn::make('source')
                ->label(__('Kanal'))
                ->badge()
                ->color(fn (?string $state): string => $state === 'web_public' ? 'info' : 'primary')
                ->formatStateUsing(fn (?string $state): string => match ($state) {
                    'web_public' => __('Website'),
                    'qr_barcode' => __('Kode QR'),
                    default => filled($state) ? (string) $state : '-',
                })
                ->toggleable(),
            TextColumn::make('submitted_at')->label(__('Dikirim'))->dateTime('d M Y H:i')->sortable(),
        ])->filters([
            SelectFilter::make('questionnaire_type')->label(__('Layanan'))->options(QuestionnaireResponse::TYPES),
            SelectFilter::make('source')
                ->label(__('Kanal Pengisian'))
                ->options(fn (): array => [
                    'qr_barcode' => __('Kode QR'),
                    'web_public' => __('Website'),
                ]),
            Filter::make('submitted_at')
                ->label(__('Rentang Tanggal Kirim'))
                ->schema([
                    DatePicker::make('from')->label(__('Dari Tanggal')),
                    DatePicker::make('until')->label(__('Sampai Tanggal')),
                ])
                ->query(function (Builder $query, array $data): Builder {
                    return $query
                        ->when(
                            filled($data['from'] ?? null),
                            fn (Builder $q): Builder => $q->whereDate('submitted_at', '>=', (string) $data['from']),
                        )
                        ->when(
                            filled($data['until'] ?? null),
                            fn (Builder $q): Builder => $q->whereDate('submitted_at', '<=', (string) $data['until']),
                        );
                }),
        ])->defaultSort('submitted_at', 'desc')->recordActions([ViewAction::make()])
            ->paginationPageOptions([10, 25, 50]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->extraAttributes(['class' => 'rse-lead-infolist'])
            ->components([
                Grid::make(['default' => 1, 'lg' => 3])
                    ->extraAttributes(['class' => 'rse-lead-grid'])
                    ->schema([
                        Grid::make(1)
                            ->columnSpan(['default' => 1, 'lg' => 2])
                            ->extraAttributes(['class' => 'rse-lead-col rse-lead-col-left'])
                            ->schema([
                                Section::make(__('Saran & Masukan Responden'))
                                    ->extraAttributes(['class' => 'rse-lead-section rse-lead-message-section'])
                                    ->schema([
                                        TextEntry::make('suggestions')
                                            ->hiddenLabel()
                                            ->placeholder(__('Tidak ada saran tambahan yang diisi oleh responden.'))
                                            ->extraEntryWrapperAttributes(['class' => 'rse-lead-message-quote']),
                                    ]),

                                Section::make(__('Rincian Jawaban Kuesioner'))
                                    ->extraAttributes(['class' => 'rse-lead-section'])
                                    ->schema([
                                        ViewEntry::make('answers_list')
                                            ->hiddenLabel()
                                            ->view('filament.resources.questionnaires.components.answers-list'),
                                    ]),
                            ]),

                        Grid::make(1)
                            ->columnSpan(['default' => 1, 'lg' => 1])
                            ->extraAttributes(['class' => 'rse-lead-col rse-lead-col-right'])
                            ->schema([
                                Section::make(__('Ringkasan Skor Kepuasan'))
                                    ->extraAttributes(['class' => 'rse-lead-section'])
                                    ->schema([
                                        ViewEntry::make('score_summary')
                                            ->hiddenLabel()
                                            ->view('filament.resources.questionnaires.components.score-summary-card'),
                                    ]),

                                Section::make(__('Profil & Metadata Responden'))
                                    ->extraAttributes(['class' => 'rse-lead-section rse-lead-attribution-section'])
                                    ->schema([
                                        TextEntry::make('questionnaire_type')
                                            ->label(__('Layanan'))
                                            ->badge()
                                            ->color('primary')
                                            ->inlineLabel()
                                            ->formatStateUsing(fn (?string $state): string => QuestionnaireResponse::TYPES[$state ?? ''] ?? (string) $state)
                                            ->extraEntryWrapperAttributes(['class' => 'rse-lead-kv-entry']),

                                        TextEntry::make('age_group')
                                            ->label(__('Usia'))
                                            ->inlineLabel()
                                            ->placeholder('-')
                                            ->extraEntryWrapperAttributes(['class' => 'rse-lead-kv-entry']),

                                        TextEntry::make('gender')
                                            ->label(__('Jenis kelamin'))
                                            ->inlineLabel()
                                            ->placeholder('-')
                                            ->extraEntryWrapperAttributes(['class' => 'rse-lead-kv-entry']),

                                        TextEntry::make('payment_method')
                                            ->label(__('Cara bayar'))
                                            ->inlineLabel()
                                            ->placeholder('-')
                                            ->extraEntryWrapperAttributes(['class' => 'rse-lead-kv-entry']),

                                        TextEntry::make('source')
                                            ->label(__('Kanal'))
                                            ->badge()
                                            ->color(fn (?string $state): string => $state === 'web_public' ? 'info' : 'primary')
                                            ->inlineLabel()
                                            ->formatStateUsing(fn (?string $state): string => match ($state) {
                                                'web_public' => __('Website'),
                                                'qr_barcode' => __('Kode QR'),
                                                default => filled($state) ? (string) $state : '-',
                                            })
                                            ->extraEntryWrapperAttributes(['class' => 'rse-lead-kv-entry']),

                                        TextEntry::make('locale')
                                            ->label(__('Bahasa'))
                                            ->inlineLabel()
                                            ->formatStateUsing(fn (?string $state): string => filled($state) ? strtoupper((string) $state) : '-')
                                            ->extraEntryWrapperAttributes(['class' => 'rse-lead-kv-entry']),

                                        TextEntry::make('submitted_at')
                                            ->label(__('Dikirim'))
                                            ->inlineLabel()
                                            ->formatStateUsing(fn (mixed $state, QuestionnaireResponse $record): string => QuestionnaireResponsePresenter::formatDateTime($record->submitted_at ?? $record->created_at) ?? '-')
                                            ->extraEntryWrapperAttributes(['class' => 'rse-lead-kv-entry rse-lead-kv-entry--last']),
                                    ]),
                            ]),
                    ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListQuestionnaires::route('/'),
            'analytics' => ManageQuestionnaireAnalytics::route('/analytics'),
            'view' => ViewQuestionnaire::route('/{record}'),
        ];
    }
}
