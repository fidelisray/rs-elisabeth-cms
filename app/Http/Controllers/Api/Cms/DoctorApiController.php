<?php

namespace App\Http\Controllers\Api\Cms;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\Cms\DoctorResource;
use App\Models\Doctor;
use App\Support\ApiCacheInvalidator;
use App\Support\TranslatedContentOrder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use OpenApi\Attributes as OA;

class DoctorApiController extends Controller
{
    /**
     * Mengembalikan daftar seluruh dokter aktif beserta data profil marketing.
     */
    #[OA\Get(
        path: '/cms/api/v1/doctors',
        summary: 'Get list of active doctors',
        security: [['HmacAuth' => []]],
        tags: ['Doctors'],
        description: 'Returns all active doctors synced from SIMRS with optional bilingual marketing profile fields. Uses a bounded cache per locale (id/en) and filters ?specialty= in memory.'
    )]
    #[OA\Parameter(name: 'specialty', description: 'Optional exact match filter on specialty_code or specialty_name', in: 'query', required: false, schema: new OA\Schema(type: 'string', maxLength: 255))]
    #[OA\Parameter(name: 'lang', description: 'Content locale: id or en. Unsupported values use id.', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['id', 'en'], default: 'id'))]
    #[OA\Response(response: 200, description: 'Successful operation')]
    #[OA\Response(response: 401, description: 'Unauthorized HMAC signature')]
    #[OA\Response(response: 422, description: 'Invalid specialty query parameter')]
    public function index(Request $request)
    {
        $locale = TranslatedContentOrder::locale(app()->getLocale());
        $validated = $request->validate(['specialty' => ['nullable', 'string', 'max:255']]);
        $specialty = $validated['specialty'] ?? null;

        $cacheKey = ApiCacheInvalidator::doctorListKey($locale);

        $doctors = Cache::remember($cacheKey, now()->addHours(6), static function () {
            return Doctor::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get();
        });

        $filteredDoctors = ($specialty !== null && $specialty !== '')
            ? $doctors->filter(
                static fn (Doctor $doctor): bool => $doctor->specialty_code === $specialty
                    || $doctor->specialty_name === $specialty
            )->values()
            : $doctors;

        return DoctorResource::collection($filteredDoctors);
    }

    /**
     * Mengembalikan profil satu dokter berdasarkan kode paramedis SIMRS.
     */
    #[OA\Get(
        path: '/cms/api/v1/doctors/{paramedicCode}',
        summary: 'Get active doctor profile by SIMRS paramedic code',
        security: [['HmacAuth' => []]],
        tags: ['Doctors'],
        description: 'Returns a single active doctor profile matched strictly by SIMRS paramedic_code.'
    )]
    #[OA\Parameter(name: 'paramedicCode', description: 'SIMRS paramedic code', in: 'path', required: true, schema: new OA\Schema(type: 'string'))]
    #[OA\Parameter(name: 'lang', description: 'Content locale: id or en. Unsupported values use id.', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['id', 'en'], default: 'id'))]
    #[OA\Response(response: 200, description: 'Successful operation')]
    #[OA\Response(response: 401, description: 'Unauthorized HMAC signature')]
    #[OA\Response(response: 404, description: 'Resource Not Found')]
    public function show(string $paramedicCode)
    {
        $doctor = Doctor::query()
            ->where('paramedic_code', $paramedicCode)
            ->where('is_active', true)
            ->firstOrFail();

        return new DoctorResource($doctor);
    }
}
