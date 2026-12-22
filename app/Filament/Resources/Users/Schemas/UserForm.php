<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Filament\Support\FieldInfoHint;
use App\Models\Role;
use App\Models\User;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Hash;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label(__('Nama Lengkap'))
                    ->required()
                    ->clearErrorOnInput()
                    ->maxLength(255)
                    ->columnSpanFull(),

                TextInput::make('email')
                    ->label(__('Alamat Email'))
                    ->mutateStateForValidationUsing(fn (?string $state): string => User::normalizeEmail($state ?? ''))
                    ->dehydrateStateUsing(fn (?string $state): string => User::normalizeEmail($state ?? ''))
                    ->email()
                    ->required()
                    ->clearErrorOnInput()
                    ->unique(ignoreRecord: true)
                    ->columnSpanFull(),

                Toggle::make('is_active')
                    ->label(__('Akun Aktif'))
                    ->hint(FieldInfoHint::make(
                        fn (): string => __('Nonaktifkan untuk mencabut akses panel tanpa menghapus peran. Akun dapat diaktifkan kembali kapan saja.'),
                        fn (): string => __('Akun Aktif'),
                    ))
                    ->default(true)
                    ->disabled(fn (?User $record): bool => $record?->isSuperAdmin() ?? false)
                    ->columnSpanFull(),

                Select::make('roles')
                    // super_admin tidak pernah bisa dipilih di form (K-3): akun itu hanya
                    // dibuat oleh app:super-admin:init, dan hanya ada satu.
                    ->relationship(
                        'roles',
                        'name',
                        modifyQueryUsing: fn ($query) => $query
                            ->where('name', '!=', Role::SUPER_ADMIN)
                            ->where('guard_name', Role::DEFAULT_GUARD),
                    )
                    ->getOptionLabelFromRecordUsing(fn ($record) => str($record->name)->headline())
                    ->preload()
                    ->label(__('Peran / Jabatan'))
                    // Role akun super_admin terkunci (K-3, K-7): tidak ditampilkan sebagai opsi,
                    // jadi pada record itu field tidak wajib, tidak bisa diubah, dan tidak disimpan.
                    ->disabled(fn (?User $record): bool => $record?->isSuperAdmin() ?? false)
                    ->saved(fn (?User $record): bool => ! ($record?->isSuperAdmin() ?? false))
                    ->dehydrated(false)
                    ->required(fn (?User $record): bool => ! ($record?->isSuperAdmin() ?? false))
                    ->clearErrorOnChange(),

                // Password opsional saat mengedit akun staf biasa (bila diisi, pengguna wajib
                // mengganti password saat login berikutnya). Disembunyikan pada akun super_admin
                // agar perubahan password super_admin selalu melewati StrongNewPassword dan AuditLog.
                TextInput::make('password')
                    ->label(__('Kata Sandi'))
                    ->password()
                    ->hidden(fn (?User $record): bool => $record?->isSuperAdmin() ?? false)
                    ->dehydrated(fn (?string $state, string $operation): bool => filled($state) || $operation === 'create')
                    ->dehydrateStateUsing(function (?string $state, string $operation) {
                        if (filled($state)) {
                            return Hash::make($state);
                        }
                        if ($operation === 'create') {
                            return Hash::make('123456');
                        }

                        return null;
                    })
                    ->required(false)
                    ->hint(FieldInfoHint::make(
                        fn (): string => __('Kosongkan jika tidak ingin mengubah kata sandi. Untuk pengguna baru, kata sandi sementara otomatis "123456" dan wajib diganti saat login pertama.'),
                        fn (): string => __('Kata Sandi'),
                    ))
                    ->columnSpanFull(),
            ]);
    }
}
