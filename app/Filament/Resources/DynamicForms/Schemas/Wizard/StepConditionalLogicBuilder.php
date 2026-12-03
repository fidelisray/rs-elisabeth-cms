<?php

declare(strict_types=1);

namespace App\Filament\Resources\DynamicForms\Schemas\Wizard;

use App\Enums\DynamicFormFieldType;
use App\Services\DynamicForm\DynamicFormLogicEvaluator;
use App\Services\DynamicForm\DynamicFormVersionService;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\Wizard\Step;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Js;
use Illuminate\Validation\ValidationException;

/**
 * Pembangun Langkah 3 Wizard Dynamic Form (Visibilitas Kondisional, Choice Jump, Section Jump, & Peta Alur).
 */
final class StepConditionalLogicBuilder
{
    public static function build(bool $isEdit = false): Step
    {
        return Step::make(__('Percabangan Logika'))
            ->description(__('Atur tampilan bersyarat antar-pertanyaan dan lompatan antar-bagian secara deklaratif.'))
            ->extraAttributes(function (Step $component) use ($isEdit): array {
                $stepKey = Js::from($component->getKey())->toHtml();
                $targetKey = Js::from($component->resolveRelativeKey('step_conditional_logic_body'))->toHtml();

                $watchHandler = $isEdit
                    ? "\$watch('step', function (next, prev) { if (next === {$stepKey} && prev && next !== prev) { \$wire.partiallyRenderSchemaComponent({$targetKey}) } })"
                    : "\$watch('step', function (next, prev) { if (next === {$stepKey} && prev && next !== prev && ! \$el.querySelector('[data-rse-step3-loaded]')) { \$wire.partiallyRenderSchemaComponent({$targetKey}) } })";

                return [
                    'wire:ignore.self' => true,
                    'x-init' => $watchHandler,
                ];
            })
            ->afterValidation(function (Get $get, Component $component): void {
                $sections = (array) ($get('sections') ?? []);
                $logicConfig = (array) ($get('logic_config') ?? []);
                $evaluator = app(DynamicFormLogicEvaluator::class);

                $dupErrors = $evaluator->validateUniqueRawKeys($sections);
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

                $rawLogicErrors = $evaluator->validateRawLogicConfig($logicConfig);
                $merged = app(DynamicFormVersionService::class)->mergeLogicConfigIntoSections($sections, $logicConfig);
                $errors = array_values(array_unique([
                    ...$rawLogicErrors,
                    ...$evaluator->validateSchemaLogic($merged),
                ]));

                if ($errors !== []) {
                    Notification::make()
                        ->danger()
                        ->title(__('Aturan Percabangan Logika Tidak Valid'))
                        ->body(implode(' ', $errors))
                        ->send();

                    throw ValidationException::withMessages([
                        'data.logic_config.visibility_rules' => $errors,
                        'logic_config' => $errors,
                    ]);
                }

                $livewire = $component->getLivewire();
                if (method_exists($livewire, 'activateWizardStep')) {
                    $livewire->activateWizardStep(4);
                }
            })
            ->schema([
                Group::make()
                    ->key('step_conditional_logic_body', isInheritable: false)
                    ->schema(static function (Component $component): array {
                        $livewire = $component->getLivewire();
                        $isActive = ! method_exists($livewire, 'isWizardStepActivated')
                            || $livewire->isWizardStepActivated(3);

                        if (! $isActive) {
                            return [
                                Placeholder::make('step3_deferred_placeholder')
                                    ->hiddenLabel()
                                    ->content(static fn (): HtmlString => new HtmlString(
                                        '<div class="rse-df-lazy-shell" data-rse-step3-deferred="1">'
                                        .e(__('Aturan percabangan logika akan dimuat otomatis saat Anda membuka langkah ini.'))
                                        .'</div>'
                                    )),
                            ];
                        }

                        return [
                            Placeholder::make('logic_guide')
                                ->hiddenLabel()
                                ->extraAttributes(['data-rse-step3-loaded' => '1'])
                                ->content(static function (Get $get, Component $component): HtmlString {
                                    $sections = WizardStateOptionsHelper::sectionsState($get, $component);

                                    return new HtmlString(view('filament.resources.dynamic-forms.components.logic-guide', [
                                        'sectionCount' => count($sections),
                                    ])->render());
                                }),

                            self::visibilitySection(),
                            self::choiceJumpsSection(),
                            self::sectionJumpsSection(),
                            self::logicFlowMapSection(),
                        ];
                    }),
            ]);
    }

