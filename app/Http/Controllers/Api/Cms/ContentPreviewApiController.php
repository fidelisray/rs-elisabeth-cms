<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Cms;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\ContentPreviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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

    public function show(Request $request, string $module, int $id): JsonResponse
    {
        if (! $this->previewService->isSupportedModule($module)) {
            return response()->json([
                'success' => false,
                'status_code' => 404,
                'message' => 'Modul pratinjau tidak dikenali.',
            ], 404);
        }

        $token = trim((string) $request->query('token', ''));
        $verified = $this->previewService->verifyDraftToken($token, $module, $id);

        if ($verified === null) {
            return response()->json([
                'success' => false,
                'status_code' => 403,
                'message' => 'Token pratinjau tidak valid atau sudah kedaluwarsa.',
            ], 403);
        }

        $record = $this->previewService->findRecord($module, $id);
        if ($record === null) {
            return response()->json([
                'success' => false,
                'status_code' => 404,
                'message' => 'Konten pratinjau tidak ditemukan.',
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
            'data' => $resourcePayload,
            'meta' => [
                'is_preview' => true,
                'module' => $module,
                'locale' => $locale,
                'publication_state' => $publicationState,
            ],
        ])->header('Cache-Control', 'no-store, private');
    }
}
