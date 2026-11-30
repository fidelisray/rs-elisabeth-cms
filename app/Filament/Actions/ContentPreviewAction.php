<?php

declare(strict_types=1);

namespace App\Filament\Actions;

use App\Services\ContentPreviewService;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;

/**
 * Aksi header sekunder "Pratinjau di Web" untuk 5 modul konten publik.
 * Menampilkan tautan ID & EN (tayang langsung atau token draf HMAC 15 menit)
 * atau informasi konfigurasi jujur jika WEB_FRONTEND_PUBLIC_URL belum diatur.
 */
final class ContentPreviewAction
{
    public static function make(string $module): Action
    {
        return Action::make('previewOnWeb')
            ->label(__('Pratinjau di Web'))
            ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
            ->color('gray')
            ->outlined()
            ->modalHeading(__('Pratinjau Konten di Website Publik'))
            ->modalDescription(__('Buka halaman konten pada website publik rs-elisabeth-web dalam Bahasa Indonesia (ID) atau Bahasa Inggris (EN). Konten Draf dan Terjadwal memakai tautan bertoken sementara yang aman.'))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(__('Tutup'))
            ->modalContent(function (Model $record) use ($module): View {
                $service = app(ContentPreviewService::class);

                return view('filament.components.content-preview-modal', [
                    'module' => $module,
                    'publicationState' => $service->publicationState($module, $record),
                    'links' => [
                        'id' => $service->buildPreviewLink($module, $record, 'id'),
                        'en' => $service->buildPreviewLink($module, $record, 'en'),
                    ],
                    'ttlMinutes' => max(1, (int) config('web_frontend.preview_ttl_minutes', 15)),
                ]);
            });
    }
}
