<?php

// Layani aset statis (/assets/*) secara instan sebelum Laravel boot, lengkap dengan header
// cache 1 tahun (Browser + Vercel Edge CDN) sehingga tidak membebani PHP maupun memicu
// download file public/index.php dari directive handle:filesystem.
$rawPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$requestPath = is_string($rawPath) ? rawurldecode($rawPath) : '/';
$requestMethod = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

if (str_contains($requestPath, "\0")) {
    http_response_code(404);
    exit;
}

if ($requestPath === '/favicon.ico') {
    if (! in_array($requestMethod, ['GET', 'HEAD'], true)) {
        http_response_code(405);
        header('Allow: GET, HEAD');
        exit;
    }

    http_response_code(204);
    header('Cache-Control: public, max-age=86400');
    exit;
}

if (str_starts_with($requestPath, '/assets/')) {
    if (! in_array($requestMethod, ['GET', 'HEAD'], true)) {
        http_response_code(405);
        header('Allow: GET, HEAD');
        exit;
    }

    $assetsRoot = realpath(__DIR__ . '/../public/assets');
    $relativePath = ltrim(substr($requestPath, strlen('/assets/')), '/');

    if ($assetsRoot === false || $relativePath === '' || str_contains($relativePath, "\0")) {
        http_response_code(404);
        exit;
    }

    $targetFile = realpath($assetsRoot . DIRECTORY_SEPARATOR . $relativePath);
    $isInsideAssets = $targetFile !== false
        && str_starts_with($targetFile, $assetsRoot . DIRECTORY_SEPARATOR)
        && is_file($targetFile);

    if (! $isInsideAssets) {
        http_response_code(404);
        exit;
    }

    $ext = strtolower(pathinfo($targetFile, PATHINFO_EXTENSION));
    $mimeTypes = [
        'css' => 'text/css; charset=utf-8',
        'js' => 'application/javascript; charset=utf-8',
        'svg' => 'image/svg+xml',
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'webp' => 'image/webp',
        'ico' => 'image/x-icon',
        'woff2' => 'font/woff2',
    ];

    header('Content-Type: ' . ($mimeTypes[$ext] ?? 'application/octet-stream'));
    header('Cache-Control: public, max-age=31536000, immutable');
    header('CDN-Cache-Control: public, max-age=31536000, immutable');
    header('Vercel-CDN-Cache-Control: public, max-age=31536000, immutable');
    header('Content-Length: ' . (string) filesize($targetFile));

    if ($requestMethod !== 'HEAD') {
        readfile($targetFile);
    }
    exit;
}

// Pastikan folder kompilasi Blade tersedia di /tmp (filesystem Vercel bersifat read-only)
if (! is_dir('/tmp/views')) {
    @mkdir('/tmp/views', 0755, true);
}

// Deteksi otomatis lokasi CA bundle TLS untuk koneksi TiDB Cloud / Aiven MySQL
if (empty(getenv('MYSQL_ATTR_SSL_CA'))) {
    foreach ([
        '/etc/pki/tls/certs/ca-bundle.crt',
        '/etc/ssl/certs/ca-bundle.crt',
        '/etc/ssl/certs/ca-certificates.crt',
    ] as $caPath) {
        if (file_exists($caPath)) {
            putenv("MYSQL_ATTR_SSL_CA={$caPath}");
            $_ENV['MYSQL_ATTR_SSL_CA'] = $caPath;
            $_SERVER['MYSQL_ATTR_SSL_CA'] = $caPath;
            break;
        }
    }
}

require __DIR__ . '/../public/index.php';
