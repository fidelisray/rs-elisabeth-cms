<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\CrmLeadTopic;
use App\Models\User;
use App\Support\HardDeleteGuard;
use Illuminate\Auth\Access\HandlesAuthorization;

class CrmLeadTopicPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('ViewAny:CrmLeadTopic');
    }

    public function view(User $user, CrmLeadTopic $topic): bool
    {
        return $user->can('View:CrmLeadTopic');
    }

    public function create(User $user): bool
    {
        return $user->can('Create:CrmLeadTopic');
    }

    public function update(User $user, CrmLeadTopic $topic): bool
    {
        return $user->can('Update:CrmLeadTopic');
    }

    public function delete(User $user, CrmLeadTopic $topic): bool
    {
        return $user->can('Delete:CrmLeadTopic');
    }

    public function deleteAny(User $user): bool
    {
        return $user->can('DeleteAny:CrmLeadTopic') || $user->can('Delete:CrmLeadTopic');
    }

    public function restore(User $user, CrmLeadTopic $topic): bool
    {
        return $user->isSuperAdmin() && $user->can('Restore:CrmLeadTopic');
    }

    public function restoreAny(User $user): bool
    {
        return $user->isSuperAdmin()
            && ($user->can('RestoreAny:CrmLeadTopic') || $user->can('Restore:CrmLeadTopic'));
    }

    public function forceDelete(User $user, CrmLeadTopic $topic): bool
    {
        return $user->isSuperAdmin()
            && $user->can('ForceDelete:CrmLeadTopic')
            && HardDeleteGuard::isAllowedContext();
    }

    public function forceDeleteAny(User $user): bool
    {
        return $user->isSuperAdmin()
            && ($user->can('ForceDeleteAny:CrmLeadTopic') || $user->can('ForceDelete:CrmLeadTopic'))
            && HardDeleteGuard::isAllowedContext();
    }

    public function reorder(User $user): bool
    {
        return $user->can('Reorder:CrmLeadTopic') || $user->can('Update:CrmLeadTopic');
    }
}
