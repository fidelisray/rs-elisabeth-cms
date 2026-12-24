<?php

namespace App\Filament\Resources\DynamicFormSubmissions;

use App\Enums\AdminNavigationGroup;
use App\Filament\Resources\DynamicFormSubmissions\Pages\ListDynamicFormSubmissions;
use App\Filament\Resources\DynamicFormSubmissions\Pages\ViewDynamicFormSubmission;
use App\Filament\Resources\DynamicFormSubmissions\Tables\DynamicFormSubmissionsTable;
use App\Filament\Support\GlobalSearchMeta;
use App\Models\DynamicFormSubmission;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class DynamicFormSubmissionResource extends Resource
{
    protected static ?string $model = DynamicFormSubmission::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxStack;

    protected static string|\UnitEnum|null $navigationGroup = AdminNavigationGroup::PatientFeedback;

    protected static ?int $navigationSort = 4;

    protected static ?string $recordTitleAttribute = 'id';

    protected static int $globalSearchResultsLimit = GlobalSearchMeta::RESULTS_LIMIT;

    protected static ?int $globalSearchSort = 14;

    /**
     * Search only by submission ID and parent form title (zero respondent answers/PII).
     *
     * @return array<string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        return ['id', 'form.title'];
    }

    /**
     * @return Builder<DynamicFormSubmission>
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->ownedByOrSuperAdmin(Auth::user());
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()
            ->ownedByOrSuperAdmin(Auth::user());
    }

    /**
     * @return Builder<DynamicFormSubmission>
     */
    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return parent::getGlobalSearchEloquentQuery()
            ->select(['id', 'dynamic_form_id', 'submitted_at'])
            ->ownedByOrSuperAdmin(Auth::user())
            ->whereHas('form', static fn (Builder $query): Builder => $query->whereNull('dynamic_forms.deleted_at'))
            ->with('form:id,title,mode');
    }

    /**
     * @return array<string, string>
     */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        if (! $record instanceof DynamicFormSubmission) {
            return [];
        }

        $submittedAt = $record->submitted_at !== null
            ? $record->submitted_at->copy()->timezone((string) config('app.timezone', 'Asia/Jakarta'))->format('d M Y, H:i')
            : '-';

        return [
            __('Formulir') => $record->form?->title ?? '-',
            __('Mode') => $record->form?->mode?->label() ?? '-',
            __('Dikirim') => $submittedAt,
        ];
    }

    public static function getGlobalSearchResultUrl(Model $record): ?string
    {
        return GlobalSearchMeta::safeResourceUrl(static::class, $record);
    }

    public static function getNavigationLabel(): string
    {
        return __('Respons Formulir Kustom');
    }

    public static function getModelLabel(): string
    {
        return __('model.dynamic_form_submission');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Respons Formulir Kustom');
    }

    public static function getRecordTitle(?Model $record): ?string
    {
        if (! $record instanceof DynamicFormSubmission) {
            return null;
        }

        return __('Respons #:id', ['id' => $record->id]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return DynamicFormSubmissionsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDynamicFormSubmissions::route('/'),
            'view' => ViewDynamicFormSubmission::route('/{record}'),
        ];
    }
}
