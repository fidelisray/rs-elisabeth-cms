<?php

use App\Support\AuditUserColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kritik dan saran pasien dari Web Frontend (publik, anonim per akun),
     * kategori ternormalisasi (feedback_categories), dan timeline tindak lanjut append-only.
     */
    public function up(): void
    {
        Schema::create('feedbacks', function (Blueprint $table): void {
            $table->id();
            $table->string('ticket_number', 32)->unique();
            $table->string('reporter_name', 150);
            $table->string('relation_to_patient', 50);
            $table->string('relation_other', 150)->nullable();
            $table->string('patient_name', 150);
            $table->string('phone_number', 30);
            $table->string('category_other', 150)->nullable();
            $table->text('complaint_detail');
            $table->text('expected_solution');
            $table->string('locale', 5)->default('id');
            $table->string('source', 30)->default('web_public');
            $table->timestamp('submitted_at')->nullable()->index();
            $table->string('status', 20)->default('baru');
            $table->string('priority', 20)->default('medium')->index();
            $table->string('assigned_unit', 100)->nullable()->index();
            $table->string('assigned_unit_other', 150)->nullable();
            $table->timestamp('sla_due_at')->nullable()->index();
            $table->timestamp('resolved_at')->nullable()->index();
            $table->text('internal_note')->nullable();
            $table->timestamps();
            $table->softDeletes();
            AuditUserColumns::add($table);

            $table->index(['status', 'sla_due_at'], 'feedbacks_status_sla_due_at_index');
            $table->index(['deleted_at', 'submitted_at'], 'feedbacks_deleted_submitted_idx');
        });

        Schema::create('feedback_categories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('feedback_id')->constrained('feedbacks')->cascadeOnDelete();
            $table->string('category', 150)->index('feedback_categories_category_idx');

            $table->unique(['feedback_id', 'category'], 'feedback_categories_feedback_category_unique');
        });

        Schema::create('feedback_followups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('feedback_id')->constrained('feedbacks')->cascadeOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_name', 255)->nullable();
            $table->string('status_from', 20)->nullable();
            $table->string('status_to', 20);
            $table->string('priority_from', 20)->nullable();
            $table->string('priority_to', 20);
            $table->string('assigned_unit_from', 200)->nullable();
            $table->string('assigned_unit_to', 200)->nullable();
            $table->timestamp('sla_due_at_from')->nullable();
            $table->timestamp('sla_due_at_to')->nullable();
            $table->text('note')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('actor_user_id', 'feedback_followups_actor_user_id_idx');
            $table->index(['feedback_id', 'created_at'], 'feedback_followups_feedback_created_index');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE feedbacks ADD CONSTRAINT feedbacks_status_check CHECK (status IN ('baru', 'diproses', 'selesai'))");
            DB::statement("ALTER TABLE feedbacks ADD CONSTRAINT feedbacks_priority_check CHECK (priority IN ('low', 'medium', 'high', 'critical'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('feedback_followups');
        Schema::dropIfExists('feedback_categories');
        Schema::dropIfExists('feedbacks');
    }
};
