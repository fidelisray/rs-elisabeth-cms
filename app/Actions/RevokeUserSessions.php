<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Mencabut seluruh sesi aktif milik akun pengguna pada tabel sessions.
 */
final class RevokeUserSessions
{
    public function handle(User $user): int
    {
        $table = (string) config('session.table', 'sessions');

        if ($table === '' || ! Schema::hasTable($table)) {
            return 0;
        }

        return DB::table($table)
            ->where('user_id', $user->getKey())
            ->delete();
    }
}
