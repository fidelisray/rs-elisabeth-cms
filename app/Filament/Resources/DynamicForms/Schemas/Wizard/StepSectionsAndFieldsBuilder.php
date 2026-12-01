<?php

declare(strict_types=1);

namespace App\Filament\Resources\DynamicForms\Schemas\Wizard;

use App\Enums\DynamicFormFieldType;
use App\Enums\DynamicFormTextFormatPreset;
use App\Services\DynamicForm\DynamicFormLogicEvaluator;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Js;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Pembangun Langkah 2 Wizard Dynamic Form (Bagian & 12 Tipe Pertanyaan beserta konfigurasi validasi).
 */
final class StepSectionsAndFieldsBuilder
{
    public static function build(): Step
    {
        $preventEnter = ['x-on:keydown.enter.prevent' => ''];
        $newSectionFallback = Js::from(__('Bagian Baru'))->toHtml();
        $newFieldFallback = Js::from(__('Pertanyaan Baru'))->toHtml();
        $syncSectionHeaderJs = "const item = \$el.closest('.fi-fo-repeater-item'); const heading = item?.querySelector(':scope > .fi-fo-repeater-item-header .fi-fo-repeater-item-header-label'); if (heading) { const list = item.parentElement; const idx = list ? Array.from(list.children).filter((c) => c.classList.contains('fi-fo-repeater-item')).indexOf(item) + 1 : 0; const title = (\$el.value || '').trim() || {$newSectionFallback}; heading.textContent = idx > 0 ? title + ' ' + idx : title; }";
        $syncFieldHeaderJs = "const item = \$el.closest('.fi-fo-repeater-item'); const heading = item?.querySelector(':scope > .fi-fo-repeater-item-header .fi-fo-repeater-item-header-label'); if (heading) { const list = item.parentElement; const idx = list ? Array.from(list.children).filter((c) => c.classList.contains('fi-fo-repeater-item')).indexOf(item) + 1 : 0; const labelInput = item.querySelector('[data-df-field-label]'); const typeSelect = item.querySelector('[data-df-field-type]'); const label = (labelInput?.value || '').trim() || {$newFieldFallback}; const typeText = typeSelect?.selectedOptions?.[0]?.text?.trim() || ''; const base = typeText ? label + ' (' + typeText + ')' : label; heading.textContent = idx > 0 ? base + ' ' + idx : base; }";

        return Step::make(__('Section & Pertanyaan'))
            ->description(__('Kelompokkan pertanyaan ke dalam satu atau lebih bagian (section) dengan 12 pilihan tipe input.'))
            ->extraAttributes(['wire:ignore.self' => true])
            ->afterValidation(function (Get $get): void {
                $sections = (array) ($get('sections') ?? []);
                $dupErrors = app(DynamicFormLogicEvaluator::class)->validateUniqueRawKeys($sections);

                if ($dupErrors !== []) {
                    Notification::make()
                        ->danger()
                        ->title(__('Terdapat Kunci Duplikat pada Formulir'))
                        ->body(implode(' ', $dupErrors))
                        ->send();

                    throw ValidationException::withMessages([
                        'data.sections' => $dupErrors,
                        'sections' => $dupErrors,
                    ]);
                }
            })
            ->schema([
                Repeater::make('sections')
                    ->label(__('Daftar Bagian (Section)'))
                    ->addActionLabel(__('Tambah Bagian (Section)'))
                    ->addAction(fn (Action $action): Action => $action->color('primary')->icon(Heroicon::OutlinedFolderPlus))
                    ->cloneAction(fn (Action $action): Action => $action->action(function (array $arguments, Repeater $component): void {
                        $items = (array) ($component->getRawState() ?? []);
                        $sourceKey = $arguments['item'] ?? null;
                        if ($sourceKey === null || ! isset($items[$sourceKey]) || ! is_array($items[$sourceKey])) {
                            return;
                        }

                        $cloned = $items[$sourceKey];
                        $cloned['section_key'] = 'sec_auto_'.Str::lower(Str::random(5));

                        if (is_array($cloned['fields'] ?? null)) {
                            $rekeyedFields = [];
                            foreach ($cloned['fields'] as $fieldItem) {
                                if (! is_array($fieldItem)) {
                                    continue;
                                }
                                $fieldItem['field_key'] = 'fld_auto_'.Str::lower(Str::random(5));
                                $rekeyedFields[(string) Str::uuid()] = $fieldItem;
                            }
                            $cloned['fields'] = $rekeyedFields;
                        }

                        $newUuid = $component->generateUuid();
                        if ($newUuid) {
                            $items[$newUuid] = $cloned;
                        } else {
                            $items[] = $cloned;
                        }

                        $component->rawState($items);
                        $component->collapsed(false, shouldMakeComponentCollapsible: false);
                        $component->callAfterStateUpdated();
                        $component->shouldPartiallyRenderAfterActionsCalled() ? $component->partiallyRender() : null;
                    }))
                    ->required()
                    ->minItems(1)
                    ->defaultItems(1)
                    ->reorderable()
                    ->collapsible()
                    ->cloneable()
                    ->itemNumbers()
                    ->extraAttributes([
                        'style' => 'overflow-anchor: none;',
                        'class' => 'rse-df-sections-repeater',
                    ])
                    ->itemLabel(fn (array $state): string => filled($state['title'] ?? null)
                        ? (string) $state['title']
                        : __('Bagian Baru'))
                    ->schema([
                        Hidden::make('section_key')
                            ->default(fn (): string => 'sec_auto_'.Str::lower(Str::random(5))),

                        TextInput::make('title')
                            ->label(__('Judul Bagian'))
                            ->placeholder(__('Contoh: Data Kunjungan Pasien'))
                            ->required()
                            ->maxLength(255)
                            ->columnSpanFull()
                            ->live(onBlur: true)
                            ->skipRenderAfterStateUpdated()
                            ->extraInputAttributes($preventEnter + ['x-on:input' => $syncSectionHeaderJs])
                            ->afterStateUpdated(function (Set $set, Get $get, Component $component, ?string $state): void {
                                $currentKey = (string) ($get('section_key') ?? '');
                                if (filled($state) && ($currentKey === '' || str_starts_with($currentKey, 'sec_auto_'))) {
                                    $slug = Str::slug($state, '_');
                                    if ($slug !== '') {
                                        $existing = WizardStateOptionsHelper::siblingRepeaterKeys($get, $component, 'section_key');
                                        $set('section_key', WizardStateOptionsHelper::deduplicateKey(substr($slug, 0, 60), $existing));
                                    }
                                }
                            }),

                        StepBasicInfoBuilder::makeDescriptionRichEditor(
                            'description',
                            __('Deskripsi Bagian (Opsional)'),
                            __('Tambahkan petunjuk pengisian atau informasi pembuka untuk bagian ini.'),
                        ),

                        self::fieldsRepeater($preventEnter, $syncFieldHeaderJs),
                    ]),
            ]);
    }

