<?php

namespace App\Models;

use App\Exceptions\UserAccessException;
use App\Models\Pivots\RolePermissionPivot;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Spatie\Permission\Models\Role as SpatieRole;
use Spatie\Permission\PermissionRegistrar;

/**
 * Role aplikasi. Mengunci role super_admin (K-7):
 * - tidak boleh dihapus,
 * - tidak boleh diganti namanya,
 * - permission-nya hanya boleh bertambah (lihat RolePermissionPivot).
 *
 * Didaftarkan di config/permission.php (models.role) sehingga dipakai Spatie
 * dan Filament Shield. Kode aplikasi harus memakai class ini, bukan
 * Spatie\Permission\Models\Role, agar penjaga selalu berlaku.
 */
class Role extends SpatieRole
{
    public const SUPER_ADMIN = 'super_admin';

    public const DEFAULT_GUARD = 'web';

    /**
     * Daftar guard autentikasi resmi yang diizinkan untuk role panel.
     *
     * @return list<string>
     */
    public static function allowedGuards(): array
    {
        $guards = array_values(array_keys((array) config('auth.guards', [])));

        return $guards !== [] ? $guards : [self::DEFAULT_GUARD];
    }

    protected static function booted(): void
    {
        static::creating(function (self $role): void {
            if (blank($role->guard_name)) {
                $role->guard_name = self::DEFAULT_GUARD;
            }

            if (! in_array($role->guard_name, self::allowedGuards(), true)) {
                throw new UserAccessException('Guard peran tidak valid. Sistem hanya mendukung guard autentikasi web.');
            }
        });

        static::deleting(function (self $role): void {
            if ($role->name === self::SUPER_ADMIN) {
                throw new UserAccessException('Role super_admin tidak boleh dihapus.');
            }
        });

        static::updating(function (self $role): void {
            $wasSuperAdmin = $role->getOriginal('name') === self::SUPER_ADMIN;

            if ($wasSuperAdmin && ($role->isDirty('name') || $role->isDirty('guard_name'))) {
                throw new UserAccessException('Role super_admin tidak boleh diubah namanya.');
            }

            if ($role->isDirty('guard_name') && ! in_array($role->guard_name, self::allowedGuards(), true)) {
                throw new UserAccessException('Guard peran tidak valid. Sistem hanya mendukung guard autentikasi web.');
            }
        });
    }

    public function permissions(): BelongsToMany
    {
        return parent::permissions()->using(RolePermissionPivot::class);
    }

    /**
     * Fallback aman ke model guard 'web' (User::class) apabila masih terdapat role lama
     * dengan guard_name tak terdaftar di config/auth.php sehingga tetap dapat dihapus bersih via UI.
     */
    public function users(): BelongsToMany
    {
        $guardName = (string) ($this->attributes['guard_name'] ?? config('auth.defaults.guard', self::DEFAULT_GUARD));
        $model = getModelForGuard($guardName) ?: getModelForGuard(self::DEFAULT_GUARD) ?: User::class;

        return $this->morphedByMany(
            $model,
            'model',
            (string) config('permission.table_names.model_has_roles', 'model_has_roles'),
            app(PermissionRegistrar::class)->pivotRole,
            (string) config('permission.column_names.model_morph_key', 'model_id'),
        );
    }
}
