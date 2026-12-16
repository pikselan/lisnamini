<?php
/**
 * Inti API v1 (JSON) untuk aplikasi Android.
 *
 * Aturan umum:
 *   - Autentikasi: header `Authorization: Bearer <token>` (token didapat dari api/v1/login.php).
 *   - Token disimpan sebagai hash SHA-256 di tabel api_tokens, terikat pada user + instansi (scope).
 *   - Respons sukses: {"success":true,"message":"...","data":{...}}  (HTTP 200/201)
 *   - Respons gagal : {"success":false,"message":"...","errors":{"field":"pesan"}}  (HTTP 4xx/5xx)
 *   - Endpoint data memakai instansi token; superadmin boleh memilih instansi lain lewat
 *     parameter `instansi_code` / `instansi_id`.
 */
class Api
{
    public const VERSION = 'v1';

    /** @var array|null konteks request terautentikasi: ['user'=>..., 'token'=>..., 'instansi'=>...] */
    private static ?array $ctx = null;

    /** @var array|null cache input request */
    private static ?array $input = null;

    /* ------------------------------------------------------------------ */
    /* Boot & output                                                      */
    /* ------------------------------------------------------------------ */

    /**
     * Dipanggil oleh api/v1/_bootstrap.php: header CORS, preflight OPTIONS, error handler.
     */
    public static function boot(): void
    {
        ini_set('display_errors', '0');
        error_reporting(E_ALL);

        if (!headers_sent()) {
            header('Access-Control-Allow-Origin: *');
            header('Access-Control-Allow-Headers: Authorization, Content-Type, X-HTTP-Method-Override');
            header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
            header('Access-Control-Max-Age: 86400');
        }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
            http_response_code(204);
            exit;
        }

