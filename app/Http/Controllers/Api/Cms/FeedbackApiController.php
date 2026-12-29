<?php

namespace App\Http\Controllers\Api\Cms;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Cms\StoreFeedbackApiRequest;
use App\Models\Feedback;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use OpenApi\Attributes as OA;

class FeedbackApiController extends Controller
{
    /**
     * Menyimpan kritik dan saran pasien dari Web Frontend secara atomik bersama kategori ternormalisasi.
     *
     * Data pribadi tidak dicatat ke log. Respons hanya memuat nomor tiket.
     */
    #[OA\Post(
        path: '/cms/api/v1/feedbacks',
        summary: 'Submit patient feedback or complaint',
        security: [['HmacAuth' => []]],
        tags: ['Feedbacks'],
        description: 'Stores patient feedback atomically with normalized categories and SLA calculation. Preserves top-level ticket_number for v1 backward compatibility. Patient PII is never logged.'
    )]
    #[OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            required: ['reporter_name', 'relation_to_patient', 'patient_name', 'phone_number', 'categories', 'complaint_detail', 'expected_solution'],
            properties: [
                new OA\Property(property: 'reporter_name', type: 'string', maxLength: 150),
                new OA\Property(property: 'relation_to_patient', type: 'string', enum: StoreFeedbackApiRequest::RELATIONS),
                new OA\Property(property: 'relation_other', type: 'string', maxLength: 150, nullable: true),
                new OA\Property(property: 'patient_name', type: 'string', maxLength: 150),
                new OA\Property(property: 'phone_number', type: 'string', maxLength: 30, description: 'Indonesian mobile (08/+62), landline with area code, or foreign number with country code. Stored as 0xxxxxxxxx or +xxxxxxxxxxx.', example: '081234567890'),
                new OA\Property(property: 'categories', type: 'array', items: new OA\Items(type: 'string', enum: StoreFeedbackApiRequest::CATEGORIES)),
                new OA\Property(property: 'category_other', type: 'string', maxLength: 150, nullable: true),
                new OA\Property(property: 'complaint_detail', type: 'string', minLength: 10, maxLength: 3000),
                new OA\Property(property: 'expected_solution', type: 'string', minLength: 5, maxLength: 1500),
                new OA\Property(property: 'locale', type: 'string', enum: ['id', 'en'], nullable: true),
                new OA\Property(property: 'source', type: 'string', enum: ['web_public'], nullable: true),
                new OA\Property(property: 'submitted_at', type: 'string', format: 'date-time', nullable: true),
                new OA\Property(property: 'hp_website', type: 'string', nullable: true),
            ]
        )
    )]
    #[OA\Response(
        response: 201,
        description: 'Feedback recorded (returns top-level ticket_number without patient PII)',
        content: new OA\JsonContent(
            properties: [
                new OA\Property(property: 'success', type: 'boolean', example: true),
                new OA\Property(property: 'status_code', type: 'integer', example: 201),
                new OA\Property(property: 'message', type: 'string', example: 'Feedback berhasil dikirimkan.'),
                new OA\Property(property: 'ticket_number', type: 'string', example: 'FB-20261229-ABC123'),
            ]
        )
    )]
    #[OA\Response(response: 401, description: 'Unauthorized HMAC signature')]
    #[OA\Response(response: 422, description: 'Validation error')]
    public function store(StoreFeedbackApiRequest $request): JsonResponse
    {
        $data = $request->validated();
        $timezone = (string) config('app.timezone', 'Asia/Jakarta');
        $submittedAt = filled($data['submitted_at'] ?? null)
            ? Carbon::parse((string) $data['submitted_at'], $timezone)->setTimezone($timezone)
            : now($timezone);

        $feedback = DB::transaction(fn (): Feedback => Feedback::create([
            'ticket_number' => $this->generateTicketNumber(),
            'reporter_name' => $data['reporter_name'],
            'relation_to_patient' => $data['relation_to_patient'],
            'relation_other' => $data['relation_other'] ?? null,
            'patient_name' => $data['patient_name'],
            'phone_number' => $data['phone_number'],
            'categories' => array_values($data['categories']),
            'category_other' => $data['category_other'] ?? null,
            'complaint_detail' => $data['complaint_detail'],
            'expected_solution' => $data['expected_solution'],
            'locale' => $data['locale'] ?? app()->getLocale(),
            'source' => $data['source'] ?? 'web_public',
            'submitted_at' => $submittedAt,
            'status' => 'baru',
            'created_by' => 'api_public',
        ]));

        return response()->json([
            'success' => true,
            'status_code' => 201,
            'message' => 'Feedback berhasil dikirimkan.',
            'ticket_number' => $feedback->ticket_number,
        ], JsonResponse::HTTP_CREATED);
    }

    /**
     * Nomor tiket unik yang mudah dibaca, contoh: FB-20261024-7K3QZ9.
     */
    private function generateTicketNumber(): string
    {
        do {
            $ticket = 'FB-'.now()->format('Ymd').'-'.Str::upper(Str::random(6));
        } while (Feedback::withTrashed()->where('ticket_number', $ticket)->exists());

        return $ticket;
    }
}
