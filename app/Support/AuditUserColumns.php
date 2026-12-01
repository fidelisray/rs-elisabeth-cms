<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Database\Schema\Blueprint;

/**
 * Helper definisi kolom audit aktor Hybrid Enterprise (FK user_id nullable + snapshot string)
 * agar konsisten di seluruh tabel domain yang memakai trait TracksAuditUsers.
 */
final class AuditUserColumns
{
    public static function add(Blueprint $table): void
    {
        $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
        $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
        $table->foreignId('deleted_by_user_id')->nullable()->constrained('users')->nullOnDelete();
        $table->string('created_by')->nullable();
        $table->string('updated_by')->nullable();
        $table->string('deleted_by')->nullable();
    }
}
