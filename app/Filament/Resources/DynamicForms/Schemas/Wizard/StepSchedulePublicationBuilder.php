<?php

declare(strict_types=1);

namespace App\Filament\Resources\DynamicForms\Schemas\Wizard;

use App\Enums\DynamicFormFieldType;
use App\Enums\DynamicFormMode;
use App\Filament\Support\FieldInfoHint;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Wizard\Step;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Js;

/**
 * Pembangun Langkah 4 Wizard Dynamic Form (Jadwal, Kuota, Pesan Konfirmasi, & Publikasi).
 */
final class StepSchedulePublicationBuilder
{
    public static function build(bool $isEdit = false): Step
    {
        return Step::make(__('Jadwal, Kuota & Publikasi'))
            ->description(__('Tentukan jadwal buka-tutup, kuota maksimal, pesan kustom, dan status publikasi.'))
            ->extraAttributes(function (Step $component) use ($isEdit): array {
                $stepKey = Js::from($component->getKey())->toHtml();
                $targetKey = Js::from($component->resolveRelativeKey('step_schedule_publication_body'))->toHtml();

                $watchHandler = $isEdit
                    ? "\$watch('step', function (next, prev) { if (next === {$stepKey} && prev && next !== prev) { \$wire.partiallyRenderSchemaComponent({$targetKey}) } })"
                    : "\$watch('step', function (next, prev) { if (next === {$stepKey} && prev && next !== prev && ! \$el.querySelector('[data-rse-step4-loaded]')) { \$wire.partiallyRenderSchemaComponent({$targetKey}) } })";

                return [
                    'wire:ignore.self' => true,
                    'x-init' => $watchHandler,
                ];
            })
            ->schema([
                Group::make()
                    ->key('step_schedule_publication_body', isInheritable: false)
                    ->schema(static function (Component $component) use ($isEdit): array {
                        $livewire = $component->getLivewire();
                        $isActive = ! method_exists($livewire, 'isWizardStepActivated')
                            || $livewire->isWizardStepActivated(4);

                        if (! $isActive) {
                            return [
                                Placeholder::make('step4_deferred_placeholder')
                                    ->hiddenLabel()
                                    ->content(static fn (): HtmlString => new HtmlString(
                                        '<div class="rse-df-lazy-shell" data-rse-step4-deferred="1">'
                                        .e(__('Pengaturan jadwal, kuota, dan publikasi akan dimuat otomatis saat Anda membuka langkah ini.'))
                                        .'</div>'
                                    )),
                            ];
                        }

                        return [
                            Section::make(__('Jadwal & Batasan Pengisian'))
                                ->extraAttributes(['data-rse-step4-loaded' => '1'])
                                ->columns(2)
                                ->schema([
                                    DateTimePicker::make('starts_at')
                                        ->label(__('Waktu Mulai Pengisian (Opsional)'))
                                        ->seconds(false),

                                    DateTimePicker::make('ends_at')
                                        ->label(__('Waktu Berakhir Pengisian (Opsional)'))
                                        ->seconds(false)
                                        ->afterOrEqual('starts_at'),

                                    TextInput::make('max_responses')
                                        ->label(__('Kuota Maksimal Respons (Opsional)'))
                                        ->placeholder(__('Tanpa batas jika kosong'))
                                        ->numeric()
                                        ->minValue(1),

                                    Toggle::make('allow_multiple_submissions')
                                        ->label(__('Izinkan pengisian berulang oleh responden yang sama'))
                                        ->default(true)
                                        ->hint(FieldInfoHint::make(
                                            fn (): string => __('Jika dimatikan, responden yang sama hanya dapat mengirim satu kali.'),
                                            fn (): string => __('Izinkan pengisian berulang oleh responden yang sama'),
                                        )),
                                ]),

                            Section::make(__('Pesan Konfirmasi & Penutupan'))
                                ->columns(1)
                                ->schema([
                                    Textarea::make('confirmation_message')
                                        ->label(__('Pesan Konfirmasi Setelah Mengirim (Opsional)'))
                                        ->rows(2)
                                        ->placeholder(__('Terima kasih. Jawaban Anda telah berhasil direkam.')),

                                    Textarea::make('closed_message')
                                        ->label(__('Pesan Saat Formulir Ditutup / Kuota Penuh (Opsional)'))
                                        ->rows(2)
                                        ->placeholder(__('Mohon maaf, periode pengisian formulir ini sudah berakhir.')),
                                ]),

                            Section::make(__('Ringkasan Kesiapan Publikasi'))
                                ->schema([
                                    Placeholder::make('readiness_summary')
                                        ->key('step_readiness_summary')
                                        ->label(__('Ringkasan Konfigurasi Saat Ini'))
                                        ->content(function (Get $get): string {
                                            $sections = (array) ($get('sections') ?? []);
                                            $fieldCount = collect($sections)
                                                ->flatMap(fn ($s) => (array) ($s['fields'] ?? []))
                                                ->filter(fn ($f) => ($f['type'] ?? '') !== DynamicFormFieldType::InfoBlock->value)
                                                ->count();
                                            $logic = (array) ($get('logic_config') ?? []);
                                            $ruleCount = count((array) ($logic['visibility_rules'] ?? []))
                                                + count((array) ($logic['choice_jumps'] ?? []))
                                                + count((array) ($logic['section_jumps'] ?? []));
                                            $modeLabel = DynamicFormMode::tryFrom(WizardStateOptionsHelper::enumValue($get('mode')))?->label() ?? '-';

                                            return __('Mode: :mode | Bagian: :sections | Pertanyaan Input: :fields | Aturan Logika: :rules', [
                                                'mode' => $modeLabel,
                                                'sections' => count($sections),
                                                'fields' => $fieldCount,
                                                'rules' => $ruleCount,
                                            ]);
                                        }),

                                    Toggle::make('is_public_listed')
                                        ->label(__('Tampilkan di Katalog Formulir Publik (/formulir)'))
                                        ->default(false)
                                        ->hint(FieldInfoHint::make(
                                            fn (): string => __('Jika dimatikan, formulir hanya dapat diakses via tautan langsung atau QR Code dan tidak diindeks mesin pencari.'),
                                            fn (): string => __('Tampilkan di Katalog Formulir Publik (/formulir)'),
                                        )),

                                    Toggle::make('publish_now')
                                        ->label($isEdit
                                            ? __('Publikasikan draf versi ini segera setelah disimpan')
                                            : __('Publikasikan formulir langsung setelah disimpan'))
                                        ->default(false)
                                        ->hint(FieldInfoHint::make(
                                            fn (): string => __('Jika dimatikan, perubahan tersimpan sebagai draf tanpa mengubah versi yang sedang tayang di website.'),
                                            fn (): string => __('Publikasi Formulir'),
                                        )),
                                ]),
                        ];
                    }),
            ]);
    }
}
