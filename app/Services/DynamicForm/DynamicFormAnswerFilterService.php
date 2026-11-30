<?php

declare(strict_types=1);

namespace App\Services\DynamicForm;

use App\Enums\DynamicFormFieldType;
use App\Models\DynamicForm;
use App\Models\DynamicFormSubmission;
use App\Models\DynamicFormSubmissionAnswer;
use App\Models\DynamicFormVersion;
use Illuminate\Database\Eloquent\Builder;

/**
 * Mesin filter jawaban dinamis berbasis tabel ternormalisasi dynamic_form_submission_answers.
 *
 * Dirancang portabel 100% antara SQLite (:memory:) dan PostgreSQL 15 (jsonb),
 * serta mengekstrak metadata audit aman tanpa pernah menyalin nilai jawaban (0 PII).
 */
class DynamicFormAnswerFilterService
{
    public const OP_EQUALS = 'equals';

    public const OP_CONTAINS = 'contains';

    public const OP_CONTAINS_OPTION = 'contains_option';

    public const OP_GTE = 'gte';

    public const OP_LTE = 'lte';

    public const OP_HAS_FILES = 'has_files';

    public const OP_NO_FILES = 'no_files';

    public const ALL_MATRIX_ROWS = '__all__';

    public function __construct(
        private readonly DynamicFormVersionService $versionService,
    ) {}

    /**
     * Daftar seluruh field input (kecuali info_block) yang dapat difilter untuk suatu formulir.
     *
     * @return array<string, array<string, mixed>>
     */
    public function filterableFieldsForForm(DynamicForm $form, ?int $versionId = null): array
    {
        $catalog = $this->collectFieldCatalog($form, $versionId);
        $result = [];

        foreach ($catalog as $field) {
            $type = DynamicFormFieldType::tryFrom((string) ($field['type'] ?? ''));
            if (! $type || $type === DynamicFormFieldType::InfoBlock) {
                continue;
            }

            $key = (string) ($field['field_key'] ?? '');
            if ($key === '') {
                continue;
            }

            $field['type_enum'] = $type;
            $result[$key] = $field;
        }

        return $result;
    }

    /**
     * @return array<string, string>
     */
    public function fieldSelectOptions(DynamicForm $form, ?int $versionId = null): array
    {
        $options = [];

        foreach ($this->filterableFieldsForForm($form, $versionId) as $key => $field) {
            /** @var DynamicFormFieldType $type */
            $type = $field['type_enum'];
            $label = trim((string) ($field['label'] ?? $key));
            $suffix = ! empty($field['is_legacy']) ? ' ['.__('Versi Lama').']' : '';
            $options[$key] = sprintf('%s (%s)%s', $label, $type->label(), $suffix);
        }

        return $options;
    }

    /**
     * @return array<string, string>
     */
    public function operatorsForType(DynamicFormFieldType $type): array
    {
        return match ($type) {
            DynamicFormFieldType::Radio, DynamicFormFieldType::Dropdown, DynamicFormFieldType::MatrixGrid => [
                self::OP_EQUALS => __('Sama dengan'),
            ],
            DynamicFormFieldType::Checkbox => [
                self::OP_CONTAINS_OPTION => __('Memuat pilihan'),
            ],
            DynamicFormFieldType::LinearScale, DynamicFormFieldType::Rating => [
                self::OP_EQUALS => __('Sama dengan (=)'),
                self::OP_GTE => __('Minimal (>=)'),
                self::OP_LTE => __('Maksimal (<=)'),
            ],
            DynamicFormFieldType::ShortText, DynamicFormFieldType::LongText => [
                self::OP_CONTAINS => __('Mengandung teks'),
                self::OP_EQUALS => __('Persis sama'),
            ],
            DynamicFormFieldType::Date, DynamicFormFieldType::Time => [
                self::OP_EQUALS => __('Sama dengan (=)'),
                self::OP_GTE => __('Sejak / Minimal (>=)'),
                self::OP_LTE => __('Sampai / Maksimal (<=)'),
            ],
            DynamicFormFieldType::FileUpload => [
                self::OP_HAS_FILES => __('Ada lampiran berkas'),
                self::OP_NO_FILES => __('Tanpa lampiran berkas'),
            ],
            default => [
                self::OP_CONTAINS => __('Mengandung teks'),
            ],
        };
    }

