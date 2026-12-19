<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('crm_leads', function (Blueprint $table): void {
            $table->foreignId('lead_topic_id')
                ->nullable()
                ->after('source_id')
                ->constrained('crm_lead_topics')
                ->nullOnDelete();

            $table->index('lead_topic_id', 'crm_leads_lead_topic_id_idx');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE crm_leads ADD CONSTRAINT crm_leads_source_exclusivity_check CHECK ((source_type = 'general' AND source_id IS NULL) OR (source_type <> 'general' AND lead_topic_id IS NULL))");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE crm_leads DROP CONSTRAINT IF EXISTS crm_leads_source_exclusivity_check');
        }

        Schema::table('crm_leads', function (Blueprint $table): void {
            $table->dropIndex('crm_leads_lead_topic_id_idx');
            $table->dropConstrainedForeignId('lead_topic_id');
        });
    }
};
