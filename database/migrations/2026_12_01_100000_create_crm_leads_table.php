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
        Schema::create('crm_leads', function (Blueprint $table): void {
            $table->id();
            $table->string('lead_code', 40)->unique();
            $table->string('full_name', 150);
            $table->string('phone_number', 30);
            $table->string('email', 150)->nullable();
            $table->text('message');
            $table->string('source_type', 40)->default('general');
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('source_title_snapshot', 255)->nullable();
            $table->string('utm_source', 100)->nullable();
            $table->string('utm_campaign', 150)->nullable();
            $table->string('locale', 10)->default('id');
            $table->string('source_channel', 40)->default('web_public');
            $table->string('status', 30)->default('new');
            $table->foreignId('assigned_to_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('follow_up_note')->nullable();
            $table->timestamp('submitted_at');
            $table->timestamp('contacted_at')->nullable();
            $table->timestamp('converted_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            AuditUserColumns::add($table);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'submitted_at'], 'crm_leads_status_submitted_idx');
            $table->index(['deleted_at', 'status', 'submitted_at'], 'crm_leads_deleted_status_submitted_idx');
            $table->index(['source_type', 'source_id'], 'crm_leads_source_idx');
            $table->index(['assigned_to_user_id', 'status'], 'crm_leads_assignee_status_idx');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE crm_leads ADD CONSTRAINT crm_leads_status_check CHECK (status IN ('new', 'contacted', 'qualified', 'converted', 'closed'))");
            DB::statement("ALTER TABLE crm_leads ADD CONSTRAINT crm_leads_source_type_check CHECK (source_type IN ('promotion', 'facility_service', 'room_facility', 'general'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_leads');
    }
};
