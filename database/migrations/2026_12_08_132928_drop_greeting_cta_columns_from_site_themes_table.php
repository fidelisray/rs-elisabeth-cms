<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $columnsToDrop = [];

        foreach (['greeting_cta_label', 'greeting_cta_url'] as $column) {
            if (Schema::hasColumn('site_themes', $column)) {
                $columnsToDrop[] = $column;
            }
        }

        if ($columnsToDrop !== []) {
            Schema::table('site_themes', function (Blueprint $table) use ($columnsToDrop): void {
                $table->dropColumn($columnsToDrop);
            });
        }
    }

    public function down(): void
    {
        Schema::table('site_themes', function (Blueprint $table): void {
            if (! Schema::hasColumn('site_themes', 'greeting_cta_label')) {
                $table->jsonb('greeting_cta_label')->nullable()->after('greeting_message');
            }

            if (! Schema::hasColumn('site_themes', 'greeting_cta_url')) {
                $table->string('greeting_cta_url', 255)->nullable()->after('greeting_cta_label');
            }
        });
    }
};
