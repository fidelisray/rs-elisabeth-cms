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
        Schema::create('room_facilities', function (Blueprint $table): void {
            $table->id();
            $table->jsonb('name');
            $table->jsonb('slug');
            $table->jsonb('tagline');
            $table->jsonb('description');
            $table->string('room_size', 50)->nullable();
            $table->string('bed_count', 50)->nullable();
            $table->string('max_companion', 50)->nullable();
            $table->string('image_path')->nullable();
            $table->jsonb('amenities')->nullable();
            $table->jsonb('highlight_tags')->nullable();
            $table->jsonb('whatsapp_text')->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
            AuditUserColumns::add($table);

            $table->index(['is_active', 'sort_order'], 'room_facilities_active_sort_idx');
        });

        BilingualJsonConstraints::add('room_facilities', ['name', 'slug', 'tagline', 'description'], ['whatsapp_text']);
        TranslatedSlugIndexes::add('room_facilities');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('room_facilities');
    }
};
