<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Cms;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Cms\StoreQuestionnaireApiRequest;
use App\Models\QuestionnaireResponse;
use App\Support\ApiCacheInvalidator;
use App\Support\QuestionnaireDefinition;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use OpenApi\Attributes as OA;

class QuestionnaireApiController extends Controller
{
    /**
     * Mengembalikan skema resmi kuesioner kepuasan (skala, demografi, 13 dimensi, pertanyaan)
     * agar Web Frontend dapat mengonsumsi CMS sebagai Single Source of Truth dengan fallback lokal.
     */
    #[OA\Get(
        path: '/cms/api/v1/questionnaires/schema',
        summary: 'Get static satisfaction questionnaire schema (SSOT)',
        security: [['HmacAuth' => []]],
        tags: ['Questionnaires'],
        description: 'Returns the canonical static satisfaction questionnaire schema (version_hash, scales, demographics, allowed_sources, 3 units, 13 dimensions, and 45 questions).'
    )]
    #[OA\Response(response: 200, description: 'Questionnaire schema retrieved')]
    #[OA\Response(response: 401, description: 'Unauthorized HMAC signature')]
    public function schema(): JsonResponse
    {
        $cacheKey = ApiCacheInvalidator::keyForModule('questionnaires');
        $schema = Cache::remember($cacheKey, now()->addHours(6), static fn (): array => QuestionnaireDefinition::toApiSchema());

        return response()->json([
            'success' => true,
            'status_code' => 200,
            'message' => 'Skema kuesioner berhasil dimuat.',
            'data' => $schema,
        ]);
    }

    /**
     * Menyimpan satu pengisian kuesioner kepuasan pasien.
     *
     * Jenis kuesioner (igd, rawat-jalan, rawat-inap) berasal dari URL, dan submitted_at
     * dinormalisasi ke zona waktu RS (WIB) agar cut-off laporan bulanan selalu konsisten.
     */
    #[OA\Post(
        path: '/cms/api/v1/questionnaires/{type}',
        summary: 'Submit static patient satisfaction questionnaire response',
        security: [['HmacAuth' => []]],
        tags: ['Questionnaires'],
        description: 'Stores one satisfaction questionnaire response for igd (15 items), rawat-jalan (11 items, suggestions required), or rawat-inap (19 items). Normalizes submitted_at to Asia/Jakarta (WIB).'
    )]
    #[OA\Parameter(name: 'type', description: 'Questionnaire unit type', in: 'path', required: true, schema: new OA\Schema(type: 'string', enum: ['igd', 'rawat-jalan', 'rawat-inap']))]
    #[OA\RequestBody(
        required: true,
        content: new OA\JsonContent(
            required: ['demographics', 'ratings'],
            properties: [
                new OA\Property(
                    property: 'demographics',
                    type: 'object',
                    required: ['age_group', 'gender', 'payment_method'],
                    properties: [
                        new OA\Property(property: 'age_group', type: 'string', enum: StoreQuestionnaireApiRequest::AGE_GROUPS),
                        new OA\Property(property: 'gender', type: 'string', enum: StoreQuestionnaireApiRequest::GENDERS),
                        new OA\Property(property: 'payment_method', type: 'string', enum: StoreQuestionnaireApiRequest::PAYMENTS),
                    ]
                ),
                new OA\Property(property: 'ratings', type: 'object', description: 'Map of exact question_code to allowed scale label for the selected unit type.'),
                new OA\Property(property: 'suggestions', type: 'string', maxLength: 3000, nullable: true, description: 'Required (3-3000 chars) for rawat-jalan; optional for igd and rawat-inap.'),
                new OA\Property(property: 'locale', type: 'string', enum: ['id', 'en'], nullable: true),
                new OA\Property(property: 'source', type: 'string', enum: StoreQuestionnaireApiRequest::SOURCES, nullable: true),
                new OA\Property(property: 'submitted_at', type: 'string', format: 'date-time', nullable: true),
                new OA\Property(property: 'hp_website', type: 'string', nullable: true),
            ]
        )
    )]
    #[OA\Response(response: 201, description: 'Questionnaire response recorded')]
    #[OA\Response(response: 401, description: 'Unauthorized HMAC signature')]
    #[OA\Response(response: 404, description: 'Unknown questionnaire type')]
    #[OA\Response(response: 422, description: 'Validation error')]
    public function store(StoreQuestionnaireApiRequest $request, string $type): JsonResponse
    {
        if (! array_key_exists($type, QuestionnaireResponse::TYPES)) {
            return response()->json([
                'success' => false,
                'status_code' => Response::HTTP_NOT_FOUND,
                'message' => 'Jenis kuesioner tidak dikenal.',
                'errors' => null,
            ], Response::HTTP_NOT_FOUND);
        }

        $data = $request->validated();
        $timezone = (string) config('app.timezone', 'Asia/Jakarta');
        $submittedAt = filled($data['submitted_at'] ?? null)
            ? Carbon::parse((string) $data['submitted_at'], $timezone)->setTimezone($timezone)
            : now($timezone);

        QuestionnaireResponse::create([
            'questionnaire_type' => $type,
            'age_group' => $data['demographics']['age_group'],
            'gender' => $data['demographics']['gender'],
            'payment_method' => $data['demographics']['payment_method'],
            'ratings' => $data['ratings'],
            'suggestions' => $data['suggestions'] ?? null,
            'locale' => $data['locale'] ?? app()->getLocale(),
            'source' => $data['source'] ?? 'qr_barcode',
            'submitted_at' => $submittedAt,
        ]);

        return response()->json([
            'success' => true,
            'status_code' => 201,
            'message' => 'Kuesioner berhasil dikirimkan.',
        ], JsonResponse::HTTP_CREATED);
    }
}
