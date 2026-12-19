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
        if (! Schema::hasColumn('crm_leads', 'qualified_at')) {
            Schema::table('crm_leads', function (Blueprint $table): void {
                $table->timestamp('qualified_at')->nullable()->after('contacted_at');
            });
        }

        if (! Schema::hasTable('lead_activities')) {
            Schema::create('lead_activities', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('lead_id')->constrained('crm_leads')->cascadeOnDelete();
                $table->string('type', 40);
                $table->string('from_status', 30)->nullable();
                $table->string('to_status', 30)->nullable();
                $table->text('note')->nullable();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index('user_id', 'lead_activities_user_id_idx');
                $table->index(['lead_id', 'created_at', 'id'], 'lead_activities_lead_timeline_idx');
            });
        }

        $this->backfillExistingLeads();
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_activities');

        if (Schema::hasColumn('crm_leads', 'qualified_at')) {
            Schema::table('crm_leads', function (Blueprint $table): void {
                $table->dropColumn('qualified_at');
            });
        }
    }

    private function backfillExistingLeads(): void
    {
        $now = now((string) config('app.timezone', 'Asia/Jakarta'))->format('Y-m-d H:i:s');

        DB::table('crm_leads')
            ->orderBy('id')
            ->chunkById(200, function ($leads) use ($now): void {
                $batch = [];

                foreach ($leads as $lead) {
                    $alreadyExists = DB::table('lead_activities')
                        ->where('lead_id', $lead->id)
                        ->exists();

                    if ($alreadyExists) {
                        continue;
                    }

                    $receivedAt = $this->normalizeTimestamp($lead->submitted_at ?? $lead->created_at ?? $now);
                    $assigneeId = $lead->assigned_to_user_id !== null ? (int) $lead->assigned_to_user_id : null;
                    $cleanNote = is_string($lead->follow_up_note) && trim($lead->follow_up_note) !== ''
                        ? trim($lead->follow_up_note)
                        : null;

                    $batch[] = [
                        'lead_id' => $lead->id,
                        'type' => 'received',
                        'from_status' => null,
                        'to_status' => 'new',
                        'note' => null,
                        'user_id' => null,
                        'created_at' => $receivedAt,
                        'updated_at' => $receivedAt,
                    ];

                    $milestones = [];

                    if ($lead->contacted_at !== null) {
                        $milestones[] = [
                            'status' => 'contacted',
                            'at' => $this->normalizeTimestamp($lead->contacted_at),
                            'order' => 1,
                        ];
                    }

                    if ($lead->status === 'qualified') {
                        $milestones[] = [
                            'status' => 'qualified',
                            'at' => $this->normalizeTimestamp($lead->qualified_at ?? $lead->updated_at ?? $receivedAt),
                            'order' => 2,
                        ];
                    }

                    if ($lead->converted_at !== null) {
                        $milestones[] = [
                            'status' => 'converted',
                            'at' => $this->normalizeTimestamp($lead->converted_at),
                            'order' => 3,
                        ];
                    }

                    if ($lead->closed_at !== null) {
                        $milestones[] = [
                            'status' => 'closed',
                            'at' => $this->normalizeTimestamp($lead->closed_at),
                            'order' => 4,
                        ];
                    }

                    usort($milestones, static function (array $a, array $b): int {
                        $timeCmp = strcmp($a['at'], $b['at']);

                        return $timeCmp !== 0 ? $timeCmp : ($a['order'] <=> $b['order']);
                    });

                    $previousStatus = 'new';
                    $milestoneCount = count($milestones);

                    foreach ($milestones as $idx => $milestone) {
                        $isLast = $idx === ($milestoneCount - 1);

                        $batch[] = [
                            'lead_id' => $lead->id,
                            'type' => 'status_changed',
                            'from_status' => $previousStatus,
                            'to_status' => $milestone['status'],
                            'note' => $isLast ? $cleanNote : null,
                            'user_id' => $assigneeId,
                            'created_at' => $milestone['at'],
                            'updated_at' => $milestone['at'],
                        ];

                        $previousStatus = $milestone['status'];
                    }

                    if ($milestoneCount === 0 && $cleanNote !== null) {
                        $noteAt = $this->normalizeTimestamp($lead->updated_at ?? $receivedAt);

                        $batch[] = [
                            'lead_id' => $lead->id,
                            'type' => 'note_updated',
                            'from_status' => (string) ($lead->status ?? 'new'),
                            'to_status' => (string) ($lead->status ?? 'new'),
                            'note' => $cleanNote,
                            'user_id' => $assigneeId,
                            'created_at' => $noteAt,
                            'updated_at' => $noteAt,
                        ];
                    }
                }

                if ($batch !== []) {
                    DB::table('lead_activities')->insert($batch);
                }
            });
    }

    private function normalizeTimestamp(mixed $value): string
    {
        if ($value instanceof Carbon) {
            return $value->format('Y-m-d H:i:s');
        }

        return Carbon::parse((string) $value)->format('Y-m-d H:i:s');
    }
};
