<?php

namespace App\Filament\Resources\DynamicForms\Pages;

use App\Filament\Resources\DynamicForms\DynamicFormResource;
use App\Models\DynamicForm;
use App\Services\DynamicForm\DynamicFormTemplateCatalog;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;

class ListDynamicForms extends ListRecords
{
    protected static string $resource = DynamicFormResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('createFromTemplate')
                ->label(__('Buat dari Template'))
                ->icon(Heroicon::OutlinedSquares2x2)
                ->color('gray')
                ->outlined()
                ->visible(fn (): bool => Gate::allows('create', DynamicForm::class))
                ->authorize(fn (): bool => Gate::allows('create', DynamicForm::class))
                ->modalHeading(__('Buat Formulir dari Preset Template RS'))
                ->modalDescription(__('Pilih salah satu template standar rumah sakit untuk mengisi struktur bagian, pertanyaan, dan aturan logika secara otomatis ke dalam Wizard.'))
                ->modalSubmitActionLabel(__('Gunakan Template'))
                ->schema([
                    Select::make('template')
                        ->label(__('Pilih Preset Template'))
                        ->options(fn (): array => app(DynamicFormTemplateCatalog::class)->selectOptions())
                        ->default(DynamicFormTemplateCatalog::EVENT_REGISTRATION)
                        ->live()
                        ->required()
                        ->native(false),

                    Placeholder::make('template_summary')
                        ->label(__('Ringkasan Struktur'))
                        ->content(function (Get $get): string {
                            $key = (string) ($get('template') ?? '');
                            $meta = app(DynamicFormTemplateCatalog::class)->catalogMetadata()[$key] ?? null;

                            if (! $meta) {
                                return '-';
                            }

                            return $meta['description'];
                        }),

                    Select::make('locale')
                        ->label(__('Bahasa Formulir'))
                        ->options(fn (): array => [
                            'id' => __('Bahasa Indonesia (ID)'),
                            'en' => __('Bahasa Inggris (EN)'),
                        ])
                        ->default('id')
                        ->required()
                        ->native(false),
                ])
                ->action(function (array $data) {
                    $templateKey = (string) ($data['template'] ?? '');
                    $locale = (string) ($data['locale'] ?? 'id');

                    return redirect()->to(DynamicFormResource::getUrl('create', [
                        'template' => $templateKey,
                        'locale' => $locale,
                    ]));
                }),

            CreateAction::make(),
        ];
    }
}
