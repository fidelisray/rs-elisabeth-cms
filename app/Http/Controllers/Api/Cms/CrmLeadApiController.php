<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Cms;

use App\Enums\CrmLeadSourceType;
use App\Enums\CrmLeadStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Cms\StoreCrmLeadApiRequest;
use App\Models\AuditLog;
use App\Models\CrmLead;
use App\Models\CrmLeadTopic;
use App\Models\FacilityService;
use App\Models\Promotion;
use App\Models\RoomFacility;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use OpenApi\Attributes as OA;

/**
 * Endpoint additive POST /cms/api/v1/leads untuk menangkap permintaan informasi & prospek pasien
 * dari website publik rs-elisabeth-web (Promo, Layanan, Kamar Rawat Inap, atau Umum).
 */
class CrmLeadApiController extends Controller
{
    #[OA\Post(
        path: '/cms/api/v1/leads',
        summary: 'Submit a patient inquiry or marketing lead',
        security: [['HmacAuth' => []]],
        tags: ['CrmLeads'],
        description: 'Stores an inbound patient inquiry from rs-elisabeth-web (promotion, facility service, inpatient room, or general) with honeypot protection and non-PII audit trail.'
    )]
    #[OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            required: ['full_name', 'phone_number', 'message', 'source_type'],
            properties: [
                new OA\Property(property: 'full_name', type: 'string', maxLength: 150),
                new OA\Property(property: 'phone_number', type: 'string', maxLength: 30, description: 'Indonesian mobile (08/+62), landline with area code, or foreign number with country code. Stored as 0xxxxxxxxx or +xxxxxxxxxxx.', example: '081234567890'),
                new OA\Property(property: 'email', type: 'string', format: 'email', nullable: true),
                new OA\Property(property: 'message', type: 'string', maxLength: 2000),
                new OA\Property(property: 'source_type', type: 'string', enum: ['promotion', 'facility_service', 'room_facility', 'general']),
                new OA\Property(property: 'source_id', type: 'integer', nullable: true),
                new OA\Property(property: 'lead_topic_id', type: 'integer', nullable: true),
                new OA\Property(property: 'utm_source', type: 'string', nullable: true),
                new OA\Property(property: 'utm_campaign', type: 'string', nullable: true),
                new OA\Property(property: 'locale', type: 'string', enum: ['id', 'en'], nullable: true),
                new OA\Property(property: 'source_channel', type: 'string', nullable: true),
                new OA\Property(property: 'submitted_at', type: 'string', format: 'date-time', nullable: true),
                new OA\Property(property: 'hp_website', type: 'string', nullable: true),
            ]
        )
    )]
    #[OA\Response(response: 201, description: 'Lead recorded')]
    #[OA\Response(response: 422, description: 'Validation error or referenced content not found')]
    public function store(StoreCrmLeadApiRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $sourceType = CrmLeadSourceType::from((string) $validated['source_type']);
        $sourceId = isset($validated['source_id']) ? (int) $validated['source_id'] : null;
        $leadTopicId = isset($validated['lead_topic_id']) ? (int) $validated['lead_topic_id'] : null;
        $sourceSnapshot = null;

        if ($sourceType === CrmLeadSourceType::General) {
            $sourceId = null;

            if ($leadTopicId !== null) {
                $topic = CrmLeadTopic::query()
                    ->whereKey($leadTopicId)
                    ->where('is_active', true)
                    ->first();

                if ($topic === null) {
                    return response()->json([
                        'success' => false,
                        'status_code' => 422,
                        'message' => 'Data tidak valid.',
                        'errors' => [
                            'lead_topic_id' => ['Topik pertanyaan yang dipilih tidak ditemukan atau sedang nonaktif.'],
                        ],
                    ], 422);
                }

                $sourceSnapshot = Str::limit($topic->displayLabel('id'), 250, '...');
            }
        } else {
            $leadTopicId = null;

            if ($sourceId !== null) {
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
        }

        $timezone = (string) config('app.timezone', 'Asia/Jakarta');
        $submittedAt = filled($validated['submitted_at'] ?? null)
            ? Carbon::parse((string) $validated['submitted_at'], $timezone)->setTimezone($timezone)
            : now($timezone);

        $locale = (string) ($validated['locale'] ?? app()->getLocale());
        $sourceChannel = (string) ($validated['source_channel'] ?? 'web_public');

        $lead = DB::transaction(static function () use ($validated, $sourceType, $sourceId, $leadTopicId, $sourceSnapshot, $locale, $sourceChannel, $submittedAt): CrmLead {
            $createdLead = CrmLead::create([
                'full_name' => trim((string) $validated['full_name']),
                'phone_number' => (string) $validated['phone_number'],
                'email' => filled($validated['email'] ?? null) ? trim((string) $validated['email']) : null,
                'message' => trim((string) $validated['message']),
                'source_type' => $sourceType->value,
                'source_id' => $sourceId,
                'lead_topic_id' => $leadTopicId,
                'source_title_snapshot' => $sourceSnapshot,
                'utm_source' => filled($validated['utm_source'] ?? null) ? trim((string) $validated['utm_source']) : null,
                'utm_campaign' => filled($validated['utm_campaign'] ?? null) ? trim((string) $validated['utm_campaign']) : null,
                'locale' => $locale,
                'source_channel' => $sourceChannel,
                'status' => CrmLeadStatus::New->value,
                'submitted_at' => $submittedAt,
                'created_by' => 'api_public',
            ]);

            // Nol PII di AuditLog: hanya mencatat lead_code & metadata atribusi.
            AuditLog::record('crm_lead.received', $createdLead, [
                'lead_code' => $createdLead->lead_code,
                'source_type' => $createdLead->source_type,
                'source_id' => $createdLead->source_id,
                'lead_topic_id' => $createdLead->lead_topic_id,
                'source_channel' => $createdLead->source_channel,
                'utm_source' => $createdLead->utm_source,
            ]);

            return $createdLead;
        });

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
