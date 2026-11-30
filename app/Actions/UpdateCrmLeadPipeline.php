<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\CrmLeadStatus;
use App\Models\AuditLog;
use App\Models\CrmLead;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Memperbarui status pipeline, PIC Marketing, dan catatan tindak lanjut prospek secara atomik.
 * Otomatis mencatat milestone waktu contacted_at, converted_at, dan closed_at tanpa menyalin PII ke AuditLog.
 */
class UpdateCrmLeadPipeline
{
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

        if ($assignedToUserId !== null && ! User::query()->whereKey($assignedToUserId)->where('is_active', true)->exists()) {
            throw ValidationException::withMessages([
                'assigned_to_user_id' => [__('PIC Marketing yang dipilih tidak valid atau nonaktif.')],
            ]);
        }

        $cleanNote = $followUpNote !== null ? trim($followUpNote) : null;
        if ($cleanNote === '') {
            $cleanNote = null;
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

        return DB::transaction(function () use ($lead, $targetStatus, $assignedToUserId, $cleanNote, $fromStatus, $now): CrmLead {
            $updates = [
                'status' => $targetStatus->value,
                'assigned_to_user_id' => $assignedToUserId,
                'follow_up_note' => $cleanNote,
            ];

            if (in_array($targetStatus, [CrmLeadStatus::Contacted, CrmLeadStatus::Qualified, CrmLeadStatus::Converted], true) && $lead->contacted_at === null) {
                $updates['contacted_at'] = $now;
            }

            if ($targetStatus === CrmLeadStatus::Converted && $lead->converted_at === null) {
                $updates['converted_at'] = $now;
            }

            if ($targetStatus === CrmLeadStatus::Closed && $lead->closed_at === null) {
                $updates['closed_at'] = $now;
            }

            $lead->update($updates);

            AuditLog::record('crm_lead.updated', $lead, [
                'lead_code' => $lead->lead_code,
                'from_status' => $fromStatus,
                'to_status' => $targetStatus->value,
                'assigned_to_user_id' => $assignedToUserId,
                'has_note' => $cleanNote !== null,
            ]);

            return $lead->fresh();
        });
    }
}
