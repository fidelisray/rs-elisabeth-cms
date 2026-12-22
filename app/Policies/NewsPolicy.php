<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\News;
use App\Support\HardDeleteGuard;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

class NewsPolicy
{
    use HandlesAuthorization;

    /**
     * Restore dan hard delete hanya untuk super_admin (I18N-9.2, I-15).
     */
    private function isSuperAdmin(AuthUser $authUser): bool
    {
        return method_exists($authUser, 'hasRole') && $authUser->hasRole('super_admin');
    }

    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:News');
    }

    public function view(AuthUser $authUser, News $news): bool
    {
        return $authUser->can('View:News');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:News');
    }

    public function update(AuthUser $authUser, News $news): bool
    {
        return $authUser->can('Update:News');
    }

    public function delete(AuthUser $authUser, News $news): bool
    {
        return $authUser->can('Delete:News');
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('DeleteAny:News');
    }

    public function restore(AuthUser $authUser, News $news): bool
    {
        return $this->isSuperAdmin($authUser) && $authUser->can('Restore:News');
    }

    public function forceDelete(AuthUser $authUser, News $news): bool
    {
        return $this->isSuperAdmin($authUser)
            && $authUser->can('ForceDelete:News')
            && HardDeleteGuard::isAllowedContext();
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $this->isSuperAdmin($authUser)
            && $authUser->can('ForceDeleteAny:News')
            && HardDeleteGuard::isAllowedContext();
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $this->isSuperAdmin($authUser) && $authUser->can('RestoreAny:News');
    }

    public function replicate(AuthUser $authUser, News $news): bool
    {
        return $authUser->can('Replicate:News');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:News');
    }
}
