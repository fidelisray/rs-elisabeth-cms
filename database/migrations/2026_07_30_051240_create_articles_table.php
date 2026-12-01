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
        Schema::create('articles', function (Blueprint $table): void {
            $table->id();
            $table->jsonb('title');
            $table->jsonb('slug');
            $table->string('image_path', 255)->nullable();
            $table->jsonb('shorts')->nullable();
            $table->jsonb('content');
            $table->jsonb('tags')->nullable();
            $table->string('author', 100)->nullable();
            $table->boolean('is_active')->default(false);
            $table->timestamp('published_at')->nullable();
            $table->timestamp('scheduled_notified_at')->nullable();
            $table->unsignedInteger('views')->default(0);
            $table->timestamps();
            $table->softDeletes();
            AuditUserColumns::add($table);

            $table->index(['is_active', 'published_at'], 'articles_active_schedule_idx');
            $table->index(['deleted_at', 'is_active', 'published_at'], 'articles_deleted_active_schedule_idx');
        });

        BilingualJsonConstraints::add('articles', ['title', 'slug', 'content'], ['shorts', 'tags']);
        TranslatedSlugIndexes::add('articles');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('articles');
    }
};
