<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('feedbacks', function (Blueprint $table): void {
            $table->string('priority', 20)->default('medium')->index();
            $table->string('assigned_unit', 100)->nullable()->index();
            $table->string('assigned_unit_other', 150)->nullable();
            $table->timestamp('sla_due_at')->nullable()->index();
            $table->timestamp('resolved_at')->nullable()->index();

            $table->index(['status', 'sla_due_at'], 'feedbacks_status_sla_due_at_index');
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

            $table->index(['feedback_id', 'created_at'], 'feedback_followups_feedback_created_index');
        });

        $this->backfillExistingFeedbacks();
    }

    public function down(): void
    {
        Schema::dropIfExists('feedback_followups');

        Schema::table('feedbacks', function (Blueprint $table): void {
            $table->dropIndex('feedbacks_status_sla_due_at_index');
            $table->dropIndex(['priority']);
            $table->dropIndex(['assigned_unit']);
            $table->dropIndex(['sla_due_at']);
            $table->dropIndex(['resolved_at']);
            $table->dropColumn([
                'priority',
                'assigned_unit',
                'assigned_unit_other',
                'sla_due_at',
                'resolved_at',
            ]);
        });
    }

    /**
     * Isi priority, sla_due_at, resolved_at, dan entri timeline historis awal
     * secara portabel untuk SQLite maupun PostgreSQL 15.
     */
    private function backfillExistingFeedbacks(): void
    {
        $defaultMediumHours = max(1, (int) config('feedback_sla.hours_by_priority.medium', 72));
        $timezone = (string) config('app.timezone', 'Asia/Jakarta');

        DB::table('feedbacks')
            ->orderBy('id')
            ->chunkById(200, function ($rows) use ($defaultMediumHours, $timezone): void {
                foreach ($rows as $row) {
                    $baseTimeRaw = $row->submitted_at ?? $row->created_at;
                    $baseTime = $baseTimeRaw
                        ? Carbon::parse((string) $baseTimeRaw, $timezone)
                        : now($timezone);

                    $priority = filled($row->priority) ? (string) $row->priority : 'medium';
                    $slaDueAt = $row->sla_due_at
                        ? Carbon::parse((string) $row->sla_due_at, $timezone)
                        : $baseTime->copy()->addHours($defaultMediumHours);

                    $resolvedAt = null;
                    if ($row->status === 'selesai') {
                        $resolvedRaw = $row->resolved_at ?? $row->updated_at ?? $row->submitted_at ?? $row->created_at;
                        $resolvedAt = $resolvedRaw
                            ? Carbon::parse((string) $resolvedRaw, $timezone)
                            : now($timezone);
                    }

                    DB::table('feedbacks')
                        ->where('id', $row->id)
                        ->update([
                            'priority' => $priority,
                            'sla_due_at' => $slaDueAt->toDateTimeString(),
                            'resolved_at' => $resolvedAt?->toDateTimeString(),
                        ]);

                    $note = is_string($row->internal_note) ? trim($row->internal_note) : '';
                    if ($note !== '' || $row->status !== 'baru') {
                        $eventRaw = $row->updated_at ?? $row->submitted_at ?? $row->created_at;
                        $eventTime = $eventRaw
                            ? Carbon::parse((string) $eventRaw, $timezone)
                            : now($timezone);

                        DB::table('feedback_followups')->insert([
                            'feedback_id' => $row->id,
                            'actor_user_id' => null,
                            'actor_name' => filled($row->updated_by) ? (string) $row->updated_by : 'system',
                            'status_from' => 'baru',
                            'status_to' => (string) $row->status,
                            'priority_from' => $priority,
                            'priority_to' => $priority,
                            'assigned_unit_from' => null,
                            'assigned_unit_to' => null,
                            'sla_due_at_from' => $slaDueAt->toDateTimeString(),
                            'sla_due_at_to' => $slaDueAt->toDateTimeString(),
                            'note' => $note !== '' ? $note : null,
                            'created_at' => $eventTime->toDateTimeString(),
                        ]);
                    }
                }
            });
    }
};
