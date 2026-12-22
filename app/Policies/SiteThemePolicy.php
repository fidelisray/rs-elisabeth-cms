<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\SiteTheme;
use App\Support\HardDeleteGuard;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

class SiteThemePolicy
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
        return $authUser->can('ViewAny:SiteTheme');
    }

    public function view(AuthUser $authUser, SiteTheme $siteTheme): bool
    {
        return $authUser->can('View:SiteTheme');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:SiteTheme');
    }

    public function update(AuthUser $authUser, SiteTheme $siteTheme): bool
    {
        return $authUser->can('Update:SiteTheme');
    }

    public function delete(AuthUser $authUser, SiteTheme $siteTheme): bool
    {
        return $authUser->can('Delete:SiteTheme');
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return $authUser->can('DeleteAny:SiteTheme');
    }

    public function restore(AuthUser $authUser, SiteTheme $siteTheme): bool
    {
        return $this->isSuperAdmin($authUser) && $authUser->can('Restore:SiteTheme');
    }

    public function forceDelete(AuthUser $authUser, SiteTheme $siteTheme): bool
    {
        return $this->isSuperAdmin($authUser)
            && $authUser->can('ForceDelete:SiteTheme')
            && HardDeleteGuard::isAllowedContext();
    }

    public function forceDeleteAny(AuthUser $authUser): bool
    {
        return $this->isSuperAdmin($authUser)
            && $authUser->can('ForceDeleteAny:SiteTheme')
            && HardDeleteGuard::isAllowedContext();
    }

    public function restoreAny(AuthUser $authUser): bool
    {
        return $this->isSuperAdmin($authUser) && $authUser->can('RestoreAny:SiteTheme');
    }

    public function replicate(AuthUser $authUser, SiteTheme $siteTheme): bool
    {
        return $authUser->can('Replicate:SiteTheme');
    }

    public function reorder(AuthUser $authUser): bool
    {
        return $authUser->can('Reorder:SiteTheme');
    }
}
