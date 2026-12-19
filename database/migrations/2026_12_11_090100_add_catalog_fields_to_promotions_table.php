<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            // Hindari table-rebuild SQLite karena promotions memiliki expression unique index pada slug->en/id.
            DB::statement('ALTER TABLE "promotions" ADD COLUMN "promotion_category_id" integer null references "promotion_categories"("id") on delete set null');

            Schema::table('promotions', function (Blueprint $table): void {
                $table->jsonb('price_items')->nullable();
                $table->boolean('is_featured')->default(false);

                $table->index('promotion_category_id', 'promotions_category_id_idx');
                $table->index(['is_active', 'is_featured'], 'promotions_active_featured_idx');
            });

            DB::statement('CREATE UNIQUE INDEX "promotions_single_featured_unique" ON "promotions" ("is_featured") WHERE "is_featured" = 1 AND "deleted_at" IS NULL');

            return;
        }

        Schema::table('promotions', function (Blueprint $table): void {
            $table->foreignId('promotion_category_id')
                ->nullable()
                ->after('id')
                ->constrained('promotion_categories')
                ->nullOnDelete();
            $table->jsonb('price_items')->nullable()->after('description');
            $table->boolean('is_featured')->default(false)->after('is_active');

            $table->index('promotion_category_id', 'promotions_category_id_idx');
            $table->index(['is_active', 'is_featured'], 'promotions_active_featured_idx');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE UNIQUE INDEX "promotions_single_featured_unique" ON "promotions" ("is_featured") WHERE "is_featured" = true AND "deleted_at" IS NULL');
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['pgsql', 'sqlite'], true)) {
            DB::statement('DROP INDEX IF EXISTS "promotions_single_featured_unique"');
        }

        Schema::table('promotions', function (Blueprint $table): void {
            $table->dropIndex('promotions_active_featured_idx');
            $table->dropIndex('promotions_category_id_idx');

            if (DB::getDriverName() === 'sqlite') {
                $table->dropColumn(['promotion_category_id', 'price_items', 'is_featured']);

                return;
            }

            $table->dropConstrainedForeignId('promotion_category_id');
            $table->dropColumn(['price_items', 'is_featured']);
        });
    }
};