    /**
     * @param  array<string, string>  $preventEnter
     */
    private static function fieldsRepeater(array $preventEnter, string $syncFieldHeaderJs): Repeater
    {
        return Repeater::make('fields')
            ->label(__('Daftar Pertanyaan & Blok Informasi'))
            ->addActionLabel(__('Tambah Pertanyaan'))
            ->addAction(fn (Action $action): Action => $action->color('success')->icon(Heroicon::OutlinedPlusCircle))
            ->cloneAction(fn (Action $action): Action => $action->action(function (array $arguments, Repeater $component): void {
                $items = (array) ($component->getRawState() ?? []);
                $sourceKey = $arguments['item'] ?? null;
                if ($sourceKey === null || ! isset($items[$sourceKey]) || ! is_array($items[$sourceKey])) {
                    return;
                }

                $cloned = $items[$sourceKey];
                $cloned['field_key'] = 'fld_auto_'.Str::lower(Str::random(5));

                $newUuid = $component->generateUuid();
                if ($newUuid) {
                    $items[$newUuid] = $cloned;
                } else {
                    $items[] = $cloned;
                }

                $component->rawState($items);
                $component->collapsed(false, shouldMakeComponentCollapsible: false);
                $component->callAfterStateUpdated();
                $component->shouldPartiallyRenderAfterActionsCalled() ? $component->partiallyRender() : null;
            }))
            ->required()
            ->minItems(1)
            ->defaultItems(1)
            ->reorderable()
            ->collapsible()
            ->cloneable()
            ->itemNumbers()
            ->columnSpanFull()
            ->extraAttributes([
                'style' => 'overflow-anchor: none;',
                'class' => 'rse-df-fields-repeater',
            ])
            ->itemLabel(function (array $state): string {
                $label = filled($state['label'] ?? null) ? (string) $state['label'] : __('Pertanyaan Baru');
                $type = DynamicFormFieldType::tryFrom((string) ($state['type'] ?? ''));

                return $type ? "{$label} ({$type->label()})" : $label;
            })
            ->schema([
                Hidden::make('field_key')
                    ->default(fn (): string => 'fld_auto_'.Str::lower(Str::random(5))),

                TextInput::make('label')
                    ->label(__('Pertanyaan / Judul Blok'))
                    ->placeholder(__('Tuliskan pertanyaan atau judul informasi'))
                    ->required()
                    ->maxLength(255)
                    ->columnSpan(['default' => 1, 'md' => 2])
                    ->live(onBlur: true)
                    ->skipRenderAfterStateUpdated()
                    ->extraInputAttributes($preventEnter + [
                        'data-df-field-label' => '1',
                        'x-on:input' => $syncFieldHeaderJs,
                    ])
                    ->afterStateUpdated(function (Set $set, Get $get, Component $component, ?string $state): void {
                        $currentKey = (string) ($get('field_key') ?? '');
                        if (filled($state) && ($currentKey === '' || str_starts_with($currentKey, 'fld_auto_'))) {
                            $slug = Str::slug($state, '_');
                            if ($slug !== '') {
                                $existing = WizardStateOptionsHelper::siblingFieldKeys($get, $component);
                                $set('field_key', WizardStateOptionsHelper::deduplicateKey(substr($slug, 0, 60), $existing));
                            }
                        }
                    }),

                Select::make('type')
                    ->label(__('Tipe Input'))
                    ->options(DynamicFormFieldType::options())
                    ->default(DynamicFormFieldType::ShortText->value)
                    ->required()
                    ->columnSpan(['default' => 1, 'md' => 1])
                    ->live()
                    ->afterStateUpdated(static function (Component $component): void {
                        $component->getContainer()->getComponent('field_config', withHidden: true)?->partiallyRender();
                    })
                    ->extraInputAttributes([
                        'data-df-field-type' => '1',
                        'x-on:change' => $syncFieldHeaderJs,
                    ]),

                self::fieldConfigGroup($preventEnter),
            ])
            ->columns(['default' => 1, 'md' => 3]);
    }

