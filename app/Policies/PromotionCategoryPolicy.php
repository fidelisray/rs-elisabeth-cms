<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\PromotionCategory;
use App\Models\User;
use App\Support\HardDeleteGuard;
use Illuminate\Auth\Access\HandlesAuthorization;

class PromotionCategoryPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->can('ViewAny:PromotionCategory');
    }

    public function view(User $user, PromotionCategory $category): bool
    {
        return $user->can('View:PromotionCategory');
    }

    public function create(User $user): bool
    {
        return $user->can('Create:PromotionCategory');
    }

    public function update(User $user, PromotionCategory $category): bool
    {
        return $user->can('Update:PromotionCategory');
    }

    public function delete(User $user, PromotionCategory $category): bool
    {
        return $user->can('Delete:PromotionCategory');
    }

    public function deleteAny(User $user): bool
    {
        return $user->can('DeleteAny:PromotionCategory') || $user->can('Delete:PromotionCategory');
    }

    public function restore(User $user, PromotionCategory $category): bool
    {
        return $user->isSuperAdmin() && $user->can('Restore:PromotionCategory');
    }

    public function restoreAny(User $user): bool
    {
        return $user->isSuperAdmin()
            && ($user->can('RestoreAny:PromotionCategory') || $user->can('Restore:PromotionCategory'));
    }

    public function forceDelete(User $user, PromotionCategory $category): bool
    {
        return $user->isSuperAdmin()
            && $user->can('ForceDelete:PromotionCategory')
            && HardDeleteGuard::isAllowedContext();
    }

    public function forceDeleteAny(User $user): bool
    {
        return $user->isSuperAdmin()
            && ($user->can('ForceDeleteAny:PromotionCategory') || $user->can('ForceDelete:PromotionCategory'))
            && HardDeleteGuard::isAllowedContext();
    }

    public function reorder(User $user): bool
    {
        return $user->can('Reorder:PromotionCategory') || $user->can('Update:PromotionCategory');
    }
}
