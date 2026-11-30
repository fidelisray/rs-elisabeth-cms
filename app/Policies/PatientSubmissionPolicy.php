<?php

namespace App\Policies;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Submission pasien: hanya role aktif guard web yang memegang izin ViewAny/View terkait (atau super_admin).
 * Tidak dapat dibuat, diubah, atau dihapus manual dari panel.
 */
abstract class PatientSubmissionPolicy
{
    abstract protected function permissionSubject(): string;

    public function viewAny(User $user): bool
    {
        if (! $user->is_active || ! $user->roles()->where('guard_name', Role::DEFAULT_GUARD)->exists()) {
            return false;
        }

        return $user->isSuperAdmin() || $user->can('ViewAny:'.$this->permissionSubject());
    }

    public function view(User $user, Model $record): bool
    {
        if (! $user->is_active || ! $user->roles()->where('guard_name', Role::DEFAULT_GUARD)->exists()) {
            return false;
        }

        return $user->isSuperAdmin() || $user->can('View:'.$this->permissionSubject());
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, Model $record): bool
    {
        return false;
    }

    public function delete(User $user, Model $record): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function restore(User $user, Model $record): bool
    {
        return false;
    }

    public function restoreAny(User $user): bool
    {
        return false;
    }

    public function forceDelete(User $user, Model $record): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }

    public function replicate(User $user, Model $record): bool
    {
        return false;
    }
}
