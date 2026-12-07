<?php

declare(strict_types=1);

/**
 * Router PHP built-in server untuk modul rs-elisabeth-web dalam Dual-Server Integration Testing.
 */
$webDir = (string) (getenv('PLAYWRIGHT_INTEGRATION_WEB_DIR') ?: '');
if ($webDir === '' || ! is_dir($webDir)) {
    http_response_code(500);
    echo 'PLAYWRIGHT_INTEGRATION_WEB_DIR is not configured or does not exist.';

    return true;
}

$publicPath = rtrim($webDir, '/\\').DIRECTORY_SEPARATOR.'public';
$uri = urldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');

if ($uri !== '/' && is_file($publicPath.$uri)) {
    return false;
}

require_once $publicPath.DIRECTORY_SEPARATOR.'index.php';