    /**
     * @param  array<string, string>  $preventEnter
     */
    private static function fieldConfigGroup(array $preventEnter): Group
    {
        return Group::make([
            // Konfigurasi Short Text (1 dropdown tunggal Format Jawaban)
            Hidden::make('options.subtype')
                ->default('text'),

            Hidden::make('validation_rules.format_preset'),

            Select::make('options.text_format')
                ->label(__('Format Jawaban'))
                ->options(DynamicFormTextFormatPreset::unifiedShortTextOptions())
                ->default('text')
                ->selectablePlaceholder(false)
                ->helperText(__('Tentukan jenis data atau batas karakter yang diterima responden.'))
                ->columnSpanFull()
                ->live()
                ->afterStateHydrated(static function (Select $component, Get $get): void {
                    if (blank($component->getState())) {
                        $component->state(WizardStateOptionsHelper::shortTextFormat($get));
                    }
                })
                ->afterStateUpdated(static function (Set $set, Component $component, ?string $state): void {
                    $split = DynamicFormTextFormatPreset::splitUnifiedFormat($state);
                    $set('options.subtype', $split['subtype']);
                    $set('validation_rules.format_preset', $split['format_preset']);
                    $component->getContainer()->getParentComponent()?->partiallyRender();
                })
                ->visible(fn (Get $get): bool => WizardStateOptionsHelper::fieldType($get) === DynamicFormFieldType::ShortText),

            TextInput::make('validation_rules.min_length')
                ->label(__('Panjang Karakter Minimum'))
                ->numeric()
                ->minValue(0)
                ->extraInputAttributes($preventEnter)
                ->visible(fn (Get $get): bool => (
                    WizardStateOptionsHelper::fieldType($get) === DynamicFormFieldType::ShortText
                    && ! in_array(WizardStateOptionsHelper::shortTextFormat($get), ['number', 'phone'], true)
                ) || WizardStateOptionsHelper::fieldType($get) === DynamicFormFieldType::LongText),

            TextInput::make('validation_rules.max_length')
                ->label(__('Panjang Karakter Maksimum'))
                ->numeric()
                ->minValue(1)
                ->extraInputAttributes($preventEnter)
                ->maxValue(fn (Get $get): int => WizardStateOptionsHelper::fieldType($get) === DynamicFormFieldType::LongText ? 5000 : 500)
                ->rule(fn (Get $get): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($get): void {
                    $min = $get('validation_rules.min_length');
                    if (is_numeric($value) && is_numeric($min) && (int) $value < (int) $min) {
                        $fail(__('Panjang maksimum tidak boleh lebih kecil dari panjang minimum.'));
                    }
                })
                ->visible(fn (Get $get): bool => (
                    WizardStateOptionsHelper::fieldType($get) === DynamicFormFieldType::ShortText
                    && ! in_array(WizardStateOptionsHelper::shortTextFormat($get), ['number', 'phone'], true)
                ) || WizardStateOptionsHelper::fieldType($get) === DynamicFormFieldType::LongText),

            TextInput::make('validation_rules.min_value')
                ->label(__('Nilai Angka Minimum'))
                ->numeric()
                ->extraInputAttributes($preventEnter)
                ->visible(fn (Get $get): bool => WizardStateOptionsHelper::fieldType($get) === DynamicFormFieldType::ShortText
                    && WizardStateOptionsHelper::shortTextFormat($get) === 'number'),

            TextInput::make('validation_rules.max_value')
                ->label(__('Nilai Angka Maksimum'))
                ->numeric()
                ->extraInputAttributes($preventEnter)
                ->rule(fn (Get $get): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($get): void {
                    $min = $get('validation_rules.min_value');
                    if (is_numeric($value) && is_numeric($min) && (float) $value < (float) $min) {
                        $fail(__('Nilai maksimum tidak boleh lebih kecil dari nilai minimum.'));
                    }
                })
                ->visible(fn (Get $get): bool => WizardStateOptionsHelper::fieldType($get) === DynamicFormFieldType::ShortText
                    && WizardStateOptionsHelper::shortTextFormat($get) === 'number'),

            // Konfigurasi Pilihan (Radio, Checkbox, Dropdown)
            Repeater::make('options.choices')
                ->label(__('Daftar Opsi Pilihan'))
                ->addActionLabel(__('Tambah Opsi Pilihan'))
                ->columns(1)
                ->defaultItems(2)
                ->minItems(1)
                ->reorderable()
                ->columnSpanFull()
                ->extraAttributes(['style' => 'overflow-anchor: none;'])
                ->visible(fn (Get $get): bool => WizardStateOptionsHelper::fieldType($get)?->supportsChoices() ?? false)
                ->schema([
                    Hidden::make('key')
                        ->default(fn (): string => 'opt_auto_'.Str::lower(Str::random(5))),
                    TextInput::make('label')
                        ->label(__('Label Pilihan'))
                        ->placeholder(__('Tuliskan teks pilihan jawaban'))
                        ->required()
                        ->maxLength(255)
                        ->live(onBlur: true)
                        ->skipRenderAfterStateUpdated()
                        ->extraInputAttributes($preventEnter)
                        ->afterStateUpdated(function (Set $set, Get $get, Component $component, ?string $state): void {
                            $currentKey = (string) ($get('key') ?? '');
                            if (filled($state) && ($currentKey === '' || str_starts_with($currentKey, 'opt_auto_'))) {
                                $slug = Str::slug($state, '_');
                                if ($slug !== '') {
                                    $existing = WizardStateOptionsHelper::siblingRepeaterKeys($get, $component, 'key');
                                    $set('key', WizardStateOptionsHelper::deduplicateKey(substr($slug, 0, 60), $existing));
                                }
                            }
                        }),
                ]),

            Toggle::make('options.allow_other')
                ->label(__('Sediakan Opsi "Lainnya"'))
                ->default(false)
                ->live()
                ->afterStateUpdated(static function (Component $component): void {
                    $component->getContainer()->getParentComponent()?->partiallyRender();
                })
                ->visible(fn (Get $get): bool => in_array(WizardStateOptionsHelper::fieldType($get), [
                    DynamicFormFieldType::Radio,
                    DynamicFormFieldType::Checkbox,
                ], true)),

            TextInput::make('options.other_label')
                ->label(__('Label Opsi Lainnya'))
                ->default('Lainnya')
                ->maxLength(100)
                ->extraInputAttributes($preventEnter)
                ->visible(fn (Get $get): bool => in_array(WizardStateOptionsHelper::fieldType($get), [
                    DynamicFormFieldType::Radio,
                    DynamicFormFieldType::Checkbox,
                ], true) && (bool) $get('options.allow_other')),

            TextInput::make('validation_rules.min_selected')
                ->label(__('Minimal Pilihan Dicentang'))
                ->numeric()
                ->minValue(0)
                ->extraInputAttributes($preventEnter)
                ->visible(fn (Get $get): bool => WizardStateOptionsHelper::fieldType($get) === DynamicFormFieldType::Checkbox),

            TextInput::make('validation_rules.max_selected')
                ->label(__('Maksimal Pilihan Dicentang'))
                ->numeric()
                ->minValue(1)
                ->extraInputAttributes($preventEnter)
                ->rule(fn (Get $get): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($get): void {
                    $min = $get('validation_rules.min_selected');
                    if (is_numeric($value) && is_numeric($min) && (int) $value < (int) $min) {
                        $fail(__('Maksimal pilihan tidak boleh lebih kecil dari minimal pilihan.'));
                    }
                })
                ->visible(fn (Get $get): bool => WizardStateOptionsHelper::fieldType($get) === DynamicFormFieldType::Checkbox),

            // Konfigurasi Linear Scale
            Select::make('options.min_value')
                ->label(__('Nilai Awal Skala'))
                ->options([0 => '0', 1 => '1'])
                ->default(1)
                ->visible(fn (Get $get): bool => WizardStateOptionsHelper::fieldType($get) === DynamicFormFieldType::LinearScale),

            Select::make('options.max_value')
                ->label(__('Nilai Maksimum Skala'))
                ->options(array_combine(range(2, 10), array_map('strval', range(2, 10))))
                ->default(5)
                ->visible(fn (Get $get): bool => WizardStateOptionsHelper::fieldType($get) === DynamicFormFieldType::LinearScale),

            TextInput::make('options.min_label')
                ->label(__('Label Nilai Terendah (Opsional)'))
                ->placeholder(__('Contoh: Sangat Tidak Puas'))
                ->extraInputAttributes($preventEnter)
                ->visible(fn (Get $get): bool => WizardStateOptionsHelper::fieldType($get) === DynamicFormFieldType::LinearScale),

            TextInput::make('options.max_label')
                ->label(__('Label Nilai Tertinggi (Opsional)'))
                ->placeholder(__('Contoh: Sangat Puas'))
                ->extraInputAttributes($preventEnter)
                ->visible(fn (Get $get): bool => WizardStateOptionsHelper::fieldType($get) === DynamicFormFieldType::LinearScale),

            // Konfigurasi Rating
            Select::make('options.max_stars')
                ->label(__('Jumlah Maksimal Ikon Penilaian'))
                ->options(array_combine(range(3, 10), array_map('strval', range(3, 10))))
                ->default(5)
                ->visible(fn (Get $get): bool => WizardStateOptionsHelper::fieldType($get) === DynamicFormFieldType::Rating),

            Select::make('options.icon')
                ->label(__('Bentuk Ikon Penilaian'))
                ->options([
                    'star' => __('Bintang'),
                    'heart' => __('Hati'),
                    'thumb' => __('Jempol'),
                ])
                ->default('star')
                ->visible(fn (Get $get): bool => WizardStateOptionsHelper::fieldType($get) === DynamicFormFieldType::Rating),

            // Konfigurasi Matrix Grid
            Select::make('options.selection_mode')
                ->label(__('Mode Pilihan Matrix'))
                ->options([
                    'single' => __('Satu pilihan per baris'),
                    'multiple' => __('Banyak pilihan per baris (checkbox grid)'),
                ])
                ->default('single')
                ->visible(fn (Get $get): bool => WizardStateOptionsHelper::fieldType($get) === DynamicFormFieldType::MatrixGrid),

            Toggle::make('options.require_all_rows')
                ->label(__('Wajib Isi Setiap Baris'))
                ->default(false)
                ->visible(fn (Get $get): bool => WizardStateOptionsHelper::fieldType($get) === DynamicFormFieldType::MatrixGrid),

            Repeater::make('options.rows')
                ->label(__('Daftar Baris Matrix (Butir Pertanyaan)'))
                ->addActionLabel(__('Tambah Baris Matrix'))
                ->columns(1)
                ->defaultItems(2)
                ->minItems(1)
                ->columnSpanFull()
                ->extraAttributes(['style' => 'overflow-anchor: none;'])
                ->visible(fn (Get $get): bool => WizardStateOptionsHelper::fieldType($get) === DynamicFormFieldType::MatrixGrid)
                ->schema([
                    Hidden::make('key')
                        ->default(fn (): string => 'row_auto_'.Str::lower(Str::random(5))),
                    TextInput::make('label')
                        ->label(__('Label Baris'))
                        ->placeholder(__('Contoh: Keramahan Petugas'))
                        ->required()
                        ->maxLength(255)
                        ->live(onBlur: true)
                        ->skipRenderAfterStateUpdated()
                        ->extraInputAttributes($preventEnter)
                        ->afterStateUpdated(function (Set $set, Get $get, Component $component, ?string $state): void {
                            $currentKey = (string) ($get('key') ?? '');
                            if (filled($state) && ($currentKey === '' || str_starts_with($currentKey, 'row_auto_'))) {
                                $slug = Str::slug($state, '_');
                                if ($slug !== '') {
                                    $existing = WizardStateOptionsHelper::siblingRepeaterKeys($get, $component, 'key');
                                    $set('key', WizardStateOptionsHelper::deduplicateKey(substr($slug, 0, 60), $existing));
                                }
                            }
                        }),
                ]),

            Repeater::make('options.columns')
                ->label(__('Daftar Kolom Matrix (Skala / Pilihan)'))
                ->addActionLabel(__('Tambah Kolom Matrix'))
                ->columns(['default' => 1, 'sm' => 2])
                ->defaultItems(3)
                ->minItems(1)
                ->columnSpanFull()
                ->extraAttributes(['style' => 'overflow-anchor: none;'])
                ->visible(fn (Get $get): bool => WizardStateOptionsHelper::fieldType($get) === DynamicFormFieldType::MatrixGrid)
                ->schema([
                    Hidden::make('key')
                        ->default(fn (): string => 'col_auto_'.Str::lower(Str::random(5))),
                    TextInput::make('label')
                        ->label(__('Label Kolom'))
                        ->placeholder(__('Contoh: Sangat Puas'))
                        ->required()
                        ->maxLength(255)
                        ->live(onBlur: true)
                        ->skipRenderAfterStateUpdated()
                        ->extraInputAttributes($preventEnter)
                        ->afterStateUpdated(function (Set $set, Get $get, Component $component, ?string $state): void {
                            $currentKey = (string) ($get('key') ?? '');
                            if (filled($state) && ($currentKey === '' || str_starts_with($currentKey, 'col_auto_'))) {
                                $slug = Str::slug($state, '_');
                                if ($slug !== '') {
                                    $existing = WizardStateOptionsHelper::siblingRepeaterKeys($get, $component, 'key');
                                    $set('key', WizardStateOptionsHelper::deduplicateKey(substr($slug, 0, 60), $existing));
                                }
                            }
                        }),
                    TextInput::make('score')
                        ->label(__('Skor Numerik (Opsional)'))
                        ->numeric()
                        ->extraInputAttributes($preventEnter),
                ]),

            // Konfigurasi Tanggal & Jam
            TextInput::make('validation_rules.min_date')
                ->label(__('Batas Tanggal Awal (YYYY-MM-DD atau today)'))
                ->placeholder(__('Contoh: 2026-01-01 atau today'))
                ->extraInputAttributes($preventEnter)
                ->rule(fn (): \Closure => function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! WizardStateOptionsHelper::isValidDateBound($value)) {
                        $fail(__('Format batas tanggal harus YYYY-MM-DD atau kata kunci today.'));
                    }
                })
                ->visible(fn (Get $get): bool => WizardStateOptionsHelper::fieldType($get) === DynamicFormFieldType::Date),

            TextInput::make('validation_rules.max_date')
                ->label(__('Batas Tanggal Akhir (YYYY-MM-DD atau today)'))
                ->placeholder(__('Contoh: today'))
                ->extraInputAttributes($preventEnter)
                ->rule(fn (Get $get): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($get): void {
                    if (! WizardStateOptionsHelper::isValidDateBound($value)) {
                        $fail(__('Format batas tanggal harus YYYY-MM-DD atau kata kunci today.'));

                        return;
                    }
                    $min = trim((string) ($get('validation_rules.min_date') ?? ''));
                    $max = trim((string) $value);
                    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $min) === 1 && preg_match('/^\d{4}-\d{2}-\d{2}$/', $max) === 1 && $max < $min) {
                        $fail(__('Batas tanggal akhir tidak boleh sebelum tanggal awal.'));
                    }
                })
                ->visible(fn (Get $get): bool => WizardStateOptionsHelper::fieldType($get) === DynamicFormFieldType::Date),

            TextInput::make('validation_rules.min_time')
                ->label(__('Batas Jam Awal (HH:MM)'))
                ->placeholder('07:00')
                ->regex('/^([01]\d|2[0-3]):[0-5]\d$/')
                ->extraInputAttributes($preventEnter)
                ->visible(fn (Get $get): bool => WizardStateOptionsHelper::fieldType($get) === DynamicFormFieldType::Time),

            TextInput::make('validation_rules.max_time')
                ->label(__('Batas Jam Akhir (HH:MM)'))
                ->placeholder('21:00')
                ->regex('/^([01]\d|2[0-3]):[0-5]\d$/')
                ->extraInputAttributes($preventEnter)
                ->rule(fn (Get $get): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($get): void {
                    $min = trim((string) ($get('validation_rules.min_time') ?? ''));
                    $max = trim((string) $value);
                    if ($min !== '' && $max !== '' && $max < $min) {
                        $fail(__('Batas jam akhir tidak boleh sebelum jam awal.'));
                    }
                })
                ->visible(fn (Get $get): bool => WizardStateOptionsHelper::fieldType($get) === DynamicFormFieldType::Time),

            // Konfigurasi File Upload
            Select::make('options.allowed_extensions')
                ->label(__('Ekstensi Berkas yang Diizinkan'))
                ->multiple()
                ->columnSpanFull()
                ->options([
                    'pdf' => 'PDF (.pdf)',
                    'jpg' => 'JPG (.jpg)',
                    'jpeg' => 'JPEG (.jpeg)',
                    'png' => 'PNG (.png)',
                    'webp' => 'WebP (.webp)',
                    'doc' => 'Word (.doc)',
                    'docx' => 'Word (.docx)',
                    'xls' => 'Excel (.xls)',
                    'xlsx' => 'Excel (.xlsx)',
                    'txt' => __('Teks (.txt)'),
                ])
                ->default(['pdf', 'jpg', 'jpeg', 'png'])
                ->visible(fn (Get $get): bool => WizardStateOptionsHelper::fieldType($get) === DynamicFormFieldType::FileUpload),

            TextInput::make('options.max_file_size_mb')
                ->label(__('Ukuran Maksimal per Berkas (MB)'))
                ->numeric()
                ->minValue(1)
                ->maxValue(10)
                ->default(5)
                ->extraInputAttributes($preventEnter)
                ->visible(fn (Get $get): bool => WizardStateOptionsHelper::fieldType($get) === DynamicFormFieldType::FileUpload),

            TextInput::make('options.max_files')
                ->label(__('Jumlah Maksimal Berkas'))
                ->numeric()
                ->minValue(1)
                ->maxValue(5)
                ->default(1)
                ->extraInputAttributes($preventEnter)
                ->visible(fn (Get $get): bool => WizardStateOptionsHelper::fieldType($get) === DynamicFormFieldType::FileUpload),

            // Konfigurasi Info Block
            Textarea::make('options.content')
                ->label(__('Isi Konten Informasi'))
                ->rows(4)
                ->columnSpanFull()
                ->visible(fn (Get $get): bool => WizardStateOptionsHelper::fieldType($get) === DynamicFormFieldType::InfoBlock),

            TextInput::make('options.media_url')
                ->label(__('Tautan Media / Banner Opsional'))
                ->url()
                ->columnSpanFull()
                ->extraInputAttributes($preventEnter)
                ->visible(fn (Get $get): bool => WizardStateOptionsHelper::fieldType($get) === DynamicFormFieldType::InfoBlock),

            // Pengaturan Bantuan & Status Wajib di bagian bawah kartu
            TextInput::make('placeholder')
                ->label(__('Placeholder Input (Opsional)'))
                ->placeholder(__('Contoh teks samar di dalam kotak input'))
                ->maxLength(255)
                ->extraInputAttributes($preventEnter)
                ->visible(fn (Get $get): bool => in_array(WizardStateOptionsHelper::fieldType($get), [
                    DynamicFormFieldType::ShortText,
                    DynamicFormFieldType::LongText,
                    DynamicFormFieldType::Dropdown,
                    DynamicFormFieldType::Date,
                    DynamicFormFieldType::Time,
                ], true)),

            TextInput::make('help_text')
                ->label(__('Teks Bantuan (Opsional)'))
                ->placeholder(__('Petunjuk singkat di bawah pertanyaan'))
                ->maxLength(500)
                ->extraInputAttributes($preventEnter)
                ->columnSpan(fn (Get $get): array => in_array(WizardStateOptionsHelper::fieldType($get), [
                    DynamicFormFieldType::ShortText,
                    DynamicFormFieldType::LongText,
                    DynamicFormFieldType::Dropdown,
                    DynamicFormFieldType::Date,
                    DynamicFormFieldType::Time,
                ], true) ? ['default' => 1, 'md' => 1] : ['default' => 1, 'md' => 2])
                ->visible(fn (Get $get): bool => WizardStateOptionsHelper::fieldType($get) !== DynamicFormFieldType::InfoBlock),

            Toggle::make('is_required')
                ->label(__('Wajib Diisi'))
                ->default(false)
                ->columnSpanFull()
                ->visible(fn (Get $get): bool => WizardStateOptionsHelper::fieldType($get) !== DynamicFormFieldType::InfoBlock),
        ])
            ->key('field_config', isInheritable: false)
            ->columnSpanFull()
            ->columns(['default' => 1, 'md' => 2]);
    }
}