    public function defaultOperatorForType(DynamicFormFieldType $type): string
    {
        $operators = $this->operatorsForType($type);

        return (string) array_key_first($operators);
    }

    /**
     * Daftar pilihan nilai jawaban untuk field berbasis opsi (radio, dropdown, checkbox, matrix_grid).
     *
     * @param  array<string, mixed>  $field
     * @return array<string, string>
     */
    public function choiceOptionsForField(array $field): array
    {
        $type = DynamicFormFieldType::tryFrom((string) ($field['type'] ?? ''));
        $opts = (array) ($field['options'] ?? []);
        $choices = [];

        if ($type === DynamicFormFieldType::MatrixGrid) {
            foreach ((array) ($opts['columns'] ?? []) as $col) {
                $key = (string) ($col['key'] ?? '');
                if ($key !== '') {
                    $choices[$key] = (string) ($col['label'] ?? $key);
                }
            }

            return $choices;
        }

        if (in_array($type, [DynamicFormFieldType::Radio, DynamicFormFieldType::Dropdown, DynamicFormFieldType::Checkbox], true)) {
            foreach ((array) ($opts['choices'] ?? []) as $choice) {
                $key = (string) ($choice['key'] ?? '');
                if ($key !== '') {
                    $choices[$key] = (string) ($choice['label'] ?? $key);
                }
            }

            if (! empty($opts['allow_other'])) {
                $choices[DynamicFormLogicEvaluator::OTHER_CHOICE_KEY] = (string) ($opts['other_label'] ?? __('Lainnya'));
            }
        }

        return $choices;
    }

    /**
     * Daftar baris untuk field tipe matrix_grid.
     *
     * @param  array<string, mixed>  $field
     * @return array<string, string>
     */
    public function matrixRowOptionsForField(array $field): array
    {
        $opts = (array) ($field['options'] ?? []);
        $rows = [];

        foreach ((array) ($opts['rows'] ?? []) as $row) {
            $key = (string) ($row['key'] ?? '');
            if ($key !== '') {
                $rows[$key] = (string) ($row['label'] ?? $key);
            }
        }

        return $rows;
    }

    /**
     * Validasi dan normalisasi spesifikasi filter jawaban mentah dari UI/API internal.
     * Mengembalikan null jika filter tidak lengkap atau tidak valid.
     *
     * @param  array<string, mixed>|null  $raw
     * @return array{
     *     field_key: string,
     *     field_label: string,
     *     field_type: string,
     *     row_key: ?string,
     *     row_label: ?string,
     *     operator: string,
     *     operator_label: string,
     *     value: ?string,
     *     value_label: ?string
     * }|null
     */
    public function normalize(DynamicForm $form, ?array $raw, ?int $versionId = null): ?array
    {
        if (! is_array($raw)) {
            return null;
        }

        $fieldKey = trim((string) ($raw['field_key'] ?? ''));
        if ($fieldKey === '') {
            return null;
        }

        $fields = $this->filterableFieldsForForm($form, $versionId);
        if (! isset($fields[$fieldKey])) {
            return null;
        }

        $field = $fields[$fieldKey];
        /** @var DynamicFormFieldType $type */
        $type = $field['type_enum'];

        $allowedOperators = $this->operatorsForType($type);
        $rawOperator = trim((string) ($raw['operator'] ?? ''));
        $operator = array_key_exists($rawOperator, $allowedOperators)
            ? $rawOperator
            : $this->defaultOperatorForType($type);

        $rowKey = null;
        $rowLabel = null;
        if ($type === DynamicFormFieldType::MatrixGrid) {
            $candidateRow = trim((string) ($raw['row_key'] ?? ''));
            if ($candidateRow !== '' && $candidateRow !== self::ALL_MATRIX_ROWS) {
                $rowOptions = $this->matrixRowOptionsForField($field);
                $rowKey = $candidateRow;
                $rowLabel = $rowOptions[$candidateRow] ?? $candidateRow;
            }
        }

        if ($type === DynamicFormFieldType::FileUpload) {
            return [
                'field_key' => $fieldKey,
                'field_label' => trim((string) ($field['label'] ?? $fieldKey)),
                'field_type' => $type->value,
                'row_key' => null,
                'row_label' => null,
                'operator' => $operator,
                'operator_label' => $allowedOperators[$operator],
                'value' => null,
                'value_label' => null,
            ];
        }

        $rawValue = $raw['value'] ?? null;
        $value = is_scalar($rawValue) ? trim((string) $rawValue) : '';
        if ($value === '') {
            return null;
        }

        if (in_array($type, [DynamicFormFieldType::LinearScale, DynamicFormFieldType::Rating], true) && ! is_numeric($value)) {
            return null;
        }

        $valueLabel = $value;
        $choiceMap = $this->choiceOptionsForField($field);
        if ($choiceMap !== [] && isset($choiceMap[$value])) {
            $valueLabel = $choiceMap[$value];
        }

        return [
            'field_key' => $fieldKey,
            'field_label' => trim((string) ($field['label'] ?? $fieldKey)),
            'field_type' => $type->value,
            'row_key' => $rowKey,
            'row_label' => $rowLabel,
            'operator' => $operator,
            'operator_label' => $allowedOperators[$operator],
            'value' => $value,
            'value_label' => $valueLabel,
        ];
    }

