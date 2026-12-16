<?php
/**
 * Router untuk PHP built-in server (pengembangan lokal):
 *   php -S 0.0.0.0:8080 router.php
 *
 * Meniru perilaku .htaccess di hosting:
 *  - file statis (assets/, uploads/) dilayani langsung
 *  - /api/v1/*.php dan file PHP publik diteruskan ke file aslinya
 *  - halaman web lewat index.php (index.php?r=...)
 *  - folder internal (app, config, sql, views, docs, tools/*) ditolak
 */

$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$uriDecoded = rawurldecode($uri);
$root = __DIR__;
$path = $root . $uriDecoded;

// Tolak akses ke folder internal & file internal
$blockedPrefixes = ['/app/', '/config/', '/sql/', '/views/', '/docs/', '/.git/'];
foreach ($blockedPrefixes as $prefix) {
    if (strpos($uriDecoded . '/', $prefix) === 0 || $uriDecoded === rtrim($prefix, '/')) {
        http_response_code(404);
        echo 'Not Found';
        return true;
    }
}
// tools/ hanya boleh install.php
if (preg_match('#^/tools/(?!install\.php$)#', $uriDecoded)) {
    http_response_code(404);
    echo 'Not Found';
    return true;
}
// file internal API (diawali underscore) & file pendukung
if (preg_match('#^/api/v1/_#', $uriDecoded)) {
    http_response_code(404);
    echo 'Not Found';
    return true;
}
if (in_array(basename($uriDecoded), ['.gitignore', 'router.php', '.htaccess'], true)) {
    http_response_code(404);
    echo 'Not Found';
    return true;
}

// File PHP publik yang ada -> jalankan langsung (index.php, api/v1/*.php, install.php)
if (is_file($path) && pathinfo($path, PATHINFO_EXTENSION) === 'php') {
    return false;
}

// Path API yang tidak dikenal -> JSON 404 (bukan redirect ke halaman login web)
if (strpos($uriDecoded, '/api/') === 0) {
    http_response_code(404);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Endpoint API tidak ditemukan.', 'errors' => new stdClass()]);
    return true;
}

// File statis (assets, uploads)
if (is_file($path)) {
    return false;
}

// Semua route lain -> front controller web
if ($uriDecoded === '/' || $uriDecoded === '') {
    $_GET['r'] = $_GET['r'] ?? 'dashboard';
    require $root . '/index.php';
    return true;
}

// URL tidak dikenal -> 404 melalui halaman error aplikasi
http_response_code(404);
require $root . '/index.php';
return true;
