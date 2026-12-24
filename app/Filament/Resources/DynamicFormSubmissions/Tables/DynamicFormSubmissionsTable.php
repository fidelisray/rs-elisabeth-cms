<?php

declare(strict_types=1);

namespace App\Filament\Resources\DynamicFormSubmissions\Tables;

use App\Enums\DynamicFormFieldType;
use App\Enums\DynamicFormMode;
use App\Models\DynamicForm;
use App\Models\DynamicFormVersion;
use App\Services\DynamicForm\DynamicFormAnswerFilterService;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\Indicator;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class DynamicFormSubmissionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')
                    ->label(__('ID'))
                    ->sortable()
                    ->searchable(),

                TextColumn::make('form.title')
                    ->label(__('Formulir'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('form.mode')
                    ->label(__('Mode'))
                    ->badge()
                    ->formatStateUsing(fn (DynamicFormMode|string|null $state): string => $state instanceof DynamicFormMode
                        ? $state->label()
                        : (DynamicFormMode::tryFrom((string) $state)?->label() ?? '-'))
                    ->color(fn (DynamicFormMode|string|null $state): string => ($state instanceof DynamicFormMode ? $state : DynamicFormMode::tryFrom((string) $state)) === DynamicFormMode::Feedback
                        ? 'warning'
                        : 'info'),

                TextColumn::make('version.version_number')
                    ->label(__('Versi'))
                    ->formatStateUsing(fn ($state): string => $state ? 'v'.$state : '-')
                    ->badge()
                    ->color('gray'),

                TextColumn::make('locale')
                    ->label(__('Bahasa'))
                    ->formatStateUsing(fn (?string $state): string => strtoupper((string) $state))
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('submitted_at')
                    ->label(__('Dikirim Pada'))
                    ->dateTime('d M Y H:i')
                    ->sortable(),
            ])
            ->defaultSort('submitted_at', 'desc')
            ->filters([
                SelectFilter::make('dynamic_form_id')
                    ->label(__('Formulir'))
                    ->relationship(
                        'form',
                        'title',
                        modifyQueryUsing: fn (Builder $query): Builder => $query->ownedByOrSuperAdmin(Auth::user()),
                    )
                    ->searchable()
                    ->preload(),

                SelectFilter::make('mode')
                    ->label(__('Mode Formulir'))
                    ->options(fn (): array => DynamicFormMode::options())
                    ->query(function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;
                        if (blank($value)) {
                            return $query;
                        }

                        return $query->whereHas('form', fn (Builder $formQuery) => $formQuery->where('mode', $value));
                    }),

                SelectFilter::make('dynamic_form_version_id')
                    ->label(__('Versi Formulir'))
                    ->options(fn (): array => DynamicFormVersion::query()
                        ->whereHas('form', fn (Builder $formQuery): Builder => $formQuery->ownedByOrSuperAdmin(Auth::user()))
                        ->with('form:id,title')
                        ->orderByDesc('id')
                        ->limit(100)
                        ->get()
                        ->mapWithKeys(fn (DynamicFormVersion $v): array => [
                            $v->id => ($v->form?->title ?? __('Formulir #:id', ['id' => $v->dynamic_form_id])).' (v'.$v->version_number.')',
                        ])->all()),

                Filter::make('submitted_at')
                    ->label(__('Rentang Tanggal Kirim'))
                    ->schema([
                        DatePicker::make('from')->label(__('Dari Tanggal')),
                        DatePicker::make('until')->label(__('Sampai Tanggal')),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when($data['from'] ?? null, fn (Builder $q, $date) => $q->whereDate('submitted_at', '>=', $date))
                            ->when($data['until'] ?? null, fn (Builder $q, $date) => $q->whereDate('submitted_at', '<=', $date));
                    }),

                Filter::make('answer_filter')
                    ->label(__('Filter Jawaban Pertanyaan'))
                    ->schema([
                        Select::make('form_id')
                            ->label(__('Formulir Target'))
                            ->options(fn (): array => DynamicForm::query()
                                ->ownedByOrSuperAdmin(Auth::user())
                                ->orderBy('title')
                                ->pluck('title', 'id')
                                ->all())
                            ->searchable()
                            ->preload()
                            ->live()
                            ->afterStateUpdated(function (Set $set): void {
                                $set('field_key', null);
                                $set('row_key', DynamicFormAnswerFilterService::ALL_MATRIX_ROWS);
                                $set('operator', null);
                                $set('value_choice', null);
                                $set('value_number', null);
                                $set('value_date', null);
                                $set('value_time', null);
                                $set('value_text', null);
                            }),

                        Select::make('field_key')
                            ->label(__('Pertanyaan'))
                            ->options(function (Get $get): array {
                                $form = self::resolveForm($get('form_id'));
                                if (! $form) {
                                    return [];
                                }

                                return app(DynamicFormAnswerFilterService::class)->fieldSelectOptions($form);
                            })
                            ->searchable()
                            ->live()
                            ->visible(fn (Get $get): bool => filled($get('form_id')))
                            ->afterStateUpdated(function (Get $get, Set $set, ?string $state): void {
                                $set('row_key', DynamicFormAnswerFilterService::ALL_MATRIX_ROWS);
                                $set('value_choice', null);
                                $set('value_number', null);
                                $set('value_date', null);
                                $set('value_time', null);
                                $set('value_text', null);

                                $field = self::resolveSelectedField($get('form_id'), $state);
                                if ($field !== null) {
                                    /** @var DynamicFormFieldType $type */
                                    $type = $field['type_enum'];
                                    $set('operator', app(DynamicFormAnswerFilterService::class)->defaultOperatorForType($type));
                                } else {
                                    $set('operator', null);
                                }
                            }),

                        Select::make('row_key')
                            ->label(__('Baris Matriks'))
                            ->options(function (Get $get): array {
                                $field = self::resolveSelectedField($get('form_id'), $get('field_key'));
                                if ($field === null) {
                                    return [];
                                }

                                return array_merge(
                                    [DynamicFormAnswerFilterService::ALL_MATRIX_ROWS => __('Semua Baris Matriks')],
                                    app(DynamicFormAnswerFilterService::class)->matrixRowOptionsForField($field),
                                );
                            })
                            ->default(DynamicFormAnswerFilterService::ALL_MATRIX_ROWS)
                            ->native(false)
                            ->visible(fn (Get $get): bool => self::resolveSelectedFieldType($get('form_id'), $get('field_key')) === DynamicFormFieldType::MatrixGrid),

                        Select::make('operator')
                            ->label(__('Kondisi'))
                            ->options(function (Get $get): array {
                                $type = self::resolveSelectedFieldType($get('form_id'), $get('field_key'));
                                if (! $type) {
                                    return [];
                                }

                                return app(DynamicFormAnswerFilterService::class)->operatorsForType($type);
                            })
                            ->native(false)
                            ->visible(function (Get $get): bool {
                                $type = self::resolveSelectedFieldType($get('form_id'), $get('field_key'));
                                if (! $type) {
                                    return false;
                                }

                                return count(app(DynamicFormAnswerFilterService::class)->operatorsForType($type)) > 1;
                            }),

                        Select::make('value_choice')
                            ->label(__('Pilihan Jawaban'))
                            ->options(function (Get $get): array {
                                $field = self::resolveSelectedField($get('form_id'), $get('field_key'));
                                if ($field === null) {
                                    return [];
                                }

                                return app(DynamicFormAnswerFilterService::class)->choiceOptionsForField($field);
                            })
                            ->searchable()
                            ->visible(fn (Get $get): bool => in_array(
                                self::resolveSelectedFieldType($get('form_id'), $get('field_key')),
                                [
                                    DynamicFormFieldType::Radio,
                                    DynamicFormFieldType::Dropdown,
                                    DynamicFormFieldType::Checkbox,
                                    DynamicFormFieldType::MatrixGrid,
                                ],
                                true,
                            )),

                        TextInput::make('value_number')
                            ->label(__('Nilai Angka / Skor'))
                            ->numeric()
                            ->visible(fn (Get $get): bool => in_array(
                                self::resolveSelectedFieldType($get('form_id'), $get('field_key')),
                                [
                                    DynamicFormFieldType::LinearScale,
                                    DynamicFormFieldType::Rating,
                                ],
                                true,
                            )),

                        DatePicker::make('value_date')
                            ->label(__('Nilai Tanggal'))
                            ->native(false)
                            ->visible(fn (Get $get): bool => self::resolveSelectedFieldType($get('form_id'), $get('field_key')) === DynamicFormFieldType::Date),

                        TextInput::make('value_time')
                            ->label(__('Nilai Waktu (HH:MM)'))
                            ->type('time')
                            ->visible(fn (Get $get): bool => self::resolveSelectedFieldType($get('form_id'), $get('field_key')) === DynamicFormFieldType::Time),

                        TextInput::make('value_text')
                            ->label(__('Kata Kunci Jawaban'))
                            ->placeholder(__('Ketik sebagian atau seluruh teks jawaban...'))
                            ->visible(fn (Get $get): bool => in_array(
                                self::resolveSelectedFieldType($get('form_id'), $get('field_key')),
                                [
                                    DynamicFormFieldType::ShortText,
                                    DynamicFormFieldType::LongText,
                                ],
                                true,
                            )),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $form = self::resolveForm($data['form_id'] ?? null);
                        if (! $form) {
                            return $query;
                        }

                        $service = app(DynamicFormAnswerFilterService::class);
                        $normalized = $service->normalize($form, self::extractRawAnswerFilterPayload($data));
                        if ($normalized === null) {
                            return $query;
                        }

                        $query->where('dynamic_form_id', $form->id);

                        return $service->applyToSubmissionsQuery($query, $form, $normalized);
                    })
                    ->indicateUsing(function (array $data): array {
                        $form = self::resolveForm($data['form_id'] ?? null);
                        if (! $form) {
                            return [];
                        }

                        $service = app(DynamicFormAnswerFilterService::class);
                        $normalized = $service->normalize($form, self::extractRawAnswerFilterPayload($data));
                        if ($normalized === null) {
                            return [];
                        }

                        return [
                            Indicator::make($service->formatIndicatorLabel($normalized)),
                        ];
                    }),
            ])
            ->recordActions([
                ViewAction::make(),
            ])
            ->paginationPageOptions([10, 25, 50]);
    }

    /**
     * Ekstrak payload filter jawaban mentah dari state filter Filament (dipakai juga saat Ekspor WYSIWYG).
     *
     * @param  array<string, mixed>  $data
     * @return array{field_key: ?string, row_key: ?string, operator: ?string, value: ?string}
     */
    public static function extractRawAnswerFilterPayload(array $data): array
    {
        $value = null;
        foreach (['value', 'value_choice', 'value_number', 'value_date', 'value_time', 'value_text'] as $key) {
            if (isset($data[$key]) && is_scalar($data[$key]) && trim((string) $data[$key]) !== '') {
                $value = trim((string) $data[$key]);
                break;
            }
        }

        return [
            'field_key' => filled($data['field_key'] ?? null) ? (string) $data['field_key'] : null,
            'row_key' => filled($data['row_key'] ?? null) ? (string) $data['row_key'] : null,
            'operator' => filled($data['operator'] ?? null) ? (string) $data['operator'] : null,
            'value' => $value,
        ];
    }

    private static function resolveForm(mixed $formId): ?DynamicForm
    {
        if (! is_numeric($formId)) {
            return null;
        }

        return DynamicForm::query()
            ->ownedByOrSuperAdmin(Auth::user())
            ->find((int) $formId);
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function resolveSelectedField(mixed $formId, mixed $fieldKey): ?array
    {
        if (! filled($fieldKey)) {
            return null;
        }

        $form = self::resolveForm($formId);
        if (! $form) {
            return null;
        }

        $fields = app(DynamicFormAnswerFilterService::class)->filterableFieldsForForm($form);

        return $fields[(string) $fieldKey] ?? null;
    }

    private static function resolveSelectedFieldType(mixed $formId, mixed $fieldKey): ?DynamicFormFieldType
    {
        $field = self::resolveSelectedField($formId, $fieldKey);

        return $field['type_enum'] ?? null;
    }
}
