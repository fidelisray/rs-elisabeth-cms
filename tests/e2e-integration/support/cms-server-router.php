<?php

declare(strict_types=1);

/**
 * Router PHP built-in server untuk CMS dalam Dual-Server Playwright Integration Testing.
 *
 * Fitur khusus mode integrasi terisolasi (hanya aktif saat APP_ENV=playwright & PLAYWRIGHT_INTEGRATION_MODE=1):
 * - Melayani berkas MEDIA_DISK=public (/storage/*) secara deterministik di Windows.
 * - Mendukung fault-injection berbasis berkas flag untuk mensimulasikan kegagalan nyata
 *   API dokter CMS (HTTP 503) tanpa memodifikasi kode produksi CMS/WEB.
 */
$rootPath = dirname(__DIR__, 3);
$publicPath = $rootPath.DIRECTORY_SEPARATOR.'public';
$uri = urldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');

$isIsolatedIntegration = in_array((string) (getenv('APP_ENV') ?: ''), ['playwright', 'testing'], true)
    && (string) (getenv('PLAYWRIGHT_INTEGRATION_MODE') ?: '') === '1';

if ($isIsolatedIntegration) {
    $doctorFaultFlag = (string) (getenv('INTEGRATION_DOCTOR_FAULT_FLAG') ?: '');
    if (
        $doctorFaultFlag !== ''
        && is_file($doctorFaultFlag)
        && str_starts_with($uri, '/api/v1/cms/doctors')
    ) {
        http_response_code(503);
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store');
        echo json_encode([
            'success' => false,
            'status_code' => 503,
            'message' => 'Simulated CMS doctor endpoint outage for integration fallback test.',
        ], JSON_UNESCAPED_SLASHES);

        return true;
    }
}

if ($uri !== '/' && is_file($publicPath.$uri)) {
    return false;
}

if (str_starts_with($uri, '/storage/')) {
    $storagePublicRoot = realpath($rootPath.DIRECTORY_SEPARATOR.'storage'.DIRECTORY_SEPARATOR.'app'.DIRECTORY_SEPARATOR.'public');
    $relativePath = ltrim(substr($uri, strlen('/storage/')), '/');
    $candidate = $storagePublicRoot !== false
        ? realpath($storagePublicRoot.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relativePath))
        : false;

    if ($storagePublicRoot !== false && $candidate !== false && str_starts_with($candidate, $storagePublicRoot) && is_file($candidate)) {
        $ext = strtolower(pathinfo($candidate, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            'svg' => 'image/svg+xml',
            'pdf' => 'application/pdf',
            default => 'application/octet-stream',
        };
        header('Content-Type: '.$mime);
        header('Content-Length: '.(string) filesize($candidate));
        readfile($candidate);

        return true;
    }
}

require_once $publicPath.DIRECTORY_SEPARATOR.'index.php';