    /**
     * Terapkan filter jawaban tervalidasi pada query DynamicFormSubmission (SQLite & PostgreSQL 15).
     *
     * @param  Builder<DynamicFormSubmission>  $query
     * @param  array{
     *     field_key: string,
     *     field_type: string,
     *     row_key: ?string,
     *     operator: string,
     *     value: ?string
     * }  $normalized
     * @return Builder<DynamicFormSubmission>
     */
    public function applyToSubmissionsQuery(Builder $query, DynamicForm $form, array $normalized): Builder
    {
        $fieldKey = $normalized['field_key'];
        $type = DynamicFormFieldType::tryFrom($normalized['field_type']) ?? DynamicFormFieldType::ShortText;
        $operator = $normalized['operator'];
        $value = $normalized['value'];
        $rowKey = $normalized['row_key'];

        if ($type === DynamicFormFieldType::FileUpload) {
            $constraint = static function (Builder $answerQuery) use ($form, $fieldKey): void {
                $answerQuery
                    ->where('dynamic_form_id', $form->id)
                    ->where('field_key', $fieldKey)
                    ->where('value_number', '>', 0);
            };

            return $operator === self::OP_NO_FILES
                ? $query->whereDoesntHave('indexedAnswers', $constraint)
                : $query->whereHas('indexedAnswers', $constraint);
        }

        if ($value === null || $value === '') {
            return $query;
        }

        return $query->whereHas('indexedAnswers', function (Builder $answerQuery) use ($form, $fieldKey, $type, $operator, $value, $rowKey): void {
            $answerQuery
                ->where('dynamic_form_id', $form->id)
                ->where('field_key', $fieldKey);

            match ($type) {
                DynamicFormFieldType::Radio, DynamicFormFieldType::Dropdown => $answerQuery->where('value_text', $value),

                DynamicFormFieldType::Checkbox => $answerQuery->where(static function (Builder $nested) use ($value): void {
                    $nested
                        ->whereJsonContains('value_json->selected', $value)
                        ->orWhereJsonContains('value_json', $value);
                }),

                DynamicFormFieldType::MatrixGrid => $answerQuery
                    ->when($rowKey !== null, static fn (Builder $q): Builder => $q->where('row_key', $rowKey))
                    ->where(static function (Builder $nested) use ($value): void {
                        $nested
                            ->where('value_text', $value)
                            ->orWhereJsonContains('value_json', $value);
                    }),

                DynamicFormFieldType::LinearScale, DynamicFormFieldType::Rating => $answerQuery
                    ->whereNotNull('value_number')
                    ->where(
                        'value_number',
                        match ($operator) {
                            self::OP_GTE => '>=',
                            self::OP_LTE => '<=',
                            default => '=',
                        },
                        (float) $value,
                    ),

                DynamicFormFieldType::Date, DynamicFormFieldType::Time => $answerQuery
                    ->whereNotNull('value_text')
                    ->where('value_text', '!=', '')
                    ->where(
                        'value_text',
                        match ($operator) {
                            self::OP_GTE => '>=',
                            self::OP_LTE => '<=',
                            default => '=',
                        },
                        $value,
                    ),

                default => $this->applyTextCondition($answerQuery, $operator, $value),
            };
        });
    }

