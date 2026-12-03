<?php

namespace App\Filament\Resources\DynamicForms\Pages;

use App\Enums\DynamicFormStatus;
use App\Filament\Resources\DynamicForms\Actions\DynamicFormShareAction;
use App\Filament\Resources\DynamicForms\DynamicFormResource;
use App\Filament\Resources\DynamicForms\Pages\Concerns\InteractsWithDynamicFormWizard;
use App\Filament\Resources\DynamicForms\Schemas\DynamicFormWizardSchema;
use App\Jobs\SendCacheInvalidationWebhookJob;
use App\Livewire\DynamicFormLivePreview;
use App\Models\DynamicForm;
use App\Observers\WebFrontendWebhookObserver;
use App\Services\DynamicForm\DynamicFormHtmlSanitizer;
use App\Services\DynamicForm\DynamicFormLogicEvaluator;
use App\Services\DynamicForm\DynamicFormVersionService;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Resources\Pages\EditRecord\Concerns\HasWizard;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

class EditDynamicForm extends EditRecord
{
    use HasWizard;
    use InteractsWithDynamicFormWizard;

    protected static string $resource = DynamicFormResource::class;

    public function getSteps(): array
    {
        return DynamicFormWizardSchema::steps(isEdit: true);
    }

    protected function hasSkippableSteps(): bool
    {
        return true;
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()
            ->livewireTarget('save')
            ->extraAttributes([
                'wire:loading.attr' => 'disabled',
                'data-rse-df-submit' => '1',
            ]);
    }

    public function getSubheading(): ?string
    {
        /** @var DynamicForm $record */
        $record = $this->getRecord();
        $draft = $record->latestDraftVersion();
        $published = $record->publishedVersion;

        if ($published && $draft) {
            return __('Menyunting Draf Versi v:draft. Responden publik saat ini tetap mengisi Versi Aktif v:published hingga Anda mempublikasikan draf ini.', [
                'draft' => $draft->version_number,
                'published' => $published->version_number,
            ]);
        }

        if ($published) {
            $hasSubmissions = $published->submissions()->withTrashed()->exists();

            return $hasSubmissions
                ? __('Versi Aktif saat ini: v:version. Karena sudah ada respons masuk, perubahan pertanyaan akan diterbitkan sebagai versi baru tanpa mengganggu data respons lama.', ['version' => $published->version_number])
                : __('Versi Aktif saat ini: v:version (0 respons). Perubahan pertanyaan akan langsung memperbarui versi aktif ini saat disimpan.', ['version' => $published->version_number]);
        }

        return __('Formulir masih berstatus Draf dan belum tampil pada Web Frontend.');
    }

