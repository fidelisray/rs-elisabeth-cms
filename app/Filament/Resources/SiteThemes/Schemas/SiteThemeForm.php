<?php

declare(strict_types=1);

namespace App\Filament\Resources\SiteThemes\Schemas;

use App\Enums\SiteThemePreset;
use App\Filament\Support\WebpUploadFieldHelper;
use App\Models\SiteTheme;
use Closure;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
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
                Section::make(__('Identitas & Preset Tema'))
                    ->description(__('Pilih preset tema musiman yang tersedia dan beri nama kampanye untuk memudahkan penjadwalan.'))
                    ->columnSpanFull()
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label(__('Nama Kampanye'))
                            ->placeholder(__('Contoh: Natal 2026 - Classic Festive'))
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
                            ->helperText(__('Preset berlabel "Segera Hadir" akan terbuka otomatis setelah aset desainnya dirilis pada website publik.')),

                        TextInput::make('campaign_version')
                            ->label(__('Versi Kampanye'))
                            ->placeholder('christmas-2026-v1')
                            ->default(fn (): string => SiteThemePreset::Christmas->defaultCampaignVersion())
                            ->required()
                            ->clearErrorOnInput()
                            ->maxLength(80)
                            ->regex('/^[a-zA-Z0-9._-]+$/')
                            ->validationMessages([
                                'regex' => __('Versi kampanye hanya boleh berisi huruf, angka, titik (.), garis bawah (_), dan tanda hubung (-).'),
                            ])
                            ->helperText(__('Gunakan tombol "Tampilkan Ulang Modal" jika ingin menampilkan ulang modal ucapan ke pengunjung yang sudah menutupnya.')),
                    ]),

                Section::make(__('Jadwal Tayang & Status Aktif (WIB)'))
                    ->description(__('Atur kapan tema musiman aktif secara otomatis. Sistem mencegah jadwal aktif saling tumpang tindih.'))
                    ->columnSpanFull()
                    ->columns(2)
                    ->schema([
                        Placeholder::make('trash_notice')
                            ->label(__('Penghapusan'))
                            ->content(__('Konten yang dihapus tidak tampil di website. Hanya Super Admin yang dapat memulihkannya.'))
                            ->columnSpanFull(),

                        Toggle::make('is_active')
                            ->label(__('Aktifkan Kampanye Tema'))
                            ->default(false)
                            ->live()
                            ->helperText(__('Nonaktifkan untuk menyimpan sebagai Draf tanpa mengubah tampilan website publik. Gunakan tombol "Pratinjau di Web" untuk meninjau Draf terlebih dahulu.'))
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
                                        $fail(__('Jadwal aktif bentrok dengan kampanye ":name" (:schedule). Sesuaikan jadwal atau nonaktifkan salah satu kampanye.', [
                                            'name' => $conflict->name,
                                            'schedule' => $conflict->scheduleSummary(),
                                        ]));
                                    }
                                },
                            ])
                            ->columnSpanFull(),

                        DateTimePicker::make('starts_at')
                            ->label(__('Waktu Mulai (WIB, Opsional)'))
                            ->timezone($timezone)
                            ->seconds(false)
                            ->native(false)
                            ->nullable()
                            ->live()
                            ->helperText(__('Kosongkan agar langsung tayang segera setelah toggle Aktif dinyalakan.')),

                        DateTimePicker::make('ends_at')
                            ->label(__('Waktu Berakhir (WIB, Opsional)'))
                            ->timezone($timezone)
                            ->seconds(false)
                            ->native(false)
                            ->nullable()
                            ->after('starts_at')
                            ->live()
                            ->validationMessages([
                                'after' => __('Waktu berakhir harus lebih lambat dari waktu mulai.'),
                            ])
                            ->helperText(__('Kosongkan agar tema tetap tayang hingga dinonaktifkan secara manual. Website otomatis kembali ke tema standar setelah melewati waktu berakhir.')),
                    ]),

                Section::make(__('Kontrol Efek Visual & Modal Ucapan'))
                    ->description(__('Kendalikan elemen dekoratif secara terpisah. Area klinis kritis (IGD, Darurat, WhatsApp, dan logo resmi RS) selalu dilindungi otomatis.'))
                    ->columnSpanFull()
                    ->columns(3)
                    ->schema([
                        Toggle::make('snow_enabled')
                            ->label(__('Efek Salju / Partikel Ringan'))
                            ->default(true)
                            ->helperText(__('Otomatis nonaktif untuk pengunjung dengan preferensi reduced motion.')),

                        Toggle::make('ornaments_enabled')
                            ->label(__('Ornamen Dekoratif Tema'))
                            ->default(true)
                            ->helperText(__('Menampilkan aksen dekoratif pada header, hero, pembatas judul, dan footer.')),

                        Toggle::make('greeting_modal_enabled')
                            ->label(__('Modal Ucapan Musiman'))
                            ->default(true)
                            ->live()
                            ->helperText(__('Menampilkan kartu ucapan musiman pada kunjungan pertama sesuai jeda jam.')),
                    ]),

                Section::make(__('Kustomisasi Modal Ucapan (Opsional, ID & EN)'))
                    ->description(__('Biarkan kosong jika ingin memakai teks ucapan bawaan preset. Isi untuk menyesuaikan pesan promosi atau ucapan khusus rumah sakit.'))
                    ->columnSpanFull()
                    ->columns(2)
                    ->collapsible()
                    ->visible(fn (Get $get): bool => (bool) $get('greeting_modal_enabled'))
                    ->schema([
                        TextInput::make('greeting_badge.id')
                            ->label(__('Label Lencana (Indonesia)'))
                            ->placeholder(__('Contoh: Ucapan Natal RS Elisabeth'))
                            ->maxLength(80)
                            ->clearErrorOnInput(),

                        TextInput::make('greeting_badge.en')
                            ->label(__('Label Lencana (English)'))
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
                            ->placeholder(__('Pesan hangat untuk pasien dan keluarga dalam Bahasa Indonesia...'))
                            ->rows(3)
                            ->maxLength(500)
                            ->clearErrorOnInput(),

                        Textarea::make('greeting_message.en')
                            ->label(__('Pesan Ucapan (English)'))
                            ->placeholder(__('Warm seasonal message for patients and families in English...'))
                            ->rows(3)
                            ->maxLength(500)
                            ->clearErrorOnInput(),

                        TextInput::make('greeting_cta_label.id')
                            ->label(__('Teks Tombol CTA (Indonesia)'))
                            ->placeholder(__('Contoh: Lihat Promo Natal'))
                            ->maxLength(80)
                            ->clearErrorOnInput(),

                        TextInput::make('greeting_cta_label.en')
                            ->label(__('Teks Tombol CTA (English)'))
                            ->placeholder(__('Contoh: Explore Christmas Promos'))
                            ->maxLength(80)
                            ->clearErrorOnInput(),

                        TextInput::make('greeting_cta_url')
                            ->label(__('Tautan Tombol CTA (Opsional)'))
                            ->placeholder('/promotions')
                            ->maxLength(255)
                            ->clearErrorOnInput()
                            ->rules([
                                static fn (): Closure => static function (string $attribute, mixed $value, Closure $fail): void {
                                    if (! SiteTheme::isValidCtaUrl(is_string($value) ? $value : null)) {
                                        $fail(__('URL CTA harus berupa path internal (diawali /) atau tautan http/https yang valid.'));
                                    }
                                },
                            ])
                            ->helperText(__('Gunakan path internal seperti /promotions atau URL lengkap https://...')),

                        TextInput::make('greeting_frequency_hours')
                            ->label(__('Jeda Tampil Ulang Modal (Jam)'))
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->maxValue(720)
                            ->default(24)
                            ->required()
                            ->suffix(__('jam'))
                            ->clearErrorOnInput()
                            ->helperText(__('Batas waktu tunggu (1 sampai 720 jam) sebelum modal muncul lagi pada pengunjung yang sama.')),

                        FileUpload::make('greeting_artwork_path')
                            ->label(__('Artwork / Ilustrasi Modal (Opsional)'))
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
                            ->label(__('Teks Alt Gambar (Indonesia)'))
                            ->placeholder(__('Deskripsi singkat ilustrasi untuk aksesibilitas...'))
                            ->maxLength(160)
                            ->clearErrorOnInput(),

                        TextInput::make('greeting_artwork_alt.en')
                            ->label(__('Teks Alt Gambar (English)'))
                            ->placeholder(__('Brief illustration description for accessibility...'))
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
