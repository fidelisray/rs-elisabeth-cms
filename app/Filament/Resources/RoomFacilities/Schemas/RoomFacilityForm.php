<?php

namespace App\Filament\Resources\RoomFacilities\Schemas;

use App\Filament\Support\FieldInfoHint;
use App\Filament\Support\WebpUploadFieldHelper;
use App\Rules\ValidRoomNestedContent;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class RoomFacilityForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Konten Ruangan - Bahasa Indonesia (ID)'))
                    ->columnSpanFull()
                    ->columns(2)
                    ->schema([
                        TextInput::make('name.id')
                            ->label(__('Nama Ruangan (Indonesia)'))
                            ->placeholder(__('Contoh: President Suite, VIP, Kelas I'))
                            ->required()
                            ->clearErrorOnInput()
                            ->maxLength(100)
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (Set $set, Get $get, ?string $operation, ?string $state): void {
                                // Slug hanya dibuat otomatis saat create atau saat kosong agar URL publik lama tidak berubah.
                                if (($operation === 'create' || empty($get('slug.id'))) && filled($state)) {
                                    $set('slug.id', Str::slug($state));
                                }
                            }),

                        TextInput::make('slug.id')
                            ->label(__('Identifier / Slug (Indonesia)'))
                            ->placeholder(__('Otomatis dari judul'))
                            ->required()
                            ->clearErrorOnInput()
                            ->maxLength(100)
                            ->unique(column: 'slug->id', ignoreRecord: true)
                            ->validationMessages(['unique' => __('Identifier (Slug) sudah digunakan. Pilih identifier lain.')]),

                        Textarea::make('tagline.id')
                            ->label(__('Tagline / Deskripsi Singkat (Indonesia)'))
                            ->required()
                            ->clearErrorOnInput()
                            ->maxLength(500)
                            ->rows(3)
                            ->columnSpanFull(),

                        Textarea::make('description.id')
                            ->label(__('Deskripsi Lengkap (Indonesia)'))
                            ->required()
                            ->clearErrorOnInput()
                            ->rows(5)
                            ->columnSpanFull(),

                        TextInput::make('whatsapp_text.id')
                            ->label(__('Pesan Otomatis WhatsApp (Indonesia - Opsional)'))
                            ->placeholder(__('Contoh: Halo, saya ingin informasi Ruangan President Suite'))
                            ->maxLength(255)
                            ->clearErrorOnInput()
                            ->hint(FieldInfoHint::make(
                                fn (): string => __('Isi kedua bahasa (ID & EN) jika pesan otomatis digunakan, atau kosongkan keduanya.'),
                                fn (): string => __('Pesan Otomatis WhatsApp (Indonesia - Opsional)'),
                            ))
                            ->columnSpanFull(),
                    ]),

                Section::make(__('Konten Ruangan - Bahasa Inggris (EN)'))
                    ->columnSpanFull()
                    ->columns(2)
                    ->schema([
                        TextInput::make('name.en')
                            ->label(__('Nama Ruangan (English)'))
                            ->placeholder(__('Contoh: President Suite, VIP Room, Class I'))
                            ->required()
                            ->clearErrorOnInput()
                            ->maxLength(100)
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
                            ->maxLength(100)
                            ->unique(column: 'slug->en', ignoreRecord: true)
                            ->validationMessages(['unique' => __('Identifier (Slug) sudah digunakan. Pilih identifier lain.')]),

                        Textarea::make('tagline.en')
                            ->label(__('Tagline / Deskripsi Singkat (English)'))
                            ->required()
                            ->clearErrorOnInput()
                            ->maxLength(500)
                            ->rows(3)
                            ->columnSpanFull(),

                        Textarea::make('description.en')
                            ->label(__('Deskripsi Lengkap (English)'))
                            ->required()
                            ->clearErrorOnInput()
                            ->rows(5)
                            ->columnSpanFull(),

                        TextInput::make('whatsapp_text.en')
                            ->label(__('Pesan Otomatis WhatsApp (English - Opsional)'))
                            ->placeholder(__('Contoh: Hello, I would like information about the President Suite room'))
                            ->maxLength(255)
                            ->clearErrorOnInput()
                            ->hint(FieldInfoHint::make(
                                fn (): string => __('Isi kedua bahasa (ID & EN) jika pesan otomatis digunakan, atau kosongkan keduanya.'),
                                fn (): string => __('Pesan Otomatis WhatsApp (English - Opsional)'),
                            ))
                            ->columnSpanFull(),
                    ]),

                Section::make(__('Foto Ruangan'))
                    ->columnSpanFull()
                    ->schema([
                        FileUpload::make('image_path')
                            ->label(__('Foto Ruangan'))
                            ->disk(config('filesystems.media_disk'))
                            ->directory('room_facilities')
                            ->image()
                            ->imageEditor()
                            ->imageEditorAspectRatioOptions(['16:9'])
                            ->automaticallyResizeImagesToWidth(1920)
                            ->automaticallyResizeImagesToHeight(1080)
                            ->automaticallyResizeImagesMode('cover')
                            ->maxSize(5120)
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                            ->required()
                            ->clearErrorOnChange()
                            ->helperText(WebpUploadFieldHelper::helperText('1920x1080'))
                            ->columnSpanFull(),
                    ]),

                // Kelompok fasilitas tetap: Fasilitas Utama (Primary Facilities) & Fasilitas Tambahan (Supplementary Facilities).
                Section::make(__('Daftar Fasilitas'))
                    ->columnSpanFull()
                    ->schema([
                        Section::make(__('Fasilitas Utama'))
                            ->schema([
                                Repeater::make('main_amenities')
                                    ->label(__('Item Fasilitas Utama'))
                                    ->hint(FieldInfoHint::make(
                                        fn (): string => __('Wajib diisi minimal 1 item apabila Fasilitas Tambahan diisi.'),
                                        fn (): string => __('Item Fasilitas Utama'),
                                    ))
                                    ->rule(function (Get $get) {
                                        return function (string $attribute, $value, \Closure $fail) use ($get): void {
                                            $additional = $get('additional_amenities');
                                            if (! empty($additional) && empty($value)) {
                                                $fail(__('Fasilitas Utama wajib diisi minimal 1 item jika Fasilitas Tambahan diisi.'));
                                            }
                                        };
                                    })
                                    ->schema([
                                        TextInput::make('name.id')
                                            ->label(__('Nama Fasilitas (Indonesia)'))
                                            ->placeholder(__('Contoh: Air Conditioner (AC)'))
                                            ->required()
                                            ->clearErrorOnInput()
                                            ->maxLength(100),

                                        TextInput::make('name.en')
                                            ->label(__('Nama Fasilitas (English)'))
                                            ->placeholder(__('Contoh: Air Conditioner (AC)'))
                                            ->required()
                                            ->clearErrorOnInput()
                                            ->maxLength(100),

                                        TextInput::make('value.id')
                                            ->label(__('Spesifikasi (Indonesia, Opsional)'))
                                            ->placeholder(__('Contoh: 55" Smart TV, Central'))
                                            ->hint(FieldInfoHint::make(
                                                fn (): string => __('Isi kedua bahasa jika spesifikasi digunakan, atau kosongkan keduanya.'),
                                                fn (): string => __('Spesifikasi (Indonesia, Opsional)'),
                                            ))
                                            ->maxLength(255),

                                        TextInput::make('value.en')
                                            ->label(__('Spesifikasi (English, Opsional)'))
                                            ->hint(FieldInfoHint::make(
                                                fn (): string => __('Isi kedua bahasa jika spesifikasi digunakan, atau kosongkan keduanya.'),
                                                fn (): string => __('Spesifikasi (English, Opsional)'),
                                            ))
                                            ->maxLength(255),

                                        Toggle::make('show_in_comparison')
                                            ->columnSpanFull()
                                            ->label(__('Highlight Fasilitas'))
                                            ->default(false)
                                            ->hint(FieldInfoHint::make(
                                                fn (): string => __('Aktifkan agar fasilitas ini tampil pada tabel perbandingan antar-ruangan.'),
                                                fn (): string => __('Highlight Fasilitas'),
                                            )),
                                    ])
                                    ->columns(2)
                                    ->addActionLabel(__('+ Tambah Fasilitas Utama'))
                                    ->defaultItems(0)
                                    ->collapsible()
                                    ->columnSpanFull(),
                            ]),

                        Section::make(__('Fasilitas Tambahan (Opsional)'))
                            ->schema([
                                Repeater::make('additional_amenities')
                                    ->label(__('Item Fasilitas Tambahan'))
                                    ->schema([
                                        TextInput::make('name.id')
                                            ->label(__('Nama Fasilitas (Indonesia)'))
                                            ->placeholder(__('Contoh: Kursi Penunggu'))
                                            ->required()
                                            ->clearErrorOnInput()
                                            ->maxLength(100),

                                        TextInput::make('name.en')
                                            ->label(__('Nama Fasilitas (English)'))
                                            ->placeholder(__('Contoh: Companion Chair'))
                                            ->required()
                                            ->clearErrorOnInput()
                                            ->maxLength(100),

                                        TextInput::make('value.id')
                                            ->label(__('Spesifikasi (Indonesia, Opsional)'))
                                            ->placeholder(__('Contoh: Meja Kerja'))
                                            ->hint(FieldInfoHint::make(
                                                fn (): string => __('Isi kedua bahasa jika spesifikasi digunakan, atau kosongkan keduanya.'),
                                                fn (): string => __('Spesifikasi (Indonesia, Opsional)'),
                                            ))
                                            ->maxLength(255),

                                        TextInput::make('value.en')
                                            ->label(__('Spesifikasi (English, Opsional)'))
                                            ->hint(FieldInfoHint::make(
                                                fn (): string => __('Isi kedua bahasa jika spesifikasi digunakan, atau kosongkan keduanya.'),
                                                fn (): string => __('Spesifikasi (English, Opsional)'),
                                            ))
                                            ->maxLength(255),

                                        Toggle::make('show_in_comparison')
                                            ->columnSpanFull()
                                            ->label(__('Highlight Fasilitas'))
                                            ->default(false)
                                            ->hint(FieldInfoHint::make(
                                                fn (): string => __('Aktifkan agar fasilitas ini tampil pada tabel perbandingan antar-ruangan.'),
                                                fn (): string => __('Highlight Fasilitas'),
                                            )),
                                    ])
                                    ->columns(2)
                                    ->addActionLabel(__('+ Tambah Fasilitas Tambahan'))
                                    ->defaultItems(0)
                                    ->collapsible()
                                    ->columnSpanFull(),
                            ]),
                    ]),

                Section::make(__('Highlight Tags'))
                    ->schema([
                        Repeater::make('highlight_tags')
                            ->label(__('Highlight Tags'))
                            ->rules([new ValidRoomNestedContent('highlight_tags')])
                            ->schema([
                                Select::make('icon')
                                    ->label(__('Pilih Ikon'))
                                    ->options(fn (): array => [
                                        __('Fasilitas & Kenyamanan') => [
                                            'fa-solid fa-bed' => __('Tempat Tidur'),
                                            'fa-solid fa-couch' => __('Sofa / Ruang Tamu'),
                                            'fa-solid fa-bath' => __('Kamar Mandi'),
                                            'fa-solid fa-snowflake' => __('AC / Pendingin Ruangan'),
                                            'fa-solid fa-tv' => __('TV / Hiburan'),
                                            'fa-solid fa-wifi' => __('WiFi / Internet'),
                                            'fa-solid fa-mug-hot' => __('Dispenser / Teko Elektrik'),
                                            'fa-solid fa-utensils' => __('Meja / Lemari Pribadi'),
                                            'fa-solid fa-temperature-arrow-down' => __('Kulkas'),
                                        ],
                                        __('Pelayanan & Medis') => [
                                            'fa-solid fa-user-nurse' => __('Perawat 24 Jam'),
                                            'fa-solid fa-stethoscope' => __('Peralatan Medis Lengkap'),
                                            'fa-solid fa-heart-pulse' => __('Pemantauan Pasien'),
                                            'fa-solid fa-bell' => __('Bel Panggilan Darurat'),
                                            'fa-solid fa-wheelchair' => __('Akses Kursi Roda'),
                                        ],
                                        __('Keunggulan & Label') => [
                                            'fa-solid fa-crown' => __('Mahkota (Premium / VIP)'),
                                            'fa-solid fa-star' => __('Bintang (Populer / Favorit)'),
                                            'fa-solid fa-award' => __('Terbaik / Rekomendasi'),
                                            'fa-solid fa-thumbs-up' => __('Sangat Direkomendasikan'),
                                            'fa-solid fa-shield-heart' => __('Keamanan Ekstra'),
                                            'fa-solid fa-hands-holding-child' => __('Ramah Anak & Keluarga'),
                                        ],
                                    ])
                                    ->searchable()
                                    ->required()
                                    ->clearErrorOnChange(),

                                TextInput::make('label.id')
                                    ->label(__('Label Tag (Indonesia)'))
                                    ->placeholder(__('Contoh: Kamar Terluas'))
                                    ->required()
                                    ->clearErrorOnInput()
                                    ->maxLength(100),

                                TextInput::make('label.en')
                                    ->label(__('Label Tag (English)'))
                                    ->required()
                                    ->clearErrorOnInput()
                                    ->maxLength(100),
                            ])
                            ->columns(2)
                            ->addActionLabel(__('+ Tambah Highlight Tag'))
                            ->defaultItems(0)
                            ->collapsible()
                            ->columnSpanFull(),
                    ]),

                Section::make(__('Spesifikasi Kamar'))
                    ->columns(2)
                    ->schema([
                        // Field room_size (sebelumnya suffix('m²')) disembunyikan dan diset null.
                        Hidden::make('room_size')
                            ->default(null)
                            ->dehydrateStateUsing(fn () => null),

                        TextInput::make('bed_count')
                            ->label(__('Jumlah Tempat Tidur'))
                            ->numeric()
                            ->suffix(__('Tempat Tidur'))
                            ->placeholder(__('Contoh: 1'))
                            ->maxValue(99),

                        TextInput::make('max_companion')
                            ->label(__('Maks. Penunggu'))
                            ->numeric()
                            ->suffix(__('Orang'))
                            ->placeholder(__('Contoh: 2'))
                            ->maxValue(99),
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
