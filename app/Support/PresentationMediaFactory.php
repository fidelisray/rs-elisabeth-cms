<?php

declare(strict_types=1);

namespace App\Support;

use App\Services\Export\ExecutivePdfWriter;
use Barryvdh\DomPDF\Facade\Pdf;
use GdImage;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use RuntimeException;

/**
 * Factory media terisolasi untuk data demo presentasi manajemen CMS.
 *
 * Seluruh aset disimpan pada sub-prefix `{modul}/demo-presentation/*` di dalam
 * 7 direktori publik resmi yang sudah masuk allow-list MinIO Bucket Policy
 * (`banners`, `articles`, `news`, `promotions`, `facility_services`,
 * `room_facilities`, `online-libraries`) sehingga langsung dapat diakses publik
 * (HTTP 200) tanpa mengubah Bucket Policy dan tanpa bercampur dengan unggahan asli.
 */
class PresentationMediaFactory
{
    public const STORAGE_PREFIX = 'demo-presentation';

    /**
     * Daftar 7 direktori modul publik resmi yang diizinkan MinIO Bucket Policy.
     *
     * @var list<string>
     */
    public const PUBLIC_MODULE_FOLDERS = [
        'banners',
        'articles',
        'news',
        'promotions',
        'facility_services',
        'room_facilities',
        'online-libraries',
    ];

    public const FIXTURE_BASE_PATH = 'database/seeders/assets/cms-presentation';

    /**
     * Cache byte dalam memori per proses agar pengujian berulang dan mode --refresh
     * tidak merender ulang kanvas GD dan dokumen DomPDF yang identik.
     *
     * @var array<string, string>
     */
    private static array $generatedWebpCache = [];

    /**
     * @var array<string, string>
     */
    private static array $generatedPdfCache = [];

    private static ?GdImage $cachedHospitalLogo = null;

    private static bool $hospitalLogoLoaded = false;

    private const THEME_PALETTES = [
        'navy' => [
            'bg_top' => [11, 42, 74],
            'bg_bottom' => [22, 68, 115],
            'accent' => [13, 148, 136],
            'highlight' => [212, 160, 23],
            'pill_bg' => [18, 92, 112],
        ],
        'teal' => [
            'bg_top' => [12, 59, 78],
            'bg_bottom' => [20, 97, 122],
            'accent' => [212, 160, 23],
            'highlight' => [56, 189, 248],
            'pill_bg' => [15, 118, 110],
        ],
        'slate' => [
            'bg_top' => [19, 43, 69],
            'bg_bottom' => [36, 73, 110],
            'accent' => [2, 132, 199],
            'highlight' => [45, 212, 191],
            'pill_bg' => [30, 64, 115],
        ],
        'emerald' => [
            'bg_top' => [15, 58, 61],
            'bg_bottom' => [23, 88, 92],
            'accent' => [224, 169, 34],
            'highlight' => [94, 234, 212],
            'pill_bg' => [17, 94, 89],
        ],
    ];

    /**
     * Daftar seluruh sub-prefix media demo yang valid di dalam 7 direktori publik.
     *
     * @return list<string>
     */
    public static function allPresentationPrefixes(): array
    {
        return array_map(
            static fn (string $folder): string => $folder.'/'.self::STORAGE_PREFIX,
            self::PUBLIC_MODULE_FOLDERS,
        );
    }

