<?php

namespace App\Filament\Resources\DynamicForms;

use App\Enums\AdminNavigationGroup;
use App\Enums\DynamicFormMode;
use App\Enums\DynamicFormStatus;
use App\Filament\Resources\DynamicForms\Pages\CreateDynamicForm;
use App\Filament\Resources\DynamicForms\Pages\EditDynamicForm;
use App\Filament\Resources\DynamicForms\Pages\ListDynamicForms;
use App\Filament\Resources\DynamicForms\Pages\ManageDynamicFormAnalytics;
use App\Filament\Resources\DynamicForms\Pages\ViewDynamicForm;
use App\Filament\Resources\DynamicForms\Support\DynamicFormPresenter;
use App\Filament\Resources\DynamicForms\Tables\DynamicFormsTable;
use App\Filament\Support\GlobalSearchMeta;
use App\Models\DynamicForm;
use App\Services\DynamicForm\DynamicFormHtmlSanitizer;
use BackedEnum;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\Auth;

class DynamicFormResource extends Resource
{
    protected static ?string $model = DynamicForm::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|\UnitEnum|null $navigationGroup = AdminNavigationGroup::PatientFeedback;

    protected static ?int $navigationSort = 3;

    protected static ?string $recordTitleAttribute = 'title';

    protected static int $globalSearchResultsLimit = GlobalSearchMeta::RESULTS_LIMIT;

    protected static ?int $globalSearchSort = 10;

    /**
     * @return array<string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        return ['title', 'public_token'];
    }

    /**
     * @return array<string, string>
     */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        if (! $record instanceof DynamicForm) {
            return [];
        }

