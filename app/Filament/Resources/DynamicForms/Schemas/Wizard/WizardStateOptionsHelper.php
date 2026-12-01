<?php

declare(strict_types=1);

namespace App\Filament\Resources\DynamicForms\Schemas\Wizard;

use App\Enums\DynamicFormFieldType;
use App\Enums\DynamicFormTextFormatPreset;
use App\Services\DynamicForm\DynamicFormLogicEvaluator;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;

/**
 * Helper statis murni untuk membaca state Wizard Dynamic Form, membangun daftar opsi
 * dropdown bagian/pertanyaan/pilihan, deduplikasi kunci repeater, dan peta alur logika.
 */
final class WizardStateOptionsHelper
{
    public static function fieldType(Get $get): ?DynamicFormFieldType
    {
        return DynamicFormFieldType::tryFrom((string) ($get('type') ?? ''));
    }

    public static function enumValue(mixed $value): string
    {
        if ($value instanceof \BackedEnum) {
            return (string) $value->value;
        }

        return (string) ($value ?? '');
    }

    /**
     * @param  array<int, array<string, mixed>>  $sections
     * @return array<string, string>
     */
    public static function sectionOptions(array $sections): array
    {
        $out = [];
        $sectionNum = 0;

        foreach ($sections as $section) {
            if (! is_array($section)) {
                continue;
            }
            $key = (string) ($section['section_key'] ?? '');
            if ($key === '') {
                continue;
            }
            $sectionNum++;
            $title = trim((string) ($section['title'] ?? ''));
            $out[$key] = $title !== ''
                ? __('Bagian :number · :title', ['number' => $sectionNum, 'title' => $title])
                : __('Bagian :number', ['number' => $sectionNum]);
        }

        return $out;
    }

    /**
     * @param  array<int, array<string, mixed>>  $sections
     * @return array<string, string>
     */
    public static function sectionTargetOptions(array $sections): array
    {
        $options = self::sectionOptions($sections);
        $options[DynamicFormLogicEvaluator::SUBMIT_SENTINEL] = __('Kirim Formulir (Selesai)');

        return $options;
    }

    /**
     * Saring opsi target lompatan agar hanya menampilkan Bagian setelah $fromSectionKey
     * ditambah opsi Kirim Formulir (mencegah lompatan ke Bagian yang sama atau mundur).
     *
     * @param  array<int, array<string, mixed>>  $sections
     * @return array<string, string>
     */
    public static function forwardSectionTargetOptions(array $sections, ?string $fromSectionKey): array
    {
        $allSections = self::sectionOptions($sections);
        $fromKey = trim((string) ($fromSectionKey ?? ''));

        if ($fromKey === '' || ! array_key_exists($fromKey, $allSections)) {
            return self::sectionTargetOptions($sections);
        }

        $out = [];
        $passedSource = false;

        foreach ($allSections as $key => $label) {
            if ($key === $fromKey) {
                $passedSource = true;

                continue;
            }
            if ($passedSource) {
                $out[$key] = $label;
            }
        }

        $out[DynamicFormLogicEvaluator::SUBMIT_SENTINEL] = __('Kirim Formulir (Selesai)');

        return $out;
    }

    /**
     * @param  array<int, array<string, mixed>>  $sections
     */
    public static function sectionKeyForField(array $sections, string $fieldKey): ?string
    {
        $targetKey = trim($fieldKey);
        if ($targetKey === '') {
            return null;
        }

        foreach ($sections as $section) {
            if (! is_array($section)) {
                continue;
            }
            $sectionKey = (string) ($section['section_key'] ?? '');
            foreach ((array) ($section['fields'] ?? []) as $field) {
                if (is_array($field) && (string) ($field['field_key'] ?? '') === $targetKey) {
                    return $sectionKey !== '' ? $sectionKey : null;
                }
            }
        }

        return null;
    }

    /**
     * @param  array<int, array<string, mixed>>  $sections
     */
    public static function sectionDisplayLabel(array $sections, string $sectionKey): string
    {
        $options = self::sectionOptions($sections);

        return $options[$sectionKey] ?? ($sectionKey !== '' ? $sectionKey : __('Bagian'));
    }

