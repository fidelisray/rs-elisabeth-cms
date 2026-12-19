<?php

declare(strict_types=1);

use App\Support\AuditUserColumns;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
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
            $table->softDeletes();
            AuditUserColumns::add($table);

            $table->index(['deleted_at', 'year', 'questionnaire_type'], 'qmb_year_type_index');
        });

        if (in_array(DB::getDriverName(), ['pgsql', 'sqlite'], true)) {
            DB::statement(
                'CREATE UNIQUE INDEX "qmb_year_month_type_code_unique" '
                .'ON "questionnaire_monthly_baselines" ("year", "month", "questionnaire_type", "question_code") '
                .'WHERE "deleted_at" IS NULL'
            );
        } else {
            Schema::table('questionnaire_monthly_baselines', function (Blueprint $table): void {
                $table->unique(
                    ['year', 'month', 'questionnaire_type', 'question_code'],
                    'qmb_year_month_type_code_unique'
                );
            });
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE questionnaire_monthly_baselines ADD CONSTRAINT qmb_questionnaire_type_check CHECK (questionnaire_type IN ('igd', 'rawat-jalan', 'rawat-inap'))");
            DB::statement('ALTER TABLE questionnaire_monthly_baselines ADD CONSTRAINT qmb_month_range_check CHECK (month BETWEEN 1 AND 12)');
            DB::statement('ALTER TABLE questionnaire_monthly_baselines ADD CONSTRAINT qmb_positive_percent_range_check CHECK (positive_percent >= 0 AND positive_percent <= 100)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('questionnaire_monthly_baselines');
    }
};
