<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\PoliReference;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

/**
 * Kebijakan akses Referensi Poli Online (mirror read-only dbo.ref_poli_online).
 * Seluruh aksi create/update/delete/restore/forceDelete ditutup agar data tidak
 * pernah menyimpang dari sumber portal RegOnline.
 */
class PoliReferencePolicy
{
    use HandlesAuthorization;

    private function isSuperAdmin(AuthUser $authUser): bool
    {
        return method_exists($authUser, 'hasRole') && $authUser->hasRole('super_admin');
    }

    public function viewAny(AuthUser $authUser): bool
    {
        return $this->isSuperAdmin($authUser) || $authUser->can('ViewAny:PoliReference');
    }

    public function view(AuthUser $authUser, PoliReference $poliReference): bool
    {
        return $this->isSuperAdmin($authUser) || $authUser->can('View:PoliReference');
    }

    public function sync(AuthUser $authUser): bool
    {
        return $this->isSuperAdmin($authUser) || $authUser->can('Sync:PoliReference');
    }

    public function create(AuthUser $authUser): bool
    {
        return false;
    }

    public function update(AuthUser $authUser, PoliReference $poliReference): bool
    {
        return false;
    }

    public function delete(AuthUser $authUser, PoliReference $poliReference): bool
    {
        return false;
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return false;
    }

    public function restore(AuthUser $authUser, PoliReference $poliReference): bool
    {
        return false;
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return false;
    }

    public function forceDelete(AuthUser $authUser, PoliReference $poliReference): bool
    {
        return false;
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return false;
    }

    public function replicate(AuthUser $authUser, PoliReference $poliReference): bool
    {
        return false;
    }

    public function reorder(AuthUser $authUser): bool
    {
        return false;
    }
}