    /**
     * @param  array<int, array<string, mixed>>  $sections
     */
    public static function sectionTargetDisplayLabel(array $sections, string $targetKey): string
    {
        if ($targetKey === DynamicFormLogicEvaluator::SUBMIT_SENTINEL) {
            return __('Kirim Formulir (Selesai)');
        }

        return $targetKey !== '' ? self::sectionDisplayLabel($sections, $targetKey) : '...';
    }

    /**
     * @param  array<int, array<string, mixed>>  $sections
     */
    public static function fieldDisplayLabel(array $sections, string $fieldKey): string
    {
        $field = self::findFieldByKey($sections, $fieldKey);
        if ($field === null) {
            return $fieldKey;
        }

        $label = trim((string) ($field['label'] ?? ''));

        return $label !== '' ? $label : $fieldKey;
    }

    /**
     * @return array<string, mixed>
     */
    public static function logicConfigState(Get $get, Component $component): array
    {
        $rootPath = $component->getRootContainer()->getStatePath();
        $logicPath = filled($rootPath) ? "{$rootPath}.logic_config" : 'logic_config';

        return (array) ($get($logicPath, isAbsolute: true) ?? []);
    }

    /**
     * Susun ringkasan Peta Alur Bagian untuk panel live read-only di bagian bawah Step 3.
     *
     * @param  array<int, array<string, mixed>>  $sections
     * @param  array<string, mixed>  $logicConfig
     * @return list<array{
     *     section_key: string,
     *     label: string,
     *     field_count: int,
     *     visibility_count: int,
     *     choice_branches: list<array{field_label: string, choice_label: string, target_label: string}>,
     *     default_next_label: string,
     *     warnings: list<string>
     * }>
     */
    public static function buildLogicFlowSummary(array $sections, array $logicConfig): array
    {
        $orderedSections = array_values(array_filter(
            $sections,
            static fn ($s): bool => is_array($s) && trim((string) ($s['section_key'] ?? '')) !== ''
        ));

        if ($orderedSections === []) {
            return [];
        }

        $sectionLabels = self::sectionOptions($orderedSections);
        $sectionIndexMap = [];
        $fieldToSection = [];
        $fieldLabelsByKey = [];
        $choiceLabelsByField = [];
        $inputFieldCountBySection = [];

        foreach ($orderedSections as $idx => $section) {
            $sKey = (string) ($section['section_key'] ?? '');
            $sectionIndexMap[$sKey] = $idx;
            $inputCount = 0;

            foreach ((array) ($section['fields'] ?? []) as $field) {
                if (! is_array($field)) {
                    continue;
                }
                $type = (string) ($field['type'] ?? '');
                if ($type !== DynamicFormFieldType::InfoBlock->value) {
                    $inputCount++;
                }
                $fKey = (string) ($field['field_key'] ?? '');
                if ($fKey === '') {
                    continue;
                }
                $fieldToSection[$fKey] = $sKey;
                $label = trim((string) ($field['label'] ?? ''));
                $fieldLabelsByKey[$fKey] = $label !== '' ? $label : $fKey;

                if (in_array($type, [DynamicFormFieldType::Radio->value, DynamicFormFieldType::Dropdown->value], true)) {
                    $choiceLabelsByField[$fKey] = self::buildChoiceLabelMap((array) ($field['options']['choices'] ?? []));
                }
            }

            $inputFieldCountBySection[$sKey] = $inputCount;
        }

        $resolveTargetLabel = static function (string $targetKey) use ($sectionLabels): string {
            if ($targetKey === DynamicFormLogicEvaluator::SUBMIT_SENTINEL) {
                return __('Kirim Formulir (Selesai)');
            }

            return $targetKey !== '' ? ($sectionLabels[$targetKey] ?? $targetKey) : '...';
        };

        $visibilityCountBySection = [];
        foreach ((array) ($logicConfig['visibility_rules'] ?? []) as $rule) {
            if (! is_array($rule)) {
                continue;
            }
            $targetKey = trim((string) ($rule['target_field_key'] ?? ''));
            $ownerSection = $fieldToSection[$targetKey] ?? null;
            if ($ownerSection !== null) {
                $visibilityCountBySection[$ownerSection] = ($visibilityCountBySection[$ownerSection] ?? 0) + 1;
            }
        }

        $choiceBranchesBySection = [];
        $jumpSourcesBySection = [];
        $warningsBySection = [];

        foreach ((array) ($logicConfig['choice_jumps'] ?? []) as $jump) {
            if (! is_array($jump)) {
                continue;
            }
            $sourceKey = trim((string) ($jump['source_field_key'] ?? ''));
            $choiceKey = trim((string) ($jump['choice_key'] ?? ''));
            $targetKey = trim((string) ($jump['go_to_section_key'] ?? ''));
            $ownerSection = $fieldToSection[$sourceKey] ?? null;

            if ($sourceKey === '' || $ownerSection === null) {
                continue;
            }

            $fieldLabel = $fieldLabelsByKey[$sourceKey] ?? $sourceKey;
            $choiceLabel = $choiceKey !== ''
                ? ($choiceLabelsByField[$sourceKey][$choiceKey] ?? $choiceKey)
                : __('(opsi belum dipilih)');
            $targetLabel = $targetKey !== ''
                ? $resolveTargetLabel($targetKey)
                : __('(tujuan belum dipilih)');

            $choiceBranchesBySection[$ownerSection][] = [
                'field_label' => $fieldLabel,
                'choice_label' => $choiceLabel,
                'target_label' => $targetLabel,
            ];

            if ($targetKey !== '') {
                $jumpSourcesBySection[$ownerSection][$sourceKey] = $fieldLabel;

                if (
                    $targetKey !== DynamicFormLogicEvaluator::SUBMIT_SENTINEL
                    && isset($sectionIndexMap[$targetKey])
                    && $sectionIndexMap[$targetKey] <= $sectionIndexMap[$ownerSection]
                ) {
                    $warningsBySection[$ownerSection][] = __('Lompatan dari ":field" ke ":target" tidak valid (tidak boleh mundur atau mengarah ke Bagian yang sama).', [
                        'field' => $fieldLabel,
                        'target' => $targetLabel,
                    ]);
                }
            }
        }

        foreach ($jumpSourcesBySection as $sKey => $sources) {
            if (count($sources) > 1) {
                $warningsBySection[$sKey][] = __('Konflik Menu 2: terdapat lebih dari 1 pertanyaan pemicu lompatan di Bagian ini (:sources). Sisakan maksimal 1 pertanyaan pemicu lompatan per Bagian.', [
                    'sources' => implode(', ', array_values($sources)),
                ]);
            }
        }

        $sectionJumpByKey = [];
        foreach ((array) ($logicConfig['section_jumps'] ?? []) as $sJump) {
            if (! is_array($sJump)) {
                continue;
            }
            $sKey = trim((string) ($sJump['section_key'] ?? ''));
            if ($sKey === '') {
                continue;
            }
            if (isset($sectionJumpByKey[$sKey])) {
                $warningsBySection[$sKey][] = __('Terdapat lebih dari satu aturan akhir Bagian untuk Bagian ini di Menu 3.');
            }
            $sectionJumpByKey[$sKey] = $sJump;
        }

        $result = [];
        $totalSections = count($orderedSections);

        foreach ($orderedSections as $idx => $section) {
            $sKey = (string) ($section['section_key'] ?? '');
            $sJump = $sectionJumpByKey[$sKey] ?? null;
            $action = is_array($sJump) ? (string) ($sJump['action'] ?? 'next') : 'next';
            $targetKey = is_array($sJump) ? trim((string) ($sJump['target_section_key'] ?? '')) : '';

            $warnings = $warningsBySection[$sKey] ?? [];

            if ($action === 'submit' || $targetKey === DynamicFormLogicEvaluator::SUBMIT_SENTINEL) {
                $defaultNext = __('Kirim Formulir (Selesai)');
            } elseif ($action === 'jump') {
                $defaultNext = $targetKey !== ''
                    ? __('Lompat ke :target', ['target' => $resolveTargetLabel($targetKey)])
                    : __('Lompat (Bagian tujuan belum dipilih)');

                if (
                    $targetKey !== ''
                    && isset($sectionIndexMap[$targetKey])
                    && $sectionIndexMap[$targetKey] <= $idx
                ) {
                    $warnings[] = __('Aturan akhir Bagian (Menu 3) mengarah ke Bagian yang sama atau sebelumnya.');
                }
            } elseif ($idx + 1 < $totalSections) {
                $nextSectionKey = (string) ($orderedSections[$idx + 1]['section_key'] ?? '');
                $defaultNext = __('Lanjut ke :section', [
                    'section' => $sectionLabels[$nextSectionKey] ?? __('Bagian berikutnya'),
                ]);
            } else {
                $defaultNext = __('Kirim Formulir (Bagian terakhir)');
            }

            $result[] = [
                'section_key' => $sKey,
                'label' => $sectionLabels[$sKey] ?? $sKey,
                'field_count' => $inputFieldCountBySection[$sKey] ?? 0,
                'visibility_count' => $visibilityCountBySection[$sKey] ?? 0,
                'choice_branches' => $choiceBranchesBySection[$sKey] ?? [],
                'default_next_label' => $defaultNext,
                'warnings' => array_values(array_unique($warnings)),
            ];
        }

        return $result;
    }

