<?php

declare(strict_types=1);

namespace App\Filament\Resources\SiteThemes\Schemas;

use App\Enums\SiteThemePreset;
use App\Filament\Support\FieldInfoHint;
use App\Filament\Support\WebpUploadFieldHelper;
use App\Models\SiteTheme;
use Closure;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class SiteThemeForm
{
    public static function configure(Schema $schema): Schema
    {
        $timezone = SiteTheme::appTimezone();

        return $schema
            ->components([
                Section::make(__('Identitas Tema'))
                    ->columnSpanFull()
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label(__('Nama Tema'))
                            ->placeholder(__('Contoh: Tema Natal 2026'))
                            ->required()
                            ->clearErrorOnInput()
                            ->maxLength(120)
                            ->columnSpanFull(),

                        Select::make('theme_key')
                            ->label(__('Preset Tema'))
                            ->options(fn (): array => SiteThemePreset::selectOptions())
                            ->disableOptionWhen(fn (string $value): bool => ! (SiteThemePreset::tryFrom($value)?->isImplemented() ?? false))
                            ->in(SiteThemePreset::implementedValues())
                            ->required()
                            ->native(false)
                            ->live()
                            ->clearErrorOnChange()
                            ->default(SiteThemePreset::Christmas->value)
                            ->afterStateUpdated(function (Set $set, Get $get, ?string $operation, ?string $state): void {
                                if (($operation === 'create' || blank($get('campaign_version'))) && filled($state)) {
                                    $preset = SiteThemePreset::tryFrom($state);
                                    if ($preset !== null) {
                                        $set('campaign_version', $preset->defaultCampaignVersion());
                                    }
                                }
                            })
                            ->validationMessages([
                                'in' => __('Preset tema yang dipilih belum tersedia untuk diaktifkan.'),
                            ])
                            ->hint(FieldInfoHint::make(
                                fn (): string => __('Pilih desain tema yang tersedia. Pilihan bertanda Segera Hadir akan aktif setelah aset desainnya siap.'),
                                fn (): string => __('Preset Tema'),
                            )),

                        TextInput::make('campaign_version')
                            ->label(__('Versi Tema'))
                            ->placeholder(__('Contoh: christmas-2026-v1'))
                            ->default(fn (): string => SiteThemePreset::Christmas->defaultCampaignVersion())
                            ->required()
                            ->clearErrorOnInput()
                            ->maxLength(80)
                            ->regex('/^[a-zA-Z0-9._-]+$/')
                            ->validationMessages([
                                'regex' => __('Versi Tema hanya boleh berisi huruf, angka, titik (.), garis bawah (_), dan tanda hubung (-).'),
                            ])
                            ->hint(FieldInfoHint::make(
                                fn (): string => __('Kode penanda edisi tema (misal v1 ke v2). Ubah kode ini agar popup ucapan muncul lagi ke pengunjung yang sebelumnya sudah menutupnya.'),
                                fn (): string => __('Versi Tema'),
                            )),
                    ]),

                Section::make(__('Jadwal (WIB)'))
                    ->columnSpanFull()
                    ->columns(2)
                    ->schema([
                        Toggle::make('is_active')
                            ->label(__('Aktifkan Tema'))
                            ->default(false)
                            ->hint(FieldInfoHint::make(
                                fn (): string => __('Jika mati, tema tersimpan sebagai draf dan belum tampil di website. Nyalakan agar tema tayang sesuai jadwal.'),
                                fn (): string => __('Aktifkan Tema'),
                            ))
                            ->rules([
                                fn (Get $get, ?Model $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $record, $timezone): void {
                                    if (! (bool) $value) {
                                        return;
                                    }

                                    $startsAt = self::parseFormDate($get('starts_at'), $timezone);
                                    $endsAt = self::parseFormDate($get('ends_at'), $timezone);

                                    if ($startsAt !== null && $endsAt !== null && $endsAt->lte($startsAt)) {
                                        return;
                                    }

                                    $conflict = SiteTheme::findConflictingActiveCampaign(
                                        $startsAt,
                                        $endsAt,
                                        $record instanceof SiteTheme ? (int) $record->getKey() : null
                                    );

                                    if ($conflict !== null) {
                                        $fail(__('Jadwal aktif bentrok dengan Tema ":name" (:schedule). Sesuaikan jadwal atau nonaktifkan salah satu Tema.', [
                                            'name' => $conflict->name,
                                            'schedule' => $conflict->scheduleSummary(),
                                        ]));
                                    }
                                },
                            ])
                            ->columnSpanFull(),

                        DateTimePicker::make('starts_at')
                            ->label(__('Waktu Mulai'))
                            ->placeholder(__('Langsung tayang jika kosong'))
                            ->timezone($timezone)
                            ->seconds(false)
                            ->native(false)
                            ->nullable()
                            ->hint(FieldInfoHint::make(
                                fn (): string => __('Kosongkan jika ingin tema langsung tayang begitu status Aktif dinyalakan.'),
                                fn (): string => __('Waktu Mulai'),
                            )),

                        DateTimePicker::make('ends_at')
                            ->label(__('Waktu Berakhir'))
                            ->placeholder(__('Tayang terus sampai dimatikan'))
                            ->timezone($timezone)
                            ->seconds(false)
                            ->native(false)
                            ->nullable()
                            ->after('starts_at')
                            ->validationMessages([
                                'after' => __('Waktu berakhir harus lebih lambat dari waktu mulai.'),
                            ])
                            ->hint(FieldInfoHint::make(
                                fn (): string => __('Kosongkan agar tema terus tayang sampai dimatikan manual. Jika diisi, website otomatis kembali normal setelah waktu ini.'),
                                fn (): string => __('Waktu Berakhir'),
                            )),
                    ]),

                Section::make(__('Efek Visual'))
                    ->columnSpanFull()
                    ->columns(3)
                    ->schema([
                        Toggle::make('snow_enabled')
                            ->label(__('Efek Salju'))
                            ->default(true)
                            ->hint(FieldInfoHint::make(
                                fn (): string => __('Menampilkan efek salju halus di website. Efek ini otomatis berhenti pada perangkat pengunjung yang menonaktifkan animasi.'),
                                fn (): string => __('Efek Salju'),
                            )),

                        Toggle::make('ornaments_enabled')
                            ->label(__('Ornamen Tema'))
                            ->default(true)
                            ->hint(FieldInfoHint::make(
                                fn (): string => __('Menambahkan hiasan tema di bagian atas, banner utama, dan bagian bawah halaman. Tombol IGD, WhatsApp, dan logo rumah sakit tetap tampil normal.'),
                                fn (): string => __('Ornamen Tema'),
                            )),

                        Toggle::make('greeting_modal_enabled')
                            ->label(__('Popup Ucapan'))
                            ->default(true)
                            ->live()
                            ->hint(FieldInfoHint::make(
                                fn (): string => __('Menampilkan kartu ucapan otomatis saat pengunjung membuka website. Anda dapat menyesuaikan isinya pada bagian Popup Ucapan di bawah.'),
                                fn (): string => __('Popup Ucapan'),
                            )),
                    ]),

                Section::make(__('Popup Ucapan'))
                    ->columnSpanFull()
                    ->columns(2)
                    ->collapsible()
                    ->visible(fn (Get $get): bool => (bool) $get('greeting_modal_enabled'))
                    ->schema([
                        TextInput::make('greeting_badge.id')
                            ->label(__('Label Atas (Indonesia)'))
                            ->placeholder(__('Contoh: Ucapan Natal RS Elisabeth'))
                            ->maxLength(80)
                            ->clearErrorOnInput(),

                        TextInput::make('greeting_badge.en')
                            ->label(__('Label Atas (English)'))
                            ->placeholder(__('Contoh: RS Elisabeth Christmas Greeting'))
                            ->maxLength(80)
                            ->clearErrorOnInput(),

                        TextInput::make('greeting_title.id')
                            ->label(__('Judul Ucapan (Indonesia)'))
                            ->placeholder(__('Contoh: Selamat Hari Natal 2026'))
                            ->maxLength(150)
                            ->clearErrorOnInput(),

                        TextInput::make('greeting_title.en')
                            ->label(__('Judul Ucapan (English)'))
                            ->placeholder(__('Contoh: Merry Christmas 2026'))
                            ->maxLength(150)
                            ->clearErrorOnInput(),

                        Textarea::make('greeting_message.id')
                            ->label(__('Pesan Ucapan (Indonesia)'))
                            ->placeholder(__('Tulis pesan ucapan untuk pasien dan keluarga'))
                            ->rows(3)
                            ->maxLength(500)
                            ->clearErrorOnInput(),

                        Textarea::make('greeting_message.en')
                            ->label(__('Pesan Ucapan (English)'))
                            ->placeholder(__('Tulis pesan ucapan dalam Bahasa Inggris'))
                            ->rows(3)
                            ->maxLength(500)
                            ->clearErrorOnInput(),

                        TextInput::make('greeting_cta_label.id')
                            ->label(__('Teks Tombol (Indonesia)'))
                            ->placeholder(__('Contoh: Lihat Promo Natal'))
                            ->maxLength(80)
                            ->clearErrorOnInput(),

                        TextInput::make('greeting_cta_label.en')
                            ->label(__('Teks Tombol (English)'))
                            ->placeholder(__('Contoh: View Christmas Promos'))
                            ->maxLength(80)
                            ->clearErrorOnInput(),

                        TextInput::make('greeting_cta_url')
                            ->label(__('Tautan Tombol'))
                            ->placeholder(__('Contoh: /promotions atau https://...'))
                            ->maxLength(255)
                            ->clearErrorOnInput()
                            ->rules([
                                static fn (): Closure => static function (string $attribute, mixed $value, Closure $fail): void {
                                    if (! SiteTheme::isValidCtaUrl(is_string($value) ? $value : null)) {
                                        $fail(__('URL CTA harus berupa path internal (diawali /) atau tautan http/https yang valid.'));
                                    }
                                },
                            ])
                            ->hint(FieldInfoHint::make(
                                fn (): string => __('Halaman tujuan saat tombol diklik. Isi alamat halaman website (contoh: /promotions) atau tautan lengkap (https://...), atau kosongkan jika tanpa tombol.'),
                                fn (): string => __('Tautan Tombol'),
                            )),

                        TextInput::make('greeting_frequency_hours')
                            ->label(__('Jeda Tampil'))
                            ->placeholder('24')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->maxValue(720)
                            ->default(24)
                            ->required()
                            ->suffix(__('jam'))
                            ->clearErrorOnInput()
                            ->hint(FieldInfoHint::make(
                                fn (): string => __('Lama waktu tunggu sebelum popup ucapan muncul lagi pada pengunjung yang sama (1 sampai 720 jam).'),
                                fn (): string => __('Jeda Tampil'),
                            )),

                        FileUpload::make('greeting_artwork_path')
                            ->label(__('Gambar Ucapan (Opsional)'))
                            ->nullable()
                            ->clearErrorOnChange()
                            ->disk(config('filesystems.media_disk'))
                            ->directory('site-themes')
                            ->image()
                            ->imageEditor()
                            ->imageEditorAspectRatioOptions(['16:9', '4:3'])
                            ->automaticallyResizeImagesToWidth('960')
                            ->automaticallyResizeImagesToHeight('540')
                            ->automaticallyResizeImagesMode('cover')
                            ->maxSize(5120)
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                            ->helperText(WebpUploadFieldHelper::helperText('960x540'))
                            ->columnSpanFull(),

                        WebpUploadFieldHelper::statusPlaceholder('greeting_artwork_path'),

                        TextInput::make('greeting_artwork_alt.id')
                            ->label(__('Deskripsi Gambar (Indonesia)'))
                            ->placeholder(__('Contoh: Ilustrasi ucapan Natal RS St. Elisabeth'))
                            ->maxLength(160)
                            ->clearErrorOnInput(),

                        TextInput::make('greeting_artwork_alt.en')
                            ->label(__('Deskripsi Gambar (English)'))
                            ->placeholder(__('Contoh: RS St. Elisabeth Christmas greeting illustration'))
                            ->maxLength(160)
                            ->clearErrorOnInput(),
                    ]),
            ]);
    }

    private static function parseFormDate(mixed $value, string $timezone): ?Carbon
    {
        if ($value instanceof Carbon) {
            return $value->copy()->setTimezone($timezone);
        }

        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value, $timezone)->setTimezone($timezone);
        } catch (\Throwable) {
            return null;
        }
    }
}
