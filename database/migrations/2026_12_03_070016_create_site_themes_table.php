<?php

use App\Support\AuditUserColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('site_themes', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->string('theme_key', 50);
            $table->string('campaign_version', 80);
            $table->boolean('is_active')->default(false);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('snow_enabled')->default(true);
            $table->boolean('ornaments_enabled')->default(true);
            $table->boolean('greeting_modal_enabled')->default(true);
            $table->jsonb('greeting_badge')->nullable();
            $table->jsonb('greeting_title')->nullable();
            $table->jsonb('greeting_message')->nullable();
            $table->jsonb('greeting_cta_label')->nullable();
            $table->string('greeting_cta_url', 255)->nullable();
            $table->string('greeting_artwork_path', 255)->nullable();
            $table->jsonb('greeting_artwork_alt')->nullable();
            $table->unsignedSmallInteger('greeting_frequency_hours')->default(24);
            $table->timestamp('start_notified_at')->nullable();
            $table->timestamp('end_notified_at')->nullable();
            AuditUserColumns::add($table);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['is_active', 'deleted_at', 'starts_at', 'ends_at'], 'site_themes_active_schedule_idx');
            $table->index(['theme_key', 'deleted_at'], 'site_themes_preset_deleted_idx');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE site_themes ADD CONSTRAINT site_themes_schedule_range_check CHECK (starts_at IS NULL OR ends_at IS NULL OR ends_at > starts_at)');
            DB::statement('ALTER TABLE site_themes ADD CONSTRAINT site_themes_frequency_range_check CHECK (greeting_frequency_hours BETWEEN 1 AND 720)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('site_themes');
    }
};