    /**
     * Format ringkas indikator chip filter untuk UI tabel dan halaman analitik.
     *
     * @param  array{
     *     field_label: string,
     *     row_label: ?string,
     *     operator_label: string,
     *     value_label: ?string
     * }  $normalized
     */
    public function formatIndicatorLabel(array $normalized): string
    {
        $subject = $normalized['field_label'];
        if (filled($normalized['row_label'] ?? null)) {
            $subject .= ' ['.$normalized['row_label'].']';
        }

        if ($normalized['value_label'] === null) {
            return __('Jawaban: :field (:operator)', [
                'field' => $subject,
                'operator' => $normalized['operator_label'],
            ]);
        }

        return __('Jawaban: :field :operator ":value"', [
            'field' => $subject,
            'operator' => $normalized['operator_label'],
            'value' => $normalized['value_label'],
        ]);
    }

    /**
     * Metadata non-PII untuk AuditLog: HANYA mencatat identitas field & operator,
     * tidak pernah menyalin teks jawaban mentah responden.
     *
     * @param  array{
     *     field_key: string,
     *     field_type: string,
     *     row_key: ?string,
     *     operator: string
     * }|null  $normalized
     * @return array<string, mixed>
     */
    public function safeAuditMetadata(?array $normalized): array
    {
        if ($normalized === null) {
            return [];
        }

        return array_filter([
            'has_answer_filter' => true,
            'answer_field_key' => $normalized['field_key'],
            'answer_field_type' => $normalized['field_type'],
            'answer_operator' => $normalized['operator'],
            'answer_row_key' => $normalized['row_key'] ?? null,
        ], static fn ($v): bool => $v !== null);
    }

    /**
     * @param  Builder<DynamicFormSubmissionAnswer>  $answerQuery
     */
    private function applyTextCondition(Builder $answerQuery, string $operator, string $value): void
    {
        if ($operator === self::OP_EQUALS) {
            $answerQuery
                ->whereNotNull('value_text')
                ->whereRaw('LOWER(value_text) = LOWER(?)', [$value]);

            return;
        }

        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
        $answerQuery
            ->whereNotNull('value_text')
            ->whereRaw("LOWER(value_text) LIKE LOWER(?) ESCAPE '\\'", ['%'.$escaped.'%']);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function collectFieldCatalog(DynamicForm $form, ?int $versionId = null): array
    {
        if ($versionId !== null) {
            $version = DynamicFormVersion::where('dynamic_form_id', $form->id)
                ->where('id', $versionId)
                ->first();

            if (! $version) {
                return [];
            }

            $snapshot = is_array($version->schema_snapshot) && ! empty($version->schema_snapshot['sections'])
                ? $version->schema_snapshot
                : $this->versionService->buildSchemaSnapshot($version);

            return $this->flattenSnapshotFields($snapshot, false);
        }

        $versions = DynamicFormVersion::where('dynamic_form_id', $form->id)
            ->orderBy('version_number')
            ->get();

        if ($versions->isEmpty()) {
            return [];
        }

        $merged = [];
        $latestVersionId = $form->published_version_id ?? $versions->last()->id;
        $latestKeys = [];

        foreach ($versions as $version) {
            $snapshot = is_array($version->schema_snapshot) && ! empty($version->schema_snapshot['sections'])
                ? $version->schema_snapshot
                : $this->versionService->buildSchemaSnapshot($version);
            $fields = $this->flattenSnapshotFields($snapshot, false);

            foreach ($fields as $field) {
                $key = (string) $field['field_key'];
                if ($version->id === $latestVersionId) {
                    $latestKeys[$key] = true;
                }
                $merged[$key] = $field;
            }
        }

        foreach ($merged as $key => &$field) {
            $field['is_legacy'] = ! isset($latestKeys[$key]);
        }
        unset($field);

        return array_values($merged);
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return list<array<string, mixed>>
     */
    private function flattenSnapshotFields(array $snapshot, bool $isLegacy): array
    {
        $fields = [];
        $sections = array_values((array) ($snapshot['sections'] ?? []));
        usort($sections, static fn (array $a, array $b): int => ((int) ($a['sort_order'] ?? 0)) <=> ((int) ($b['sort_order'] ?? 0)));

        foreach ($sections as $section) {
            $sectionFields = array_values((array) ($section['fields'] ?? []));
            usort($sectionFields, static fn (array $a, array $b): int => ((int) ($a['sort_order'] ?? 0)) <=> ((int) ($b['sort_order'] ?? 0)));

            foreach ($sectionFields as $field) {
                $field['section_title'] = (string) ($section['title'] ?? '');
                $field['is_legacy'] = $isLegacy;
                $fields[] = $field;
            }
        }

        return $fields;
    }
}
