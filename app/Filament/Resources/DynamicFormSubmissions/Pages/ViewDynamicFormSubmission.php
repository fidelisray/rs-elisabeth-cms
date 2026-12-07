<?php

declare(strict_types=1);

namespace App\Filament\Resources\DynamicFormSubmissions\Pages;

use App\Enums\DynamicFormFieldType;
use App\Enums\DynamicFormMode;
use App\Filament\Resources\DynamicForms\DynamicFormResource;
use App\Filament\Resources\DynamicFormSubmissions\DynamicFormSubmissionResource;
use App\Filament\Resources\DynamicFormSubmissions\Support\DynamicFormSubmissionPresenter;
use App\Http\Controllers\Admin\DownloadDynamicFormUploadController;
use App\Models\DynamicForm;
use App\Models\DynamicFormSubmission;
use App\Models\DynamicFormUpload;
use App\Services\DynamicForm\DynamicFormLogicEvaluator;
use App\Services\DynamicForm\DynamicFormVersionService;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

class ViewDynamicFormSubmission extends ViewRecord
{
    protected static string $resource = DynamicFormSubmissionResource::class;

    protected string $view = 'filament.resources.dynamic-form-submissions.pages.view-submission';

    protected function resolveRecord(int|string $key): Model
    {
        $record = parent::resolveRecord($key);
        $record->loadMissing(['form', 'version', 'uploads']);

        return $record;
    }

    public function getTitle(): string
    {
        /** @var DynamicFormSubmission $submission */
        $submission = $this->getRecord();

        return filled($submission->form?->title)
            ? (string) $submission->form->title
            : __('Respons #:id', ['id' => $submission->id]);
    }

    /**
     * @return array<int|string, string>
     */
    public function getBreadcrumbs(): array
    {
        /** @var DynamicFormSubmission $submission */
        $submission = $this->getRecord();

        return [
            DynamicFormSubmissionResource::getUrl('index') => DynamicFormSubmissionResource::getPluralModelLabel(),
            __('Respons #:id', ['id' => $submission->id]),
            __('Lihat'),
        ];
    }

    public function getHeader(): ?View
    {
        return view('filament.resources.dynamic-form-submissions.components.view-header', [
            'record' => $this->getRecord(),
            'breadcrumbs' => $this->getBreadcrumbs(),
            'actions' => $this->getCachedHeaderActions(),
        ]);
    }

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('viewForm')
                ->label(__('Lihat Formulir'))
                ->icon(Heroicon::OutlinedDocumentText)
                ->color('primary')
                ->outlined()
                ->extraAttributes(['class' => 'rse-lead-wa-btn'])
                ->visible(function (): bool {
                    $form = $this->resolveActiveForm();

                    return $form !== null && Gate::allows('view', $form);
                })
                ->url(fn (): ?string => ($form = $this->resolveActiveForm()) !== null
                    ? DynamicFormResource::getUrl('view', ['record' => $form])
                    : null),

