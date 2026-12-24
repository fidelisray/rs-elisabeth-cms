<?php

declare(strict_types=1);

namespace App\Filament\Resources\DynamicForms\Actions;

use App\Models\DynamicForm;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Gate;

final class DynamicFormGovernanceActions
{
    public static function regenerateLinkAction(string $name = 'regenerateLink'): Action
    {
        return Action::make($name)
            ->label(__('Buat Ulang Tautan'))
            ->icon(Heroicon::OutlinedArrowPath)
            ->color('warning')
            ->requiresConfirmation()
            ->modalHeading(__('Buat Ulang Tautan Formulir'))
            ->modalDescription(__('Tautan publik dan QR Code lama akan langsung berhenti berfungsi. Semua respons yang sudah masuk tetap aman tersimpan. Anda perlu membagikan tautan atau mencetak QR Code baru kepada responden.'))
            ->modalSubmitActionLabel(__('Ya, Buat Tautan Baru'))
            ->authorize(fn (DynamicForm $record): bool => Gate::allows('regenerateLink', $record))
            ->visible(fn (DynamicForm $record): bool => ! $record->trashed() && Gate::allows('regenerateLink', $record))
            ->action(function (DynamicForm $record): void {
                $record->regeneratePublicToken();
                $record->refresh();

                Notification::make()
                    ->title(__('Tautan baru formulir berhasil dibuat'))
                    ->body(__('Tautan dan QR Code lama sudah tidak berlaku. Buka Tautan & QR Code untuk menyalin tautan terbaru.'))
                    ->success()
                    ->send();
            });
    }

    public static function transferOwnershipAction(string $name = 'transferOwnership'): Action
    {
        return Action::make($name)
            ->label(__('Alihkan Kepemilikan'))
            ->icon(Heroicon::OutlinedUserPlus)
            ->color('gray')
            ->authorize(fn (DynamicForm $record): bool => Gate::allows('transferOwnership', $record))
            ->visible(fn (DynamicForm $record): bool => Gate::allows('transferOwnership', $record))
            ->modalHeading(__('Alihkan Kepemilikan Formulir'))
            ->modalDescription(__('Formulir beserta seluruh respons dan analitiknya akan berpindah ke akun pengguna terpilih. Pemilik sebelumnya tidak lagi dapat mengakses formulir ini.'))
            ->modalSubmitActionLabel(__('Alihkan Kepemilikan'))
            ->schema([
                Select::make('new_owner_id')
                    ->label(__('Pemilik Baru'))
                    ->options(fn (DynamicForm $record): array => User::query()
                        ->where('is_active', true)
                        ->when($record->created_by_user_id !== null, fn ($q) => $q->where('id', '!=', $record->created_by_user_id))
                        ->orderBy('name')
                        ->get(['id', 'name', 'email'])
                        ->mapWithKeys(fn (User $user): array => [
                            $user->id => $user->name.' ('.$user->email.')',
                        ])
                        ->all())
                    ->searchable()
                    ->preload()
                    ->required(),
            ])
            ->action(function (DynamicForm $record, array $data): void {
                $newOwner = User::query()
                    ->where('is_active', true)
                    ->find((int) ($data['new_owner_id'] ?? 0));

                if (! $newOwner) {
                    Notification::make()
                        ->danger()
                        ->title(__('Pengguna tujuan tidak ditemukan atau tidak aktif'))
                        ->send();

                    return;
                }

                $record->transferOwnership($newOwner);
                $record->refresh();

                Notification::make()
                    ->title(__('Kepemilikan formulir berhasil dialihkan'))
                    ->body(__('Formulir kini dimiliki oleh :owner.', ['owner' => $newOwner->name]))
                    ->success()
                    ->send();
            });
    }
}