    private static function visibilitySection(): Section
    {
        return Section::make(__('1. Aturan Tampil/Sembunyi Pertanyaan (Visibility)'))
            ->description(__('Tampilkan pertanyaan tertentu secara langsung (real-time) hanya jika jawaban pertanyaan sebelumnya memenuhi kondisi. Cocok untuk pertanyaan lanjutan di halaman yang sama atau berikutnya.'))
            ->schema([
                Repeater::make('logic_config.visibility_rules')
                    ->label(__('Daftar Aturan Visibilitas'))
                    ->defaultItems(0)
                    ->collapsible()
                    ->addActionLabel(__('Tambah Aturan Visibilitas'))
                    ->itemLabel(static function (array $state, Get $get, Component $component): string {
                        $targetKey = trim((string) ($state['target_field_key'] ?? ''));
                        if ($targetKey === '') {
                            return __('Aturan Visibilitas Baru');
                        }

                        $sections = WizardStateOptionsHelper::sectionsState($get, $component);
                        $targetLabel = WizardStateOptionsHelper::fieldDisplayLabel($sections, $targetKey);
                        $matchLabel = ($state['match'] ?? 'all') === 'any' ? __('salah satu') : __('semua');
                        $ruleCount = count((array) ($state['rules'] ?? []));

                        return __('Tampilkan ":target" jika :match syarat terpenuhi (:count syarat)', [
                            'target' => $targetLabel,
                            'match' => $matchLabel,
                            'count' => $ruleCount,
                        ]);
                    })
                    ->schema([
                        Select::make('target_field_key')
                            ->label(__('Pertanyaan Target'))
                            ->options(fn (Get $get, Component $component): array => WizardStateOptionsHelper::fieldSelectOptions(
                                WizardStateOptionsHelper::sectionsState($get, $component),
                                includeInfoBlocks: true
                            ))
                            ->placeholder(__('Pilih pertanyaan atau blok informasi yang diatur'))
                            ->required()
                            ->searchable()
                            ->live()
                            ->afterStateUpdated(function (Set $set, Get $get, Component $component, ?string $state): void {
                                $sections = WizardStateOptionsHelper::sectionsState($get, $component);
                                $allowedSources = array_map(
                                    'strval',
                                    array_keys(WizardStateOptionsHelper::visibilitySourceFieldOptions($sections, (string) ($state ?? '')))
                                );

                                $rules = (array) ($get('rules') ?? []);
                                $changed = false;

                                foreach ($rules as $ruleKey => $rule) {
                                    if (! is_array($rule)) {
                                        continue;
                                    }
                                    $sourceKey = trim((string) ($rule['source_field_key'] ?? ''));
                                    if ($sourceKey !== '' && ! in_array($sourceKey, $allowedSources, true)) {
                                        $rules[$ruleKey]['source_field_key'] = null;
                                        $rules[$ruleKey]['operator'] = 'equals';
                                        $rules[$ruleKey]['value'] = null;
                                        $changed = true;
                                    }
                                }

                                if ($changed) {
                                    $set('rules', $rules);
                                    $component->getContainer()->getComponent('rules', withHidden: true)?->clearCachedChildSchemas();
                                }
                            }),

                        Select::make('match')
                            ->label(__('Kombinasi Syarat'))
                            ->options([
                                'all' => __('Semua kondisi harus terpenuhi (AND)'),
                                'any' => __('Salah satu kondisi terpenuhi (OR)'),
                            ])
                            ->default('all')
                            ->live()
                            ->required(),

                        Repeater::make('rules')
                            ->key('rules')
                            ->label(__('Kondisi Pemicu'))
                            ->minItems(1)
                            ->defaultItems(1)
                            ->columns(3)
                            ->columnSpanFull()
                            ->schema([
                                Select::make('source_field_key')
                                    ->label(__('Berdasarkan Jawaban Pertanyaan'))
                                    ->options(fn (Get $get, Component $component): array => WizardStateOptionsHelper::visibilitySourceFieldOptions(
                                        WizardStateOptionsHelper::sectionsState($get, $component),
                                        (string) ($get('../../target_field_key') ?? '')
                                    ))
                                    ->placeholder(fn (Get $get, Component $component): string => WizardStateOptionsHelper::visibilitySourcePlaceholder(
                                        WizardStateOptionsHelper::sectionsState($get, $component),
                                        (string) ($get('../../target_field_key') ?? '')
                                    ))
                                    ->noOptionsMessage(__('Tidak ada pertanyaan sebelumnya yang dapat dijadikan pemicu untuk target ini.'))
                                    ->required()
                                    ->searchable()
                                    ->live()
                                    ->afterStateUpdated(function (Set $set, Get $get, Component $component, ?string $state): void {
                                        $sections = WizardStateOptionsHelper::sectionsState($get, $component);
                                        $sourceField = WizardStateOptionsHelper::findFieldByKey($sections, (string) ($state ?? ''));

                                        if ($sourceField === null) {
                                            $set('operator', 'equals');
                                            $set('value', null);
                                        } else {
                                            $allowed = DynamicFormLogicEvaluator::allowedOperatorsForField($sourceField);
                                            $currentOperator = (string) ($get('operator') ?? 'equals');
                                            $nextOperator = in_array($currentOperator, $allowed, true)
                                                ? $currentOperator
                                                : ($allowed[0] ?? 'equals');

                                            if ($nextOperator !== $currentOperator) {
                                                $set('operator', $nextOperator);
                                            }

                                            if (in_array($nextOperator, ['is_empty', 'is_not_empty'], true)) {
                                                $set('value', null);
                                            } elseif (
                                                DynamicFormLogicEvaluator::fieldSupportsSelectValue($sourceField)
                                                && in_array($nextOperator, ['in', 'not_in'], true)
                                            ) {
                                                $set('value', []);
                                            } else {
                                                $set('value', null);
                                            }
                                        }

                                        $component->getContainer()->getComponent('rule_value_group', withHidden: true)?->clearCachedChildSchemas();
                                    }),

                                Select::make('operator')
                                    ->label(__('Operator'))
                                    ->options(fn (Get $get, Component $component): array => DynamicFormLogicEvaluator::operatorOptionsForField(
                                        WizardStateOptionsHelper::findFieldByKey(
                                            WizardStateOptionsHelper::sectionsState($get, $component),
                                            (string) ($get('source_field_key') ?? '')
                                        )
                                    ))
                                    ->default('equals')
                                    ->required()
                                    ->live()
                                    ->afterStateUpdated(function (Set $set, Get $get, Component $component, ?string $state): void {
                                        $operator = (string) ($state ?? 'equals');
                                        $sourceField = WizardStateOptionsHelper::findFieldByKey(
                                            WizardStateOptionsHelper::sectionsState($get, $component),
                                            (string) ($get('source_field_key') ?? '')
                                        );

                                        if (in_array($operator, ['is_empty', 'is_not_empty'], true)) {
                                            $set('value', null);
                                        } elseif (DynamicFormLogicEvaluator::fieldSupportsSelectValue($sourceField)) {
                                            $currentVal = $get('value');
                                            $validKeys = array_map('strval', array_keys(WizardStateOptionsHelper::valueSelectOptionsForField($sourceField)));

                                            if (in_array($operator, ['in', 'not_in'], true)) {
                                                $items = is_array($currentVal)
                                                    ? $currentVal
                                                    : (is_string($currentVal) && trim($currentVal) !== '' ? explode(',', $currentVal) : []);

                                                $filtered = array_values(array_unique(array_filter(
                                                    array_map(fn ($v): string => is_scalar($v) ? trim((string) $v) : '', $items),
                                                    fn (string $v): bool => $v !== '' && in_array($v, $validKeys, true)
                                                )));

                                                $set('value', $filtered);
                                            } elseif (is_array($currentVal)) {
                                                $firstValid = null;
                                                foreach ($currentVal as $item) {
                                                    $str = is_scalar($item) ? trim((string) $item) : '';
                                                    if ($str !== '' && in_array($str, $validKeys, true)) {
                                                        $firstValid = $str;
                                                        break;
                                                    }
                                                }
                                                $set('value', $firstValid);
                                            } elseif (filled($currentVal) && ! in_array(trim((string) $currentVal), $validKeys, true)) {
                                                $set('value', null);
                                            }
                                        } elseif (
                                            $sourceField !== null
                                            && (string) ($sourceField['type'] ?? '') === DynamicFormFieldType::ShortText->value
                                            && (string) ($sourceField['options']['subtype'] ?? 'text') === 'number'
                                            && ! in_array($operator, ['in', 'not_in'], true)
                                        ) {
                                            $rawContainerState = $component->getContainer()->getRawState();
                                            $currentVal = is_array($rawContainerState)
                                                ? ($rawContainerState['value'] ?? null)
                                                : $get('value');
                                            if (is_array($currentVal) || (filled($currentVal) && ! is_numeric(trim((string) $currentVal)))) {
                                                $set('value', null);
                                            }
                                        }

                                        $component->getContainer()->getComponent('rule_value_group', withHidden: true)?->clearCachedChildSchemas();
                                    }),

                                Group::make()
                                    ->key('rule_value_group')
                                    ->hidden(fn (Get $get): bool => in_array((string) ($get('operator') ?? 'equals'), ['is_empty', 'is_not_empty'], true))
                                    ->schema(fn (Get $get, Component $component): array => self::visibilityRuleValueSchema($get, $component)),
                            ]),
                    ])
                    ->columns(2),
            ]);
    }

