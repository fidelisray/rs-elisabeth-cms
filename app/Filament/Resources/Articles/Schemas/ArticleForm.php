<?php

namespace App\Filament\Resources\Articles\Schemas;

use App\Filament\Support\FieldInfoHint;
use App\Filament\Support\WebpUploadFieldHelper;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;

class ArticleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Konten Artikel - Bahasa Indonesia (ID)'))
                    ->columnSpanFull()
                    ->columns(3)
                    ->schema([
                        TextInput::make('title.id')
                            ->label(__('Judul Artikel (Indonesia)'))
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

                        TextInput::make('tags.id')
                            ->label(__('Kategori (Indonesia)'))
                            ->maxLength(100)
                            ->required()
                            ->clearErrorOnInput(),

                        Textarea::make('shorts.id')
                            ->label(__('Ringkasan Artikel (Indonesia)'))
                            ->maxLength(250)
                            ->columnSpanFull()
                            ->required()
                            ->clearErrorOnInput(),

                        RichEditor::make('content.id')
                            ->label(__('Isi Konten Artikel (Indonesia)'))
                            ->fileAttachmentsDisk(config('filesystems.media_disk'))
                            ->fileAttachmentsDirectory('articles/attachments')
                            ->fileAttachmentsVisibility('public')
                            ->columnSpanFull()
                            ->required()
                            ->clearErrorOnInput(),
                    ]),

                Section::make(__('Konten Artikel - Bahasa Inggris (EN)'))
                    ->columnSpanFull()
                    ->columns(3)
                    ->schema([
                        TextInput::make('title.en')
                            ->label(__('Judul Artikel (English)'))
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

                        TextInput::make('tags.en')
                            ->label(__('Kategori (English)'))
                            ->maxLength(100)
                            ->required()
                            ->clearErrorOnInput(),

                        Textarea::make('shorts.en')
                            ->label(__('Ringkasan Artikel (English)'))
                            ->maxLength(250)
                            ->columnSpanFull()
                            ->required()
                            ->clearErrorOnInput(),

                        RichEditor::make('content.en')
                            ->label(__('Isi Konten Artikel (English)'))
                            ->fileAttachmentsDisk(config('filesystems.media_disk'))
                            ->fileAttachmentsDirectory('articles/attachments')
                            ->fileAttachmentsVisibility('public')
                            ->columnSpanFull()
                            ->required()
                            ->clearErrorOnInput(),
                    ]),

                Section::make(__('Penulis & Thumbnail Artikel'))
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('author')
                            ->label(__('Penulis'))
                            ->required()
                            ->clearErrorOnInput()
                            ->maxLength(50)
                            ->columnSpanFull(),

                        FileUpload::make('image_path')
                            ->label(__('Gambar'))
                            ->required()
                            ->clearErrorOnChange()
                            ->disk(config('filesystems.media_disk'))
                            ->directory('articles')
                            ->image()
                            ->imageEditor()
                            ->imageEditorAspectRatioOptions(['16:9'])
                            ->automaticallyResizeImagesToWidth(1920)
                            ->automaticallyResizeImagesToHeight(1080)
                            ->automaticallyResizeImagesMode('cover')
                            ->maxSize(5120)
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                            ->helperText(WebpUploadFieldHelper::helperText('1920x1080')),
                    ]),

                Section::make(__('Publikasi'))
                    ->columnSpanFull()
                    ->schema([
                        Toggle::make('is_active')
                            ->label(__('Tampilkan di website'))
                            ->default(false)
                            ->columnSpanFull(),

                        DateTimePicker::make('published_at')
                            ->label(__('Jadwal Tayang (WIB, Opsional)'))
                            ->placeholder(__('Langsung tayang jika kosong'))
                            ->timezone((string) config('app.timezone', 'Asia/Jakarta'))
                            ->seconds(false)
                            ->native(false)
                            ->nullable()
                            ->hint(FieldInfoHint::make(
                                fn (): string => __('Kosongkan agar langsung tayang saat aktif. Isi tanggal/jam mendatang agar tayang otomatis sesuai jadwal WIB (tetap Draf jika nonaktif).'),
                                fn (): string => __('Jadwal Tayang (WIB, Opsional)'),
                            ))
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
