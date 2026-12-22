<?php

declare(strict_types=1);

namespace App\Filament\Support;

/**
 * Helper DRY untuk panduan konversi WebP otomatis pada form unggah gambar konten publik.
 */
final class WebpUploadFieldHelper
{
    public static function helperText(?string $resolutionHint = null): string
    {
        if (filled($resolutionHint)) {
            return __('Format JPEG/PNG/WebP, maks 5 MB (ideal :resolution). Otomatis dikonversi ke WebP saat disimpan.', [
                'resolution' => $resolutionHint,
            ]);
        }

        return __('Format JPEG/PNG/WebP, maks 5 MB. Otomatis dikonversi ke WebP saat disimpan.');
    }
}
