<?php

namespace App\Services\DynamicForm;

use App\Enums\DynamicFormFieldType;
use App\Enums\DynamicFormMode;
use App\Enums\FeedbackTicketStatus;
use App\Http\Controllers\Admin\DownloadDynamicFormUploadController;
use App\Models\DynamicForm;
use App\Models\DynamicFormSubmission;
use App\Models\DynamicFormVersion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DynamicFormAnalyticsService
{
    private const RECENT_SAMPLES_LIMIT = 15;

    private const OTHER_SAMPLES_LIMIT = 5;

    public function __construct(
        private readonly DynamicFormVersionService $versionService,
        private readonly ?DynamicFormAnswerFilterService $answerFilterService = null,
    ) {}

    /**
     * Hasilkan ringkasan metrik dan analitik per pertanyaan berdasarkan filter aktif
     * menggunakan satu lintasan streaming cursor agar memori tetap konstan pada volume tinggi.
     *
     * @param  array{version_id?: int|string|null, date_from?: ?string, date_to?: ?string, answer_filter?: array<string, mixed>|null}  $filters
     * @return array<string, mixed>
     */
    public function summarize(DynamicForm $form, array $filters = []): array
    {
        $versionId = isset($filters['version_id']) && is_numeric($filters['version_id'])
            ? (int) $filters['version_id']
            : null;
        $dateFrom = filled($filters['date_from'] ?? null) ? (string) $filters['date_from'] : null;
        $dateTo = filled($filters['date_to'] ?? null) ? (string) $filters['date_to'] : null;
        $rawAnswerFilter = is_array($filters['answer_filter'] ?? null) ? $filters['answer_filter'] : null;
        $normalizedAnswerFilter = $this->answerFilterService()->normalize($form, $rawAnswerFilter, $versionId);

        $submissionQuery = $this->filteredSubmissionsQuery($form, $versionId, $dateFrom, $dateTo, $normalizedAnswerFilter);

        $totalSubmissions = (clone $submissionQuery)->count();
        $lastSubmittedRaw = (clone $submissionQuery)->max('submitted_at');
        $lastSubmittedAt = $lastSubmittedRaw ? Carbon::parse($lastSubmittedRaw) : null;

        $statusCounts = [
            FeedbackTicketStatus::Baru->value => 0,
            FeedbackTicketStatus::Diproses->value => 0,
            FeedbackTicketStatus::Selesai->value => 0,
        ];

        if ($form->mode === DynamicFormMode::Feedback) {
            $groupedStatuses = (clone $submissionQuery)
                ->selectRaw('status, count(*) as total')
                ->groupBy('status')
                ->pluck('total', 'status');

            foreach ($statusCounts as $statusKey => $_) {
                $statusCounts[$statusKey] = (int) ($groupedStatuses[$statusKey] ?? 0);
            }
        }

        $fieldCatalog = $this->collectFieldCatalog($form, $versionId);
        $inputFields = array_values(array_filter(
            $fieldCatalog,
            fn (array $f): bool => ($f['type'] ?? '') !== DynamicFormFieldType::InfoBlock->value
        ));

        $fieldTypes = [];
        $accumulators = [];
        $matrixColScoreMaps = [];

        foreach ($inputFields as $field) {
            $fieldKey = (string) $field['field_key'];
            $type = DynamicFormFieldType::tryFrom((string) ($field['type'] ?? 'short_text'))
                ?? DynamicFormFieldType::ShortText;
            $fieldTypes[$fieldKey] = $type;
            $accumulators[$fieldKey] = $this->createFieldAccumulator($type);

            if ($type === DynamicFormFieldType::MatrixGrid) {
                $matrixColScoreMaps[$fieldKey] = $this->extractMatrixColumnScores((array) ($field['options'] ?? []));
            }
        }

        if ($totalSubmissions > 0 && $fieldTypes !== []) {
            $submissionIdSubquery = (clone $submissionQuery)->select('id')->toBase();

            $answerCursor = DB::table('dynamic_form_submission_answers as a')
                ->join('dynamic_form_submissions as s', 's.id', '=', 'a.submission_id')
                ->where('a.dynamic_form_id', $form->id)
                ->whereIn('a.submission_id', $submissionIdSubquery)
                ->whereIn('a.field_key', array_keys($fieldTypes))
                ->select([
                    'a.submission_id',
                    'a.field_key',
                    'a.row_key',
                    'a.value_text',
                    'a.value_number',
                    'a.value_json',
                    's.ticket_number',
                    's.submitted_at',
                ])
                ->orderByDesc('a.submission_id')
                ->orderBy('a.id')
                ->cursor();

            foreach ($answerCursor as $row) {
                $fieldKey = (string) $row->field_key;
                if (! isset($fieldTypes[$fieldKey])) {
                    continue;
                }

                $this->accumulateAnswerRow(
                    $fieldTypes[$fieldKey],
                    $accumulators[$fieldKey],
                    $row,
                    $matrixColScoreMaps[$fieldKey] ?? [],
                );
            }
        }

        $questionSummaries = [];
        $totalAnswerCount = 0;

        foreach ($inputFields as $field) {
            $fieldKey = (string) $field['field_key'];
            $accumulator = $accumulators[$fieldKey];
            $distinctSubmissionCount = (int) $accumulator['answered_count'];
            $totalAnswerCount += $distinctSubmissionCount;

            $questionSummaries[] = $this->finalizeFieldSummary($field, $fieldTypes[$fieldKey], $accumulator, $distinctSubmissionCount);
        }

        $avgFillRate = null;
        if ($totalSubmissions > 0 && count($inputFields) > 0) {
            $avgFillRate = round(($totalAnswerCount / ($totalSubmissions * count($inputFields))) * 100, 1);
        }

        return [
            'filters' => [
                'version_id' => $versionId,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'answer_filter' => $normalizedAnswerFilter,
            ],
            'summary' => [
                'total_submissions' => $totalSubmissions,
                'last_submitted_at' => $lastSubmittedAt,
                'avg_fill_rate' => $avgFillRate,
                'status_counts' => $statusCounts,
                'active_version_number' => $form->publishedVersion?->version_number,
            ],
            'questions' => $questionSummaries,
        ];
    }

    /**
     * Katalog gabungan field berdasarkan field_key lintas versi (atau satu versi spesifik).
     *
     * @return list<array<string, mixed>>
     */
    public function collectFieldCatalog(DynamicForm $form, ?int $versionId = null): array
    {
        if ($versionId !== null) {
            $version = DynamicFormVersion::where('dynamic_form_id', $form->id)
                ->where('id', $versionId)
                ->first();

            if (! $version) {
                return [];
            }

            $snapshot = $this->resolveVersionSnapshot($version);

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
            $snapshot = $this->resolveVersionSnapshot($version);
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
     * @param  array<string, mixed>|null  $answerFilter
     * @return Builder<DynamicFormSubmission>
     */
    public function filteredSubmissionsQuery(
        DynamicForm $form,
        ?int $versionId = null,
        ?string $dateFrom = null,
        ?string $dateTo = null,
        ?array $answerFilter = null,
    ): Builder {
        $query = DynamicFormSubmission::query()
            ->where('dynamic_form_id', $form->id);

        if ($versionId !== null) {
            $query->where('dynamic_form_version_id', $versionId);
        }

        if (filled($dateFrom)) {
            $query->where('submitted_at', '>=', Carbon::parse((string) $dateFrom)->startOfDay());
        }

        if (filled($dateTo)) {
            $query->where('submitted_at', '<=', Carbon::parse((string) $dateTo)->endOfDay());
        }

        if (is_array($answerFilter)) {
            $normalized = isset($answerFilter['field_type'], $answerFilter['operator_label'])
                ? $answerFilter
                : $this->answerFilterService()->normalize($form, $answerFilter, $versionId);

            if ($normalized !== null) {
                $this->answerFilterService()->applyToSubmissionsQuery($query, $form, $normalized);
            }
        }

        return $query;
    }

    private function answerFilterService(): DynamicFormAnswerFilterService
    {
        return $this->answerFilterService ?? app(DynamicFormAnswerFilterService::class);
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveVersionSnapshot(DynamicFormVersion $version): array
    {
        if (is_array($version->schema_snapshot) && ! empty($version->schema_snapshot['sections'])) {
            return $version->schema_snapshot;
        }

        return $this->versionService->buildSchemaSnapshot($version);
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return list<array<string, mixed>>
     */
    private function flattenSnapshotFields(array $snapshot, bool $isLegacy): array
    {
        $fields = [];
        $sections = array_values((array) ($snapshot['sections'] ?? []));
        usort($sections, fn (array $a, array $b): int => ((int) ($a['sort_order'] ?? 0)) <=> ((int) ($b['sort_order'] ?? 0)));

        foreach ($sections as $section) {
            $sectionFields = array_values((array) ($section['fields'] ?? []));
            usort($sectionFields, fn (array $a, array $b): int => ((int) ($a['sort_order'] ?? 0)) <=> ((int) ($b['sort_order'] ?? 0)));

            foreach ($sectionFields as $field) {
                $field['section_title'] = (string) ($section['title'] ?? '');
                $field['is_legacy'] = $isLegacy;
                $fields[] = $field;
            }
        }

        return $fields;
    }

    /**
     * @return array<string, mixed>
     */
    private function createFieldAccumulator(DynamicFormFieldType $type): array
    {
        $base = [
            'answered_count' => 0,
            'last_submission_id' => null,
        ];

        return match ($type) {
            DynamicFormFieldType::Radio, DynamicFormFieldType::Dropdown, DynamicFormFieldType::Checkbox => array_merge($base, [
                'counts' => [],
                'other_samples' => [],
            ]),
            DynamicFormFieldType::LinearScale, DynamicFormFieldType::Rating => array_merge($base, [
                'sum' => 0.0,
                'numeric_count' => 0,
                'bucket_counts' => [],
                'exact_value_counts' => [],
            ]),
            DynamicFormFieldType::MatrixGrid => array_merge($base, [
                'matrix_rows' => [],
            ]),
            DynamicFormFieldType::FileUpload => array_merge($base, [
                'file_rows_seen' => 0,
                'recent_files' => [],
            ]),
            default => array_merge($base, [
                'recent_responses' => [],
            ]),
        };
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, float>
     */
    private function extractMatrixColumnScores(array $options): array
    {
        $colScoreMap = [];

        foreach ((array) ($options['columns'] ?? []) as $col) {
            $colKey = (string) ($col['key'] ?? '');
            if ($colKey !== '' && isset($col['score']) && is_numeric($col['score'])) {
                $colScoreMap[$colKey] = (float) $col['score'];
            }
        }

        return $colScoreMap;
    }

    /**
     * @param  array<string, mixed>  $accumulator
     * @param  array<string, float>  $matrixColScoreMap
     */
    private function accumulateAnswerRow(
        DynamicFormFieldType $type,
        array &$accumulator,
        object $row,
        array $matrixColScoreMap,
    ): void {
        $submissionId = (int) $row->submission_id;

        if ($accumulator['last_submission_id'] !== $submissionId) {
            $accumulator['answered_count']++;
            $accumulator['last_submission_id'] = $submissionId;
        }

        $decodedJson = $this->decodeJsonValue($row->value_json);

        switch ($type) {
            case DynamicFormFieldType::Radio:
            case DynamicFormFieldType::Dropdown:
                $key = (string) ($row->value_text ?? '');
                if ($key === '') {
                    return;
                }

                $accumulator['counts'][$key] = ($accumulator['counts'][$key] ?? 0) + 1;

                if (
                    $key === DynamicFormLogicEvaluator::OTHER_CHOICE_KEY
                    && is_array($decodedJson)
                    && filled($decodedJson['other_text'] ?? null)
                    && count($accumulator['other_samples']) < self::OTHER_SAMPLES_LIMIT
                ) {
                    $accumulator['other_samples'][] = (string) $decodedJson['other_text'];
                }

                return;

            case DynamicFormFieldType::Checkbox:
                $json = is_array($decodedJson) ? $decodedJson : [];
                $selected = (array) ($json['selected'] ?? []);

                foreach ($selected as $key) {
                    $keyStr = (string) $key;
                    $accumulator['counts'][$keyStr] = ($accumulator['counts'][$keyStr] ?? 0) + 1;
                }

                if (
                    in_array(DynamicFormLogicEvaluator::OTHER_CHOICE_KEY, $selected, true)
                    && filled($json['other_text'] ?? null)
                    && count($accumulator['other_samples']) < self::OTHER_SAMPLES_LIMIT
                ) {
                    $accumulator['other_samples'][] = (string) $json['other_text'];
                }

                return;

            case DynamicFormFieldType::LinearScale:
            case DynamicFormFieldType::Rating:
                if ($row->value_number === null) {
                    return;
                }

                $floatVal = (float) $row->value_number;
                $bucket = (int) round($floatVal);
                $canonicalKey = $this->canonicalNumericKey($floatVal);

                $accumulator['sum'] += $floatVal;
                $accumulator['numeric_count']++;
                $accumulator['bucket_counts'][$bucket] = ($accumulator['bucket_counts'][$bucket] ?? 0) + 1;
                $accumulator['exact_value_counts'][$canonicalKey] = ($accumulator['exact_value_counts'][$canonicalKey] ?? 0) + 1;

                return;

            case DynamicFormFieldType::MatrixGrid:
                $rowKey = (string) ($row->row_key ?? '');
                if (! isset($accumulator['matrix_rows'][$rowKey])) {
                    $accumulator['matrix_rows'][$rowKey] = [
                        'answered_count' => 0,
                        'last_submission_id' => null,
                        'col_counts' => [],
                        'score_sum' => 0.0,
                        'score_count' => 0,
                    ];
                }

                $matrixRow = &$accumulator['matrix_rows'][$rowKey];
                if ($matrixRow['last_submission_id'] !== $submissionId) {
                    $matrixRow['answered_count']++;
                    $matrixRow['last_submission_id'] = $submissionId;
                }

                $selectedCols = is_array($decodedJson)
                    ? $decodedJson
                    : (filled($row->value_text) ? [(string) $row->value_text] : []);

                foreach ($selectedCols as $colKey) {
                    $colKeyStr = (string) $colKey;
                    $matrixRow['col_counts'][$colKeyStr] = ($matrixRow['col_counts'][$colKeyStr] ?? 0) + 1;
                    if (isset($matrixColScoreMap[$colKeyStr])) {
                        $matrixRow['score_sum'] += $matrixColScoreMap[$colKeyStr];
                        $matrixRow['score_count']++;
                    }
                }
                unset($matrixRow);

                return;

            case DynamicFormFieldType::FileUpload:
                if ($accumulator['file_rows_seen'] >= self::RECENT_SAMPLES_LIMIT || count($accumulator['recent_files']) >= self::RECENT_SAMPLES_LIMIT) {
                    return;
                }

                $accumulator['file_rows_seen']++;
                $files = is_array($decodedJson) ? $decodedJson : [];
                $submittedAt = $row->submitted_at !== null ? Carbon::parse((string) $row->submitted_at) : null;

                foreach ($files as $file) {
                    if (count($accumulator['recent_files']) >= self::RECENT_SAMPLES_LIMIT) {
                        break;
                    }
                    if (! is_array($file)) {
                        continue;
                    }

                    $mimeType = (string) ($file['mime_type'] ?? '');
                    $accumulator['recent_files'][] = [
                        'submission_id' => $submissionId,
                        'ticket_number' => $row->ticket_number,
                        'submitted_at' => $submittedAt,
                        'upload_id' => $file['upload_id'] ?? null,
                        'original_name' => (string) ($file['original_name'] ?? 'berkas'),
                        'mime_type' => $mimeType,
                        'size_bytes' => (int) ($file['size_bytes'] ?? 0),
                        'can_inline_preview' => DownloadDynamicFormUploadController::supportsInlinePreview($mimeType),
                    ];
                }

                return;

            default:
                if (count($accumulator['recent_responses']) >= self::RECENT_SAMPLES_LIMIT) {
                    return;
                }

                $accumulator['recent_responses'][] = [
                    'submission_id' => $submissionId,
                    'ticket_number' => $row->ticket_number,
                    'submitted_at' => $row->submitted_at !== null ? Carbon::parse((string) $row->submitted_at) : null,
                    'value' => (string) ($row->value_text ?? ''),
                ];

                return;
        }
    }

    /**
     * @param  array<string, mixed>  $field
     * @param  array<string, mixed>  $accumulator
     * @return array<string, mixed>
     */
    private function finalizeFieldSummary(
        array $field,
        DynamicFormFieldType $type,
        array $accumulator,
        int $answeredCount,
    ): array {
        $options = (array) ($field['options'] ?? []);

        $base = [
            'field_key' => (string) $field['field_key'],
            'label' => (string) $field['label'],
            'section_title' => (string) ($field['section_title'] ?? ''),
            'type' => $type->value,
            'type_label' => $type->label(),
            'is_legacy' => (bool) ($field['is_legacy'] ?? false),
            'answered_count' => $answeredCount,
        ];

        return match ($type) {
            DynamicFormFieldType::Radio, DynamicFormFieldType::Dropdown, DynamicFormFieldType::Checkbox => array_merge(
                $base,
                $this->finalizeChoiceSummary($accumulator, $options, $answeredCount)
            ),
            DynamicFormFieldType::LinearScale, DynamicFormFieldType::Rating => array_merge(
                $base,
                $this->finalizeNumericScaleSummary($type, $accumulator, $options, $answeredCount)
            ),
            DynamicFormFieldType::MatrixGrid => array_merge(
                $base,
                $this->finalizeMatrixSummary($accumulator, $options)
            ),
            DynamicFormFieldType::FileUpload => array_merge(
                $base,
                [
                    'chart_kind' => 'files',
                    'recent_files' => $accumulator['recent_files'],
                ]
            ),
            default => array_merge(
                $base,
                [
                    'chart_kind' => 'text_list',
                    'recent_responses' => $accumulator['recent_responses'],
                ]
            ),
        };
    }

    /**
     * @param  array<string, mixed>  $accumulator
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private function finalizeChoiceSummary(array $accumulator, array $options, int $answeredCount): array
    {
        /** @var array<string, int> $counts */
        $counts = (array) ($accumulator['counts'] ?? []);
        $otherTexts = (array) ($accumulator['other_samples'] ?? []);

        $distribution = [];
        $knownKeys = [];

        foreach ((array) ($options['choices'] ?? []) as $choice) {
            $key = (string) ($choice['key'] ?? '');
            $label = (string) ($choice['label'] ?? $key);
            $knownKeys[$key] = true;
            $count = $counts[$key] ?? 0;

            $distribution[] = [
                'key' => $key,
                'label' => $label,
                'count' => $count,
                'percent' => $answeredCount > 0 ? round(($count / $answeredCount) * 100, 1) : 0.0,
            ];
        }

        if (! empty($options['allow_other']) || isset($counts[DynamicFormLogicEvaluator::OTHER_CHOICE_KEY])) {
            $otherCount = $counts[DynamicFormLogicEvaluator::OTHER_CHOICE_KEY] ?? 0;
            $knownKeys[DynamicFormLogicEvaluator::OTHER_CHOICE_KEY] = true;
            $distribution[] = [
                'key' => DynamicFormLogicEvaluator::OTHER_CHOICE_KEY,
                'label' => (string) ($options['other_label'] ?? 'Lainnya'),
                'count' => $otherCount,
                'percent' => $answeredCount > 0 ? round(($otherCount / $answeredCount) * 100, 1) : 0.0,
            ];
        }

        foreach ($counts as $key => $count) {
            if (! isset($knownKeys[$key])) {
                $distribution[] = [
                    'key' => $key,
                    'label' => "{$key} (Opsi versi lama)",
                    'count' => $count,
                    'percent' => $answeredCount > 0 ? round(($count / $answeredCount) * 100, 1) : 0.0,
                ];
            }
        }

        return [
            'chart_kind' => 'choice_distribution',
            'distribution' => $distribution,
            'other_samples' => $otherTexts,
        ];
    }

    /**
     * @param  array<string, mixed>  $accumulator
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private function finalizeNumericScaleSummary(
        DynamicFormFieldType $type,
        array $accumulator,
        array $options,
        int $answeredCount,
    ): array {
        $min = $type === DynamicFormFieldType::Rating ? 1 : (int) ($options['min_value'] ?? 1);
        $max = $type === DynamicFormFieldType::Rating
            ? (int) ($options['max_stars'] ?? 5)
            : (int) ($options['max_value'] ?? 5);

        $bucketCounts = [];
        for ($i = $min; $i <= $max; $i++) {
            $bucketCounts[$i] = 0;
        }

        foreach ((array) ($accumulator['bucket_counts'] ?? []) as $score => $scoreCount) {
            $bucketCounts[(int) $score] = ($bucketCounts[(int) $score] ?? 0) + (int) $scoreCount;
        }

        $count = (int) ($accumulator['numeric_count'] ?? 0);
        $average = $count > 0 ? round(((float) $accumulator['sum']) / $count, 2) : null;
        $median = $this->calculateMedianFromFrequencyMap(
            (array) ($accumulator['exact_value_counts'] ?? []),
            $count,
        );

        ksort($bucketCounts);
        $distribution = [];
        foreach ($bucketCounts as $score => $scoreCount) {
            $distribution[] = [
                'key' => (string) $score,
                'label' => (string) $score,
                'count' => $scoreCount,
                'percent' => $answeredCount > 0 ? round(($scoreCount / $answeredCount) * 100, 1) : 0.0,
            ];
        }

        return [
            'chart_kind' => 'numeric_scale',
            'average' => $average,
            'median' => $median,
            'min_value' => $min,
            'max_value' => $max,
            'min_label' => $options['min_label'] ?? null,
            'max_label' => $options['max_label'] ?? null,
            'distribution' => $distribution,
        ];
    }

    /**
     * @param  array<string, int>  $frequencyMap
     */
    private function calculateMedianFromFrequencyMap(array $frequencyMap, int $totalCount): ?float
    {
        if ($totalCount <= 0 || $frequencyMap === []) {
            return null;
        }

        uksort($frequencyMap, static fn (string $a, string $b): int => ((float) $a) <=> ((float) $b));

        $mid = intdiv($totalCount, 2);
        $isEven = ($totalCount % 2) === 0;
        $targetLow = $isEven ? $mid : ($mid + 1);
        $targetHigh = $mid + 1;

        $cumulative = 0;
        $lowerVal = null;
        $upperVal = null;

        foreach ($frequencyMap as $numKey => $freq) {
            $cumulative += (int) $freq;
            $val = (float) $numKey;

            if ($lowerVal === null && $cumulative >= $targetLow) {
                $lowerVal = $val;
            }
            if ($upperVal === null && $cumulative >= $targetHigh) {
                $upperVal = $val;
                break;
            }
        }

        if ($lowerVal === null || $upperVal === null) {
            return null;
        }

        return $isEven
            ? round(($lowerVal + $upperVal) / 2, 2)
            : round($upperVal, 2);
    }

    /**
     * @param  array<string, mixed>  $accumulator
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private function finalizeMatrixSummary(array $accumulator, array $options): array
    {
        $matrixRows = (array) ($options['rows'] ?? []);
        $matrixCols = (array) ($options['columns'] ?? []);
        $accumulatedRows = (array) ($accumulator['matrix_rows'] ?? []);

        $rowSummaries = [];
        $knownRowKeys = [];

        foreach ($matrixRows as $matrixRow) {
            $rowKey = (string) ($matrixRow['key'] ?? '');
            $knownRowKeys[$rowKey] = true;
            $rowLabel = (string) ($matrixRow['label'] ?? $rowKey);
            $rowState = $accumulatedRows[$rowKey] ?? null;
            $rowSummaries[] = $this->finalizeMatrixRow($rowKey, $rowLabel, $rowState, $matrixCols);
        }

        foreach ($accumulatedRows as $legacyRowKey => $rowState) {
            $legacyKey = (string) $legacyRowKey;
            if ($legacyKey === '' || isset($knownRowKeys[$legacyKey])) {
                continue;
            }
            $rowSummaries[] = $this->finalizeMatrixRow($legacyKey, "{$legacyKey} (Baris versi lama)", $rowState, $matrixCols);
        }

        return [
            'chart_kind' => 'matrix',
            'columns' => array_map(fn ($col): array => [
                'key' => (string) ($col['key'] ?? ''),
                'label' => (string) ($col['label'] ?? ''),
                'score' => $col['score'] ?? null,
            ], $matrixCols),
            'rows' => $rowSummaries,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $rowState
     * @param  array<int, array<string, mixed>>  $matrixCols
     * @return array<string, mixed>
     */
    private function finalizeMatrixRow(string $rowKey, string $rowLabel, ?array $rowState, array $matrixCols): array
    {
        $rowRespondentCount = (int) ($rowState['answered_count'] ?? 0);
        $colCounts = (array) ($rowState['col_counts'] ?? []);
        $scoreCount = (int) ($rowState['score_count'] ?? 0);
        $scoreSum = (float) ($rowState['score_sum'] ?? 0.0);

        $cells = [];
        foreach ($matrixCols as $col) {
            $colKey = (string) ($col['key'] ?? '');
            $count = (int) ($colCounts[$colKey] ?? 0);
            $cells[] = [
                'col_key' => $colKey,
                'count' => $count,
                'percent' => $rowRespondentCount > 0 ? round(($count / $rowRespondentCount) * 100, 1) : 0.0,
            ];
        }

        return [
            'row_key' => $rowKey,
            'row_label' => $rowLabel,
            'answered_count' => $rowRespondentCount,
            'avg_score' => $scoreCount > 0 ? round($scoreSum / $scoreCount, 2) : null,
            'cells' => $cells,
        ];
    }

    private function decodeJsonValue(mixed $value): mixed
    {
        if (is_array($value)) {
            return $value;
        }

        if (! is_string($value) || $value === '') {
            return null;
        }

        return json_decode($value, true);
    }

    private function canonicalNumericKey(float $value): string
    {
        return rtrim(rtrim(sprintf('%.4F', $value), '0'), '.');
    }
}
