<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\CrmLead;
use App\Models\User;
use App\Support\HardDeleteGuard;
use Illuminate\Auth\Access\HandlesAuthorization;

class CrmLeadPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('ViewAny:CrmLead');
    }

    public function view(User $user, CrmLead $lead): bool
    {
        return $user->can('View:CrmLead');
    }

    /**
     * Prospek hanya masuk melalui endpoint publik /api/v1/cms/leads (tanpa input manual di panel).
     */
    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, CrmLead $lead): bool
    {
        return $user->can('Update:CrmLead');
    }

    public function delete(User $user, CrmLead $lead): bool
    {
        return $user->isSuperAdmin() && $user->can('Delete:CrmLead');
    }

    public function deleteAny(User $user): bool
    {
        return $user->isSuperAdmin() && $user->can('Delete:CrmLead');
    }

    public function restore(User $user, CrmLead $lead): bool
    {
        return $user->isSuperAdmin() && $user->can('Restore:CrmLead');
    }

    public function restoreAny(User $user): bool
    {
        return $user->isSuperAdmin() && $user->can('Restore:CrmLead');
    }

    public function forceDelete(User $user, CrmLead $lead): bool
    {
        return $user->isSuperAdmin()
            && $user->can('ForceDelete:CrmLead')
            && HardDeleteGuard::isAllowedContext();
    }

    public function forceDeleteAny(User $user): bool
    {
        return $user->isSuperAdmin()
            && $user->can('ForceDelete:CrmLead')
            && HardDeleteGuard::isAllowedContext();
    }

    public function export(User $user): bool
    {
        return $user->can('Export:CrmLead');
    }
}
