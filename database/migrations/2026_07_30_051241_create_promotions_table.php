<?php

use App\Support\AuditUserColumns;
use App\Support\BilingualJsonConstraints;
use App\Support\TranslatedSlugIndexes;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('promotions', function (Blueprint $table): void {
            $table->id();
            $table->jsonb('title');
            $table->jsonb('slug');
            $table->jsonb('shorts')->nullable();
            $table->jsonb('description');
            $table->string('image_path')->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            AuditUserColumns::add($table);

            $table->index(['is_active', 'start_date', 'end_date'], 'promotions_active_dates_idx');
            $table->index(['deleted_at', 'is_active'], 'promotions_deleted_active_idx');
        });

        BilingualJsonConstraints::add('promotions', ['title', 'slug', 'description'], ['shorts']);
        TranslatedSlugIndexes::add('promotions');

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE promotions ADD CONSTRAINT promotions_date_range_check CHECK (start_date IS NULL OR end_date IS NULL OR end_date >= start_date)');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('promotions');
    }
};
