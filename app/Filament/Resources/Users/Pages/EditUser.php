<?php

namespace App\Filament\Resources\Users\Pages;

use App\Actions\RevokeUserSessions;
use App\Filament\Resources\Users\UserResource;
use App\Models\AuditLog;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    private bool $wasActive = true;

    private bool $passwordChanged = false;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()
                ->hidden(fn (): bool => $this->getRecord()->isSuperAdmin()),
        ];
    }

    /**
     * Bila password diubah oleh admin melalui halaman Edit, pemilik akun
     * wajib menggantinya pada login berikutnya (K-8, K-9).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        /** @var User $record */
        $record = $this->getRecord();
        $this->wasActive = (bool) $record->is_active;
        $this->passwordChanged = ! $record->isSuperAdmin() && filled($data['password'] ?? null);

        if ($this->passwordChanged) {
            $data['must_change_password'] = true;
        }

        return $data;
    }

    protected function afterSave(): void
    {
        /** @var User $record */
        $record = $this->getRecord();

        if ($record->isSuperAdmin()) {
            return;
        }

        $isNowActive = (bool) $record->is_active;

        if ($this->wasActive && ! $isNowActive) {
            app(RevokeUserSessions::class)->handle($record);
            AuditLog::record('user.deactivated', $record, [
                'source' => 'panel',
            ]);
        } elseif (! $this->wasActive && $isNowActive) {
            AuditLog::record('user.activated', $record, [
                'source' => 'panel',
            ]);
        }

        if ($this->passwordChanged) {
            app(RevokeUserSessions::class)->handle($record);
            AuditLog::record('user.password_reset', $record, [
                'source' => 'panel',
            ]);
        }
    }
}
