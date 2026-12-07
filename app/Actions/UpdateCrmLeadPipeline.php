<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\CrmLeadStatus;
use App\Models\AuditLog;
use App\Models\CrmLead;
use App\Models\LeadActivity;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Memperbarui status pipeline, PIC Marketing, dan catatan tindak lanjut prospek secara atomik.
 * Otomatis mencatat milestone waktu contacted_at, qualified_at, converted_at, dan closed_at,
 * menyimpan riwayat pada lead_activities, dan menjaga AuditLog tetap nol PII.
 */
class UpdateCrmLeadPipeline
{
    public const MAX_NOTE_LENGTH = 1000;

    public function execute(
        CrmLead $lead,
        User $actor,
        string $status,
        ?int $assignedToUserId = null,
        ?string $followUpNote = null,
    ): CrmLead {
        Gate::forUser($actor)->authorize('update', $lead);

        $targetStatus = CrmLeadStatus::tryFrom($status);
        if ($targetStatus === null) {
            throw ValidationException::withMessages([
                'status' => [__('Status prospek tidak valid.')],
            ]);
        }

        if ($assignedToUserId !== null && ! CrmLead::eligiblePicUsersQuery($lead->assigned_to_user_id)->whereKey($assignedToUserId)->exists()) {
            throw ValidationException::withMessages([
                'assigned_to_user_id' => [__('PIC Marketing yang dipilih tidak valid atau nonaktif.')],
            ]);
        }

        $cleanNote = $followUpNote !== null ? trim($followUpNote) : null;
        if ($cleanNote === '') {
            $cleanNote = null;
        }

        if ($cleanNote !== null && mb_strlen($cleanNote) > self::MAX_NOTE_LENGTH) {
            throw ValidationException::withMessages([
                'follow_up_note' => [__('Catatan tindak lanjut maksimal 1000 karakter.')],
            ]);
        }

        $fromStatus = (string) $lead->status;
        $fromAssignee = $lead->assigned_to_user_id;
        $fromNote = $lead->follow_up_note;

        if ($fromStatus === $targetStatus->value && $fromAssignee === $assignedToUserId && $fromNote === $cleanNote) {
            throw ValidationException::withMessages([
                'status' => [__('Tidak ada perubahan pada status, PIC, maupun catatan tindak lanjut.')],
            ]);
        }

        $now = now((string) config('app.timezone', 'Asia/Jakarta'));
        $statusChanged = $fromStatus !== $targetStatus->value;
        $noteChanged = $fromNote !== $cleanNote;
        $assigneeChanged = $fromAssignee !== $assignedToUserId;

        return DB::transaction(function () use (
            $lead,
            $actor,
            $targetStatus,
            $assignedToUserId,
            $cleanNote,
            $fromStatus,
            $statusChanged,
            $noteChanged,
            $assigneeChanged,
            $now,
        ): CrmLead {
            $updates = [
                'status' => $targetStatus->value,
                'assigned_to_user_id' => $assignedToUserId,
                'follow_up_note' => $cleanNote,
            ];

            if (in_array($targetStatus, [CrmLeadStatus::Contacted, CrmLeadStatus::Qualified, CrmLeadStatus::Converted], true) && $lead->contacted_at === null) {
                $updates['contacted_at'] = $now;
            }

            if ($targetStatus === CrmLeadStatus::Qualified && $lead->qualified_at === null) {
                $updates['qualified_at'] = $now;
            }

            if ($targetStatus === CrmLeadStatus::Converted && $lead->converted_at === null) {
                $updates['converted_at'] = $now;
            }

            if ($targetStatus === CrmLeadStatus::Closed && $lead->closed_at === null) {
                $updates['closed_at'] = $now;
            }

            $lead->update($updates);

            if ($statusChanged) {
                $lead->activities()->create([
                    'type' => LeadActivity::TYPE_STATUS_CHANGED,
                    'from_status' => $fromStatus,
                    'to_status' => $targetStatus->value,
                    'note' => $noteChanged ? $cleanNote : null,
                    'user_id' => $actor->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } elseif ($noteChanged) {
                $lead->activities()->create([
                    'type' => LeadActivity::TYPE_NOTE_UPDATED,
                    'from_status' => $fromStatus,
                    'to_status' => $targetStatus->value,
                    'note' => $cleanNote,
                    'user_id' => $actor->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } elseif ($assigneeChanged) {
                $lead->activities()->create([
                    'type' => LeadActivity::TYPE_PIC_ASSIGNED,
                    'from_status' => $fromStatus,
                    'to_status' => $targetStatus->value,
                    'note' => null,
                    'user_id' => $actor->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            AuditLog::record('crm_lead.updated', $lead, [
                'lead_code' => $lead->lead_code,
                'from_status' => $fromStatus,
                'to_status' => $targetStatus->value,
                'assigned_to_user_id' => $assignedToUserId,
                'has_note' => $cleanNote !== null,
            ]);

            return $lead->fresh(['assignedUser', 'leadTopic', 'activities.user']);
        });
    }
}
