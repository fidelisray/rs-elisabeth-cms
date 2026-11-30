<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\FeedbackPriority;
use App\Enums\HospitalComplaintUnit;
use App\Models\AuditLog;
use App\Models\Feedback;
use App\Models\FeedbackFollowup;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FollowUpFeedback
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(Feedback $feedback, array $data): void
    {
        Gate::authorize('update', $feedback);

        $validated = Validator::make($data, [
            'status' => ['required', Rule::in(Feedback::STATUSES)],
            'priority' => ['nullable', Rule::in(FeedbackPriority::values())],
            'assigned_unit' => ['nullable', Rule::in(HospitalComplaintUnit::values())],
            'assigned_unit_other' => ['nullable', 'string', 'max:150'],
            'sla_due_at' => ['nullable', 'date'],
            'internal_note' => ['nullable', 'string', 'max:5000'],
            'note' => ['nullable', 'string', 'max:5000'],
        ])->validate();

        $rawNote = $validated['note'] ?? $validated['internal_note'] ?? null;
        $note = is_string($rawNote) ? trim($rawNote) : '';

        $assignedUnit = array_key_exists('assigned_unit', $data)
            ? (filled($validated['assigned_unit'] ?? null) ? (string) $validated['assigned_unit'] : null)
            : $feedback->assigned_unit;

        $assignedUnitOther = array_key_exists('assigned_unit_other', $data)
            ? (filled($validated['assigned_unit_other'] ?? null) ? trim((string) $validated['assigned_unit_other']) : null)
            : $feedback->assigned_unit_other;

        if ($assignedUnit !== HospitalComplaintUnit::Lainnya->value) {
            $assignedUnitOther = null;
        } elseif ($assignedUnitOther === null || mb_strlen($assignedUnitOther) < 2) {
            throw ValidationException::withMessages([
                'assigned_unit_other' => __('Detail unit lainnya wajib diisi bila memilih opsi Lainnya.'),
            ]);
        }

        $timezone = (string) config('app.timezone', 'Asia/Jakarta');

        DB::transaction(function () use ($feedback, $data, $validated, $note, $assignedUnit, $assignedUnitOther, $timezone): void {
            /** @var Feedback $locked */
            $locked = Feedback::whereKey($feedback->getKey())->lockForUpdate()->firstOrFail();

            $previousStatus = (string) $locked->status;
            $previousPriority = $locked->priorityEnum()->value;
            $previousUnitDisplay = $locked->formattedAssignedUnit(baku: true);
            $previousSlaDueAt = $locked->sla_due_at?->copy();

            $nextStatus = (string) $validated['status'];
            $nextPriority = filled($validated['priority'] ?? null)
                ? (string) $validated['priority']
                : $previousPriority;

            // Aturan akreditasi: menutup keluhan ke status Selesai mewajibkan catatan penyelesaian ringkas.
            if ($nextStatus === 'selesai' && $previousStatus !== 'selesai' && mb_strlen($note) < 3) {
                throw ValidationException::withMessages([
                    'internal_note' => __('Catatan penyelesaian minimal 3 karakter wajib diisi saat menutup keluhan menjadi Selesai.'),
                ]);
            }

            $priorityChanged = $nextPriority !== $previousPriority;
            $providedSlaDueAt = array_key_exists('sla_due_at', $data) && filled($validated['sla_due_at'] ?? null)
                ? Carbon::parse((string) $validated['sla_due_at'], $timezone)
                : null;

            $manualSlaOverride = $providedSlaDueAt !== null
                && ($previousSlaDueAt === null || $providedSlaDueAt->format('Y-m-d H:i') !== $previousSlaDueAt->format('Y-m-d H:i'));

            if ($manualSlaOverride) {
                $nextSlaDueAt = $providedSlaDueAt;
            } elseif ($priorityChanged) {
                $baseTime = ($locked->submitted_at ?? $locked->created_at ?? now($timezone))->copy();
                $nextSlaDueAt = $baseTime->addHours(FeedbackPriority::from($nextPriority)->slaHours());
            } else {
                $nextSlaDueAt = $previousSlaDueAt;
            }

            $nextUnitDisplay = HospitalComplaintUnit::formatDisplay($assignedUnit, $assignedUnitOther, baku: true);

            $statusChanged = $nextStatus !== $previousStatus;
            $unitChanged = $assignedUnit !== $locked->assigned_unit || $assignedUnitOther !== $locked->assigned_unit_other;
            $slaChanged = $nextSlaDueAt?->format('Y-m-d H:i') !== $previousSlaDueAt?->format('Y-m-d H:i');

            if (! $statusChanged && ! $priorityChanged && ! $unitChanged && ! $slaChanged && $note === '') {
                throw ValidationException::withMessages([
                    'status' => __('Belum ada perubahan status, prioritas, unit tujuan, target SLA, atau catatan baru untuk disimpan.'),
                ]);
            }

            $nextResolvedAt = $locked->resolved_at;
            if ($nextStatus === 'selesai' && $previousStatus !== 'selesai') {
                $nextResolvedAt = now($timezone);
            } elseif ($nextStatus !== 'selesai' && $previousStatus === 'selesai') {
                $nextResolvedAt = null;
            }

            $updatePayload = [
                'status' => $nextStatus,
                'priority' => $nextPriority,
                'assigned_unit' => $assignedUnit,
                'assigned_unit_other' => $assignedUnitOther,
                'sla_due_at' => $nextSlaDueAt,
                'resolved_at' => $nextResolvedAt,
            ];

            if ($note !== '') {
                $updatePayload['internal_note'] = $note;
            }

            $locked->update($updatePayload);

            $actor = Auth::user();
            FeedbackFollowup::create([
                'feedback_id' => $locked->getKey(),
                'actor_user_id' => $actor instanceof User ? $actor->getKey() : null,
                'actor_name' => $actor instanceof User ? $actor->name : 'system',
                'status_from' => $previousStatus,
                'status_to' => $nextStatus,
                'priority_from' => $previousPriority,
                'priority_to' => $nextPriority,
                'assigned_unit_from' => $previousUnitDisplay,
                'assigned_unit_to' => $nextUnitDisplay,
                'sla_due_at_from' => $previousSlaDueAt,
                'sla_due_at_to' => $nextSlaDueAt,
                'note' => $note !== '' ? $note : null,
                'created_at' => now($timezone),
            ]);

            // AuditLog hanya menyimpan metadata terstruktur non-PII (nol teks note dan nol assigned_unit_other).
            AuditLog::record('feedback.followed_up', $locked, [
                'previous_status' => $previousStatus,
                'status' => $nextStatus,
                'previous_priority' => $previousPriority,
                'priority' => $nextPriority,
                'assigned_unit' => $assignedUnit,
                'assigned_unit_changed' => $unitChanged,
                'sla_changed' => $slaChanged,
                'note_changed' => $note !== '',
                'source' => 'panel',
            ]);
        });
    }
}
