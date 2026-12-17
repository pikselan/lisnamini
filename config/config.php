<?php
/**
 * Konfigurasi utama aplikasi "AMR dan Assessment Lisna".
 *
 * Nilai dapat dioverride lewat environment variable (DB_HOST, DB_PORT, ...)
 * atau lewat file config/config.local.php yang mengembalikan array override
 * (file ini tidak di-commit ke git, lihat config/config.local.example.php).
 */

$config = [
    'app' => [
        'name'       => 'AMR dan Assessment Lisna',
        'short_name' => 'Lisna AMR',
        'timezone'   => 'Asia/Jakarta',
        'debug'      => (bool) (getenv('APP_DEBUG') ?: false),
        'version'    => '1.0.0',
    ],
    'db' => [
        'host'   => getenv('DB_HOST') ?: '127.0.0.1',
        'port'   => (int) (getenv('DB_PORT') ?: 3306),
        'name'   => getenv('DB_NAME') ?: 'lisnatel_single',
        'user'   => getenv('DB_USER') ?: 'root',
        'pass'   => getenv('DB_PASS') !== false ? getenv('DB_PASS') : '',
        'socket' => getenv('DB_SOCKET') ?: '',
    ],
    'upload' => [
        'dir'       => dirname(__DIR__) . '/uploads',
        'max_size'  => 5 * 1024 * 1024,
        'allowed'   => ['jpg', 'jpeg', 'png'],
        // Foto otomatis dikompresi saat disimpan (lihat Upload::store):
        // sisi terpanjang maks 1024px, JPEG quality 30%, metadata EXIF dihapus.
        'max_dimension' => 1024,
        'quality'       => 30,
    ],
    'session' => [
        'name'     => 'lisna_session',
        // Sesi idle dan masa berlaku cookie bergulir: 90 hari (3 bulan).
        'lifetime' => 90 * 24 * 3600,
    ],
    'api' => [
        'token_ttl_days' => 30,
    ],
];

$localFile = __DIR__ . '/config.local.php';
if (is_file($localFile)) {
    $override = require $localFile;
    if (is_array($override)) {
        $config = array_replace_recursive($config, $override);
    }
}

return $config;