        set_exception_handler(static function (Throwable $e): void {
            error_log('[API] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
            $debug = (bool) config('app.debug');
            self::fail(
                'Terjadi kesalahan pada server.',
                [],
                500,
                $debug ? ['exception' => $e->getMessage(), 'at' => basename($e->getFile()) . ':' . $e->getLine()] : null
            );
        });

        register_shutdown_function(static function (): void {
            $err = error_get_last();
            if ($err && in_array((int) $err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
                if (!headers_sent()) {
                    http_response_code(500);
                    header('Content-Type: application/json; charset=utf-8');
                }
                echo json_encode(
                    ['success' => false, 'message' => 'Terjadi kesalahan fatal pada server.', 'errors' => new stdClass()],
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                );
            }
        });
    }

    /**
     * Kirim respons sukses lalu hentikan eksekusi.
     */
    public static function ok($data = null, string $message = 'OK', int $code = 200): void
    {
        self::respond($code, ['success' => true, 'message' => $message, 'data' => $data]);
    }

    /**
     * Kirim respons gagal lalu hentikan eksekusi.
     */
    public static function fail(string $message, array $errors = [], int $code = 422, $data = null): void
    {
        $payload = [
            'success' => false,
            'message' => $message,
            'errors'  => $errors ? $errors : new stdClass(),
        ];
        if ($data !== null) {
            $payload['data'] = $data;
        }
        self::respond($code, $payload);
    }

    private static function respond(int $code, array $payload): void
    {
        if (!headers_sent()) {
            http_response_code($code);
            header('Content-Type: application/json; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: no-store');
        }
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    /* ------------------------------------------------------------------ */
    /* Request helper                                                     */
    /* ------------------------------------------------------------------ */

    /**
     * Method HTTP efektif (mendukung X-HTTP-Method-Override / _method untuk multipart).
     */
    public static function method(): string
    {
        $m = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if ($m === 'POST') {
            $override = strtoupper(trim((string) ($_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE'] ?? ($_POST['_method'] ?? ''))));
            if (in_array($override, ['PUT', 'PATCH', 'DELETE'], true)) {
                return $override;
            }
        }
        return $m;
    }

    /**
     * Input request: gabungan $_POST (multipart/form) dan body JSON / urlencoded.
     */
    public static function input(): array
    {
        if (self::$input !== null) {
            return self::$input;
        }
        $data = $_POST;
        $raw = file_get_contents('php://input');
        if (is_string($raw) && $raw !== '') {
            $ct = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
            $trim = ltrim($raw);
            if (strpos($ct, 'json') !== false || ($trim !== '' && ($trim[0] === '{' || $trim[0] === '['))) {
                $j = json_decode($raw, true);
                if (is_array($j)) {
                    $data = array_merge($data, $j);
                }
            } elseif (strpos($ct, 'application/x-www-form-urlencoded') !== false) {
                $parsed = [];
                parse_str($raw, $parsed);
                $data = array_merge($data, $parsed);
            }
        }
        return self::$input = $data;
    }

    /**
     * Ambil nilai dari input (POST/JSON) lalu fallback ke query string.
     */
    public static function param(string $key, $default = null)
    {
        $in = self::input();
        if (array_key_exists($key, $in) && $in[$key] !== null && $in[$key] !== '') {
            return $in[$key];
        }
        if (array_key_exists($key, $_GET) && $_GET[$key] !== null && $_GET[$key] !== '') {
            return $_GET[$key];
        }
        return $default;
    }

    /**
     * URL dasar folder API (mis. "/api/v1/") untuk membangun tautan foto/berkas.
     */
    public static function baseUrl(): string
    {
        $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/api/v1/index.php'));
        $dir = rtrim(dirname($script), '/');
        return $dir . '/';
    }

    public static function url(string $path): string
    {
        return self::baseUrl() . ltrim($path, '/');
    }

    /* ------------------------------------------------------------------ */
    /* Autentikasi token                                                  */
    /* ------------------------------------------------------------------ */

    public static function bearer(): ?string
    {
        $hdr = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? ''));
        if ($hdr === '' && function_exists('getallheaders')) {
            foreach ((array) getallheaders() as $k => $v) {
                if (strcasecmp((string) $k, 'Authorization') === 0) {
                    $hdr = (string) $v;
                    break;
                }
            }
        }
        if ($hdr !== '' && preg_match('/^\s*Bearer\s+([A-Za-z0-9._\-]+)\s*$/i', $hdr, $m)) {
            return $m[1];
        }
        // Fallback untuk klien yang tidak dapat mengirim header (mis. unduhan di browser):
        // ?access_token=<token>
        $qt = trim((string) ($_GET['access_token'] ?? ''));
        return $qt !== '' ? $qt : null;
    }

    /**
     * Validasi Bearer token; mengembalikan konteks atau mengirim 401/403 lalu berhenti.
     *
     * @return array{user: array, token: array, instansi: ?array}
     */
    public static function authenticate(): array
    {
        if (self::$ctx !== null) {
            return self::$ctx;
        }
        $token = self::bearer();
        if ($token === null || $token === '') {
            self::fail('Token tidak ditemukan. Kirim header Authorization: Bearer <token>.', [], 401);
        }
        $db = Database::instance();
        $row = $db->first('SELECT * FROM api_tokens WHERE token_hash = ?', [hash('sha256', $token)]);
        if (!$row) {
            self::fail('Token tidak valid.', [], 401);
        }
        if ($row['revoked_at'] !== null && $row['revoked_at'] !== '') {
            self::fail('Token sudah dicabut. Silakan login ulang.', [], 401);
        }
        if ($row['expires_at'] !== null && $row['expires_at'] !== '') {
            $exp = strtotime((string) $row['expires_at']);
            if ($exp !== false && $exp < time()) {
                self::fail('Token kedaluwarsa. Silakan login ulang.', [], 401);
            }
        }
        $user = $db->first(
            'SELECT u.*, r.kode AS role FROM users u INNER JOIN roles r ON r.id = u.role_id WHERE u.id = ?',
            [(int) $row['user_id']]
        );
        if (!$user) {
            self::fail('Akun tidak ditemukan.', [], 401);
        }
        if ((int) $user['aktif'] !== 1) {
            self::fail('Akun tidak aktif. Hubungi administrator.', [], 403);
        }
        $instansi = null;
        if ($row['instansi_id'] !== null) {
            $instansi = Instansi::find((int) $row['instansi_id']);
            if (!$instansi) {
                self::fail('Instansi token tidak ditemukan. Silakan login ulang.', [], 403);
            }
            if ((int) $instansi['aktif'] !== 1) {
                self::fail('Instansi token tidak aktif.', [], 403);
            }
        }

        // perbarui last_used_at (dibatasi tiap 60 detik agar tidak menulis berlebihan)
        $last = (string) ($row['last_used_at'] ?? '');
        if ($last === '' || (time() - (int) strtotime($last)) > 60) {
            try {
                $db->execute('UPDATE api_tokens SET last_used_at = ? WHERE id = ?', [now(), (int) $row['id']]);
            } catch (Throwable $e) {
                // abaikan
            }
        }

        return self::$ctx = ['user' => $user, 'token' => $row, 'instansi' => $instansi];
    }

    /**
     * Konteks request terautentikasi (authenticate harus sudah dipanggil).
     */
    public static function ctx(): array
    {
        if (self::$ctx === null) {
            return self::authenticate();
        }
        return self::$ctx;
    }

    /**
     * Wajibkan izin (matriks Acl); 403 bila tidak berhak.
     */
    public static function requirePermission(string $permission): void
    {
        $ctx = self::ctx();
        if (!Acl::can((string) $ctx['user']['role'], $permission)) {
            self::fail('Anda tidak memiliki izin untuk aksi ini (' . $permission . ').', [], 403);
        }
    }

    /**
     * Instansi yang dipakai request:
     *  - default: instansi pada token
     *  - superadmin boleh override lewat `instansi_code` (kode) atau `instansi_id`
     *  - non-superadmin terikat pada instansi token
     */
    public static function instansi(): array
    {
        $ctx = self::ctx();
        $user = $ctx['user'];
        $tokenInst = $ctx['instansi'];

        $paramId = (int) self::param('instansi_id', 0);
        $paramKode = trim((string) self::param('instansi_code', self::param('instansi_kode', '')));

        if ($paramId <= 0 && $paramKode === '') {
            if ($tokenInst) {
                return $tokenInst;
            }
            self::fail('Instansi belum ditentukan. Sertakan parameter instansi_code.', ['instansi' => 'Wajib memilih instansi.'], 422);
        }

        $target = null;
        if ($paramId > 0) {
            $target = Instansi::find($paramId);
        } else {
            $target = Instansi::findByKode($paramKode);
        }
        if (!$target) {
            self::fail('Instansi tidak ditemukan.', ['instansi' => 'Instansi tidak ditemukan.'], 404);
        }
        if ((int) $target['aktif'] !== 1) {
            self::fail('Instansi tidak aktif.', ['instansi' => 'Instansi tidak aktif.'], 422);
        }
        if ($user['role'] === 'superadmin') {
            return $target;
        }
        if ($tokenInst && (int) $tokenInst['id'] === (int) $target['id']) {
            return $target;
        }
        if (!$tokenInst && Instansi::allowedFor(['id' => (int) $user['id'], 'role' => (string) $user['role']], (int) $target['id'])) {
            return $target;
        }
        self::fail('Token terikat pada instansi lain. Login ulang dengan instansi yang diinginkan.', [], 403);
    }

    /**
     * Data pelaku untuk Audit::log (pengganti Auth::user() di API).
     */
    public static function actor(array $instansi): array
    {
        $u = self::ctx()['user'];
        return [
            'id'          => (int) $u['id'],
            'name'        => (string) $u['name'],
            'email'       => (string) $u['email'],
            'role'        => (string) $u['role'],
            'instansi_id' => (int) $instansi['id'],
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Token management                                                   */
    /* ------------------------------------------------------------------ */

    /**
     * Buat token baru untuk user + instansi. Mengembalikan token mentah (hanya ditampilkan sekali).
     * @return array{id:int, token:string, expires_at:?string, nama:string}
     */
    public static function createToken(array $user, int $instansiId, string $nama = 'Android'): array
    {
        $db = Database::instance();
        $plain = bin2hex(random_bytes(32));
        $ttlDays = (int) config('api.token_ttl_days', 30);
        $expires = $ttlDays > 0 ? date('Y-m-d H:i:s', time() + $ttlDays * 86400) : null;
        $nama = trim($nama) !== '' ? trim($nama) : 'Android';
        $id = $db->insert('api_tokens', [
            'user_id'     => (int) $user['id'],
            'instansi_id' => $instansiId,
            'nama'        => mb_substr($nama, 0, 120),
            'token_hash'  => hash('sha256', $plain),
            'expires_at'  => $expires,
            'created_at'  => now(),
        ]);
        return ['id' => $id, 'token' => $plain, 'expires_at' => $expires, 'nama' => mb_substr($nama, 0, 120)];
    }

    public static function revokeToken(int $tokenId): void
    {
        Database::instance()->execute(
            'UPDATE api_tokens SET revoked_at = ? WHERE id = ? AND revoked_at IS NULL',
            [now(), $tokenId]
        );
    }

    /**
     * Profil user untuk respons JSON.
     */
    public static function userPayload(array $user): array
    {
        return [
            'id'         => (int) $user['id'],
            'name'       => (string) $user['name'],
            'email'      => (string) $user['email'],
            'role'       => (string) $user['role'],
            'role_label' => Acl::label((string) $user['role']),
        ];
    }

    /**
     * Data instansi untuk respons JSON (tanpa kolom internal berlebih).
     */
    public static function instansiPayload(array $inst): array
    {
        return [
            'id'               => (int) $inst['id'],
            'kode'             => (string) $inst['kode'],
            'nama'             => (string) $inst['nama'],
            'jenis'            => (string) $inst['jenis'],
            'direktori_upload' => (string) ($inst['direktori_upload'] ?? 'data_kegiatans'),
            'keterangan'       => $inst['keterangan'] ?? null,
        ];
    }

    /**
     * Payload daftar instansi yang boleh diakses user (untuk dropdown).
     */
    public static function instansiListPayload(array $user): array
    {
        $rows = Instansi::forUser((int) $user['id'], (string) $user['role'], true);
        return array_map([self::class, 'instansiPayload'], $rows);
    }

    /* ------------------------------------------------------------------ */
    /* Decoration data                                                    */
    /* ------------------------------------------------------------------ */

    /**
     * Tambahkan turunan field pelanggan: tarif & daya (dipecah dari tarif_daya).
     */
    public static function decoratePelanggan(array $row): array
    {
        $td = Pelanggan::splitTarifDaya($row['tarif_daya'] ?? null);
        $row['tarif'] = $td['tarif'];
        $row['daya'] = $td['daya'];
        return $row;
    }

    /**
     * Tambahkan peta foto (path relatif + URL endpoint foto berizin) pada baris kegiatan.
     */
    public static function decorateKegiatan(array $row): array
    {
        $foto = [];
        $fotoUrl = [];
        $id = (int) ($row['id'] ?? 0);
        foreach (Upload::FOTO_FIELDS as $col => $label) {
            $rel = trim((string) ($row[$col] ?? ''));
            if ($rel !== '' && strcasecmp($rel, 'null') !== 0) {
                $foto[$col] = $rel;
                $fotoUrl[$col] = self::url('foto.php?id=' . $id . '&kolom=' . $col);
            }
        }
        $row['foto'] = $foto ?: new stdClass();
        $row['foto_url'] = $fotoUrl ?: new stdClass();
        return $row;
    }

    /**
     * Normalisasi input `hapus_foto` (daftar kolom ATAU map kolom=>truthy) → map kolom=>1.
     */
    public static function normalizeHapusFoto($raw): array
    {
        $map = [];
        if (!is_array($raw)) {
            return $map;
        }
        foreach ($raw as $k => $v) {
            if (is_int($k)) {
                $col = trim((string) $v);
                if ($col !== '' && isset(Upload::FOTO_FIELDS[$col])) {
                    $map[$col] = 1;
                }
            } elseif ($v && isset(Upload::FOTO_FIELDS[$k])) {
                $map[$k] = 1;
            }
        }
        return $map;
    }
}
