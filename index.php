<?php
/**
 * Front controller web — AMR dan Assessment Lisna.
 *
 * Routing sederhana: index.php?r=<route>
 * Semua request web dimulai dari sini.
 */

declare(strict_types=1);

require_once __DIR__ . '/app/bootstrap.php';

Auth::startSession();

$route = (string) ($_GET['r'] ?? 'dashboard');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    switch ($route) {
        /* ---------------- Autentikasi ---------------- */
        case 'login':
            (new AuthController())->login($method);
            break;
        case 'logout':
            (new AuthController())->logout();
            break;
        case 'switch-instansi':
            (new AuthController())->switchInstansi();
            break;

        /* ---------------- Modul data ---------------- */
        case 'pelanggan':
            (new PelangganController())->index();
            break;
        case 'kegiatan':
            (new KegiatanController())->index();
            break;
        case 'import':
            (new ImportController())->index();
            break;
        case 'laporan':
            (new LaporanController())->index();
            break;
        case 'users':
            (new UserController())->index();
            break;
        case 'instansi':
            (new InstansiController())->index();
            break;
        case 'master':
            (new MasterController())->index();
            break;

        /* ---------------- Dashboard ---------------- */
        case 'dashboard':
        default:
            (new DashboardController())->index();
            break;
    }
} catch (Throwable $e) {
    error_log('[lisna] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
    if (config('app.debug')) {
        http_response_code(500);
        echo '<pre style="white-space:pre-wrap">' . e($e->getMessage() . "\n" . $e->getTraceAsString()) . '</pre>';
        echo '<p>Aktifkan/nonaktifkan pesan detail melalui config app.debug.</p>';
        exit;
    }
    http_response_code(500);
    render_error(500, 'Kesalahan sistem', 'Terjadi kesalahan pada server. Silakan coba beberapa saat lagi.');
}
