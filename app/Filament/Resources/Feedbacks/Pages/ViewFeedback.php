<?php

namespace App\Filament\Resources\Feedbacks\Pages;

use App\Actions\FollowUpFeedback;
use App\Enums\FeedbackPriority;
use App\Enums\HospitalComplaintUnit;
use App\Filament\Resources\Feedbacks\FeedbackResource;
use App\Models\Feedback;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ViewFeedback extends ViewRecord
{
    protected static string $resource = FeedbackResource::class;

    protected function resolveRecord(int|string $key): Model
    {
        $record = parent::resolveRecord($key);
        $record->load(['categoryItems', 'followups']);

        return $record;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('followUp')
                ->label(__('Tindak lanjut'))
                ->authorize(fn (): bool => Gate::allows('update', $this->getRecord()))
                ->modalHeading(__('Tindak lanjut keluhan pasien'))
                ->modalSubmitActionLabel(__('Simpan tindak lanjut'))
                ->schema([
                    Select::make('status')
                        ->label(__('Status'))
                        ->options(fn (): array => FeedbackResource::statusOptions())
                        ->live()
                        ->required(),
                    Select::make('priority')
                        ->label(__('Prioritas'))
                        ->options(fn (): array => FeedbackPriority::options())
                        ->live()
                        ->afterStateUpdated(function (?string $state, Set $set): void {
                            $priority = FeedbackPriority::tryFrom((string) ($state ?? ''));
                            if (! $priority) {
                                return;
                            }

                            /** @var Feedback $record */
                            $record = $this->getRecord();
                            $timezone = (string) config('app.timezone', 'Asia/Jakarta');
                            $baseTime = ($record->submitted_at ?? $record->created_at ?? now($timezone))->copy();

                            $set('sla_due_at', $baseTime->addHours($priority->slaHours())->format('Y-m-d H:i:s'));
                        })
                        ->required(),
                    Select::make('assigned_unit')
                        ->label(__('Unit Tujuan'))
                        ->options(fn (): array => HospitalComplaintUnit::options())
                        ->searchable()
                        ->live()
                        ->placeholder(__('Pilih instalasi atau unit tujuan')),
                    TextInput::make('assigned_unit_other')
                        ->label(__('Detail unit lainnya'))
                        ->maxLength(150)
                        ->visible(fn (Get $get): bool => $get('assigned_unit') === HospitalComplaintUnit::Lainnya->value)
                        ->required(fn (Get $get): bool => $get('assigned_unit') === HospitalComplaintUnit::Lainnya->value),
                    DateTimePicker::make('sla_due_at')
                        ->label(__('Target SLA'))
                        ->seconds(false)
                        ->helperText(fn (Get $get): string => __(
                            'Standar otomatis: :hours jam sejak tiket masuk. Anda dapat menyesuaikan tanggal secara manual bila diperlukan.',
                            ['hours' => (FeedbackPriority::tryFrom((string) ($get('priority') ?? '')) ?? FeedbackPriority::Medium)->slaHours()],
                        )),
                    Textarea::make('internal_note')
                        ->label(__('Catatan tindak lanjut baru'))
                        ->placeholder(__('Tulis hasil koordinasi, progres penanganan, atau ringkasan penyelesaian...'))
                        ->helperText(fn (Get $get): string => $get('status') === 'selesai' && $this->getRecord()->status !== 'selesai'
                            ? __('Wajib diisi minimal 3 karakter untuk menutup keluhan menjadi Selesai. Hanya terlihat oleh Super Admin.')
                            : __('Opsional jika mengubah status/prioritas/unit. Hanya terlihat oleh Super Admin.'))
                        ->required(fn (Get $get): bool => $get('status') === 'selesai' && $this->getRecord()->status !== 'selesai')
                        ->maxLength(5000),
                ])
                ->fillForm(function (): array {
                    /** @var Feedback $record */
                    $record = $this->getRecord();

                    return [
                        'status' => $record->status,
                        'priority' => $record->priorityEnum()->value,
                        'assigned_unit' => $record->assigned_unit,
                        'assigned_unit_other' => $record->assigned_unit_other,
                        'sla_due_at' => $record->sla_due_at?->format('Y-m-d H:i:s'),
                        'internal_note' => '',
                    ];
                })
                ->action(function (array $data, Action $action): void {
                    /** @var Feedback $record */
                    $record = $this->getRecord();

                    try {
                        app(FollowUpFeedback::class)->handle($record, $data);
                    } catch (ValidationException $exception) {
                        $firstError = collect($exception->errors())->flatten()->first();

                        Notification::make()
                            ->title(__('Tindak lanjut belum dapat disimpan'))
                            ->body(is_string($firstError) ? $firstError : $exception->getMessage())
                            ->warning()
                            ->send();

                        $action->halt();

                        return;
                    }

                    $record->refresh()->load('followups');
                    $this->refreshFormData([
                        'status',
                        'priority',
                        'assigned_unit',
                        'assigned_unit_other',
                        'sla_due_at',
                        'resolved_at',
                        'internal_note',
                    ]);

                    Notification::make()
                        ->title(__('Tindak lanjut disimpan'))
                        ->success()
                        ->send();
                }),
        ];
    }
}