            Action::make('analytics')
                ->label(__('Ringkasan & Analitik'))
                ->icon(Heroicon::OutlinedChartBar)
                ->color('primary')
                ->extraAttributes(['class' => 'rse-lead-pipeline-btn'])
                ->visible(function (): bool {
                    $form = $this->resolveActiveForm();

                    return $form !== null && Gate::allows('view', $form);
                })
                ->url(fn (): ?string => ($form = $this->resolveActiveForm()) !== null
                    ? DynamicFormResource::getUrl('analytics', ['record' => $form])
                    : null),
        ];
    }

    private function resolveActiveForm(): ?DynamicForm
    {
        /** @var DynamicFormSubmission $submission */
        $submission = $this->getRecord();
        $form = $submission->form;

        if (! $form instanceof DynamicForm || $form->trashed()) {
            return null;
        }

        return $form;
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        /** @var DynamicFormSubmission $submission */
        $submission = $this->getRecord();
        $submission->loadMissing(['form', 'version', 'uploads']);

        $version = $submission->version;
        $snapshot = $version && is_array($version->schema_snapshot) && ! empty($version->schema_snapshot['sections'])
            ? $version->schema_snapshot
            : ($version ? app(DynamicFormVersionService::class)->buildSchemaSnapshot($version) : ['sections' => []]);

        $answers = (array) ($submission->answers ?? []);
        $uploadsById = $submission->uploads->keyBy('id');
        $uploadsByToken = $submission->uploads->keyBy('token');
        $canDownload = Gate::allows('downloadAttachment', $submission);

        $renderedSections = [];
        $renderedKeys = [];

        foreach ((array) ($snapshot['sections'] ?? []) as $section) {
            $sectionItems = [];
            foreach ((array) ($section['fields'] ?? []) as $field) {
                $fieldKey = (string) ($field['field_key'] ?? '');
                $type = DynamicFormFieldType::tryFrom((string) ($field['type'] ?? ''));
                if (! $type || ! $type->isInput()) {
                    continue;
                }
                $renderedKeys[$fieldKey] = true;
                $rawValue = $answers[$fieldKey] ?? null;

                $sectionItems[] = $this->formatFieldDisplay(
                    $field,
                    $type,
                    $rawValue,
                    $uploadsById,
                    $uploadsByToken,
                    $canDownload
                );
            }

            if ($sectionItems !== []) {
                $answeredInSection = count(array_filter(
                    $sectionItems,
                    static fn (array $item): bool => ! empty($item['is_answered']),
                ));

                $renderedSections[] = [
                    'title' => (string) ($section['title'] ?? __('Bagian')),
                    'answered_count' => $answeredInSection,
                    'total_count' => count($sectionItems),
                    'items' => $sectionItems,
                ];
            }
        }

        // Tangani jawaban jika ada kunci lama yang tidak lagi berada di snapshot.
        $orphanItems = [];
        foreach ($answers as $fieldKey => $rawValue) {
            if (isset($renderedKeys[$fieldKey])) {
                continue;
            }
            $orphanItems[] = [
                'label' => (string) $fieldKey,
                'field_key' => (string) $fieldKey,
                'type' => 'raw',
                'type_label' => __('Kunci Arsip'),
                'is_answered' => true,
                'display_text' => is_scalar($rawValue) ? (string) $rawValue : json_encode($rawValue, JSON_UNESCAPED_UNICODE),
            ];
        }

        return [
            'submission' => $submission,
            'isFeedback' => $submission->form?->mode === DynamicFormMode::Feedback,
            'renderedSections' => $renderedSections,
            'orphanItems' => $orphanItems,
            'canDownload' => $canDownload,
            'summary' => DynamicFormSubmissionPresenter::completionSummary($renderedSections, $orphanItems),
            'submittedAtFormatted' => DynamicFormSubmissionPresenter::formatDateTime($submission->submitted_at ?? $submission->created_at) ?? '-',
        ];
    }

    /**
     * @param  array<string, mixed>  $field
     * @param  Collection<int, DynamicFormUpload>  $uploadsById
     * @param  Collection<string, DynamicFormUpload>  $uploadsByToken
     * @return array<string, mixed>
     */
    private function formatFieldDisplay(
        array $field,
        DynamicFormFieldType $type,
        mixed $rawValue,
        $uploadsById,
        $uploadsByToken,
        bool $canDownload,
    ): array {
        $options = (array) ($field['options'] ?? []);
        $base = [
            'label' => (string) ($field['label'] ?? $field['field_key']),
            'field_key' => (string) $field['field_key'],
            'type' => $type->value,
            'type_label' => $type->label(),
            'is_answered' => $rawValue !== null && $rawValue !== '' && $rawValue !== [],
            'is_long_text' => $type === DynamicFormFieldType::LongText,
            'is_choice_single' => false,
            'rating_meta' => null,
        ];

        if (! $base['is_answered']) {
            return array_merge($base, ['display_text' => __('Tidak dijawab (kosong / tersembunyi).')]);
        }

        if ($type === DynamicFormFieldType::Radio) {
            $choiceMap = collect((array) ($options['choices'] ?? []))
                ->mapWithKeys(fn ($c): array => [(string) ($c['key'] ?? '') => (string) ($c['label'] ?? '')])
                ->all();
            $selected = is_array($rawValue) ? (string) ($rawValue['selected'] ?? '') : (string) $rawValue;
            if ($selected === DynamicFormLogicEvaluator::OTHER_CHOICE_KEY) {
                $otherText = is_array($rawValue) ? trim((string) ($rawValue['other_text'] ?? '')) : '';
                $text = $otherText !== '' ? __('Lainnya: :text', ['text' => $otherText]) : __('Lainnya');
            } else {
                $text = $choiceMap[$selected] ?? $selected;
            }

            return array_merge($base, [
                'display_text' => $text,
                'is_choice_single' => true,
            ]);
        }

        if ($type === DynamicFormFieldType::Dropdown) {
            $choiceMap = collect((array) ($options['choices'] ?? []))
                ->mapWithKeys(fn ($c): array => [(string) ($c['key'] ?? '') => (string) ($c['label'] ?? '')])
                ->all();

            return array_merge($base, [
                'display_text' => $choiceMap[(string) $rawValue] ?? (string) $rawValue,
                'is_choice_single' => true,
            ]);
        }

        if ($type === DynamicFormFieldType::Checkbox && is_array($rawValue)) {
            $choiceMap = collect((array) ($options['choices'] ?? []))
                ->mapWithKeys(fn ($c): array => [(string) ($c['key'] ?? '') => (string) ($c['label'] ?? '')])
                ->all();
            $selected = (array) ($rawValue['selected'] ?? $rawValue);
            $otherText = trim((string) ($rawValue['other_text'] ?? ''));

            $labels = collect($selected)->map(function ($key) use ($choiceMap, $otherText): string {
                $k = (string) $key;
                if ($k === DynamicFormLogicEvaluator::OTHER_CHOICE_KEY) {
                    return $otherText !== '' ? __('Lainnya: :text', ['text' => $otherText]) : __('Lainnya');
                }

                return $choiceMap[$k] ?? $k;
            })->values()->all();

            return $labels !== []
                ? array_merge($base, ['display_list' => $labels])
                : array_merge($base, ['display_text' => __('Tidak dijawab (kosong / tersembunyi).'), 'is_answered' => false]);
        }

        if ($type === DynamicFormFieldType::MatrixGrid && is_array($rawValue)) {
            $colMap = collect((array) ($options['columns'] ?? []))
                ->mapWithKeys(fn ($c): array => [(string) ($c['key'] ?? '') => (string) ($c['label'] ?? '')])
                ->all();

            $rows = [];
            foreach ((array) ($options['rows'] ?? []) as $mRow) {
                $rowKey = (string) ($mRow['key'] ?? '');
                $cellVal = $rawValue[$rowKey] ?? null;
                $formattedCell = '-';
                if (is_array($cellVal)) {
                    $formattedCell = collect($cellVal)->map(fn ($k) => $colMap[(string) $k] ?? (string) $k)->implode(', ');
                } elseif ($cellVal !== null && $cellVal !== '') {
                    $formattedCell = $colMap[(string) $cellVal] ?? (string) $cellVal;
                }

                $rows[] = [
                    'row_label' => (string) ($mRow['label'] ?? $rowKey),
                    'answer_label' => $formattedCell,
                ];
            }

            return array_merge($base, ['matrix_rows' => $rows]);
        }

        if ($type === DynamicFormFieldType::FileUpload && is_array($rawValue)) {
            $files = [];
            foreach ($rawValue as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $upload = isset($item['upload_id'])
                    ? $uploadsById->get((int) $item['upload_id'])
                    : (isset($item['token']) ? $uploadsByToken->get((string) $item['token']) : null);

                $mimeType = (string) ($item['mime_type'] ?? $upload?->mime_type ?? '');
                $canPreview = $canDownload
                    && $upload
                    && DownloadDynamicFormUploadController::supportsInlinePreview($mimeType);

                $files[] = [
                    'upload_id' => $upload?->id ?? ($item['upload_id'] ?? null),
                    'original_name' => (string) ($item['original_name'] ?? $upload?->original_name ?? 'berkas'),
                    'mime_type' => $mimeType,
                    'size_bytes' => (int) ($item['size_bytes'] ?? $upload?->size_bytes ?? 0),
                    'preview_url' => $canPreview
                        ? route('filament.admin.dynamic-forms.uploads.download', ['upload' => $upload->id, 'inline' => 1])
                        : null,
                    'download_url' => ($canDownload && $upload)
                        ? route('filament.admin.dynamic-forms.uploads.download', ['upload' => $upload->id])
                        : null,
                ];
            }

            return array_merge($base, ['files' => $files]);
        }

        $ratingMeta = DynamicFormSubmissionPresenter::ratingMeta($field, $type, $rawValue);

        return array_merge($base, [
            'rating_meta' => $ratingMeta,
            'display_text' => is_scalar($rawValue) ? (string) $rawValue : json_encode($rawValue, JSON_UNESCAPED_UNICODE),
        ]);
    }
}
