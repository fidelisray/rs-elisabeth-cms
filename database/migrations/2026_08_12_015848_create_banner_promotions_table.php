<?php

use App\Support\AuditUserColumns;
use App\Support\BilingualJsonConstraints;
use App\Support\TranslatedSlugIndexes;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('banner_promotions', function (Blueprint $table): void {
            $table->id();
            $table->jsonb('title');
            $table->jsonb('slug');
            $table->string('image_path');
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
            AuditUserColumns::add($table);

            $table->index(['is_active', 'sort_order'], 'banner_promotions_active_sort_idx');
        });

        BilingualJsonConstraints::add('banner_promotions', ['title', 'slug']);
        TranslatedSlugIndexes::add('banner_promotions');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('banner_promotions');
    }
};
