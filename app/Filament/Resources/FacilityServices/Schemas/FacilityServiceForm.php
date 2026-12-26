<?php

namespace App\Filament\Resources\FacilityServices\Schemas;

use App\Filament\Support\FieldInfoHint;
use App\Filament\Support\WebpUploadFieldHelper;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class FacilityServiceForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Konten Fasilitas - Bahasa Indonesia (ID)'))
                    ->columnSpanFull()
                    ->columns(2)
                    ->schema([
                        TextInput::make('name.id')
                            ->label(__('Nama Fasilitas (Indonesia)'))
                            ->required()
                            ->clearErrorOnInput()
                            ->maxLength(255)
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (Set $set, Get $get, ?string $operation, ?string $state): void {
                                if (($operation === 'create' || empty($get('slug.id'))) && filled($state)) {
                                    $set('slug.id', Str::slug($state));
                                }
                            }),

                        TextInput::make('slug.id')
                            ->label(__('Identifier / Slug (Indonesia)'))
                            ->placeholder(__('Otomatis dari judul'))
                            ->required()
                            ->clearErrorOnInput()
                            ->maxLength(255)
                            ->unique(column: 'slug->id', ignoreRecord: true)
                            ->validationMessages(['unique' => __('Identifier (Slug) sudah digunakan. Pilih identifier lain.')]),

                        Textarea::make('short_description.id')
                            ->maxLength(255)
                            ->label(__('Deskripsi Singkat Fasilitas (Indonesia)'))
                            ->required()
                            ->clearErrorOnInput()
                            ->columnSpanFull(),

                        RichEditor::make('description.id')
                            ->label(__('Deskripsi Lengkap Fasilitas (Indonesia)'))
                            ->fileAttachmentsDisk(config('filesystems.media_disk'))
                            ->fileAttachmentsDirectory('facility_services/attachments')
                            ->fileAttachmentsVisibility('public')
                            ->required()
                            ->clearErrorOnInput()
                            ->columnSpanFull(),

                        TextInput::make('wa_link_text.id')
                            ->label(__('Label Tombol WhatsApp (Indonesia - Opsional)'))
                            ->placeholder(__('Contoh: Konsultasi Gizi'))
                            ->hint(FieldInfoHint::make(
                                fn (): string => __('Tombol WhatsApp otomatis memakai nomor CS resmi RS. Isi kedua bahasa (ID & EN) untuk menampilkan tombol, atau kosongkan keduanya.'),
                                fn (): string => __('Label Tombol WhatsApp (Indonesia - Opsional)'),
                            ))
                            ->maxLength(255),

                        TextInput::make('wa_prefilled_message.id')
                            ->label(__('Pesan Otomatis WhatsApp (Indonesia - Opsional)'))
                            ->placeholder(__('Contoh: Halo, saya ingin mendaftar Konsultasi Gizi'))
                            ->hint(FieldInfoHint::make(
                                fn (): string => __('Isi kedua bahasa (ID & EN) jika pesan otomatis digunakan, atau kosongkan keduanya.'),
                                fn (): string => __('Pesan Otomatis WhatsApp (Indonesia - Opsional)'),
                            ))
                            ->maxLength(255),
                    ]),

                Section::make(__('Konten Fasilitas - Bahasa Inggris (EN)'))
                    ->columnSpanFull()
                    ->columns(2)
                    ->schema([
                        TextInput::make('name.en')
                            ->label(__('Nama Fasilitas (English)'))
                            ->required()
                            ->clearErrorOnInput()
                            ->maxLength(255)
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (Set $set, Get $get, ?string $operation, ?string $state): void {
                                if (($operation === 'create' || empty($get('slug.en'))) && filled($state)) {
                                    $set('slug.en', Str::slug($state));
                                }
                            }),

                        TextInput::make('slug.en')
                            ->label(__('Identifier / Slug (English)'))
                            ->placeholder(__('Otomatis dari judul'))
                            ->required()
                            ->clearErrorOnInput()
                            ->maxLength(255)
                            ->unique(column: 'slug->en', ignoreRecord: true)
                            ->validationMessages(['unique' => __('Identifier (Slug) sudah digunakan. Pilih identifier lain.')]),

                        Textarea::make('short_description.en')
                            ->maxLength(255)
                            ->label(__('Deskripsi Singkat Fasilitas (English)'))
                            ->required()
                            ->clearErrorOnInput()
                            ->columnSpanFull(),

                        RichEditor::make('description.en')
                            ->label(__('Deskripsi Lengkap Fasilitas (English)'))
                            ->fileAttachmentsDisk(config('filesystems.media_disk'))
                            ->fileAttachmentsDirectory('facility_services/attachments')
                            ->fileAttachmentsVisibility('public')
                            ->required()
                            ->clearErrorOnInput()
                            ->columnSpanFull(),

                        TextInput::make('wa_link_text.en')
                            ->label(__('Label Tombol WhatsApp (English - Opsional)'))
                            ->placeholder(__('Contoh: Nutrition Consultation'))
                            ->hint(FieldInfoHint::make(
                                fn (): string => __('Tombol WhatsApp otomatis memakai nomor CS resmi RS. Isi kedua bahasa (ID & EN) untuk menampilkan tombol, atau kosongkan keduanya.'),
                                fn (): string => __('Label Tombol WhatsApp (English - Opsional)'),
                            ))
                            ->maxLength(255),

                        TextInput::make('wa_prefilled_message.en')
                            ->label(__('Pesan Otomatis WhatsApp (English - Opsional)'))
                            ->placeholder(__('Contoh: Hello, I would like to book a Nutrition Consultation'))
                            ->hint(FieldInfoHint::make(
                                fn (): string => __('Isi kedua bahasa (ID & EN) jika pesan otomatis digunakan, atau kosongkan keduanya.'),
                                fn (): string => __('Pesan Otomatis WhatsApp (English - Opsional)'),
                            ))
                            ->maxLength(255),
                    ]),

                Section::make(__('Atribut Umum & Tombol Aksi'))
                    ->columnSpanFull()
                    ->columns(2)
                    ->schema([
                        Select::make('category')
                            ->label(__('Kategori Layanan'))
                            ->options(fn (): array => [
                                'Layanan Medis' => __('Layanan Medis'),
                                'Layanan Penunjang' => __('Layanan Penunjang'),
                                'Layanan 24 Jam' => __('Layanan 24 Jam'),
                                'Layanan Spesialis' => __('Layanan Spesialis'),
                                'Layanan Intensif' => __('Layanan Intensif'),
                                'Diagnostik' => __('Diagnostik'),
                                'Unggulan' => __('Unggulan'),
                            ])
                            ->required()
                            ->clearErrorOnChange(),

                        // Field wa_number disembunyikan dan diset null; seluruh tombol WhatsApp di website
                        // memakai nomor resmi Customer Service (HOSPITAL_WHATSAPP_NUMBER) dari .env project WEB.
                        Hidden::make('wa_number')
                            ->default(null)
                            ->dehydrateStateUsing(fn () => null),

                        TagsInput::make('highlights')
                            ->columnSpanFull()
                            ->label(__('Poin Unggulan'))
                            ->hint(FieldInfoHint::make(
                                fn (): string => __('Tekan Enter atau koma untuk menambah poin. Tampil sebagai daftar centang di website.'),
                                fn (): string => __('Poin Unggulan'),
                            )),

                        Toggle::make('has_appointment_cta')
                            ->label(__('Tampilkan Tombol "Buat Janji"?'))
                            ->default(false)
                            ->hint(FieldInfoHint::make(
                                fn (): string => __('Mengarahkan pengunjung ke portal registrasi online.'),
                                fn (): string => __('Tampilkan Tombol "Buat Janji"?'),
                            ))
                            ->columnSpanFull(),
                    ]),

                Section::make(__('Gambar Fasilitas'))
                    ->columnSpanFull()
                    ->schema([
                        FileUpload::make('image_path')
                            ->label(__('Gambar'))
                            ->disk(config('filesystems.media_disk'))
                            ->directory('facility_services')
                            ->image()
                            ->imageEditor()
                            ->imageEditorAspectRatioOptions([
                                '16:9',
                            ])
                            ->automaticallyResizeImagesToWidth(1920)
                            ->automaticallyResizeImagesToHeight(1080)
                            ->automaticallyResizeImagesMode('cover')
                            ->maxSize(5120)
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                            ->helperText(WebpUploadFieldHelper::helperText('1920x1080'))
                            ->required()
                            ->clearErrorOnChange()
                            ->columnSpanFull(),
                    ]),

                Section::make(__('Publikasi'))
                    ->columnSpanFull()
                    ->columns(2)
                    ->schema([
                        Hidden::make('sort_order')
                            ->default(0),

                        Toggle::make('is_active')
                            ->label(__('Tampilkan di website'))
                            ->default(false)
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
