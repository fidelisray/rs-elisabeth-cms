<?php

declare(strict_types=1);

namespace App\Services\Export;

use App\Exceptions\ExportAbortedException;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Pembungkus DomPDF A4 terpusat untuk Laporan Eksekutif Mutu RS.
 *
 * Menegakkan proteksi seragam:
 * - Rate limit bersama (10x/menit/user) & guard 0 data
 * - Menonaktifkan remote URL (isRemoteEnabled=false) demi pencegahan SSRF
 * - Optimasi logo WebP ke PNG ringan (via GD) atau SVG crest fallback
 * - Penomoran halaman deterministik (Halaman X dari Y) + catatan non-PII
 */
class ExecutivePdfWriter
{
    private static ?string $cachedLogoDataUri = null;

    /**
     * @throws ExportAbortedException
     */
    public function enforceGuards(?int $userId, int $recordCount): void
    {
        $rateKey = $userId !== null ? 'panel-export:'.$userId : null;

        if ($rateKey !== null && RateLimiter::tooManyAttempts($rateKey, SpreadsheetExportWriter::RATE_LIMIT_MAX_ATTEMPTS)) {
            throw ExportAbortedException::rateLimited(RateLimiter::availableIn($rateKey));
        }

        if ($recordCount <= 0) {
            throw ExportAbortedException::empty();
        }

        if ($rateKey !== null) {
            RateLimiter::hit($rateKey, SpreadsheetExportWriter::RATE_LIMIT_DECAY_SECONDS);
        }
    }

    /**
     * Render Blade view menjadi bytes PDF A4 (portrait atau landscape) yang siap diunduh atau diverifikasi.
     *
     * @param  array<string, mixed>  $data
     */
    public function renderPdfBytes(string $view, array $data, string $orientation = 'portrait'): string
    {
        $normalizedOrientation = $orientation === 'landscape' ? 'landscape' : 'portrait';
        $payload = array_merge($data, [
            'logoDataUri' => $this->resolveHospitalLogoDataUri(),
        ]);

        $pdf = Pdf::loadView($view, $payload)
            ->setPaper('a4', $normalizedOrientation)
            ->setOptions([
                'defaultFont' => 'DejaVu Sans',
                'isRemoteEnabled' => false,
                'isHtml5ParserEnabled' => true,
                'dpi' => 96,
            ]);

        $dompdf = $pdf->getDomPDF();
        $dompdf->render();

        $canvas = $dompdf->getCanvas();
        $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans', 'normal');
        $footerY = $canvas->get_height() - 28;
        $footerColor = [0.39, 0.45, 0.55];

        $canvas->page_text(
            40,
            $footerY,
            'RS St. Elisabeth Semarang | Dokumen Agregat Mutu RS (Tanpa Data Pribadi Pasien)',
            $font,
            7.5,
            $footerColor,
        );

        $canvas->page_text(
            $canvas->get_width() - 122,
            $footerY,
            'Halaman {PAGE_NUM} dari {PAGE_COUNT}',
            $font,
            7.5,
            $footerColor,
        );

        return (string) $dompdf->output();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function download(string $view, array $data, string $filename, string $orientation = 'portrait'): StreamedResponse
    {
        $bytes = $this->renderPdfBytes($view, $data, $orientation);

        return response()->streamDownload(static function () use ($bytes): void {
            echo $bytes;
        }, $filename, [
            'Content-Type' => 'application/pdf',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function resolveHospitalLogoDataUri(): string
    {
        if (self::$cachedLogoDataUri !== null) {
            return self::$cachedLogoDataUri;
        }

        $webpPath = public_path('images/web-icon.webp');
        if (is_file($webpPath) && function_exists('imagecreatefromwebp') && function_exists('imagepng')) {
            try {
                $source = @imagecreatefromwebp($webpPath);
                if ($source !== false) {
                    $targetSize = 84;
                    $canvas = imagecreatetruecolor($targetSize, $targetSize);
                    if ($canvas !== false) {
                        imagealphablending($canvas, false);
                        imagesavealpha($canvas, true);
                        $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
                        imagefilledrectangle($canvas, 0, 0, $targetSize, $targetSize, $transparent);

                        $srcW = imagesx($source);
                        $srcH = imagesy($source);
                        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $targetSize, $targetSize, $srcW, $srcH);

                        ob_start();
                        imagepng($canvas, null, 6);
                        $pngBytes = ob_get_clean();

                        imagedestroy($canvas);
                        imagedestroy($source);

                        if (is_string($pngBytes) && $pngBytes !== '') {
                            self::$cachedLogoDataUri = 'data:image/png;base64,'.base64_encode($pngBytes);

                            return self::$cachedLogoDataUri;
                        }
                    } else {
                        imagedestroy($source);
                    }
                }
            } catch (Throwable) {
                // Jatuh ke SVG crest bawaan bila konversi GD gagal.
            }
        }

        $fallbackSvg = '<svg xmlns="http://www.w3.org/2000/svg" width="44" height="44" viewBox="0 0 44 44">'
            .'<rect x="2" y="2" width="40" height="40" rx="8" fill="#095988"/>'
            .'<rect x="19" y="10" width="6" height="24" rx="1.5" fill="#ffffff"/>'
            .'<rect x="10" y="19" width="24" height="6" rx="1.5" fill="#ffffff"/>'
            .'</svg>';

        self::$cachedLogoDataUri = 'data:image/svg+xml;base64,'.base64_encode($fallbackSvg);

        return self::$cachedLogoDataUri;
    }
}