    public static function shortTextFormat(Get $get): string
    {
        $rawFormat = $get('options.text_format');
        if (is_string($rawFormat) && $rawFormat !== '') {
            return $rawFormat;
        }

        return DynamicFormTextFormatPreset::resolveShortTextFormat(
            is_string($get('options.subtype')) ? $get('options.subtype') : null,
            is_string($get('validation_rules.format_preset')) ? $get('validation_rules.format_preset') : null,
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function sectionsState(Get $get, Component $component): array
    {
        $rootPath = $component->getRootContainer()->getStatePath();
        $sectionsPath = filled($rootPath) ? "{$rootPath}.sections" : 'sections';

        return array_values((array) ($get($sectionsPath, isAbsolute: true) ?? []));
    }

    /**
     * @return list<string>
     */
    public static function siblingRepeaterKeys(Get $get, Component $component, string $keyField): array
    {
        $currentItemKey = $component->getParentRepeaterItem()?->getStatePath(isAbsolute: false);
        $siblings = $component->getParentRepeater()?->getRawState();

        if (! is_array($siblings)) {
            $siblings = $get('../');
        }

        if (! is_array($siblings)) {
            return [];
        }

        $keys = [];
        foreach ($siblings as $itemKey => $item) {
            if ($currentItemKey !== null && (string) $itemKey === $currentItemKey) {
                continue;
            }
            if (! is_array($item)) {
                continue;
            }
            $k = strtolower(trim((string) ($item[$keyField] ?? '')));
            if ($k !== '') {
                $keys[] = $k;
            }
        }

        return $keys;
    }

    /**
     * @return list<string>
     */
    public static function siblingFieldKeys(Get $get, Component $component): array
    {
        $currentFieldItemKey = $component->getParentRepeaterItem()?->getStatePath(isAbsolute: false);
        $currentSectionItemKey = $component->getParentRepeater()?->getParentRepeaterItem()?->getStatePath(isAbsolute: false);

        $sections = $component->getParentRepeater()?->getParentRepeater()?->getRawState();
        if (! is_array($sections)) {
            $rootPath = $component->getRootContainer()->getStatePath();
            $sectionsPath = filled($rootPath) ? "{$rootPath}.sections" : 'sections';
            $sections = (array) ($get($sectionsPath, isAbsolute: true) ?? []);
        }

        $keys = [];
        foreach ($sections as $sItemKey => $section) {
            if (! is_array($section)) {
                continue;
            }
            foreach ((array) ($section['fields'] ?? []) as $fItemKey => $field) {
                if (
                    $currentSectionItemKey !== null
                    && $currentFieldItemKey !== null
                    && (string) $sItemKey === $currentSectionItemKey
                    && (string) $fItemKey === $currentFieldItemKey
                ) {
                    continue;
                }
                if (! is_array($field)) {
                    continue;
                }
                $k = strtolower(trim((string) ($field['field_key'] ?? '')));
                if ($k !== '') {
                    $keys[] = $k;
                }
            }
        }

        return $keys;
    }

    /**
     * @param  array<int, mixed>  $existingKeys
     */
    public static function deduplicateKey(string $baseKey, array $existingKeys): string
    {
        $existingMap = array_flip(array_map('strval', $existingKeys));
        $base = substr($baseKey, 0, 80);
        if (! isset($existingMap[$base])) {
            return $base;
        }

        $counter = 2;
        do {
            $suffix = '_'.$counter;
            $candidate = substr($base, 0, 80 - strlen($suffix)).$suffix;
            $counter++;
        } while (isset($existingMap[$candidate]));

        return $candidate;
    }

    public static function isValidDateBound(mixed $value): bool
    {
        if (! is_string($value) || trim($value) === '') {
            return true;
        }

        $trimmed = strtolower(trim($value));
        if ($trimmed === 'today') {
            return true;
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed) !== 1) {
            return false;
        }

        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $trimmed);

        return $parsed !== false && $parsed->format('Y-m-d') === $trimmed;
    }

