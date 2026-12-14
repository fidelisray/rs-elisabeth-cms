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

class QuestionnaireApiController extends Controller
{
    /**
     * Mengembalikan skema resmi kuesioner kepuasan (skala, demografi, 13 dimensi, pertanyaan)
     * agar Web Frontend dapat mengonsumsi CMS sebagai Single Source of Truth dengan fallback lokal.
     */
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
