<?php

declare(strict_types=1);

use App\Support\AuditUserColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('questionnaire_monthly_baselines', function (Blueprint $table): void {
            $table->id();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->string('questionnaire_type', 20);
            $table->string('question_code', 64);
            $table->decimal('positive_percent', 5, 2);
            $table->unsignedInteger('respondent_count')->nullable();
            $table->unsignedInteger('positive_count')->nullable();
            $table->string('source_note', 120)->default('excel_import');
            $table->timestamps();
            AuditUserColumns::add($table);

            $table->unique(
                ['year', 'month', 'questionnaire_type', 'question_code'],
                'qmb_year_month_type_code_unique'
            );
            $table->index(['year', 'questionnaire_type'], 'qmb_year_type_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('questionnaire_monthly_baselines');
    }
};