    /**
     * @param  array<int, array<string, mixed>>  $sections
     * @return array<string, string>
     */
    public static function fieldSelectOptions(array $sections, bool $includeInfoBlocks = false): array
    {
        $out = [];
        $sectionNum = 0;

        foreach ($sections as $section) {
            if (! is_array($section)) {
                continue;
            }
            $sectionNum++;
            $sectionTitle = trim((string) ($section['title'] ?? ''));
            $sectionPrefix = $sectionTitle !== ''
                ? __('Bagian :number: :title', ['number' => $sectionNum, 'title' => $sectionTitle])
                : __('Bagian :number', ['number' => $sectionNum]);
            $fields = array_values(array_filter((array) ($section['fields'] ?? []), 'is_array'));
            $labelCounts = self::countFieldLabels($fields, $includeInfoBlocks);
            $seenLabels = [];

            foreach ($fields as $field) {
                $key = (string) ($field['field_key'] ?? '');
                $isInfoBlock = ($field['type'] ?? '') === DynamicFormFieldType::InfoBlock->value;
                if ($key === '' || (! $includeInfoBlocks && $isInfoBlock)) {
                    continue;
                }
                $label = trim((string) ($field['label'] ?? ''));
                $baseLabel = $label !== '' ? $label : __('Pertanyaan tanpa judul');
                $display = $baseLabel;
                if (($labelCounts[$baseLabel] ?? 0) > 1) {
                    $seenLabels[$baseLabel] = ($seenLabels[$baseLabel] ?? 0) + 1;
                    $display = "{$baseLabel} (#{$seenLabels[$baseLabel]})";
                }
                $out[$key] = "[{$sectionPrefix}] {$display}";
            }
        }

        return $out;
    }

