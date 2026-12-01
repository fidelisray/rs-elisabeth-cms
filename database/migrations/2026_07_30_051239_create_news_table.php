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
        Schema::create('news', function (Blueprint $table): void {
            $table->id();
            $table->jsonb('title');
            $table->jsonb('slug');
            $table->string('author', 100)->nullable();
            $table->jsonb('shorts')->nullable();
            $table->jsonb('category')->nullable();
            $table->jsonb('content');
            $table->string('image_path')->nullable();
            $table->boolean('is_published')->default(false);
            $table->timestamp('published_at')->nullable();
            $table->timestamp('scheduled_notified_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            AuditUserColumns::add($table);

            $table->index(['is_published', 'published_at'], 'news_published_schedule_idx');
            $table->index(['deleted_at', 'is_published', 'published_at'], 'news_deleted_published_schedule_idx');
        });

        BilingualJsonConstraints::add('news', ['title', 'slug', 'content'], ['shorts', 'category']);
        TranslatedSlugIndexes::add('news');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('news');
    }
};
