<?php

declare(strict_types=1);

namespace App\Filament\Resources\DynamicForms\Schemas\Wizard;

use App\Enums\DynamicFormMode;
use App\Filament\Support\FieldInfoHint;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\Wizard\Step;
use Illuminate\Support\Str;

/**
 * Pembangun Langkah 1 Wizard Dynamic Form (Info Dasar, Mode, Bahasa, & Rich Editor Deskripsi).
 */
final class StepBasicInfoBuilder
{
    public static function build(): Step
    {
        return Step::make(__('Info Dasar & Mode'))
            ->description(__('Identitas formulir, mode operasional, dan bahasa tunggal.'))
            ->extraAttributes(['wire:ignore.self' => true])
            ->schema([
                Section::make(__('Identitas Formulir'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('title')
                            ->label(__('Judul Formulir'))
                            ->placeholder(__('Contoh: Survei Kepuasan Layanan Rawat Jalan'))
                            ->required()
                            ->clearErrorOnInput()
                            ->maxLength(255)
                            ->live(onBlur: true)
                            ->skipRenderAfterStateUpdated()
                            ->afterStateUpdated(function (Set $set, Get $get, ?string $operation, ?string $state): void {
                                if (($operation === 'create' || empty($get('slug'))) && filled($state)) {
                                    $set('slug', Str::slug($state));
                                }
                            }),

                        TextInput::make('slug')
                            ->label(__('Slug URL Web'))
                            ->placeholder('survei-kepuasan-rawat-jalan')
                            ->required()
                            ->clearErrorOnInput()
                            ->maxLength(255)
                            ->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')
                            ->unique(table: 'dynamic_forms', column: 'slug', ignoreRecord: true)
                            ->validationMessages([
                                'unique' => __('Slug formulir sudah digunakan. Gunakan slug lain.'),
                                'regex' => __('Slug hanya boleh berisi huruf kecil, angka, dan tanda hubung (-).'),
                            ])
                            ->hint(FieldInfoHint::make(
                                fn (): string => __('Menjadi alamat halaman formulir di website, contoh: /formulir/survei-pasien.'),
                                fn (): string => __('Slug URL Web'),
                            )),

                        Select::make('mode')
                            ->label(__('Mode Formulir'))
                            ->options(DynamicFormMode::options())
                            ->default(DynamicFormMode::Questionnaire->value)
                            ->required(),

                        Select::make('locale')
                            ->label(__('Bahasa Formulir'))
                            ->options([
                                'id' => __('Bahasa Indonesia (ID)'),
                                'en' => __('English (EN)'),
                            ])
                            ->default('id')
                            ->required()
                            ->hint(FieldInfoHint::make(
                                fn (): string => __('Setiap formulir memakai satu bahasa. Gunakan aksi Duplikat Form untuk membuat versi bahasa lain.'),
                                fn (): string => __('Bahasa Formulir'),
                            )),

                        self::makeDescriptionRichEditor(
                            'description',
                            __('Deskripsi Formulir (Opsional)'),
                            __('Penjelasan singkat tujuan pengisian atau petunjuk umum formulir untuk responden.'),
                        ),
                    ]),
            ]);
    }

    public static function makeDescriptionRichEditor(string $name, string $label, string $placeholder): RichEditor
    {
        return RichEditor::make($name)
            ->label($label)
            ->placeholder($placeholder)
            ->toolbarButtons([
                ['bold', 'italic', 'underline', 'strike'],
                ['h2', 'h3', 'blockquote'],
                ['bulletList', 'orderedList', 'link'],
                ['undo', 'redo'],
            ])
            ->maxLength(8000)
            ->columnSpanFull();
    }
}
