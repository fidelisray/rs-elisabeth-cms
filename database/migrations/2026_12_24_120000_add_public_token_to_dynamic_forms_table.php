<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dynamic_forms', function (Blueprint $table): void {
            $table->string('public_token', 32)->nullable()->after('slug');
        });

        $alphabet = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';
        $maxIndex = strlen($alphabet) - 1;
        $usedTokens = [];

        $existingIds = DB::table('dynamic_forms')->pluck('id');
        foreach ($existingIds as $id) {
            do {
                $token = '';
                for ($i = 0; $i < 24; $i++) {
                    $token .= $alphabet[random_int(0, $maxIndex)];
                }
            } while (isset($usedTokens[$token]));

            $usedTokens[$token] = true;

            DB::table('dynamic_forms')
                ->where('id', $id)
                ->update([
                    'public_token' => $token,
                    'is_public_listed' => false,
                ]);
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE dynamic_forms ALTER COLUMN public_token SET NOT NULL');
        } else {
            Schema::table('dynamic_forms', function (Blueprint $table): void {
                $table->string('public_token', 32)->nullable(false)->change();
            });
        }

        Schema::table('dynamic_forms', function (Blueprint $table): void {
            $table->unique('public_token', 'dynamic_forms_public_token_unique');
            $table->index(['created_by_user_id', 'deleted_at', 'updated_at'], 'dynamic_forms_owner_updated_idx');
        });
    }

    public function down(): void
    {
        Schema::table('dynamic_forms', function (Blueprint $table): void {
            $table->dropIndex('dynamic_forms_owner_updated_idx');
            $table->dropUnique('dynamic_forms_public_token_unique');
            $table->dropColumn('public_token');
        });
    }
};
