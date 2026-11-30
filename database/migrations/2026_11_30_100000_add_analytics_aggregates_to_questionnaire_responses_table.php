<?php

declare(strict_types=1);

use App\Services\FeedbackService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('questionnaire_responses', function (Blueprint $table): void {
            $table->unsignedSmallInteger('positive_answers_count')->default(0);
            $table->unsignedSmallInteger('total_answers_count')->default(0);

            $table->index(['questionnaire_type', 'submitted_at'], 'qr_type_submitted_at_index');
            $table->index(['deleted_at', 'submitted_at'], 'qr_deleted_submitted_at_index');
        });

        $this->backfillAnswerCounts();
    }

    public function down(): void
    {
        Schema::table('questionnaire_responses', function (Blueprint $table): void {
            $table->dropIndex('qr_type_submitted_at_index');
            $table->dropIndex('qr_deleted_submitted_at_index');
            $table->dropColumn([
                'positive_answers_count',
                'total_answers_count',
            ]);
        });
    }

    /**
     * Hitung dan simpan jumlah jawaban positif/total untuk data kuesioner eksisting
     * agar agregasi grafik dapat dijalankan murni di SQL (O(log N)) lintas SQLite dan PG15.
     */
    private function backfillAnswerCounts(): void
    {
        DB::table('questionnaire_responses')
            ->select(['id', 'ratings'])
            ->orderBy('id')
            ->chunkById(500, function ($rows): void {
                foreach ($rows as $row) {
                    $ratings = is_string($row->ratings)
                        ? json_decode($row->ratings, true)
                        : (is_array($row->ratings) ? $row->ratings : []);

                    if (! is_array($ratings)) {
                        $ratings = [];
                    }

                    $total = 0;
                    $positive = 0;

                    foreach ($ratings as $scale) {
                        $total++;
                        if (in_array($scale, FeedbackService::POSITIVE_SCALES, true)) {
                            $positive++;
                        }
                    }

                    DB::table('questionnaire_responses')
                        ->where('id', $row->id)
                        ->update([
                            'positive_answers_count' => $positive,
                            'total_answers_count' => $total,
                        ]);
                }
            });
    }
};
