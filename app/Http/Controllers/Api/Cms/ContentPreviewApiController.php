<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Cms;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\ContentPreviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

/**
 * Endpoint additive pratinjau draf konten untuk rs-elisabeth-web.
 *
 * Keamanan berlapis:
 * 1. Tetap dilindungi middleware throttleCmsIp + verifyCmsHmac + setCmsLocale.
 * 2. Memverifikasi token pratinjau HMAC-SHA256 stateless (TTL 15 menit, terikat modul & ID).
 * 3. Respons tidak pernah disimpan di cache publik.
 */
class ContentPreviewApiController extends Controller
{
    public function __construct(
        private readonly ContentPreviewService $previewService,
    ) {}

    #[OA\Get(
        path: '/cms/api/v1/preview/{module}/{id}',
        summary: 'Preview draft or scheduled content with a signed HMAC token',
        security: [['HmacAuth' => []]],
        tags: ['Preview'],
        description: 'Returns a non-cached content payload for draft, scheduled, or published content across supported modules when both CMS HMAC headers and the 15-minute draft preview token are valid.'
    )]
    #[OA\Parameter(name: 'module', description: 'Content module', in: 'path', required: true, schema: new OA\Schema(type: 'string', enum: ['news', 'articles', 'promotions', 'facility_services', 'room_facilities', 'site_themes']))]
    #[OA\Parameter(name: 'id', description: 'Record ID', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))]
    #[OA\Parameter(name: 'token', description: 'Stateless HMAC-SHA256 preview token', in: 'query', required: true, schema: new OA\Schema(type: 'string'))]
    #[OA\Parameter(name: 'lang', description: 'Optional locale override (id or en)', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['id', 'en']))]
    #[OA\Response(response: 200, description: 'Preview payload returned')]
    #[OA\Response(response: 403, description: 'Invalid or expired preview token')]
    #[OA\Response(response: 404, description: 'Unsupported module or content not found')]
    public function show(Request $request, string $module, int $id): JsonResponse
    {
        if (! $this->previewService->isSupportedModule($module)) {
            return response()->json([
                'success' => false,
                'status_code' => 404,
                'message' => 'Modul pratinjau tidak dikenali.',
                'errors' => null,
            ], 404);
        }

        $token = trim((string) $request->query('token', ''));
        $verified = $this->previewService->verifyDraftToken($token, $module, $id);

        if ($verified === null) {
            return response()->json([
                'success' => false,
                'status_code' => 403,
                'message' => 'Token pratinjau tidak valid atau sudah kedaluwarsa.',
                'errors' => null,
            ], 403);
        }

        $record = $this->previewService->findRecord($module, $id);
        if ($record === null) {
            return response()->json([
                'success' => false,
                'status_code' => 404,
                'message' => 'Konten pratinjau tidak ditemukan.',
                'errors' => null,
            ], 404);
        }

        $locale = $request->filled('lang')
            ? app()->getLocale()
            : $verified['locale'];
        app()->setLocale($locale);

        $publicationState = $this->previewService->publicationState($module, $record);

        AuditLog::record('content.preview_accessed', $record, [
            'module' => $module,
            'locale' => $locale,
            'publication_state' => $publicationState,
        ]);

        $resourcePayload = $this->previewService->makeResource($module, $record)->resolve($request);

        return response()->json([
            'success' => true,
            'status_code' => 200,
            'message' => 'Data retrieved successfully.',
            'data' => $resourcePayload,
            'meta' => [
                'is_preview' => true,
                'module' => $module,
                'locale' => $locale,
                'publication_state' => $publicationState,
            ],
        ])
            ->header('Cache-Control', 'no-store, private')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
