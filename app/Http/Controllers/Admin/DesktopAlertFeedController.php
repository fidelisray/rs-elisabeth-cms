<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\OperationalAlertService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class DesktopAlertFeedController extends Controller
{
    /**
     * Mengembalikan daftar ringkas notifikasi operasional belum dibaca (0 PII)
     * untuk memicu Windows Desktop Notification di browser admin yang berwenang.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user instanceof User || ! OperationalAlertService::userCanReceiveDesktopAlerts($user)) {
            abort(403);
        }

        if (! (bool) config('ops_alerts.enabled', true) || ! Schema::hasTable('notifications')) {
            return response()
                ->json(['items' => []])
                ->header('Cache-Control', 'no-store, private');
        }

        $items = $user->unreadNotifications()
            ->latest('created_at')
            ->limit(10)
            ->get(['id', 'data', 'created_at'])
            ->map(static function ($notification): array {
                $data = is_array($notification->data) ? $notification->data : [];
                $rawUrl = data_get($data, 'actions.0.url');
                $safeUrl = is_string($rawUrl) && str_starts_with($rawUrl, '/admin')
                    ? $rawUrl
                    : '/admin/system-monitor';

                return [
                    'id' => (string) $notification->id,
                    'title' => (string) ($data['title'] ?? ''),
                    'body' => (string) ($data['body'] ?? ''),
                    'status' => (string) ($data['status'] ?? 'info'),
                    'url' => $safeUrl,
                    'created_at_ts' => $notification->created_at?->timestamp ?? time(),
                ];
            })
            ->filter(static fn (array $item): bool => $item['title'] !== '')
            ->values()
            ->all();

        return response()
            ->json(['items' => $items])
            ->header('Cache-Control', 'no-store, private');
    }
}
