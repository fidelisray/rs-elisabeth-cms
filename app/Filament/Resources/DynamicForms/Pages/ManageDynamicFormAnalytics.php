<?php

namespace App\Filament\Resources\DynamicForms\Pages;

use App\Enums\DynamicFormFieldType;
use App\Exceptions\ExportAbortedException;
use App\Filament\Resources\DynamicForms\DynamicFormResource;
use App\Models\DynamicForm;
use App\Models\DynamicFormSubmission;
use App\Models\User;
use App\Services\DynamicForm\DynamicFormAnalyticsService;
use App\Services\DynamicForm\DynamicFormAnswerFilterService;
use App\Services\DynamicForm\DynamicFormExportService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ManageDynamicFormAnalytics extends Page
{
    use InteractsWithRecord;

    protected static string $resource = DynamicFormResource::class;

    protected string $view = 'filament.resources.dynamic-forms.pages.analytics';

    public string $versionFilter = 'all';

    public ?string $dateFrom = null;

    public ?string $dateTo = null;

    public string $answerFieldKey = '';

    public string $answerRowKey = DynamicFormAnswerFilterService::ALL_MATRIX_ROWS;

    public string $answerOperator = '';

    public string $answerValue = '';

    public ?string $errorMessage = null;

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        $this->mountCanAuthorizeAccess();
        Gate::authorize('view', $this->getDynamicForm());
    }

    public function getTitle(): string
    {
        return __('Ringkasan & Analitik: :title', ['title' => $this->getDynamicForm()->title]);
    }

    public function getDynamicForm(): DynamicForm
    {
        /** @var DynamicForm $form */
        $form = $this->getRecord();

        return $form;
    }

    public function updatedVersionFilter(): void
    {
        $this->clearAnswerFilter();
    }

    public function updatedAnswerFieldKey(string $value): void
    {
        $this->answerRowKey = DynamicFormAnswerFilterService::ALL_MATRIX_ROWS;
        $this->answerValue = '';

        if ($value === '') {
            $this->answerOperator = '';

            return;
        }

        $service = app(DynamicFormAnswerFilterService::class);
        $fields = $service->filterableFieldsForForm($this->getDynamicForm(), $this->resolvedVersionId());
        $field = $fields[$value] ?? null;

        if ($field !== null) {
            /** @var DynamicFormFieldType $type */
            $type = $field['type_enum'];
            $this->answerOperator = $service->defaultOperatorForType($type);
        } else {
            $this->answerOperator = '';
        }
    }

    public function clearAnswerFilter(): void
    {
        $this->answerFieldKey = '';
        $this->answerRowKey = DynamicFormAnswerFilterService::ALL_MATRIX_ROWS;
        $this->answerOperator = '';
        $this->answerValue = '';
    }

    public function resetFilters(): void
    {
        $this->versionFilter = 'all';
        $this->dateFrom = null;
        $this->dateTo = null;
        $this->clearAnswerFilter();
        $this->errorMessage = null;
    }

    public function exportCsv(): ?StreamedResponse
    {
        $this->authorizeExport();

        try {
            /** @var ?User $actor */
            $actor = Auth::user();

            return app(DynamicFormExportService::class)->streamCsv(
                $this->getDynamicForm(),
                $this->activeFilters(),
                $actor,
            );
        } catch (ExportAbortedException $e) {
            Notification::make()->warning()->title($e->title)->body($e->getMessage())->send();

            return null;
        } catch (Throwable $exception) {
            report($exception);
            $this->errorMessage = __('Ekspor CSV gagal karena filter tanggal tidak valid atau data gagal dibaca.');
            Notification::make()->danger()->title(__('Ekspor CSV gagal'))->body($this->errorMessage)->send();

            return null;
        }
    }

    public function exportXlsx(): ?BinaryFileResponse
    {
        $this->authorizeExport();

        try {
            /** @var ?User $actor */
            $actor = Auth::user();

            return app(DynamicFormExportService::class)->streamXlsx(
                $this->getDynamicForm(),
                $this->activeFilters(),
                $actor,
            );
        } catch (ExportAbortedException $e) {
            Notification::make()->warning()->title($e->title)->body($e->getMessage())->send();

            return null;
        } catch (Throwable $exception) {
            report($exception);
            $this->errorMessage = __('Ekspor Excel gagal karena filter tanggal tidak valid atau data gagal dibaca.');
            Notification::make()->danger()->title(__('Ekspor Excel gagal'))->body($this->errorMessage)->send();

            return null;
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportCsv')
                ->label(__('Ekspor CSV'))
                ->icon(Heroicon::OutlinedDocumentArrowDown)
                ->visible(fn (): bool => $this->canExport())
                ->authorize(fn (): bool => $this->canExport())
                ->action(fn () => $this->exportCsv()),

            Action::make('exportXlsx')
                ->label(__('Ekspor Excel (.xlsx)'))
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('primary')
                ->visible(fn (): bool => $this->canExport())
                ->authorize(fn (): bool => $this->canExport())
                ->action(fn () => $this->exportXlsx()),

            Action::make('editForm')
                ->label(__('Sunting Form'))
                ->icon(Heroicon::OutlinedClipboardDocumentList)
                ->url(fn (): string => DynamicFormResource::getUrl('edit', ['record' => $this->getDynamicForm()]))
                ->visible(fn (): bool => Gate::allows('update', $this->getDynamicForm())),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $form = $this->getDynamicForm();
        $versionId = $this->resolvedVersionId();
        $answerFilterService = app(DynamicFormAnswerFilterService::class);
        $filterableFields = $answerFilterService->filterableFieldsForForm($form, $versionId);
        $selectedField = $this->answerFieldKey !== '' ? ($filterableFields[$this->answerFieldKey] ?? null) : null;
        /** @var ?DynamicFormFieldType $selectedFieldType */
        $selectedFieldType = $selectedField['type_enum'] ?? null;

        $analytics = ['summary' => [], 'questions' => [], 'filters' => []];
        $this->errorMessage = null;

        try {
            $analytics = app(DynamicFormAnalyticsService::class)->summarize($form, $this->activeFilters());
        } catch (Throwable $exception) {
            report($exception);
            $this->errorMessage = __('Data analitik gagal dimuat. Periksa rentang tanggal atau coba muat ulang halaman.');
        }

        $activeAnswerFilter = is_array($analytics['filters']['answer_filter'] ?? null)
            ? $analytics['filters']['answer_filter']
            : null;

        $versions = $form->versions()->orderByDesc('version_number')->get();

        return [
            'formRecord' => $form,
            'analytics' => $analytics,
            'versions' => $versions,
            'answerFieldOptions' => $answerFilterService->fieldSelectOptions($form, $versionId),
            'selectedAnswerFieldType' => $selectedFieldType?->value,
            'answerOperatorOptions' => $selectedFieldType ? $answerFilterService->operatorsForType($selectedFieldType) : [],
            'answerChoiceOptions' => $selectedField ? $answerFilterService->choiceOptionsForField($selectedField) : [],
            'answerMatrixRowOptions' => $selectedFieldType === DynamicFormFieldType::MatrixGrid
                ? $answerFilterService->matrixRowOptionsForField($selectedField)
                : [],
            'activeAnswerFilterLabel' => $activeAnswerFilter ? $answerFilterService->formatIndicatorLabel($activeAnswerFilter) : null,
            'hasActiveFilters' => $this->versionFilter !== 'all'
                || filled($this->dateFrom)
                || filled($this->dateTo)
                || $activeAnswerFilter !== null,
            'canViewSubmissions' => Gate::allows('viewAny', DynamicFormSubmission::class),
        ];
    }

    /**
     * @return array{version_id: int|string, date_from: ?string, date_to: ?string, answer_filter: ?array<string, mixed>}
     */
    private function activeFilters(): array
    {
        $answerFilter = null;
        if ($this->answerFieldKey !== '') {
            $answerFilter = [
                'field_key' => $this->answerFieldKey,
                'row_key' => $this->answerRowKey,
                'operator' => $this->answerOperator,
                'value' => $this->answerValue,
            ];
        }

        return [
            'version_id' => $this->versionFilter,
            'date_from' => $this->dateFrom,
            'date_to' => $this->dateTo,
            'answer_filter' => $answerFilter,
        ];
    }

    private function resolvedVersionId(): ?int
    {
        return is_numeric($this->versionFilter) ? (int) $this->versionFilter : null;
    }

    private function canExport(): bool
    {
        return Gate::allows('view', $this->getDynamicForm())
            && Gate::allows('export', DynamicFormSubmission::class);
    }

    private function authorizeExport(): void
    {
        Gate::authorize('view', $this->getDynamicForm());
        Gate::authorize('export', DynamicFormSubmission::class);
    }
}
