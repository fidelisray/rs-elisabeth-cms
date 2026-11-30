<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('news', function (Blueprint $table): void {
            $table->timestamp('published_at')->nullable()->after('is_published');
            $table->timestamp('scheduled_notified_at')->nullable()->after('published_at');
            $table->index(['is_published', 'published_at'], 'news_published_schedule_idx');
        });

        Schema::table('articles', function (Blueprint $table): void {
            $table->timestamp('published_at')->nullable()->after('is_active');
            $table->timestamp('scheduled_notified_at')->nullable()->after('published_at');
            $table->index(['is_active', 'published_at'], 'articles_active_schedule_idx');
        });
    }

    public function down(): void
    {
        Schema::table('news', function (Blueprint $table): void {
            $table->dropIndex('news_published_schedule_idx');
            $table->dropColumn(['published_at', 'scheduled_notified_at']);
        });

        Schema::table('articles', function (Blueprint $table): void {
            $table->dropIndex('articles_active_schedule_idx');
            $table->dropColumn(['published_at', 'scheduled_notified_at']);
        });
    }
};
