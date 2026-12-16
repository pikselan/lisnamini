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
 * Baca status sort dari query string (?sort=...&dir=...) dengan validasi whitelist.
 *
 * @param array $sortable daftar kunci yang diizinkan (kunci => ekspresi SQL / true)
 * @param string $keyParam nama parameter kunci (default 'sort'; tabel tambahan di
 *                         halaman yang sama memakai nama lain, mis. 'sort_jenis')
 * @return array{key:string, dir:string}
 */
function sort_state(array $sortable, string $defaultKey, string $defaultDir = 'asc', string $keyParam = 'sort', string $dirParam = 'dir'): array
{
    $rawKey = $_GET[$keyParam] ?? '';
    $rawDir = $_GET[$dirParam] ?? '';
    $key = is_scalar($rawKey) ? (string) $rawKey : '';
    $dir = is_scalar($rawDir) ? strtolower((string) $rawDir) : '';
    if (!isset($sortable[$key])) {
        $key = $defaultKey;
        $dir = $defaultDir;
    }
    if ($dir !== 'asc' && $dir !== 'desc') {
        $dir = $defaultDir;
    }
    return ['key' => $key, 'dir' => $dir];
}

/**
 * Header tabel yang bisa diklik untuk mengurutkan (server-side).
 * Klik kolom lain → asc; klik kolom yang sama → balik arah.
 * Mengembalikan HTML <th> lengkap (echo langsung, jangan di-escape).
 *
 * @param array $sort hasil sort_state()
 * @param array $baseParams parameter query yang dipertahankan (r, filter, ...)
 *                          tanpa page/sort/dir
 */
function sort_th(string $label, string $key, array $sort, array $baseParams, string $class = '', string $keyParam = 'sort', string $dirParam = 'dir'): string
{
    $active = ($sort['key'] ?? '') === $key;
    $dir = ($sort['dir'] ?? 'asc') === 'desc' ? 'desc' : 'asc';
    $nextDir = ($active && $dir === 'asc') ? 'desc' : 'asc';
    $arrow = $active ? ($dir === 'asc' ? '▲' : '▼') : '↕';
    $params = array_merge($baseParams, [$keyParam => $key, $dirParam => $nextDir]);
    $url = 'index.php?' . http_build_query($params);
    $cls = trim('sortable' . ($active ? ' sorted' : '') . ($class !== '' ? ' ' . $class : ''));
    $aria = $active ? ($dir === 'asc' ? 'ascending' : 'descending') : 'none';
    return '<th class="' . e($cls) . '" aria-sort="' . $aria . '">'
        . '<a href="' . e($url) . '" title="Urutkan berdasarkan ' . e($label) . '">'
        . e($label) . ' <span class="sort-arrow" aria-hidden="true">' . $arrow . '</span></a></th>';
}

/**
 * Urutkan baris di PHP (untuk daftar kecil / hasil agregat).
 *
 * @param array $rows daftar baris (array)
 * @param array $sort hasil sort_state()
 * @param array $getters kunci => callable(array $row): mixed (nilai pembanding)
 */
function sort_rows(array $rows, array $sort, array $getters): array
{
    $key = (string) ($sort['key'] ?? '');
    if (!isset($getters[$key])) {
        return $rows;
    }
    $dir = (($sort['dir'] ?? 'asc') === 'desc') ? -1 : 1;
    $get = $getters[$key];
    usort($rows, static function ($a, $b) use ($get, $dir): int {
        $va = $get($a);
        $vb = $get($b);
        if ($va === $vb) {
            return 0;
        }
        if (is_numeric($va) && is_numeric($vb)) {
            return $dir * ((float) $va <=> (float) $vb);
        }
        return $dir * strnatcasecmp((string) $va, (string) $vb);
    });
    return $rows;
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
