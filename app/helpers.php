<?php
/**
 * Helper global.
 */

/**
 * Ambil konfigurasi dengan dot notation: config('db.host').
 */
function config(string $key, $default = null)
{
    $value = $GLOBALS['lisna_config'] ?? [];
    foreach (explode('.', $key) as $segment) {
        if (!is_array($value) || !array_key_exists($segment, $value)) {
            return $default;
        }
        $value = $value[$segment];
    }
    return $value;
}

/**
 * Escape output HTML.
 */
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * URL route web (index.php?r=...).
 */
function url(string $route = 'dashboard', array $params = []): string
{
    $query = array_merge(['r' => $route], $params);
    return 'index.php?' . http_build_query($query);
}

/**
 * URL file publik di folder assets/.
 */
function asset(string $path): string
{
    return 'assets/' . ltrim($path, '/');
}

/**
 * URL file upload berdasarkan path relatif yang tersimpan di database
 * (contoh: data_kegiatans/2026 9/.../xxx.jpeg).
 */
function upload_url(?string $relative): ?string
{
    $relative = trim((string) $relative);
    if ($relative === '' || $relative === 'null') {
        return null;
    }
    $relative = ltrim(str_replace('\\', '/', $relative), '/');
    if (strpos($relative, 'uploads/') === 0) {
        return $relative;
    }
    return 'uploads/' . implode('/', array_map('rawurlencode', explode('/', $relative)));
}

/**
 * Redirect lalu hentikan eksekusi.
 */
function redirect(string $to): void
{
    header('Location: ' . $to);
    exit;
}

/**
 * Ambil input GET.
 */
function query(string $key, $default = null)
{
    return $_GET[$key] ?? $default;
}

/**
 * Ambil input POST.
 */
function post(string $key, $default = null)
{
    return $_POST[$key] ?? $default;
}

/**
 * Nilai lama form (setelah validasi gagal).
 */
function old(string $key, $default = '')
{
    $old = $_SESSION['_old'] ?? [];
    return $old[$key] ?? $default;
}

/**
 * Simpan pesan flash: flash('success', 'Data tersimpan').
 */
function flash(string $type, ?string $message = null)
{
    if ($message === null) {
        $messages = $_SESSION['_flash'][$type] ?? [];
        unset($_SESSION['_flash'][$type]);
        return $messages;
    }
    $_SESSION['_flash'][$type][] = $message;
    return null;
}

/**
 * Ambil & hapus semua flash untuk ditampilkan di layout.
 */
function flash_all(): array
{
    $all = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $all;
}

/**
 * Waktu sekarang (format MySQL).
 */
function now(): string
{
    return date('Y-m-d H:i:s');
}

/**
 * Format tanggal untuk tampilan.
 */
function format_tanggal(?string $datetime, string $format = 'd/m/Y H:i'): string
{
    if (!$datetime || $datetime === '0000-00-00 00:00:00') {
        return '-';
    }
    $ts = strtotime($datetime);
    return $ts ? date($format, $ts) : (string) $datetime;
}

/**
 * Client IP.
 */
function client_ip(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? '';
}

/**
 * Request body JSON (untuk API).
 */
function json_input(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}
