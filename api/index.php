<?php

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