    protected function getHeaderActions(): array
    {
        return [
            DynamicFormShareAction::make()
                ->record(fn (): DynamicForm => $this->getRecord()),

            Action::make('preview')
                ->label(__('Pratinjau Interaktif'))
                ->icon(Heroicon::OutlinedEye)
                ->visible(fn (): bool => ! $this->getRecord()->trashed())
                ->modalHeading(fn (): string => __('Pratinjau: :title', ['title' => $this->getRecord()->title]))
                ->modalSubmitAction(false)
                ->modalCancelActionLabel(__('Tutup Pratinjau'))
                ->modalContent(function (): HtmlString {
                    $state = $this->form->getRawState();
                    $versionService = app(DynamicFormVersionService::class);
                    $sanitizer = app(DynamicFormHtmlSanitizer::class);
                    $merged = $versionService->mergeLogicConfigIntoSections(
                        (array) ($state['sections'] ?? []),
                        (array) ($state['logic_config'] ?? [])
                    );

                    return new HtmlString(Livewire::mount(DynamicFormLivePreview::class, [
                        'formId' => $this->getRecord()->id,
                        'customSchema' => [
                            'description' => $sanitizer->sanitize($state['description'] ?? null),
                            'sections' => $merged,
                        ],
                    ]));
                }),

            Action::make('analytics')
                ->label(__('Ringkasan & Analitik'))
                ->icon(Heroicon::OutlinedChartBar)
                ->visible(fn (): bool => ! $this->getRecord()->trashed())
                ->url(fn (): string => DynamicFormResource::getUrl('analytics', ['record' => $this->getRecord()])),

            Action::make('publish')
                ->label(__('Publikasikan Versi'))
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('primary')
                ->requiresConfirmation()
                ->authorize(fn (): bool => Gate::allows('update', $this->getRecord()))
                ->visible(fn (): bool => ! $this->getRecord()->trashed())
                ->action(function (): void {
                    $rawState = $this->form->getRawState();
                    $willPublishInSave = (bool) ($rawState['publish_now'] ?? false);

                    try {
                        $version = WebFrontendWebhookObserver::withoutDispatching(function () use ($willPublishInSave) {
                            $this->save(shouldRedirect: false, shouldSendSavedNotification: false);

                            $freshRecord = $this->getRecord()->fresh();
                            if ($willPublishInSave && $freshRecord->latestDraftVersion() === null && $freshRecord->published_version_id) {
                                return $freshRecord->publishedVersion;
                            }

                            return app(DynamicFormVersionService::class)->publishDraftVersion(
                                $freshRecord,
                                Auth::user()?->email,
                                consolidateIntoEmptyPublished: true,
                            );
                        });

                        $this->getRecord()->refresh();
                        SendCacheInvalidationWebhookJob::dispatchForApplication(
                            'dynamic_forms',
                            'content.updated',
                            $this->getRecord()->slug
                        );

                        Notification::make()
                            ->title(__('Versi v:version berhasil dipublikasikan', ['version' => $version->version_number]))
                            ->success()
                            ->send();
                    } catch (ValidationException $e) {
                        Notification::make()
                            ->title(__('Publikasi ditolak'))
                            ->body(collect($e->errors())->flatten()->implode(' '))
                            ->danger()
                            ->send();
                    }
                }),

            DeleteAction::make(),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var DynamicForm $form */
        $form = $this->getRecord();
        $versionService = app(DynamicFormVersionService::class);

        $sections = $versionService->loadEditableSectionsData($form);
        $data['sections'] = $sections;
        $data['logic_config'] = $versionService->extractLogicConfigFromSections($sections);
        $data['publish_now'] = $form->status === DynamicFormStatus::Published;

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return $this->preserveDeferredWizardStepData($data);
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var DynamicForm $record */
        $versionService = app(DynamicFormVersionService::class);
        $logicEvaluator = app(DynamicFormLogicEvaluator::class);

        $sections = (array) ($data['sections'] ?? []);
        $logicConfig = (array) ($data['logic_config'] ?? []);
        $publishNow = (bool) ($data['publish_now'] ?? false);

        $dupErrors = $logicEvaluator->validateUniqueRawKeys($sections);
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

        $rawLogicErrors = $logicEvaluator->validateRawLogicConfig($logicConfig);
        $mergedSections = $versionService->mergeLogicConfigIntoSections($sections, $logicConfig);
        $logicErrors = array_values(array_unique([
            ...$rawLogicErrors,
            ...$logicEvaluator->validateSchemaLogic($mergedSections),
        ]));
        if ($logicErrors !== []) {
            Notification::make()
                ->danger()
                ->title(__('Aturan Percabangan Logika Tidak Valid'))
                ->body(implode(' ', $logicErrors))
                ->send();

            throw ValidationException::withMessages([
                'data.logic_config.visibility_rules' => $logicErrors,
                'logic_config' => $logicErrors,
            ]);
        }

        $wasPublic = $record->status !== DynamicFormStatus::Draft || $record->published_version_id !== null;

        $updated = DB::transaction(function () use ($record, $data, $mergedSections, $publishNow, $versionService): DynamicForm {
            return WebFrontendWebhookObserver::withoutDispatching(function () use ($record, $data, $mergedSections, $publishNow, $versionService): DynamicForm {
                $sanitizer = app(DynamicFormHtmlSanitizer::class);

                $record->update([
                    'title' => $data['title'],
                    'slug' => $data['slug'],
                    'description' => $sanitizer->sanitize($data['description'] ?? null),
                    'mode' => $data['mode'],
                    'locale' => $data['locale'] ?? 'id',
                    'starts_at' => $data['starts_at'] ?? null,
                    'ends_at' => $data['ends_at'] ?? null,
                    'max_responses' => $data['max_responses'] ?? null,
                    'allow_multiple_submissions' => (bool) ($data['allow_multiple_submissions'] ?? true),
                    'is_public_listed' => (bool) ($data['is_public_listed'] ?? false),
                    'confirmation_message' => $data['confirmation_message'] ?? null,
                    'closed_message' => $data['closed_message'] ?? null,
                ]);

                $versionService->syncDraftStructure($record, $mergedSections, true, $publishNow, alreadyNormalized: true);

                if ($publishNow) {
                    $versionService->publishDraftVersion(
                        $record,
                        Auth::user()?->email,
                        consolidateIntoEmptyPublished: true,
                    );
                }

                return $record->fresh();
            });
        });

        if (! WebFrontendWebhookObserver::isSuppressed() && ($wasPublic || $publishNow || $updated->status !== DynamicFormStatus::Draft || $updated->published_version_id !== null)) {
            SendCacheInvalidationWebhookJob::dispatchForApplication('dynamic_forms', 'content.updated', $updated->slug);
        }

        return $updated;
    }

    protected function getRedirectUrl(): ?string
    {
        return $this->getResource()::getUrl('index');
    }
}
