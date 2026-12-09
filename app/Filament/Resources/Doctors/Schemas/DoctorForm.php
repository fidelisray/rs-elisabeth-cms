<?php

namespace App\Filament\Resources\Doctors\Schemas;

use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class DoctorForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('Identitas Resmi Dokter (API Internal RS)'))
                    ->description(__('Data identitas bersumber dari API internal RS (Read-Only) dan disinkronkan secara otomatis.'))
                    ->columnSpanFull()
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->label(__('Nama Lengkap & Gelar'))
                            ->disabled()
                            ->dehydrated(false),

                        TextInput::make('paramedic_code')
                            ->label(__('Kode Paramedis (ID SIMRS)'))
                            ->disabled()
                            ->dehydrated(false),

                        TextInput::make('specialty_name')
                            ->label(__('Spesialisasi'))
                            ->disabled()
                            ->dehydrated(false),

                        TextInput::make('service_unit_name')
                            ->label(__('Unit / Poliklinik Layanan'))
                            ->disabled()
                            ->dehydrated(false),
                    ]),

                Section::make(__('Biografi / Tentang Dokter'))
                    ->description(__('Lengkapi ringkasan profil dokter dalam Bahasa Indonesia dan Bahasa Inggris. Apabila salah satu bahasa diisi, bahasa pasangannya wajib dilengkapi.'))
                    ->columnSpanFull()
                    ->columns(2)
                    ->schema([
                        Textarea::make('bio.id')
                            ->label(__('Biografi / Tentang Dokter (Indonesia)'))
                            ->placeholder(__('Dokter spesialis dengan fokus layanan klinis dan pendampingan pasien secara menyeluruh...'))
                            ->rows(4)
                            ->clearErrorOnInput(),

                        Textarea::make('bio.en')
                            ->label(__('Biografi / Tentang Dokter (English)'))
                            ->placeholder(__('Specialist physician focused on comprehensive clinical care and patient guidance...'))
                            ->rows(4)
                            ->clearErrorOnInput(),
                    ]),

                Section::make(__('Fokus Keahlian / Subspesialisasi'))
                    ->description(__('Daftar fokus keahlian, subspesialisasi, atau tindakan klinis unggulan yang melengkapi spesialisasi resmi SIMRS.'))
                    ->columnSpanFull()
                    ->schema([
                        Repeater::make('specializations')
                            ->label(__('Daftar Fokus Keahlian'))
                            ->schema([
                                TextInput::make('name.id')
                                    ->label(__('Fokus Keahlian (Indonesia)'))
                                    ->placeholder(__('Contoh: Intervensi Koroner, Ekokardiografi'))
                                    ->required()
                                    ->maxLength(150)
                                    ->clearErrorOnInput(),

                                TextInput::make('name.en')
                                    ->label(__('Fokus Keahlian (English)'))
                                    ->placeholder(__('Contoh: Coronary Intervention, Echocardiography'))
                                    ->required()
                                    ->maxLength(150)
                                    ->clearErrorOnInput(),
                            ])
                            ->columns(2)
                            ->defaultItems(0)
                            ->addActionLabel(__('+ Tambah Fokus Keahlian'))
                            ->collapsible()
                            ->reorderable()
                            ->itemLabel(fn (array $state): ?string => $state['name']['id'] ?? $state['name']['en'] ?? null)
                            ->columnSpanFull(),
                    ]),

                Section::make(__('Riwayat Pendidikan'))
                    ->description(__('Cantumkan riwayat pendidikan kedokteran dan spesialisasi secara berurutan agar mudah dipindai pasien pada modal profil dokter.'))
                    ->columnSpanFull()
                    ->schema([
                        Repeater::make('education')
                            ->label(__('Daftar Riwayat Pendidikan'))
                            ->schema([
                                TextInput::make('degree.id')
                                    ->label(__('Program / Gelar (Indonesia, Opsional)'))
                                    ->placeholder(__('Contoh: Spesialis Penyakit Dalam (Sp.PD)'))
                                    ->required(fn (Get $get): bool => filled($get('degree.en')))
                                    ->maxLength(150)
                                    ->clearErrorOnInput(),

                                TextInput::make('degree.en')
                                    ->label(__('Program / Gelar (English, Opsional)'))
                                    ->placeholder(__('Contoh: Internal Medicine Specialist'))
                                    ->required(fn (Get $get): bool => filled($get('degree.id')))
                                    ->maxLength(150)
                                    ->clearErrorOnInput(),

                                TextInput::make('institution.id')
                                    ->label(__('Institusi / Universitas (Indonesia)'))
                                    ->placeholder(__('Contoh: Universitas Diponegoro'))
                                    ->required()
                                    ->maxLength(180)
                                    ->clearErrorOnInput(),

                                TextInput::make('institution.en')
                                    ->label(__('Institusi / Universitas (English)'))
                                    ->placeholder(__('Contoh: Diponegoro University'))
                                    ->required()
                                    ->maxLength(180)
                                    ->clearErrorOnInput(),

                                TextInput::make('year')
                                    ->label(__('Tahun Lulus / Periode (Opsional)'))
                                    ->placeholder(__('Contoh: 2016 atau 2012 - 2016'))
                                    ->maxLength(20)
                                    ->clearErrorOnInput()
                                    ->columnSpanFull(),
                            ])
                            ->columns(2)
                            ->defaultItems(0)
                            ->addActionLabel(__('+ Tambah Riwayat Pendidikan'))
                            ->collapsible()
                            ->reorderable()
                            ->itemLabel(function (array $state): ?string {
                                $primary = $state['degree']['id'] ?? $state['institution']['id'] ?? $state['institution']['en'] ?? null;
                                $year = $state['year'] ?? null;

                                if ($primary === null || trim((string) $primary) === '') {
                                    return null;
                                }

                                return filled($year) ? "{$primary} ({$year})" : (string) $primary;
                            })
                            ->columnSpanFull(),
                    ]),

                Section::make(__('Sertifikat & Penghargaan (Opsional)'))
                    ->description(__('Bagian ini bersifat opsional dan tidak mengurangi indikator kelengkapan profil dokter apabila dibiarkan kosong.'))
                    ->columnSpanFull()
                    ->schema([
                        Repeater::make('certifications')
                            ->label(__('Daftar Sertifikat & Penghargaan'))
                            ->schema([
                                TextInput::make('title.id')
                                    ->label(__('Nama Sertifikat / Penghargaan (Indonesia)'))
                                    ->placeholder(__('Contoh: Fellowship Kardiologi Intervensi'))
                                    ->required()
                                    ->maxLength(180)
                                    ->clearErrorOnInput(),

                                TextInput::make('title.en')
                                    ->label(__('Nama Sertifikat / Penghargaan (English)'))
                                    ->placeholder(__('Contoh: Interventional Cardiology Fellowship'))
                                    ->required()
                                    ->maxLength(180)
                                    ->clearErrorOnInput(),

                                TextInput::make('issuer.id')
                                    ->label(__('Lembaga Penerbit (Indonesia, Opsional)'))
                                    ->placeholder(__('Contoh: Perhimpunan Dokter Spesialis Kardiovaskular Indonesia (PERKI)'))
                                    ->required(fn (Get $get): bool => filled($get('issuer.en')))
                                    ->maxLength(150)
                                    ->clearErrorOnInput(),

                                TextInput::make('issuer.en')
                                    ->label(__('Lembaga Penerbit (English, Opsional)'))
                                    ->placeholder(__('Contoh: Indonesian Heart Association (PERKI)'))
                                    ->required(fn (Get $get): bool => filled($get('issuer.id')))
                                    ->maxLength(150)
                                    ->clearErrorOnInput(),

                                TextInput::make('year')
                                    ->label(__('Tahun (Opsional)'))
                                    ->placeholder(__('Contoh: 2022'))
                                    ->maxLength(20)
                                    ->clearErrorOnInput()
                                    ->columnSpanFull(),
                            ])
                            ->columns(2)
                            ->defaultItems(0)
                            ->addActionLabel(__('+ Tambah Sertifikat / Penghargaan'))
                            ->collapsible()
                            ->reorderable()
                            ->itemLabel(function (array $state): ?string {
                                $title = $state['title']['id'] ?? $state['title']['en'] ?? null;
                                $year = $state['year'] ?? null;

                                if ($title === null || trim((string) $title) === '') {
                                    return null;
                                }

                                return filled($year) ? "{$title} ({$year})" : (string) $title;
                            })
                            ->columnSpanFull(),
                    ]),

                Section::make(__('Status Tampil di Website'))
                    ->columnSpanFull()
                    ->schema([
                        Toggle::make('is_active')
                            ->label(__('Tampilkan Profil Dokter di Website'))
                            ->helperText(__('Jika dinonaktifkan, profil dokter tidak akan ditampilkan pada website publik.'))
                            ->default(true),
                    ]),
            ]);
    }
}