    public static function isPresentationMediaPath(string $path): bool
    {
        foreach (self::allPresentationPrefixes() as $prefix) {
            if (str_starts_with($path, $prefix.'/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Pastikan berkas WebP tersedia di MEDIA_DISK dengan memprioritaskan fixture
     * lokal terkurasi dan fallback otomatis ke generator editorial GD.
     *
     * @param  array{
     *     width?: int,
     *     height?: int,
     *     theme?: string,
     *     badge?: string,
     *     title?: string,
     *     subtitle?: string,
     *     footer?: string
     * }  $cardSpec
     */
    public function ensureWebpAsset(
        string $moduleFolder,
        string $fileName,
        ?string $fixtureRelativePath = null,
        array $cardSpec = [],
        bool $forceOverwrite = false,
    ): string {
        $normalizedFolder = trim($moduleFolder, '/');
        if (! in_array($normalizedFolder, self::PUBLIC_MODULE_FOLDERS, true)) {
            throw new InvalidArgumentException(
                "Direktori media demo [{$normalizedFolder}] tidak termasuk allow-list publik MinIO: "
                .implode(', ', self::PUBLIC_MODULE_FOLDERS)
            );
        }

        $normalizedFile = str_ends_with(strtolower($fileName), '.webp') ? $fileName : $fileName.'.webp';
        $targetPath = $normalizedFolder.'/'.self::STORAGE_PREFIX.'/'.$normalizedFile;
        $diskName = $this->mediaDiskName();
        $disk = Storage::disk($diskName);

        if (! $forceOverwrite && $disk->exists($targetPath)) {
            return $targetPath;
        }

        $bytes = null;

        if ($fixtureRelativePath !== null && $fixtureRelativePath !== '') {
            $fixtureFullPath = base_path(self::FIXTURE_BASE_PATH.'/'.ltrim($fixtureRelativePath, '/'));
            if (is_file($fixtureFullPath)) {
                $raw = file_get_contents($fixtureFullPath);
                if (is_string($raw) && $raw !== '') {
                    $bytes = $raw;
                }
            }
        }

        if ($bytes === null) {
            $cacheKey = hash('sha256', json_encode($cardSpec, JSON_THROW_ON_ERROR));
            $bytes = self::$generatedWebpCache[$cacheKey] ??= $this->generateEditorialWebp($cardSpec);
        }

        $written = $disk->put($targetPath, $bytes, ['ContentType' => 'image/webp']);
        if ($written !== true) {
            throw new RuntimeException(
                "Gagal mengunggah aset WebP demo ke disk [{$diskName}] pada path [{$targetPath}]. "
                .'Periksa koneksi endpoint MinIO/S3, kredensial, dan izin bucket.'
            );
        }

        return $targetPath;
    }

    /**
     * Hasilkan dokumen PDF A4 multi-bagian asli menggunakan DomPDF dan unggah
     * ke MEDIA_DISK secara idempoten.
     *
     * @param  array{
     *     title: string,
     *     subtitle: string,
     *     category: string,
     *     documentCode: string,
     *     unitName: string,
     *     publishedDate: string,
     *     audience: string,
     *     summary: string,
     *     sections: list<array{heading: string, body: string, points?: list<string>}>,
     *     checklist?: list<string>
     * }  $documentData
     * @return array{file_path: string, file_name: string, file_size: int}
     */
    public function ensurePatientGuidePdf(
        string $slug,
        string $downloadFileName,
        array $documentData,
        bool $forceOverwrite = false,
    ): array {
        $safeSlug = trim(strtolower((string) preg_replace('/[^a-zA-Z0-9_-]+/', '-', $slug)), '-');
        $targetPath = 'online-libraries/'.self::STORAGE_PREFIX.'/'.$safeSlug.'.pdf';
        $diskName = $this->mediaDiskName();
        $disk = Storage::disk($diskName);

        if (! $forceOverwrite && $disk->exists($targetPath)) {
            return [
                'file_path' => $targetPath,
                'file_name' => $downloadFileName,
                'file_size' => (int) $disk->size($targetPath),
            ];
        }

        $cacheKey = hash('sha256', json_encode($documentData, JSON_THROW_ON_ERROR));

        if (! isset(self::$generatedPdfCache[$cacheKey])) {
            $logoDataUri = app(ExecutivePdfWriter::class)->resolveHospitalLogoDataUri();

            $pdf = Pdf::loadView('pdf.demo-online-library-document', array_merge($documentData, [
                'logoDataUri' => $logoDataUri,
            ]))
                ->setPaper('a4', 'portrait')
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
                'RS St. Elisabeth Semarang | Perpustakaan Online Pasien & Keluarga',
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

            self::$generatedPdfCache[$cacheKey] = (string) $dompdf->output();
        }

        $pdfBytes = self::$generatedPdfCache[$cacheKey];
        $written = $disk->put($targetPath, $pdfBytes, ['ContentType' => 'application/pdf']);
        if ($written !== true) {
            throw new RuntimeException(
                "Gagal mengunggah dokumen PDF demo ke disk [{$diskName}] pada path [{$targetPath}]. "
                .'Periksa koneksi endpoint MinIO/S3, kredensial, dan izin bucket.'
            );
        }

        return [
            'file_path' => $targetPath,
            'file_name' => $downloadFileName,
            'file_size' => strlen($pdfBytes),
        ];
    }

    /**
     * Hapus seluruh objek media demo pada sub-prefix `{modul}/demo-presentation/*`
     * serta sisa prefix legacy `demo-presentation/*` tanpa pernah menyentuh
     * file unggahan asli pengguna.
     */
    public function purgePresentationMedia(): int
    {
        $disk = Storage::disk($this->mediaDiskName());
        $prefixes = [...self::allPresentationPrefixes(), self::STORAGE_PREFIX];
        $purged = 0;

        foreach ($prefixes as $prefix) {
            $files = $disk->allFiles($prefix);
            if ($files !== []) {
                $disk->delete($files);
                $purged += count($files);
            }

            try {
                $disk->deleteDirectory($prefix);
            } catch (\Throwable) {
                // Abaikan bila driver object storage tidak memerlukan penghapusan folder virtual.
            }
        }

        return $purged;
    }

    /**
     * @param  array{
     *     width?: int,
     *     height?: int,
     *     theme?: string,
     *     badge?: string,
     *     title?: string,
     *     subtitle?: string,
     *     footer?: string
     * }  $spec
     */
    private function generateEditorialWebp(array $spec): string
    {
        if (! function_exists('imagecreatetruecolor') || ! function_exists('imagewebp')) {
            throw new RuntimeException('Ekstensi PHP GD dengan dukungan WebP wajib aktif untuk membuat visual demo.');
        }

        $width = max(640, (int) ($spec['width'] ?? 1280));
        $height = max(480, (int) ($spec['height'] ?? 720));
        $themeKey = (string) ($spec['theme'] ?? 'navy');
        $palette = self::THEME_PALETTES[$themeKey] ?? self::THEME_PALETTES['navy'];

        $image = imagecreatetruecolor($width, $height);
        if (! $image instanceof GdImage) {
            throw new RuntimeException('Gagal menginisialisasi kanvas GD.');
        }

        imagealphablending($image, true);
        imagesavealpha($image, true);

        $this->drawVerticalGradient($image, $width, $height, $palette['bg_top'], $palette['bg_bottom']);
        $this->drawDecorativeBackdrop($image, $width, $height, $palette);

        $accentColor = imagecolorallocate($image, $palette['accent'][0], $palette['accent'][1], $palette['accent'][2]);
        $highlightColor = imagecolorallocate($image, $palette['highlight'][0], $palette['highlight'][1], $palette['highlight'][2]);
        $pillBgColor = imagecolorallocate($image, $palette['pill_bg'][0], $palette['pill_bg'][1], $palette['pill_bg'][2]);
        $white = imagecolorallocate($image, 255, 255, 255);
        $softWhite = imagecolorallocate($image, 219, 234, 254);
        $mutedSlate = imagecolorallocate($image, 186, 210, 235);

        // Garis aksen atas dan blok aksen samping
        imagefilledrectangle($image, 0, 0, $width, 12, $accentColor);
        imagefilledrectangle($image, 0, $height - 8, $width, $height, $highlightColor);

        $padX = (int) round($width * 0.065);
        $cursorY = (int) round($height * 0.11);

        // Emblem resmi RS St. Elisabeth Semarang di pojok kiri atas
        $logoSize = (int) round(min($width, $height) * 0.115);
        $this->compositeHospitalLogo($image, $padX, $cursorY, $logoSize);

        $brandX = $padX + $logoSize + 24;
        $boldFont = $this->resolveFontPath(true);
        $regularFont = $this->resolveFontPath(false);

        $brandSize = max(14, (int) round($width * 0.017));
        $subBrandSize = max(11, (int) round($width * 0.0115));

        $this->drawTextLine(
            $image,
            'RUMAH SAKIT ST. ELISABETH SEMARANG',
            $brandX,
            $cursorY + (int) round($logoSize * 0.44),
            $brandSize,
            $white,
            $boldFont,
        );
        $this->drawTextLine(
            $image,
            'Jl. Kawi No. 1, Semarang | Pelayanan Kesehatan Terpadu',
            $brandX,
            $cursorY + (int) round($logoSize * 0.78),
            $subBrandSize,
            $mutedSlate,
            $regularFont,
        );

        $cursorY += $logoSize + (int) round($height * 0.08);

        // Badge kategori dengan pengukuran lebar teks TTF aktual agar padding presisi
        $badgeText = strtoupper(trim((string) ($spec['badge'] ?? 'RS ST. ELISABETH')));
        $badgeFontSize = max(12, (int) round($width * 0.013));
        $measuredBadgeWidth = (int) round(strlen($badgeText) * ($badgeFontSize * 0.95));
        if ($boldFont !== null && function_exists('imagettfbbox')) {
            $bbox = @imagettfbbox((float) $badgeFontSize, 0.0, $boldFont, $badgeText);
            if (is_array($bbox)) {
                $measuredBadgeWidth = abs((int) ($bbox[2] - $bbox[0]));
            }
        }
        $badgeBoxWidth = min($width - ($padX * 2), max(220, $measuredBadgeWidth + 52));
        $badgeBoxHeight = (int) round($badgeFontSize * 2.35);

        imagefilledrectangle($image, $padX, $cursorY, $padX + $badgeBoxWidth, $cursorY + $badgeBoxHeight, $pillBgColor);
        imagefilledrectangle($image, $padX, $cursorY, $padX + 6, $cursorY + $badgeBoxHeight, $highlightColor);

        $this->drawTextLine(
            $image,
            $badgeText,
            $padX + 22,
            $cursorY + (int) round($badgeBoxHeight * 0.68),
            $badgeFontSize,
            $white,
            $boldFont,
        );

        $cursorY += $badgeBoxHeight + (int) round($height * 0.07);

        // Judul utama (wrapped rapi)
        $isPortrait = $height > $width;
        $titleSize = $isPortrait
            ? max(28, (int) round($width * 0.038))
            : max(26, (int) round($width * 0.034));
        $titleMaxChars = $isPortrait ? 24 : 34;
        $titleLines = $this->wrapText((string) ($spec['title'] ?? 'Layanan RS St. Elisabeth Semarang'), $titleMaxChars, 3);
        $titleLineHeight = (int) round($titleSize * 1.42);

        foreach ($titleLines as $line) {
            $this->drawTextLine($image, $line, $padX, $cursorY + $titleSize, $titleSize, $white, $boldFont);
            $cursorY += $titleLineHeight;
        }

        // Garis pemisah pendek
        $cursorY += (int) round($height * 0.025);
        imagefilledrectangle($image, $padX, $cursorY, $padX + 120, $cursorY + 5, $accentColor);
        $cursorY += (int) round($height * 0.045);

        // Subjudul deskriptif
        $subtitleSize = $isPortrait
            ? max(16, (int) round($width * 0.020))
            : max(15, (int) round($width * 0.0175));
        $subtitleMaxChars = $isPortrait ? 40 : 58;
        $subtitleLines = $this->wrapText((string) ($spec['subtitle'] ?? ''), $subtitleMaxChars, 4);
        $subtitleLineHeight = (int) round($subtitleSize * 1.55);

        foreach ($subtitleLines as $line) {
            $this->drawTextLine($image, $line, $padX, $cursorY + $subtitleSize, $subtitleSize, $softWhite, $regularFont);
            $cursorY += $subtitleLineHeight;
        }

        // Footer bar bawah
        $footerText = (string) ($spec['footer'] ?? 'www.rs-elisabeth.com | Informasi & Layanan Pasien');
        $footerSize = max(12, (int) round($width * 0.0125));
        $footerY = $height - (int) round($height * 0.065);
        $this->drawTextLine($image, $footerText, $padX, $footerY, $footerSize, $mutedSlate, $regularFont);

        ob_start();
        imagewebp($image, null, 86);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);

        if ($bytes === '') {
            throw new RuntimeException('Gagal mengodekan gambar WebP editorial.');
        }

        return $bytes;
    }

    /**
     * @param  array{0: int, 1: int, 2: int}  $topRgb
     * @param  array{0: int, 1: int, 2: int}  $bottomRgb
     */
    private function drawVerticalGradient(GdImage $image, int $width, int $height, array $topRgb, array $bottomRgb): void
    {
        $steps = 48;
        $bandHeight = (int) ceil($height / $steps);

        for ($i = 0; $i < $steps; $i++) {
            $ratio = $i / max(1, $steps - 1);
            $r = (int) round($topRgb[0] + (($bottomRgb[0] - $topRgb[0]) * $ratio));
            $g = (int) round($topRgb[1] + (($bottomRgb[1] - $topRgb[1]) * $ratio));
            $b = (int) round($topRgb[2] + (($bottomRgb[2] - $topRgb[2]) * $ratio));
            $color = imagecolorallocate($image, $r, $g, $b);

            $y1 = $i * $bandHeight;
            $y2 = min($height, $y1 + $bandHeight);
            imagefilledrectangle($image, 0, $y1, $width, $y2, $color);
        }
    }

    /**
     * @param  array{accent: array{0: int, 1: int, 2: int}, highlight: array{0: int, 1: int, 2: int}}  $palette
     */
    private function drawDecorativeBackdrop(GdImage $image, int $width, int $height, array $palette): void
    {
        $ringColor = imagecolorallocatealpha($image, 255, 255, 255, 114);
        $accentGlow = imagecolorallocatealpha($image, $palette['accent'][0], $palette['accent'][1], $palette['accent'][2], 95);
        $goldGlow = imagecolorallocatealpha($image, $palette['highlight'][0], $palette['highlight'][1], $palette['highlight'][2], 108);

        $largeDiameter = (int) round(min($width, $height) * 0.92);
        imagefilledellipse($image, (int) round($width * 0.92), (int) round($height * 0.20), $largeDiameter, $largeDiameter, $accentGlow);

        $mediumDiameter = (int) round(min($width, $height) * 0.56);
        imagefilledellipse($image, (int) round($width * 0.86), (int) round($height * 0.84), $mediumDiameter, $mediumDiameter, $goldGlow);

        // Garis kisi tipis modern di sisi kanan
        $gridStartX = (int) round($width * 0.68);
        $gridSpacing = max(36, (int) round($width * 0.035));
        for ($x = $gridStartX; $x < $width; $x += $gridSpacing) {
            imageline($image, $x, 24, $x, $height - 24, $ringColor);
        }
    }

    private function compositeHospitalLogo(GdImage $canvas, int $x, int $y, int $size): void
    {
        if (! self::$hospitalLogoLoaded) {
            self::$hospitalLogoLoaded = true;
            $logoPath = public_path('images/web-icon.webp');
            if (is_file($logoPath) && function_exists('imagecreatefromwebp')) {
                $loaded = @imagecreatefromwebp($logoPath);
                if ($loaded instanceof GdImage) {
                    self::$cachedHospitalLogo = $loaded;
                }
            }
        }

        if (! self::$cachedHospitalLogo instanceof GdImage) {
            $fallbackBg = imagecolorallocate($canvas, 212, 160, 23);
            imagefilledellipse($canvas, $x + (int) ($size / 2), $y + (int) ($size / 2), $size, $size, $fallbackBg);

            return;
        }

        $srcW = imagesx(self::$cachedHospitalLogo);
        $srcH = imagesy(self::$cachedHospitalLogo);
        imagecopyresampled($canvas, self::$cachedHospitalLogo, $x, $y, 0, 0, $size, $size, $srcW, $srcH);
    }

    private function drawTextLine(
        GdImage $image,
        string $text,
        int $x,
        int $y,
        int $fontSize,
        int $color,
        ?string $fontPath,
    ): void {
        if ($fontPath !== null && function_exists('imagettftext')) {
            @imagettftext($image, (float) $fontSize, 0.0, $x, $y, $color, $fontPath, $text);

            return;
        }

        imagestring($image, 5, $x, max(8, $y - 16), $text, $color);
    }

    private function resolveFontPath(bool $bold): ?string
    {
        $fileName = $bold ? 'DejaVuSans-Bold.ttf' : 'DejaVuSans.ttf';
        $dompdfFont = base_path('vendor/dompdf/dompdf/lib/fonts/'.$fileName);

        return is_file($dompdfFont) ? $dompdfFont : null;
    }

    /**
     * @return list<string>
     */
    private function wrapText(string $text, int $maxCharsPerLine, int $maxLines): array
    {
        $clean = trim((string) preg_replace('/\s+/', ' ', $text));
        if ($clean === '') {
            return [];
        }

        $wrapped = explode("\n", wordwrap($clean, $maxCharsPerLine, "\n", true));
        if (count($wrapped) <= $maxLines) {
            return $wrapped;
        }

        $sliced = array_slice($wrapped, 0, $maxLines);
        $lastIdx = $maxLines - 1;
        $sliced[$lastIdx] = rtrim(substr($sliced[$lastIdx], 0, max(1, $maxCharsPerLine - 3))).'...';

        return $sliced;
    }

    private function mediaDiskName(): string
    {
        return (string) config('filesystems.media_disk', 'public');
    }
}