    private static function choiceJumpsSection(): Section
    {
        return Section::make(__('2. Lompatan Bagian Berdasarkan Jawaban (Radio / Dropdown)'))
            ->description(__('Arahkan responden melompati halaman/Bagian tertentu atau langsung kirim formulir saat menekan Lanjutkan berdasarkan opsi Radio/Dropdown. Maksimal 1 pertanyaan pemicu lompatan per Bagian.'))
            ->schema([
                Repeater::make('logic_config.choice_jumps')
                    ->label(__('Daftar Lompatan Pilihan'))
                    ->defaultItems(0)
                    ->collapsible()
                    ->columns(3)
                    ->addActionLabel(__('Tambah Lompatan Pilihan'))
                    ->itemLabel(static function (array $state, Get $get, Component $component): string {
                        $sourceKey = trim((string) ($state['source_field_key'] ?? ''));
                        if ($sourceKey === '') {
                            return __('Lompatan Pilihan Baru');
                        }

                        $sections = WizardStateOptionsHelper::sectionsState($get, $component);
                        $sourceLabel = WizardStateOptionsHelper::fieldDisplayLabel($sections, $sourceKey);
                        $choiceKey = trim((string) ($state['choice_key'] ?? ''));
                        $choiceLabel = $choiceKey !== ''
                            ? (WizardStateOptionsHelper::choiceOptionsForField($sections, $sourceKey)[$choiceKey] ?? $choiceKey)
                            : '...';
                        $targetKey = trim((string) ($state['go_to_section_key'] ?? ''));
                        $targetLabel = $targetKey !== ''
                            ? WizardStateOptionsHelper::sectionTargetDisplayLabel($sections, $targetKey)
                            : '...';

                        return __('Jika ":source" = ":choice" → :target', [
                            'source' => $sourceLabel,
                            'choice' => $choiceLabel,
                            'target' => $targetLabel,
                        ]);
                    })
                    ->schema([
                        Select::make('source_field_key')
                            ->label(__('Pertanyaan Sumber (Radio/Dropdown)'))
                            ->options(fn (Get $get, Component $component): array => WizardStateOptionsHelper::jumpableFieldOptions(
                                WizardStateOptionsHelper::sectionsState($get, $component)
                            ))
                            ->placeholder(__('Pilih pertanyaan Radio atau Dropdown'))
                            ->noOptionsMessage(__('Belum ada pertanyaan bertipe Radio atau Dropdown pada formulir ini.'))
                            ->searchable()
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (Set $set, Get $get, Component $component, ?string $state): void {
                                $set('choice_key', null);

                                $sections = WizardStateOptionsHelper::sectionsState($get, $component);
                                $sourceSectionKey = WizardStateOptionsHelper::sectionKeyForField($sections, (string) ($state ?? ''));
                                $allowedTargets = array_map(
                                    'strval',
                                    array_keys(WizardStateOptionsHelper::forwardSectionTargetOptions($sections, $sourceSectionKey))
                                );
                                $currentTarget = trim((string) ($get('go_to_section_key') ?? ''));

                                if ($currentTarget !== '' && ! in_array($currentTarget, $allowedTargets, true)) {
                                    $set('go_to_section_key', null);
                                }
                            }),

                        Select::make('choice_key')
                            ->label(__('Saat Memilih Opsi'))
                            ->options(fn (Get $get, Component $component): array => WizardStateOptionsHelper::choiceOptionsForField(
                                WizardStateOptionsHelper::sectionsState($get, $component),
                                (string) ($get('source_field_key') ?? '')
                            ))
                            ->placeholder(fn (Get $get): string => filled($get('source_field_key'))
                                ? __('Pilih opsi jawaban')
                                : __('Pilih pertanyaan sumber terlebih dahulu'))
                            ->noOptionsMessage(__('Pertanyaan ini belum memiliki opsi pilihan.'))
                            ->searchable()
                            ->live()
                            ->required(),

                        Select::make('go_to_section_key')
                            ->label(__('Lompat ke Bagian'))
                            ->options(function (Get $get, Component $component): array {
                                $sections = WizardStateOptionsHelper::sectionsState($get, $component);
                                $sourceSectionKey = WizardStateOptionsHelper::sectionKeyForField(
                                    $sections,
                                    (string) ($get('source_field_key') ?? '')
                                );

                                return WizardStateOptionsHelper::forwardSectionTargetOptions($sections, $sourceSectionKey);
                            })
                            ->in(fn (Get $get, Component $component): array => array_keys(
                                WizardStateOptionsHelper::sectionTargetOptions(WizardStateOptionsHelper::sectionsState($get, $component))
                            ))
                            ->placeholder(__('Pilih Bagian tujuan atau Kirim Formulir'))
                            ->helperText(__('Hanya menampilkan Bagian setelah posisi pertanyaan ini atau Kirim Formulir.'))
                            ->searchable()
                            ->live()
                            ->required(),
                    ]),
            ]);
    }

    private static function sectionJumpsSection(): Section
    {
        return Section::make(__('3. Aturan Lanjut di Akhir Bagian'))
            ->description(__('Atur tujuan default setelah responden menyelesaikan sebuah Bagian apabila tidak ada lompatan dari Menu 2 yang terpicu. Sangat penting sebagai penutup cabang agar responden tidak masuk ke Bagian cabang lain.'))
            ->schema([
                Repeater::make('logic_config.section_jumps')
                    ->label(__('Aturan Transisi Bagian'))
                    ->defaultItems(0)
                    ->collapsible()
                    ->columns(3)
                    ->addActionLabel(__('Tambah Aturan Akhir Bagian'))
                    ->itemLabel(static function (array $state, Get $get, Component $component): string {
                        $sectionKey = trim((string) ($state['section_key'] ?? ''));
                        if ($sectionKey === '') {
                            return __('Aturan Akhir Bagian Baru');
                        }

                        $sections = WizardStateOptionsHelper::sectionsState($get, $component);
                        $sectionLabel = WizardStateOptionsHelper::sectionDisplayLabel($sections, $sectionKey);
                        $action = (string) ($state['action'] ?? 'next');

                        $destination = match ($action) {
                            'submit' => __('Langsung kirim formulir'),
                            'jump' => __('Lompat ke :target', [
                                'target' => WizardStateOptionsHelper::sectionTargetDisplayLabel(
                                    $sections,
                                    (string) ($state['target_section_key'] ?? '')
                                ),
                            ]),
                            default => __('Lanjut ke bagian berikutnya'),
                        };

                        return __('Setelah ":section" → :destination', [
                            'section' => $sectionLabel,
                            'destination' => $destination,
                        ]);
                    })
                    ->schema([
                        Select::make('section_key')
                            ->label(__('Setelah Bagian Ini'))
                            ->options(fn (Get $get, Component $component): array => WizardStateOptionsHelper::sectionOptions(
                                WizardStateOptionsHelper::sectionsState($get, $component)
                            ))
                            ->placeholder(__('Pilih Bagian'))
                            ->searchable()
                            ->live()
                            ->required()
                            ->afterStateUpdated(function (Set $set, Get $get, Component $component, ?string $state): void {
                                if ((string) ($get('action') ?? 'next') !== 'jump') {
                                    return;
                                }

                                $sections = WizardStateOptionsHelper::sectionsState($get, $component);
                                $allowedTargets = array_map(
                                    'strval',
                                    array_keys(WizardStateOptionsHelper::forwardSectionTargetOptions($sections, (string) ($state ?? '')))
                                );
                                $currentTarget = trim((string) ($get('target_section_key') ?? ''));

                                if ($currentTarget !== '' && ! in_array($currentTarget, $allowedTargets, true)) {
                                    $set('target_section_key', null);
                                }
                            }),

                        Select::make('action')
                            ->label(__('Tindakan Berikutnya'))
                            ->options([
                                'next' => __('Lanjut ke bagian berikutnya'),
                                'jump' => __('Lompat ke bagian tertentu'),
                                'submit' => __('Langsung kirim formulir'),
                            ])
                            ->default('next')
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (Set $set, ?string $state): void {
                                if ($state !== 'jump') {
                                    $set('target_section_key', null);
                                }
                            }),

                        Select::make('target_section_key')
                            ->label(__('Bagian Tujuan'))
                            ->options(fn (Get $get, Component $component): array => WizardStateOptionsHelper::forwardSectionTargetOptions(
                                WizardStateOptionsHelper::sectionsState($get, $component),
                                (string) ($get('section_key') ?? '')
                            ))
                            ->in(fn (Get $get, Component $component): array => array_keys(
                                WizardStateOptionsHelper::sectionTargetOptions(WizardStateOptionsHelper::sectionsState($get, $component))
                            ))
                            ->placeholder(__('Pilih Bagian tujuan atau Kirim Formulir'))
                            ->helperText(__('Hanya menampilkan Bagian setelah Bagian yang dipilih atau Kirim Formulir.'))
                            ->searchable()
                            ->live()
                            ->visible(fn (Get $get): bool => $get('action') === 'jump')
                            ->required(fn (Get $get): bool => $get('action') === 'jump'),
                    ]),
            ]);
    }

    private static function logicFlowMapSection(): Section
    {
        return Section::make(__('Peta Alur Bagian (Ringkasan Langsung)'))
            ->description(__('Ringkasan otomatis perjalanan responden dari setiap Bagian berdasarkan konfigurasi Menu 1, 2, dan 3 saat ini.'))
            ->collapsible()
            ->schema([
                Placeholder::make('logic_flow_map')
                    ->hiddenLabel()
                    ->content(static function (Get $get, Component $component): HtmlString {
                        $sections = WizardStateOptionsHelper::sectionsState($get, $component);
                        $logicConfig = WizardStateOptionsHelper::logicConfigState($get, $component);

                        return new HtmlString(view('filament.resources.dynamic-forms.components.logic-flow-map', [
                            'flowSections' => WizardStateOptionsHelper::buildLogicFlowSummary($sections, $logicConfig),
                        ])->render());
                    }),
            ]);
    }

    /**
     * @return list<Component>
     */
    private static function visibilityRuleValueSchema(Get $get, Component $component): array
    {
        $operator = (string) ($get('operator') ?? 'equals');
        if (in_array($operator, ['is_empty', 'is_not_empty'], true)) {
            return [];
        }

        $sections = WizardStateOptionsHelper::sectionsState($get, $component);
        $sourceKey = trim((string) ($get('source_field_key') ?? ''));
        $sourceField = WizardStateOptionsHelper::findFieldByKey($sections, $sourceKey);
        $sourceType = $sourceField ? DynamicFormFieldType::tryFrom((string) ($sourceField['type'] ?? '')) : null;

        if ($sourceField !== null && DynamicFormLogicEvaluator::fieldSupportsSelectValue($sourceField)) {
            $isMultiple = in_array($operator, ['in', 'not_in'], true);
            $options = WizardStateOptionsHelper::valueSelectOptionsForField($sourceField);
            $optionsSignature = substr(md5($sourceKey.'|'.json_encode($options)), 0, 12);
            $helperText = $sourceType?->supportsChoices()
                ? __('Perbandingan pilihan memakai kunci opsi secara otomatis.')
                : __('Pilih nilai angka sesuai rentang pertanyaan sumber.');

            $select = Select::make('value')
                ->key(($isMultiple ? 'value_select_multiple_' : 'value_select_single_').$optionsSignature)
                ->label(__('Nilai Pembanding'))
                ->options(static function (Get $get, Component $component): array {
                    $field = WizardStateOptionsHelper::findFieldByKey(
                        WizardStateOptionsHelper::sectionsState($get, $component),
                        (string) ($get('source_field_key') ?? '')
                    );

                    return $field !== null ? WizardStateOptionsHelper::valueSelectOptionsForField($field) : [];
                })
                ->multiple($isMultiple)
                ->searchable()
                ->required()
                ->placeholder($isMultiple ? __('Pilih satu atau lebih nilai') : __('Pilih nilai pembanding'))
                ->helperText($helperText);

            if ($isMultiple) {
                $select->formatStateUsing(static function (mixed $state): array {
                    if (is_array($state)) {
                        return array_values(array_filter(
                            array_map(fn ($v): string => is_scalar($v) ? trim((string) $v) : '', $state),
                            fn (string $v): bool => $v !== ''
                        ));
                    }

                    if (is_scalar($state) && trim((string) $state) !== '') {
                        return array_values(array_filter(
                            array_map('trim', explode(',', (string) $state)),
                            fn (string $v): bool => $v !== ''
                        ));
                    }

                    return [];
                });
            } else {
                $select->formatStateUsing(static function (mixed $state): ?string {
                    if (is_array($state)) {
                        foreach ($state as $item) {
                            if (is_scalar($item) && trim((string) $item) !== '') {
                                return trim((string) $item);
                            }
                        }

                        return null;
                    }

                    return is_scalar($state) && trim((string) $state) !== '' ? trim((string) $state) : null;
                });
            }

            return [$select];
        }

        $isListOperator = in_array($operator, ['in', 'not_in'], true);
        $isNumberSubtype = $sourceType === DynamicFormFieldType::ShortText
            && (string) ($sourceField['options']['subtype'] ?? 'text') === 'number';

        $placeholder = match (true) {
            $sourceType === DynamicFormFieldType::Date => __('YYYY-MM-DD (contoh: 2026-05-01)'),
            $sourceType === DynamicFormFieldType::Time => __('HH:MM (contoh: 08:30)'),
            $isNumberSubtype && $isListOperator => __('Contoh: 10, 20, 30'),
            $isNumberSubtype => __('Contoh: 10'),
            $isListOperator => __('Contoh: nilai1, nilai2'),
            $operator === 'contains' => __('Masukkan kata atau frasa yang dicari'),
            $sourceField === null => __('Pilih pertanyaan sumber terlebih dahulu'),
            default => __('Masukkan teks pembanding'),
        };

        $helperText = match (true) {
            $sourceType === DynamicFormFieldType::Date => __('Gunakan format tanggal YYYY-MM-DD.'),
            $sourceType === DynamicFormFieldType::Time => __('Gunakan format waktu 24-jam HH:MM.'),
            $isNumberSubtype && $isListOperator => __('Masukkan beberapa nilai angka, pisahkan dengan tanda koma (,).'),
            $isNumberSubtype => __('Masukkan nilai angka pembanding.'),
            $isListOperator => __('Pisahkan beberapa nilai pembanding dengan tanda koma (,).'),
            $operator === 'contains' => __('Pencocokan teks tidak membedakan huruf besar dan kecil.'),
            $sourceField === null => __('Jenis input akan menyesuaikan tipe pertanyaan sumber yang dipilih.'),
            default => __('Membandingkan isi jawaban teks secara persis (spasi awal dan akhir pada nilai pembanding dirapikan otomatis).'),
        };

        $textMode = match (true) {
            $sourceType === DynamicFormFieldType::Date => 'date',
            $sourceType === DynamicFormFieldType::Time => 'time',
            $isNumberSubtype && $isListOperator => 'number_list',
            $isNumberSubtype => 'number',
            $isListOperator => 'text_list',
            $sourceField === null => 'unset',
            default => 'text',
        };

        $input = TextInput::make('value')
            ->key('value_text_'.$textMode)
            ->label(__('Nilai Pembanding'))
            ->required()
            ->placeholder($placeholder)
            ->helperText($helperText);

        if ($isNumberSubtype && ! $isListOperator) {
            $input->numeric();
        }

        return [$input];
    }
}