    /**
     * @param  array<int, array<string, mixed>>  $sections
     * @return array<string, string>
     */
    public static function jumpableFieldOptions(array $sections): array
    {
        $out = [];
        $sectionNum = 0;

        foreach ($sections as $section) {
            if (! is_array($section)) {
                continue;
            }
            $sectionNum++;
            $sectionTitle = trim((string) ($section['title'] ?? ''));
            $sectionPrefix = $sectionTitle !== ''
                ? __('Bagian :number: :title', ['number' => $sectionNum, 'title' => $sectionTitle])
                : __('Bagian :number', ['number' => $sectionNum]);
            $fields = array_values(array_filter(
                (array) ($section['fields'] ?? []),
                static fn ($field): bool => is_array($field)
                    && in_array((string) ($field['type'] ?? ''), [DynamicFormFieldType::Radio->value, DynamicFormFieldType::Dropdown->value], true)
            ));
            $labelCounts = self::countFieldLabels($fields, includeInfoBlocks: false);
            $seenLabels = [];

            foreach ($fields as $field) {
                $key = (string) ($field['field_key'] ?? '');
                if ($key === '') {
                    continue;
                }
                $label = trim((string) ($field['label'] ?? ''));
                $baseLabel = $label !== '' ? $label : __('Pertanyaan tanpa judul');
                $display = $baseLabel;
                if (($labelCounts[$baseLabel] ?? 0) > 1) {
                    $seenLabels[$baseLabel] = ($seenLabels[$baseLabel] ?? 0) + 1;
                    $display = "{$baseLabel} (#{$seenLabels[$baseLabel]})";
                }
                $out[$key] = "[{$sectionPrefix}] {$display}";
            }
        }

        return $out;
    }

