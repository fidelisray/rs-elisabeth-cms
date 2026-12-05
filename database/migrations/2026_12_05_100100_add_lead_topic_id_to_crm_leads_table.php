<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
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
    }

    public function down(): void
    {
        Schema::table('crm_leads', function (Blueprint $table): void {
            $table->dropIndex('crm_leads_lead_topic_id_idx');
            $table->dropConstrainedForeignId('lead_topic_id');
        });
    }
};
