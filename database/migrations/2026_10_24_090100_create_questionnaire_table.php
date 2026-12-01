<?php

use App\Support\AuditUserColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Jawaban kuesioner kepuasan pasien beserta agregat precomputed untuk analitik grafik live.
     */
    public function up(): void
    {
        Schema::create('questionnaire_responses', function (Blueprint $table): void {
            $table->id();
            $table->string('questionnaire_type', 20)->index();
            $table->string('age_group', 20);
            $table->string('gender', 20);
            $table->string('payment_method', 40);
            $table->jsonb('ratings');
            $table->unsignedSmallInteger('positive_answers_count')->default(0);
            $table->unsignedSmallInteger('total_answers_count')->default(0);
            $table->text('suggestions')->nullable();
            $table->string('locale', 5)->default('id');
            $table->string('source', 30)->default('qr_barcode');
            $table->timestamp('submitted_at')->nullable()->index();
            $table->timestamps();
            $table->softDeletes();
            AuditUserColumns::add($table);

            $table->index(['questionnaire_type', 'submitted_at'], 'qr_type_submitted_at_index');
            $table->index(['deleted_at', 'submitted_at'], 'qr_deleted_submitted_at_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('questionnaire_responses');
    }
};