    /**
     * @param  array<int, array<string, mixed>>  $sections
     * @return array<string, string>
     */
    public static function choiceOptionsForField(array $sections, string $fieldKey): array
    {
        if ($fieldKey === '') {
            return [];
        }

        foreach ($sections as $section) {
            if (! is_array($section)) {
                continue;
            }
            foreach ((array) ($section['fields'] ?? []) as $field) {
                if (! is_array($field) || (string) ($field['field_key'] ?? '') !== $fieldKey) {
                    continue;
                }

                return self::buildChoiceLabelMap((array) ($field['options']['choices'] ?? []));
            }
        }

        return [];
    }

    /**
     * Saring opsi Pertanyaan Sumber agar hanya memuat pertanyaan input (non-info_block)
     * yang posisinya berada sebelum Pertanyaan Target.
     *
     * @param  array<int, array<string, mixed>>  $sections
     * @return array<string, string>
     */
    public static function visibilitySourceFieldOptions(array $sections, string $targetFieldKey): array
    {
        $targetKey = trim($targetFieldKey);
        $targetFound = $targetKey !== '' && self::findFieldByKey($sections, $targetKey) !== null;

        $out = [];
        $sectionNum = 0;

        foreach ($sections as $section) {
            if (! is_array($section)) {
                continue;
            }
            $sectionNum++;
            $sectionTitle = trim((string) ($section['title'] ?? ''));
            $sectionPrefix = $sectionTitle !== ''
                ? __('Bagian :number: :title', ['number' => $sectionNum, 'title' => $sectionTitle])
                : __('Bagian :number', ['number' => $sectionNum]);
            $fields = array_values(array_filter((array) ($section['fields'] ?? []), 'is_array'));
            $labelCounts = self::countFieldLabels($fields, includeInfoBlocks: false);
            $seenLabels = [];

            foreach ($fields as $field) {
                $key = (string) ($field['field_key'] ?? '');
                if ($targetFound && $key === $targetKey) {
                    return $out;
                }
                $isInfoBlock = ($field['type'] ?? '') === DynamicFormFieldType::InfoBlock->value;
                if ($key === '' || $isInfoBlock) {
                    continue;
                }
                $label = trim((string) ($field['label'] ?? ''));
                $baseLabel = $label !== '' ? $label : __('Pertanyaan tanpa judul');
                $display = $baseLabel;
                if (($labelCounts[$baseLabel] ?? 0) > 1) {
                    $seenLabels[$baseLabel] = ($seenLabels[$baseLabel] ?? 0) + 1;
                    $display = "{$baseLabel} (#{$seenLabels[$baseLabel]})";
                }
                $out[$key] = "[{$sectionPrefix}] {$display}";
            }
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     * @return array<string, int>
     */
    public static function countFieldLabels(array $fields, bool $includeInfoBlocks): array
    {
        $counts = [];
        foreach ($fields as $field) {
            $key = (string) ($field['field_key'] ?? '');
            $isInfoBlock = ($field['type'] ?? '') === DynamicFormFieldType::InfoBlock->value;
            if ($key === '' || (! $includeInfoBlocks && $isInfoBlock)) {
                continue;
            }
            $label = trim((string) ($field['label'] ?? ''));
            $baseLabel = $label !== '' ? $label : __('Pertanyaan tanpa judul');
            $counts[$baseLabel] = ($counts[$baseLabel] ?? 0) + 1;
        }

        return $counts;
    }

    /**
     * Format label opsi pilihan bersih tanpa kunci internal; tambahkan penanda (Opsi #N)
     * hanya apabila ada lebih dari satu opsi berlabel identik dalam pertanyaan yang sama.
     *
     * @param  array<int|string, mixed>  $rawChoices
     * @return array<string, string>
     */
    public static function buildChoiceLabelMap(array $rawChoices): array
    {
        $validChoices = [];
        $labelCounts = [];

        foreach ($rawChoices as $choice) {
            if (! is_array($choice)) {
                continue;
            }
            $key = trim((string) ($choice['key'] ?? ''));
            if ($key === '') {
                continue;
            }
            $label = filled($choice['label'] ?? null) ? trim((string) $choice['label']) : $key;
            $validChoices[] = ['key' => $key, 'label' => $label];
            $labelCounts[$label] = ($labelCounts[$label] ?? 0) + 1;
        }

        $out = [];
        $seenLabels = [];

        foreach ($validChoices as $choice) {
            $label = $choice['label'];
            if (($labelCounts[$label] ?? 0) > 1) {
                $seenLabels[$label] = ($seenLabels[$label] ?? 0) + 1;
                $out[$choice['key']] = __(':label (Opsi #:number)', [
                    'label' => $label,
                    'number' => $seenLabels[$label],
                ]);
            } else {
                $out[$choice['key']] = $label;
            }
        }

        return $out;
    }

    /**
     * @param  array<int, array<string, mixed>>  $sections
     */
    public static function visibilitySourcePlaceholder(array $sections, string $targetFieldKey): string
    {
        $targetKey = trim($targetFieldKey);
        if ($targetKey !== '' && self::visibilitySourceFieldOptions($sections, $targetKey) === []) {
            return __('Tidak ada pertanyaan sebelumnya untuk target ini');
        }

        return __('Pilih pertanyaan pemicu');
    }

    /**
     * @param  array<int, array<string, mixed>>  $sections
     * @return array<string, mixed>|null
     */
    public static function findFieldByKey(array $sections, string $fieldKey): ?array
    {
        $key = trim($fieldKey);
        if ($key === '') {
            return null;
        }

        foreach ($sections as $section) {
            if (! is_array($section)) {
                continue;
            }
            foreach ((array) ($section['fields'] ?? []) as $field) {
                if (is_array($field) && (string) ($field['field_key'] ?? '') === $key) {
                    return $field;
                }
            }
        }

        return null;
    }

    /**
     * Bangun daftar opsi Nilai Pembanding untuk pertanyaan bertipe pilihan, skala linier, atau rating.
     *
     * @param  array<string, mixed>  $field
     * @return array<string, string>
     */
    public static function valueSelectOptionsForField(array $field): array
    {
        $type = DynamicFormFieldType::tryFrom((string) ($field['type'] ?? ''));
        $options = (array) ($field['options'] ?? []);

        if ($type !== null && $type->supportsChoices()) {
            $out = self::buildChoiceLabelMap((array) ($options['choices'] ?? []));

            $allowOther = in_array($type, [DynamicFormFieldType::Radio, DynamicFormFieldType::Checkbox], true)
                && (bool) ($options['allow_other'] ?? false);

            if ($allowOther) {
                $otherFallback = __('Lainnya');
                $otherLabel = filled($options['other_label'] ?? null) ? trim((string) $options['other_label']) : $otherFallback;
                $out[DynamicFormLogicEvaluator::OTHER_CHOICE_KEY] = (strcasecmp($otherLabel, 'Lainnya') === 0 || strcasecmp($otherLabel, $otherFallback) === 0)
                    ? $otherLabel
                    : "{$otherLabel} ({$otherFallback})";
            }

            return $out;
        }

        if ($type === DynamicFormFieldType::LinearScale) {
            $min = max(0, min(1, (int) ($options['min_value'] ?? 1)));
            $max = max(2, min(10, (int) ($options['max_value'] ?? 5)));
            $minLabel = filled($options['min_label'] ?? null) ? trim((string) $options['min_label']) : null;
            $maxLabel = filled($options['max_label'] ?? null) ? trim((string) $options['max_label']) : null;

            $out = [];
            for ($i = $min; $i <= $max; $i++) {
                $label = (string) $i;
                if ($i === $min && $minLabel !== null) {
                    $label .= " ({$minLabel})";
                } elseif ($i === $max && $maxLabel !== null) {
                    $label .= " ({$maxLabel})";
                }
                $out[(string) $i] = $label;
            }

            return $out;
        }

        if ($type === DynamicFormFieldType::Rating) {
            $maxStars = max(3, min(10, (int) ($options['max_stars'] ?? 5)));
            $out = [];
            for ($i = 1; $i <= $maxStars; $i++) {
                $out[(string) $i] = (string) $i;
            }

            return $out;
        }

        return [];
    }
}
