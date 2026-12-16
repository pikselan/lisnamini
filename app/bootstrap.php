<?php
/**
 * Bootstrap aplikasi "AMR dan Assessment Lisna".
 * Dimuat oleh index.php (web) dan api/v1/_bootstrap.php (API) serta tools/install.php (CLI).
 */

if (!defined('LISNA_ROOT')) {
    define('LISNA_ROOT', dirname(__DIR__));
}

$GLOBALS['lisna_config'] = require LISNA_ROOT . '/config/config.php';

date_default_timezone_set($GLOBALS['lisna_config']['app']['timezone'] ?? 'Asia/Jakarta');
error_reporting(E_ALL);
ini_set('display_errors', !empty($GLOBALS['lisna_config']['app']['debug']) ? '1' : '0');
ini_set('log_errors', '1');

/**
 * Autoloader sederhana: kelas di app/ dan app/controllers/.
 */
spl_autoload_register(function (string $class): void {
    $candidates = [
        LISNA_ROOT . '/app/' . $class . '.php',
        LISNA_ROOT . '/app/controllers/' . $class . '.php',
    ];
    foreach ($candidates as $file) {
        if (is_file($file)) {
            require_once $file;
            return;
        }
    }
});

require_once LISNA_ROOT . '/app/helpers.php';

// Pastikan fungsi render_error() (di app/View.php) selalu tersedia,
// termasuk saat dipanggil sebelum kelas View di-autoload (mis. 403 dari Auth).
require_once LISNA_ROOT . '/app/View.php';
