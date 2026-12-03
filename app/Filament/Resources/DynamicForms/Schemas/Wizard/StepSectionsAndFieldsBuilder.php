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
use Filament\Forms\Components\ViewField;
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

        return Step::make(__('Section & Pertanyaan'))
            ->description(__('Kelompokkan pertanyaan ke dalam satu atau lebih bagian (section) dengan 12 pilihan tipe input.'))
            ->extraAttributes(['wire:ignore.self' => true])
            ->afterValidation(function (Get $get, Set $set, Component $component): void {
                $sections = (array) ($get('sections') ?? []);
                $logicConfig = (array) ($get('logic_config') ?? []);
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

                [$normalizedSections, $keysChanged] = self::normalizeAutoKeysInSections($sections, $logicConfig);
                if ($keysChanged) {
                    $set('sections', $normalizedSections);
                }

                $livewire = $component->getLivewire();
                if (method_exists($livewire, 'activateWizardStep')) {
                    $livewire->activateWizardStep(3);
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
                            ->default(fn (): string => 'sec_auto_'.Str::lower(Str::random(5)))
                            ->extraAttributes(['data-df-section-key' => '1']),

                        TextInput::make('title')
                            ->label(__('Judul Bagian'))
                            ->placeholder(__('Contoh: Data Kunjungan Pasien'))
                            ->required()
                            ->maxLength(255)
                            ->columnSpanFull()
                            ->extraInputAttributes($preventEnter + [
                                'x-on:input' => "window.rseDfSyncSectionHeader(\$el, {$newSectionFallback})",
                                'x-on:blur' => 'window.rseDfSyncSectionKey($el)',
                            ]),

                        StepBasicInfoBuilder::makeDescriptionRichEditor(
                            'description',
                            __('Deskripsi Bagian (Opsional)'),
                            __('Tambahkan petunjuk pengisian atau informasi pembuka untuk bagian ini.'),
                        ),

                        self::fieldsRepeater($preventEnter, $newFieldFallback),
                    ]),
            ]);
    }

    /**
     * @param  array<string, string>  $preventEnter
     */
    private static function fieldsRepeater(array $preventEnter, string $newFieldFallback): Repeater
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
                    ->default(fn (): string => 'fld_auto_'.Str::lower(Str::random(5)))
                    ->extraAttributes(['data-df-field-key' => '1']),

                TextInput::make('label')
                    ->label(__('Pertanyaan / Judul Blok'))
                    ->placeholder(__('Tuliskan pertanyaan atau judul informasi'))
                    ->required()
                    ->maxLength(255)
                    ->columnSpan(['default' => 1, 'md' => 2])
                    ->extraInputAttributes($preventEnter + [
                        'data-df-field-label' => '1',
                        'x-on:input' => "window.rseDfSyncFieldHeader(\$el, {$newFieldFallback})",
                        'x-on:blur' => 'window.rseDfSyncFieldKey($el)',
                    ]),

                Select::make('type')
                    ->label(__('Tipe Input'))
                    ->options(DynamicFormFieldType::options())
                    ->default(DynamicFormFieldType::ShortText->value)
                    ->required()
                    ->columnSpan(['default' => 1, 'md' => 1])
                    ->live()
                    ->afterStateUpdated(static function (Set $set, Get $get, Component $component, ?string $state): void {
                        $resolvedType = DynamicFormFieldType::tryFrom((string) ($state ?? ''));

                        if ($resolvedType?->supportsChoices() && empty($get('options.choices'))) {
                            $set('options.choices', self::makeStarterOptionItems('opt', 2));
                        }

                        if (in_array($resolvedType, [DynamicFormFieldType::Radio, DynamicFormFieldType::Checkbox], true)) {
                            if ($get('options.allow_other') === null) {
                                $set('options.allow_other', false);
                            }
                            if (blank($get('options.other_label'))) {
                                $set('options.other_label', 'Lainnya');
                            }
                        }

                        if ($resolvedType === DynamicFormFieldType::MatrixGrid) {
                            if ($get('options.selection_mode') === null) {
                                $set('options.selection_mode', 'single');
                            }
                            if ($get('options.require_all_rows') === null) {
                                $set('options.require_all_rows', false);
                            }
                            if (empty($get('options.rows'))) {
                                $set('options.rows', self::makeStarterOptionItems('row', 2));
                            }
                            if (empty($get('options.columns'))) {
                                $set('options.columns', self::makeStarterOptionItems('col', 3, withScore: true));
                            }
                        }

                        $configGroup = $component->getContainer()->getComponent('field_config', withHidden: true);
                        if ($configGroup !== null) {
                            $configGroup->clearCachedChildSchemas();
                            foreach ($configGroup->getChildSchemas(withHidden: true) as $childSchema) {
                                $childSchema->fillStateWithNull();
                            }
                            $configGroup->partiallyRender();
                        }
                    })
                    ->extraInputAttributes([
                        'data-df-field-type' => '1',
                        'x-on:change' => "window.rseDfSyncFieldHeader(\$el, {$newFieldFallback})",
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
        return Group::make()
            ->key('field_config', isInheritable: false)
            ->columnSpanFull()
            ->columns(['default' => 1, 'md' => 2])
            ->schema(static fn (Get $get): array => self::configComponentsForType(
                WizardStateOptionsHelper::fieldType($get) ?? DynamicFormFieldType::ShortText,
                $get,
                $preventEnter,
            ));
    }

    /**
     * Bangun hanya komponen konfigurasi milik tipe input aktif agar PHP tidak menginstansiasi ~25 komponen tersembunyi per pertanyaan.
     *
     * @param  array<string, string>  $preventEnter
     * @return list<Component>
     */
    private static function configComponentsForType(DynamicFormFieldType $type, Get $get, array $preventEnter): array
    {
        $components = match ($type) {
            DynamicFormFieldType::ShortText => self::shortTextComponents($get, $preventEnter),
            DynamicFormFieldType::LongText => self::lengthRuleComponents(5000, $preventEnter),
            DynamicFormFieldType::Radio => self::choiceComponents(allowOther: true, withSelectionBounds: false, preventEnter: $preventEnter),
            DynamicFormFieldType::Checkbox => self::choiceComponents(allowOther: true, withSelectionBounds: true, preventEnter: $preventEnter),
            DynamicFormFieldType::Dropdown => self::choiceComponents(allowOther: false, withSelectionBounds: false, preventEnter: $preventEnter),
            DynamicFormFieldType::LinearScale => self::linearScaleComponents($preventEnter),
            DynamicFormFieldType::Rating => self::ratingComponents(),
            DynamicFormFieldType::MatrixGrid => self::matrixGridComponents(),
            DynamicFormFieldType::Date => self::dateComponents($preventEnter),
            DynamicFormFieldType::Time => self::timeComponents($preventEnter),
            DynamicFormFieldType::FileUpload => self::fileUploadComponents($preventEnter),
            DynamicFormFieldType::InfoBlock => self::infoBlockComponents($preventEnter),
        };

        if ($type === DynamicFormFieldType::InfoBlock) {
            return $components;
        }

        $supportsPlaceholder = in_array($type, [
            DynamicFormFieldType::ShortText,
            DynamicFormFieldType::LongText,
            DynamicFormFieldType::Dropdown,
            DynamicFormFieldType::Date,
            DynamicFormFieldType::Time,
        ], true);

        if ($supportsPlaceholder) {
            $components[] = TextInput::make('placeholder')
                ->label(__('Placeholder Input (Opsional)'))
                ->placeholder(__('Contoh teks samar di dalam kotak input'))
                ->maxLength(255)
                ->extraInputAttributes($preventEnter);
        }

        $components[] = TextInput::make('help_text')
            ->label(__('Teks Bantuan (Opsional)'))
            ->placeholder(__('Petunjuk singkat di bawah pertanyaan'))
            ->maxLength(500)
            ->extraInputAttributes($preventEnter)
            ->columnSpan($supportsPlaceholder ? ['default' => 1, 'md' => 1] : ['default' => 1, 'md' => 2]);

        $components[] = Toggle::make('is_required')
            ->label(__('Wajib Diisi'))
            ->default(false)
            ->columnSpanFull();

        return $components;
    }

    /**
     * @param  array<string, string>  $preventEnter
     * @return list<Component>
     */
    private static function shortTextComponents(Get $get, array $preventEnter): array
    {
        $format = WizardStateOptionsHelper::shortTextFormat($get);

        $components = [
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

                    $group = $component->getContainer()->getParentComponent();
                    if ($group !== null) {
                        $group->clearCachedChildSchemas();
                        foreach ($group->getChildSchemas(withHidden: true) as $childSchema) {
                            $childSchema->fillStateWithNull();
                        }
                        $group->partiallyRender();
                    }
                }),
        ];

        if ($format === 'number') {
            $components[] = TextInput::make('validation_rules.min_value')
                ->label(__('Nilai Angka Minimum'))
                ->numeric()
                ->extraInputAttributes($preventEnter);

            $components[] = TextInput::make('validation_rules.max_value')
                ->label(__('Nilai Angka Maksimum'))
                ->numeric()
                ->extraInputAttributes($preventEnter)
                ->rule(fn (Get $get): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($get): void {
                    $min = $get('validation_rules.min_value');
                    if (is_numeric($value) && is_numeric($min) && (float) $value < (float) $min) {
                        $fail(__('Nilai maksimum tidak boleh lebih kecil dari nilai minimum.'));
                    }
                });
        } elseif ($format !== 'phone') {
            $components = [...$components, ...self::lengthRuleComponents(500, $preventEnter)];
        }

        return $components;
    }

    /**
     * @param  array<string, string>  $preventEnter
     * @return list<Component>
     */
    private static function lengthRuleComponents(int $maxAllowed, array $preventEnter): array
    {
        return [
            TextInput::make('validation_rules.min_length')
                ->label(__('Panjang Karakter Minimum'))
                ->numeric()
                ->minValue(0)
                ->extraInputAttributes($preventEnter),

            TextInput::make('validation_rules.max_length')
                ->label(__('Panjang Karakter Maksimum'))
                ->numeric()
                ->minValue(1)
                ->maxValue($maxAllowed)
                ->extraInputAttributes($preventEnter)
                ->rule(fn (Get $get): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($get): void {
                    $min = $get('validation_rules.min_length');
                    if (is_numeric($value) && is_numeric($min) && (int) $value < (int) $min) {
                        $fail(__('Panjang maksimum tidak boleh lebih kecil dari panjang minimum.'));
                    }
                }),
        ];
    }

    /**
     * @param  array<string, string>  $preventEnter
     * @return list<Component>
     */
    private static function choiceComponents(bool $allowOther, bool $withSelectionBounds, array $preventEnter): array
    {
        $components = [
            self::optionListViewField(
                name: 'options.choices',
                label: __('Daftar Opsi Pilihan'),
                addLabel: __('Tambah Opsi Pilihan'),
                itemLabel: __('Label Pilihan'),
                itemPlaceholder: __('Tuliskan teks pilihan jawaban'),
                keyPrefix: 'opt',
                defaultItems: 2,
                withScore: false,
            ),
        ];

        if ($allowOther) {
            $components[] = Toggle::make('options.allow_other')
                ->label(__('Sediakan Opsi "Lainnya"'))
                ->default(false);

            $components[] = TextInput::make('options.other_label')
                ->label(__('Label Opsi Lainnya'))
                ->default('Lainnya')
                ->maxLength(100)
                ->extraInputAttributes($preventEnter)
                ->extraFieldWrapperAttributes(static function (Component $component): array {
                    $allowOtherPath = str_replace('.other_label', '.allow_other', (string) $component->getStatePath());

                    return [
                        'x-show' => 'Boolean($wire.get('.Js::from($allowOtherPath).'))',
                        'x-cloak' => true,
                    ];
                });
        }

        if ($withSelectionBounds) {
            $components[] = TextInput::make('validation_rules.min_selected')
                ->label(__('Minimal Pilihan Dicentang'))
                ->numeric()
                ->minValue(0)
                ->extraInputAttributes($preventEnter);

            $components[] = TextInput::make('validation_rules.max_selected')
                ->label(__('Maksimal Pilihan Dicentang'))
                ->numeric()
                ->minValue(1)
                ->extraInputAttributes($preventEnter)
                ->rule(fn (Get $get): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($get): void {
                    $min = $get('validation_rules.min_selected');
                    if (is_numeric($value) && is_numeric($min) && (int) $value < (int) $min) {
                        $fail(__('Maksimal pilihan tidak boleh lebih kecil dari minimal pilihan.'));
                    }
                });
        }

        return $components;
    }

    /**
     * @param  array<string, string>  $preventEnter
     * @return list<Component>
     */
    private static function linearScaleComponents(array $preventEnter): array
    {
        return [
            Select::make('options.min_value')
                ->label(__('Nilai Awal Skala'))
                ->options([0 => '0', 1 => '1'])
                ->default(1),

            Select::make('options.max_value')
                ->label(__('Nilai Maksimum Skala'))
                ->options(array_combine(range(2, 10), array_map('strval', range(2, 10))))
                ->default(5),

            TextInput::make('options.min_label')
                ->label(__('Label Nilai Terendah (Opsional)'))
                ->placeholder(__('Contoh: Sangat Tidak Puas'))
                ->extraInputAttributes($preventEnter),

            TextInput::make('options.max_label')
                ->label(__('Label Nilai Tertinggi (Opsional)'))
                ->placeholder(__('Contoh: Sangat Puas'))
                ->extraInputAttributes($preventEnter),
        ];
    }

    /**
     * @return list<Component>
     */
    private static function ratingComponents(): array
    {
        return [
            Select::make('options.max_stars')
                ->label(__('Jumlah Maksimal Ikon Penilaian'))
                ->options(array_combine(range(3, 10), array_map('strval', range(3, 10))))
                ->default(5),

            Select::make('options.icon')
                ->label(__('Bentuk Ikon Penilaian'))
                ->options([
                    'star' => __('Bintang'),
                    'heart' => __('Hati'),
                    'thumb' => __('Jempol'),
                ])
                ->default('star'),
        ];
    }

    /**
     * @return list<Component>
     */
    private static function matrixGridComponents(): array
    {
        return [
            Select::make('options.selection_mode')
                ->label(__('Mode Pilihan Matrix'))
                ->options([
                    'single' => __('Satu pilihan per baris'),
                    'multiple' => __('Banyak pilihan per baris (checkbox grid)'),
                ])
                ->default('single'),

            Toggle::make('options.require_all_rows')
                ->label(__('Wajib Isi Setiap Baris'))
                ->default(false),

            self::optionListViewField(
                name: 'options.rows',
                label: __('Daftar Baris Matrix (Butir Pertanyaan)'),
                addLabel: __('Tambah Baris Matrix'),
                itemLabel: __('Label Baris'),
                itemPlaceholder: __('Contoh: Keramahan Petugas'),
                keyPrefix: 'row',
                defaultItems: 2,
                withScore: false,
            ),

            self::optionListViewField(
                name: 'options.columns',
                label: __('Daftar Kolom Matrix (Skala / Pilihan)'),
                addLabel: __('Tambah Kolom Matrix'),
                itemLabel: __('Label Kolom'),
                itemPlaceholder: __('Contoh: Sangat Puas'),
                keyPrefix: 'col',
                defaultItems: 3,
                withScore: true,
            ),
        ];
    }

    /**
     * @param  array<string, string>  $preventEnter
     * @return list<Component>
     */
    private static function dateComponents(array $preventEnter): array
    {
        return [
            TextInput::make('validation_rules.min_date')
                ->label(__('Batas Tanggal Awal (YYYY-MM-DD atau today)'))
                ->placeholder(__('Contoh: 2026-01-01 atau today'))
                ->extraInputAttributes($preventEnter)
                ->rule(fn (): \Closure => function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! WizardStateOptionsHelper::isValidDateBound($value)) {
                        $fail(__('Format batas tanggal harus YYYY-MM-DD atau kata kunci today.'));
                    }
                }),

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
                }),
        ];
    }

    /**
     * @param  array<string, string>  $preventEnter
     * @return list<Component>
     */
    private static function timeComponents(array $preventEnter): array
    {
        return [
            TextInput::make('validation_rules.min_time')
                ->label(__('Batas Jam Awal (HH:MM)'))
                ->placeholder('07:00')
                ->regex('/^([01]\d|2[0-3]):[0-5]\d$/')
                ->extraInputAttributes($preventEnter),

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
                }),
        ];
    }

    /**
     * @param  array<string, string>  $preventEnter
     * @return list<Component>
     */
    private static function fileUploadComponents(array $preventEnter): array
    {
        return [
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
                ->default(['pdf', 'jpg', 'jpeg', 'png']),

            TextInput::make('options.max_file_size_mb')
                ->label(__('Ukuran Maksimal per Berkas (MB)'))
                ->numeric()
                ->minValue(1)
                ->maxValue(10)
                ->default(5)
                ->extraInputAttributes($preventEnter),

            TextInput::make('options.max_files')
                ->label(__('Jumlah Maksimal Berkas'))
                ->numeric()
                ->minValue(1)
                ->maxValue(5)
                ->default(1)
                ->extraInputAttributes($preventEnter),
        ];
    }

    /**
     * @param  array<string, string>  $preventEnter
     * @return list<Component>
     */
    private static function infoBlockComponents(array $preventEnter): array
    {
        return [
            Textarea::make('options.content')
                ->label(__('Isi Konten Informasi'))
                ->rows(4)
                ->columnSpanFull(),

            TextInput::make('options.media_url')
                ->label(__('Tautan Media / Banner Opsional'))
                ->url()
                ->columnSpanFull()
                ->extraInputAttributes($preventEnter),
        ];
    }

    private static function optionListViewField(
        string $name,
        string $label,
        string $addLabel,
        string $itemLabel,
        string $itemPlaceholder,
        string $keyPrefix,
        int $defaultItems,
        bool $withScore,
    ): ViewField {
        return ViewField::make($name)
            ->label($label)
            ->view('filament.resources.dynamic-forms.components.alpine-option-list-editor')
            ->viewData([
                'keyPrefix' => $keyPrefix,
                'addLabel' => $addLabel,
                'itemLabel' => $itemLabel,
                'itemPlaceholder' => $itemPlaceholder,
                'scoreLabel' => __('Skor Numerik (Opsional)'),
                'scorePlaceholder' => __('Contoh: 5'),
                'withScore' => $withScore,
                'reorderable' => true,
                'minItems' => 1,
                'defaultItems' => $defaultItems,
            ])
            ->default(static fn (): array => self::makeStarterOptionItems($keyPrefix, $defaultItems, $withScore))
            ->required()
            ->columnSpanFull()
            ->rule(static fn (): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($withScore): void {
                if (! is_array($value) || $value === []) {
                    $fail(__('Minimal harus memiliki 1 item pilihan yang terisi.'));

                    return;
                }

                $validCount = 0;
                foreach (array_values($value) as $index => $item) {
                    if (! is_array($item)) {
                        $fail(__('Format item daftar pilihan tidak valid.'));

                        return;
                    }

                    $itemText = trim((string) ($item['label'] ?? ''));
                    if ($itemText === '') {
                        $fail(__('Label pada baris ke-:number tidak boleh kosong.', ['number' => $index + 1]));

                        return;
                    }

                    if (mb_strlen($itemText) > 255) {
                        $fail(__('Label pada baris ke-:number maksimal 255 karakter.', ['number' => $index + 1]));

                        return;
                    }

                    if ($withScore && isset($item['score']) && $item['score'] !== '' && ! is_numeric($item['score'])) {
                        $fail(__('Skor numerik pada kolom ke-:number harus berupa angka.', ['number' => $index + 1]));

                        return;
                    }

                    $validCount++;
                }

                if ($validCount === 0) {
                    $fail(__('Minimal harus memiliki 1 item pilihan yang terisi.'));
                }
            });
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function makeStarterOptionItems(string $prefix, int $count, bool $withScore = false): array
    {
        $items = [];
        for ($i = 0; $i < $count; $i++) {
            $row = [
                'key' => $prefix.'_auto_'.Str::lower(Str::random(5)),
                'label' => '',
            ];
            if ($withScore) {
                $row['score'] = null;
            }
            $items[] = $row;
        }

        return $items;
    }

    /**
     * Rapikan kunci auto-generated (sec_auto_*, fld_auto_*, opt_auto_*, row_auto_*, col_auto_*)
     * saat transisi Langkah 2 -> Langkah 3 tanpa mengubah kunci yang sudah direferensikan oleh logic_config.
     *
     * @param  array<int|string, mixed>  $sections
     * @param  array<string, mixed>  $logicConfig
     * @return array{0: array<int|string, mixed>, 1: bool}
     */
    private static function normalizeAutoKeysInSections(array $sections, array $logicConfig): array
    {
        $referencedKeys = self::collectReferencedLogicKeys($logicConfig);
        $usedSectionKeys = [];
        $usedFieldKeys = [];

        foreach ($sections as $section) {
            if (! is_array($section)) {
                continue;
            }
            $sKey = strtolower(trim((string) ($section['section_key'] ?? '')));
            if ($sKey !== '' && ! str_starts_with($sKey, 'sec_auto_')) {
                $usedSectionKeys[] = $sKey;
            }
            foreach ((array) ($section['fields'] ?? []) as $field) {
                if (! is_array($field)) {
                    continue;
                }
                $fKey = strtolower(trim((string) ($field['field_key'] ?? '')));
                if ($fKey !== '' && ! str_starts_with($fKey, 'fld_auto_')) {
                    $usedFieldKeys[] = $fKey;
                }
            }
        }

        $changed = false;

        foreach ($sections as $secId => $section) {
            if (! is_array($section)) {
                continue;
            }

            $currentSectionKey = trim((string) ($section['section_key'] ?? ''));
            if (
                ($currentSectionKey === '' || str_starts_with($currentSectionKey, 'sec_auto_'))
                && ! isset($referencedKeys[$currentSectionKey])
            ) {
                $slug = Str::slug((string) ($section['title'] ?? ''), '_');
                if ($slug !== '') {
                    $newKey = WizardStateOptionsHelper::deduplicateKey(substr($slug, 0, 60), $usedSectionKeys);
                    $sections[$secId]['section_key'] = $newKey;
                    $usedSectionKeys[] = $newKey;
                    $changed = true;
                }
            } elseif ($currentSectionKey !== '') {
                $usedSectionKeys[] = strtolower($currentSectionKey);
            }

            if (! is_array($section['fields'] ?? null)) {
                continue;
            }

            foreach ($section['fields'] as $fldId => $field) {
                if (! is_array($field)) {
                    continue;
                }

                $currentFieldKey = trim((string) ($field['field_key'] ?? ''));
                if (
                    ($currentFieldKey === '' || str_starts_with($currentFieldKey, 'fld_auto_'))
                    && ! isset($referencedKeys[$currentFieldKey])
                ) {
                    $slug = Str::slug((string) ($field['label'] ?? ''), '_');
                    if ($slug !== '') {
                        $newKey = WizardStateOptionsHelper::deduplicateKey(substr($slug, 0, 60), $usedFieldKeys);
                        $sections[$secId]['fields'][$fldId]['field_key'] = $newKey;
                        $usedFieldKeys[] = $newKey;
                        $changed = true;
                    }
                } elseif ($currentFieldKey !== '') {
                    $usedFieldKeys[] = strtolower($currentFieldKey);
                }

                foreach (['choices' => 'opt', 'rows' => 'row', 'columns' => 'col'] as $optKey => $prefix) {
                    if (! is_array($field['options'][$optKey] ?? null)) {
                        continue;
                    }

                    [$updatedList, $listChanged] = self::normalizeAutoOptionKeys(
                        $field['options'][$optKey],
                        $prefix,
                        $referencedKeys,
                    );

                    if ($listChanged) {
                        $sections[$secId]['fields'][$fldId]['options'][$optKey] = $updatedList;
                        $changed = true;
                    }
                }
            }
        }

        return [$sections, $changed];
    }

    /**
     * @param  array<int|string, mixed>  $items
     * @param  array<string, bool>  $referencedKeys
     * @return array{0: array<int|string, mixed>, 1: bool}
     */
    private static function normalizeAutoOptionKeys(array $items, string $prefix, array $referencedKeys): array
    {
        $used = [];
        $autoPrefix = $prefix.'_auto_';
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $k = strtolower(trim((string) ($item['key'] ?? '')));
            if ($k !== '' && ! str_starts_with($k, $autoPrefix)) {
                $used[] = $k;
            }
        }

        $changed = false;
        foreach ($items as $idx => $item) {
            if (! is_array($item)) {
                continue;
            }
            $currentKey = trim((string) ($item['key'] ?? ''));
            if (
                ($currentKey === '' || str_starts_with($currentKey, $autoPrefix))
                && ! isset($referencedKeys[$currentKey])
            ) {
                $slug = Str::slug((string) ($item['label'] ?? ''), '_');
                if ($slug !== '') {
                    $newKey = WizardStateOptionsHelper::deduplicateKey(substr($slug, 0, 60), $used);
                    $items[$idx]['key'] = $newKey;
                    $used[] = $newKey;
                    $changed = true;
                }
            } elseif ($currentKey !== '') {
                $used[] = strtolower($currentKey);
            }
        }

        return [$items, $changed];
    }

    /**
     * @param  array<string, mixed>  $logicConfig
     * @return array<string, bool>
     */
    private static function collectReferencedLogicKeys(array $logicConfig): array
    {
        $refs = [];

        foreach ((array) ($logicConfig['section_jumps'] ?? []) as $item) {
            if (! is_array($item)) {
                continue;
            }
            foreach (['section_key', 'target_section_key'] as $k) {
                $v = trim((string) ($item[$k] ?? ''));
                if ($v !== '') {
                    $refs[$v] = true;
                }
            }
        }

        foreach ((array) ($logicConfig['choice_jumps'] ?? []) as $item) {
            if (! is_array($item)) {
                continue;
            }
            foreach (['source_field_key', 'choice_key', 'go_to_section_key'] as $k) {
                $v = trim((string) ($item[$k] ?? ''));
                if ($v !== '') {
                    $refs[$v] = true;
                }
            }
        }

        foreach ((array) ($logicConfig['visibility_rules'] ?? []) as $item) {
            if (! is_array($item)) {
                continue;
            }
            $target = trim((string) ($item['target_field_key'] ?? ''));
            if ($target !== '') {
                $refs[$target] = true;
            }
            foreach ((array) ($item['rules'] ?? []) as $rule) {
                if (! is_array($rule)) {
                    continue;
                }
                $src = trim((string) ($rule['source_field_key'] ?? ''));
                if ($src !== '') {
                    $refs[$src] = true;
                }
            }
        }

        return $refs;
    }
}
