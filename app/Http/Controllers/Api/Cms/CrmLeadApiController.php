<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Cms;

use App\Enums\CrmLeadSourceType;
use App\Enums\CrmLeadStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Cms\StoreCrmLeadApiRequest;
use App\Models\AuditLog;
use App\Models\CrmLead;
use App\Models\FacilityService;
use App\Models\Promotion;
use App\Models\RoomFacility;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Endpoint additive POST /api/v1/cms/leads untuk menangkap permintaan informasi & prospek pasien
 * dari website publik rs-elisabeth-web (Promo, Layanan, Kamar Rawat Inap, atau Umum).
 */
class CrmLeadApiController extends Controller
{
    public function store(StoreCrmLeadApiRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $sourceType = CrmLeadSourceType::from((string) $validated['source_type']);
        $sourceId = isset($validated['source_id']) ? (int) $validated['source_id'] : null;
        $sourceSnapshot = null;

        if ($sourceType === CrmLeadSourceType::General) {
            $sourceId = null;
        } elseif ($sourceId !== null) {
            $resolved = $this->resolveSourceSnapshot($sourceType, $sourceId);
            if ($resolved === null) {
                return response()->json([
                    'success' => false,
                    'status_code' => 422,
                    'message' => 'Data tidak valid.',
                    'errors' => [
                        'source_id' => ['Konten sumber yang dirujuk tidak ditemukan.'],
                    ],
                ], 422);
            }
            $sourceSnapshot = $resolved;
        }

        $timezone = (string) config('app.timezone', 'Asia/Jakarta');
        $submittedAt = filled($validated['submitted_at'] ?? null)
            ? Carbon::parse((string) $validated['submitted_at'], $timezone)
            : now($timezone);

        $lead = CrmLead::create([
            'full_name' => trim((string) $validated['full_name']),
            'phone_number' => (string) $validated['phone_number'],
            'email' => filled($validated['email'] ?? null) ? trim((string) $validated['email']) : null,
            'message' => trim((string) $validated['message']),
            'source_type' => $sourceType->value,
            'source_id' => $sourceId,
            'source_title_snapshot' => $sourceSnapshot,
            'utm_source' => filled($validated['utm_source'] ?? null) ? trim((string) $validated['utm_source']) : null,
            'utm_campaign' => filled($validated['utm_campaign'] ?? null) ? trim((string) $validated['utm_campaign']) : null,
            'locale' => (string) ($validated['locale'] ?? app()->getLocale()),
            'source_channel' => (string) ($validated['source_channel'] ?? 'web_public'),
            'status' => CrmLeadStatus::New->value,
            'submitted_at' => $submittedAt,
            'created_by' => 'api_public',
        ]);

        // Nol PII di AuditLog: hanya mencatat lead_code & metadata atribusi.
        AuditLog::record('crm_lead.received', $lead, [
            'lead_code' => $lead->lead_code,
            'source_type' => $lead->source_type,
            'source_id' => $lead->source_id,
            'source_channel' => $lead->source_channel,
            'utm_source' => $lead->utm_source,
        ]);

        return response()->json([
            'success' => true,
            'status_code' => 201,
            'message' => 'Permintaan informasi berhasil diterima.',
            'data' => [
                'lead_code' => $lead->lead_code,
                'status' => $lead->status,
                'submitted_at' => $lead->submitted_at?->toIso8601String(),
            ],
        ], 201);
    }

    private function resolveSourceSnapshot(CrmLeadSourceType $sourceType, int $sourceId): ?string
    {
        $record = match ($sourceType) {
            CrmLeadSourceType::Promotion => Promotion::query()->find($sourceId),
            CrmLeadSourceType::FacilityService => FacilityService::query()->find($sourceId),
            CrmLeadSourceType::RoomFacility => RoomFacility::query()->find($sourceId),
            CrmLeadSourceType::General => null,
        };

        if ($record === null) {
            return null;
        }

        $attribute = $sourceType === CrmLeadSourceType::Promotion ? 'title' : 'name';
        $title = method_exists($record, 'getTranslation')
            ? trim((string) ($record->getTranslation($attribute, 'id', false) ?: $record->getTranslation($attribute, 'en', false)))
            : trim((string) $record->getAttribute($attribute));

        return Str::limit($title !== '' ? $title : '#'.$sourceId, 250, '...');
    }
}