        return [
            __('Mode') => $record->mode instanceof DynamicFormMode ? $record->mode->label() : (string) $record->mode,
            __('Status') => $record->status instanceof DynamicFormStatus ? $record->status->label() : (string) $record->status,
            __('Bahasa') => strtoupper((string) $record->locale),
        ];
    }

    public static function getGlobalSearchResultUrl(Model $record): ?string
    {
        return GlobalSearchMeta::safeResourceUrl(static::class, $record);
    }

    public static function getNavigationLabel(): string
    {
        return __('nav.dynamic_form');
    }

    public static function getModelLabel(): string
    {
        return __('model.dynamic_form');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Formulir Kuesioner Kustom');
    }

    public static function table(Table $table): Table
    {
        return DynamicFormsTable::configure($table);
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
                                Section::make(__('Deskripsi Formulir'))
                                    ->extraAttributes(['class' => 'rse-lead-section'])
                                    ->schema([
                                        TextEntry::make('description')
                                            ->hiddenLabel()
                                            ->placeholder(__('Tidak ada deskripsi.'))
                                            ->formatStateUsing(fn (mixed $state): ?string => app(DynamicFormHtmlSanitizer::class)->sanitize($state))
                                            ->html()
                                            ->prose()
                                            ->extraEntryWrapperAttributes(['class' => 'rse-dfv-prose-box']),
                                    ]),

                                Section::make(__('Struktur Pertanyaan'))
                                    ->extraAttributes(['class' => 'rse-lead-section'])
                                    ->schema([
                                        ViewEntry::make('structure_overview')
                                            ->hiddenLabel()
                                            ->view('filament.resources.dynamic-forms.components.structure-overview'),
                                    ]),

                                Section::make(__('Pesan Konfirmasi & Penutupan'))
                                    ->columns(['default' => 1, 'sm' => 2])
                                    ->extraAttributes(['class' => 'rse-lead-section rse-lead-contact-section'])
                                    ->schema([
                                        TextEntry::make('confirmation_message')
                                            ->label(__('Pesan Konfirmasi'))
                                            ->state(fn (DynamicForm $record): string => $record->defaultConfirmationMessage())
                                            ->extraEntryWrapperAttributes(['class' => 'rse-lead-note-entry']),

                                        TextEntry::make('closed_message')
                                            ->label(__('Pesan Penutupan'))
                                            ->state(fn (DynamicForm $record): string => $record->defaultClosedMessage())
                                            ->extraEntryWrapperAttributes(['class' => 'rse-lead-note-entry']),
                                    ]),
                            ]),

                        Grid::make(1)
                            ->columnSpan(['default' => 1, 'lg' => 1])
                            ->extraAttributes(['class' => 'rse-lead-col rse-lead-col-right'])
                            ->schema([
                                Section::make(__('Ketersediaan & Kuota'))
                                    ->extraAttributes(['class' => 'rse-lead-section'])
                                    ->schema([
                                        ViewEntry::make('availability_card')
                                            ->hiddenLabel()
                                            ->view('filament.resources.dynamic-forms.components.availability-card'),
                                    ]),

                                Section::make(__('Pengaturan Formulir'))
                                    ->extraAttributes(['class' => 'rse-lead-section rse-lead-attribution-section'])
                                    ->schema([
                                        TextEntry::make('publishedVersion.version_number')
                                            ->label(__('Versi Terpublikasi'))
                                            ->inlineLabel()
                                            ->formatStateUsing(fn ($state): string => $state ? 'v'.$state : __('Belum dipublikasikan'))
                                            ->extraEntryWrapperAttributes(['class' => 'rse-lead-kv-entry']),

                                        TextEntry::make('locale')
                                            ->label(__('Bahasa'))
                                            ->inlineLabel()
                                            ->formatStateUsing(fn (string $state): string => strtoupper($state))
                                            ->extraEntryWrapperAttributes(['class' => 'rse-lead-kv-entry']),

                                        TextEntry::make('creator.name')
                                            ->label(__('Pemilik'))
                                            ->inlineLabel()
                                            ->state(fn (DynamicForm $record): string => $record->creator?->name
                                                ? $record->creator->name.' ('.$record->creator->email.')'
                                                : ($record->created_by ?: __('Sistem')))
                                            ->visible(fn (): bool => (bool) Auth::user()?->isSuperAdmin())
                                            ->extraEntryWrapperAttributes(['class' => 'rse-lead-kv-entry']),

                                        TextEntry::make('allow_multiple_submissions')
                                            ->label(__('Isi Berulang'))
                                            ->inlineLabel()
                                            ->formatStateUsing(fn (mixed $state): string => (bool) $state ? __('Diizinkan') : __('Sekali per responden'))
                                            ->extraEntryWrapperAttributes(['class' => 'rse-lead-kv-entry']),

                                        TextEntry::make('ticket_prefix')
                                            ->label(__('Awalan Nomor Tiket'))
                                            ->inlineLabel()
                                            ->visible(fn (DynamicForm $record): bool => $record->mode === DynamicFormMode::Feedback && filled($record->ticket_prefix))
                                            ->extraEntryWrapperAttributes(['class' => 'rse-lead-kv-entry']),

                                        TextEntry::make('public_token')
                                            ->label(__('Alamat Halaman Web'))
                                            ->inlineLabel()
                                            ->formatStateUsing(fn (?string $state, DynamicForm $record): string => DynamicFormPresenter::relativePath($record))
                                            ->extraEntryWrapperAttributes(['class' => 'rse-lead-kv-entry rse-lead-kv-entry--last']),
                                    ]),
                            ]),
                    ]),
            ]);
    }

    /**
     * @return Builder<DynamicForm>
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->ownedByOrSuperAdmin(Auth::user());
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ])
            ->ownedByOrSuperAdmin(Auth::user());
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDynamicForms::route('/'),
            'create' => CreateDynamicForm::route('/create'),
            'view' => ViewDynamicForm::route('/{record}'),
            'edit' => EditDynamicForm::route('/{record}/edit'),
            'analytics' => ManageDynamicFormAnalytics::route('/{record}/analytics'),
        ];
    }
}
