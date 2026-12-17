<?php
/**
 * Controller API v1 — semua aksi endpoint JSON untuk aplikasi Android.
 *
 * File di api/v1/*.php hanya memanggil method publik di controller ini:
 *   ApiController::instansi()  \  ApiController::login()   |  ApiController::logout()
 *   ApiController::me()        |  ApiController::jenisKegiatan()  |  ApiController::formOptions()
 *   ApiController::pelanggan() |  ApiController::pelangganDetail()
 *   ApiController::kegiatan()  |  ApiController::kegiatanDetail()
 *   ApiController::uploadFoto() | ApiController::foto() | ApiController::dashboard()
 *   ApiController::exportPelanggan() | ApiController::exportKegiatan() | ApiController::importPelanggan()
 */
class ApiController
{
    /* ------------------------------------------------------------------ */
    /* Publik: instansi & login                                           */
    /* ------------------------------------------------------------------ */

    /** GET /instansi.php — daftar subsistem aktif untuk dropdown login. */
    public function instansi(): void
    {
        $rows = Instansi::all(true);
        $data = [];
        foreach ($rows as $r) {
            $data[] = Api::instansiPayload($r);
        }
        Api::ok($data, 'Daftar instansi aktif.');
    }

    /** POST /login.php — login email + password + instansi → token Bearer. */
    public function login(): void
    {
        if (Api::method() !== 'POST') {
            Api::fail('Gunakan method POST.', [], 405);
        }
        $in = Api::input();
        $email = strtolower(trim((string) ($in['email'] ?? '')));
        $password = (string) ($in['password'] ?? '');
        $kode = trim((string) ($in['instansi_code'] ?? ($in['instansi_kode'] ?? ($in['kode_instansi'] ?? ''))));
        $instansiId = (int) ($in['instansi_id'] ?? 0);

        $errors = [];
        if ($email === '') {
            $errors['email'] = 'Email wajib diisi.';
        }
        if ($password === '') {
            $errors['password'] = 'Password wajib diisi.';
        }
        if ($kode === '' && $instansiId <= 0) {
            $errors['instansi'] = 'Pilih instansi/subsistem (instansi_code atau instansi_id).';
        }
        if ($errors) {
            Api::fail('Data login belum lengkap.', $errors, 422);
        }

        $instansi = null;
        if ($instansiId > 0) {
            $instansi = Instansi::find($instansiId);
        } else {
            $instansi = Instansi::findByKode($kode);
        }
        if (!$instansi || (int) $instansi['aktif'] !== 1) {
            Api::fail('Instansi/subsistem tidak ditemukan atau tidak aktif.', ['instansi' => 'Instansi tidak valid.'], 404);
        }

        $user = Auth::attempt($email, $password, (int) $instansi['id']);
        if ($user === null) {
            // Cek apakah kredensial benar tapi instansi tidak diizinkan, untuk pesan yang lebih jelas
            $db = Database::instance();
            $row = $db->first(
                'SELECT u.id, u.aktif, u.password, r.kode AS role FROM users u INNER JOIN roles r ON r.id = u.role_id WHERE u.email = ?',
                [$email]
            );
            if ($row && (int) $row['aktif'] === 1 && password_verify($password, (string) $row['password'])) {
                if (!Instansi::allowedFor(['id' => (int) $row['id'], 'role' => (string) $row['role']], (int) $instansi['id'])) {
                    Api::fail('Akun Anda tidak memiliki akses ke instansi/subsistem ini.', ['instansi' => 'Tidak berhak pada instansi ini.'], 403);
                }
            }
            Api::fail('Email atau password salah.', ['email' => 'Kredensial tidak valid.'], 401);
        }

        $nama = trim((string) ($in['device_name'] ?? ($in['device'] ?? ($_SERVER['HTTP_USER_AGENT'] ?? 'Android'))));
        $token = Api::createToken($user, (int) $instansi['id'], $nama !== '' ? $nama : 'Android');
        Audit::log('api.login', 'api_tokens', (string) $token['id'], ['instansi' => $instansi['kode']], [
            'id' => (int) $user['id'], 'instansi_id' => (int) $instansi['id'],
        ]);

        Api::ok([
            'token'      => $token['token'],
            'token_type' => 'Bearer',
            'expires_at' => $token['expires_at'],
            'user'       => Api::userPayload($user),
            'instansi'   => Api::instansiPayload($instansi),
            'instansi_list' => Api::instansiListPayload($user),
        ], 'Login berhasil.');
    }

    /** POST /logout.php — cabut token yang sedang dipakai. */
    public function logout(): void
    {
        $ctx = Api::authenticate();
        if (Api::method() !== 'POST') {
            Api::fail('Gunakan method POST.', [], 405);
        }
        Api::revokeToken((int) $ctx['token']['id']);
        Audit::log('api.logout', 'api_tokens', (string) $ctx['token']['id'], [], ['id' => (int) $ctx['user']['id'], 'instansi_id' => $ctx['instansi']['id'] ?? null]);
        Api::ok(null, 'Logout berhasil.');
    }

    /** GET /me.php — profil user + instansi yang bisa diakses. */
    public function me(): void
    {
        $ctx = Api::authenticate();
        $user = $ctx['user'];
        Api::ok([
            'user'          => Api::userPayload($user),
            'instansi'      => $ctx['instansi'] ? Api::instansiPayload($ctx['instansi']) : null,
            'instansi_list' => Api::instansiListPayload($user),
            'token'         => [
                'nama'       => (string) $ctx['token']['nama'],
                'expires_at' => $ctx['token']['expires_at'],
                'last_used_at' => $ctx['token']['last_used_at'],
            ],
            'permissions'   => self::permissionsFor((string) $user['role']),
        ], 'Profil pengguna.');
    }

    /** GET /jenis_kegiatan.php — master jenis kegiatan aktif. */
    public function jenisKegiatan(): void
    {
        Api::authenticate();
        $rows = Options::jenisKegiatan(true);
        $data = array_map(static function (array $r): array {
            return ['id' => (int) $r['id'], 'nama' => (string) $r['nama']];
        }, $rows);
        Api::ok($data, 'Daftar jenis kegiatan.');
    }

    /** GET /form_options.php — semua opsi dropdown form (per grup). */
    public function formOptions(): void
    {
        Api::authenticate();
        $groups = Options::allGroups();
        $data = [];
        foreach ($groups as $grup => $items) {
            $data[$grup] = array_map(static function (array $r): array {
                return ['id' => (int) $r['id'], 'nama' => (string) $r['nama']];
            }, $items);
        }
        // pastikan semua grup tampil walau kosong
        $out = [];
        foreach (Options::GROUP_LABELS as $g => $label) {
            $out[] = ['grup' => $g, 'label' => $label, 'options' => $data[$g] ?? []];
        }
        Api::ok($out, 'Opsi dropdown form.');
    }

    /* ------------------------------------------------------------------ */
    /* Pelanggan                                                          */
    /* ------------------------------------------------------------------ */

    /** GET/POST/PUT/PATCH/DELETE /pelanggan.php */
    public function pelanggan(): void
    {
        $ctx = Api::authenticate();
        $method = Api::method();
        switch ($method) {
            case 'GET':
                Api::requirePermission('pelanggan.view');
                $this->pelangganList();
                return;
            case 'POST':
                Api::requirePermission('pelanggan.create');
                $this->pelangganCreate();
                return;
            case 'PUT':
            case 'PATCH':
                Api::requirePermission('pelanggan.update');
                $this->pelangganUpdate();
                return;
            case 'DELETE':
                Api::requirePermission('pelanggan.delete');
                $this->pelangganDelete();
                return;
            default:
                Api::fail('Method tidak didukung.', [], 405);
        }
    }

    private function pelangganList(): void
    {
        $instansi = Api::instansi();
        $q = trim((string) Api::param('q', ''));
        $page = max(1, (int) Api::param('page', 1));
        $perPage = (int) Api::param('per_page', 25);
        $perPage = max(1, min(200, $perPage));

        $db = Database::instance();
        $t = Pelanggan::table($instansi);

        // Mode sinkronisasi: ?since=YYYY-MM-DD HH:MM:SS → hanya yang berubah sejak waktu tsb (termasuk soft delete)
        $since = trim((string) Api::param('since', ''));
        $includeDeleted = in_array((string) Api::param('include_deleted', ''), ['1', 'true', 'yes'], true);

        $where = [];
        $params = [];
        if ($since !== '') {
            $ts = strtotime($since);
            if ($ts === false) {
                Api::fail('Format parameter since tidak valid (gunakan YYYY-MM-DD HH:MM:SS).', ['since' => 'Format tanggal salah.'], 422);
            }
            $sinceSql = date('Y-m-d H:i:s', $ts);
            $where[] = '(updated_at >= ? OR created_at >= ? OR deleted_at >= ?)';
            array_push($params, $sinceSql, $sinceSql, $sinceSql);
        } elseif (!$includeDeleted) {
            $where[] = 'deleted_at IS NULL';
        }
        if ($q !== '') {
            $like = '%' . $q . '%';
            $where[] = '(id_pelanggan LIKE ? OR nama LIKE ? OR alamat LIKE ? OR nomor_meter LIKE ? OR nomor_modem LIKE ? OR gsm LIKE ?)';
            array_push($params, $like, $like, $like, $like, $like, $like);
        }
        $whereSql = $where ? implode(' AND ', $where) : '1=1';

        $total = (int) $db->value("SELECT COUNT(*) FROM `$t` WHERE $whereSql", $params, 0);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $pages);
        $offset = ($page - 1) * $perPage;

        // Default: terbaru dulu (created_at DESC). Mode sinkronisasi (since):
        // urut updated_at ASC agar klien dapat menarik perubahan secara bertahap.
        $orderCol = $since !== '' ? 'updated_at' : 'created_at';
        $orderDir = $since !== '' ? 'ASC' : 'DESC';
        $rows = $db->query(
            "SELECT * FROM `$t` WHERE $whereSql ORDER BY `$orderCol` $orderDir, id $orderDir LIMIT " . (int) $perPage . ' OFFSET ' . (int) $offset,
            $params
        );
        $rows = array_map([Api::class, 'decoratePelanggan'], $rows);

        Api::ok([
            'items'    => $rows,
            'total'    => $total,
            'page'     => $page,
            'pages'    => $pages,
            'per_page' => $perPage,
            'instansi' => Api::instansiPayload($instansi),
            'server_time' => now(),
        ], 'Daftar pelanggan.');
    }

    private function pelangganCreate(): void
    {
        $instansi = Api::instansi();
        $in = Api::input();
        $data = self::normalizePelangganInput($in);
        $errors = Pelanggan::validate($instansi, $data);
        if ($errors) {
            Api::fail('Validasi gagal.', $errors, 422);
        }
        $id = Pelanggan::create($instansi, $data);
        $row = Pelanggan::find($instansi, $id);
        Api::ok(Api::decoratePelanggan($row ?: ['id' => $id]), 'Pelanggan ditambahkan.', 201);
    }

    private function pelangganUpdate(): void
    {
        $instansi = Api::instansi();
        $in = Api::input();
        $id = (int) ($in['id'] ?? Api::param('id', 0));
        if ($id <= 0) {
            Api::fail('Parameter id wajib diisi.', ['id' => 'Wajib diisi.'], 422);
        }
        $existing = Pelanggan::find($instansi, $id);
        if (!$existing) {
            Api::fail('Pelanggan tidak ditemukan.', [], 404);
        }
        // Gabungkan: kolom yang tidak dikirim memakai nilai lama (update parsial)
        $merged = array_merge($existing, self::normalizePelangganInput($in));
        $errors = Pelanggan::validate($instansi, $merged, $id);
        if ($errors) {
            Api::fail('Validasi gagal.', $errors, 422);
        }
        Pelanggan::update($instansi, $id, $merged);
        $row = Pelanggan::find($instansi, $id);
        Api::ok(Api::decoratePelanggan($row ?: []), 'Pelanggan diperbarui.');
    }

    private function pelangganDelete(): void
    {
        $instansi = Api::instansi();
        $in = Api::input();
        $id = (int) ($in['id'] ?? Api::param('id', 0));
        if ($id <= 0) {
            Api::fail('Parameter id wajib diisi.', ['id' => 'Wajib diisi.'], 422);
        }
        $ok = Pelanggan::delete($instansi, $id);
        if (!$ok) {
            Api::fail('Pelanggan tidak ditemukan.', [], 404);
        }
        Api::ok(['id' => $id], 'Pelanggan dihapus.');
    }

    /** GET /pelanggan_detail.php?id_pelanggan=... (atau id=) */
    public function pelangganDetail(): void
    {
        Api::authenticate();
        Api::requirePermission('pelanggan.view');
        $instansi = Api::instansi();
        $idPel = trim((string) Api::param('id_pelanggan', ''));
        $id = (int) Api::param('id', 0);

        $row = null;
        if ($idPel !== '') {
            $row = Pelanggan::findByPelangganId($instansi, $idPel);
        } elseif ($id > 0) {
            $row = Pelanggan::find($instansi, $id);
        } else {
            Api::fail('Sertakan id_pelanggan atau id.', ['id_pelanggan' => 'Wajib diisi salah satu.'], 422);
        }
        if (!$row) {
            Api::fail('Pelanggan tidak ditemukan di instansi ini.', [], 404);
        }
        Api::ok(Api::decoratePelanggan($row), 'Detail pelanggan.');
    }

    /* ------------------------------------------------------------------ */
    /* Kegiatan                                                           */
    /* ------------------------------------------------------------------ */

    /** GET/POST/PUT/PATCH/DELETE /kegiatan.php */
    public function kegiatan(): void
    {
        Api::authenticate();
        $method = Api::method();
        switch ($method) {
            case 'GET':
                Api::requirePermission('kegiatan.view');
                $this->kegiatanList();
                return;
            case 'POST':
                Api::requirePermission('kegiatan.create');
                $this->kegiatanCreate();
                return;
            case 'PUT':
            case 'PATCH':
                Api::requirePermission('kegiatan.update');
                $this->kegiatanUpdate();
                return;
            case 'DELETE':
                Api::requirePermission('kegiatan.delete');
                $this->kegiatanDelete();
                return;
            default:
                Api::fail('Method tidak didukung.', [], 405);
        }
    }

    private function kegiatanList(): void
    {
        $instansi = Api::instansi();
        $filters = [
            'q'       => trim((string) Api::param('q', '')),
            'jenis'   => (int) Api::param('jenis', 0),
            'dari'    => trim((string) Api::param('dari', '')),
            'sampai'  => trim((string) Api::param('sampai', '')),
            'petugas' => trim((string) Api::param('petugas', '')),
        ];
        $idPel = trim((string) Api::param('id_pelanggan', ''));
        if ($idPel !== '') {
            $filters['q'] = $filters['q'] !== '' ? $filters['q'] : $idPel;
        }
        $page = max(1, (int) Api::param('page', 1));
        $perPage = max(1, min(100, (int) Api::param('per_page', 25)));

        $result = Kegiatan::paginate($instansi, $filters, $page, $perPage);
        $items = array_map(static function (array $row): array {
            $row['foto'] = self::fotoMap($row) ?: new stdClass();
            return $row;
        }, $result['rows']);

        Api::ok([
            'items'    => $items,
            'total'    => (int) $result['total'],
            'page'     => (int) $result['page'],
            'pages'    => (int) $result['pages'],
            'per_page' => (int) $result['per_page'],
            'filters'  => $filters,
            'instansi' => Api::instansiPayload($instansi),
        ], 'Daftar kegiatan.');
    }

    private function kegiatanCreate(): void
    {
        $instansi = Api::instansi();
        $in = Api::input();
        $data = self::normalizeKegiatanInput($in);
        $files = $_FILES ?: [];
        $result = Kegiatan::create($instansi, $data, $files, Api::actor($instansi));
        if ($result['errors']) {
            Api::fail('Validasi gagal.', $result['errors'], 422);
        }
        $row = Kegiatan::withPelanggan($instansi, (int) $result['id']);
        Api::ok($row ? Api::decorateKegiatan($row) : ['id' => $result['id']], 'Kegiatan dibuat.', 201);
    }

    private function kegiatanUpdate(): void
    {
        $instansi = Api::instansi();
        $in = Api::input();
        $id = (int) ($in['id'] ?? Api::param('id', 0));
        if ($id <= 0) {
            Api::fail('Parameter id wajib diisi.', ['id' => 'Wajib diisi.'], 422);
        }
        $existing = Kegiatan::find($instansi, $id);
        if (!$existing) {
            Api::fail('Kegiatan tidak ditemukan.', [], 404);
        }
        // Gabungkan input yang dikirim dengan data lama agar update parsial tetap aman
        $data = array_merge($existing, self::normalizeKegiatanInput($in));
        $data['hapus_foto'] = Api::normalizeHapusFoto($in['hapus_foto'] ?? []);
        $result = Kegiatan::update($instansi, $id, $data, $_FILES ?: [], Api::actor($instansi));
        if ($result['errors']) {
            $code = isset($result['errors']['_global']) ? 404 : 422;
            Api::fail($code === 404 ? $result['errors']['_global'] : 'Validasi gagal.', $result['errors'], $code);
        }
        $row = Kegiatan::withPelanggan($instansi, $id);
        Api::ok($row ? Api::decorateKegiatan($row) : ['id' => $id], 'Kegiatan diperbarui.');
    }

    private function kegiatanDelete(): void
    {
        $instansi = Api::instansi();
        $in = Api::input();
        $id = (int) ($in['id'] ?? Api::param('id', 0));
        if ($id <= 0) {
            Api::fail('Parameter id wajib diisi.', ['id' => 'Wajib diisi.'], 422);
        }
        if (!Kegiatan::delete($instansi, $id, Api::actor($instansi))) {
            Api::fail('Kegiatan tidak ditemukan.', [], 404);
        }
        Api::ok(['id' => $id], 'Kegiatan dihapus.');
    }

    /** GET /kegiatan_detail.php?id=... */
    public function kegiatanDetail(): void
    {
        Api::authenticate();
        Api::requirePermission('kegiatan.view');
        $instansi = Api::instansi();
        $id = (int) Api::param('id', 0);
        if ($id <= 0) {
            Api::fail('Parameter id wajib diisi.', ['id' => 'Wajib diisi.'], 422);
        }
        $row = Kegiatan::withPelanggan($instansi, $id);
        if (!$row) {
            Api::fail('Kegiatan tidak ditemukan.', [], 404);
        }
        if (!empty($row['pelanggan']) && is_array($row['pelanggan'])) {
            $row['pelanggan'] = Api::decoratePelanggan($row['pelanggan']);
        }
        Api::ok(Api::decorateKegiatan($row), 'Detail kegiatan.');
    }

    /** POST /upload_foto.php — multipart: kegiatan_id, kolom, file (atau data URL base64). */
    public function uploadFoto(): void
    {
        Api::authenticate();
        Api::requirePermission('kegiatan.upload_foto');
        if (Api::method() !== 'POST') {
            Api::fail('Gunakan method POST.', [], 405);
        }
        $instansi = Api::instansi();
        $in = Api::input();
        $kegiatanId = (int) ($in['kegiatan_id'] ?? ($_POST['kegiatan_id'] ?? Api::param('kegiatan_id', 0)));
        $kolom = trim((string) ($in['kolom'] ?? ($_POST['kolom'] ?? Api::param('kolom', ''))));

        $errors = [];
        if ($kegiatanId <= 0) {
            $errors['kegiatan_id'] = 'kegiatan_id wajib diisi.';
        }
        if ($kolom === '' || !isset(Upload::FOTO_FIELDS[$kolom])) {
            $errors['kolom'] = 'kolom tidak valid. Pilihan: ' . implode(', ', array_keys(Upload::FOTO_FIELDS)) . '.';
        }
        if ($errors) {
            Api::fail('Validasi gagal.', $errors, 422);
        }
        $keg = Kegiatan::find($instansi, $kegiatanId);
        if (!$keg) {
            Api::fail('Kegiatan tidak ditemukan.', [], 404);
        }

        // Sumber file: multipart upload field `file` / `foto`, atau base64 di JSON
        $file = $_FILES['file'] ?? ($_FILES['foto'] ?? null);
        $validated = null;
        if ($file !== null) {
            $v = Upload::validateUploadedFile($file);
            if ($v !== null && isset($v['error'])) {
                Api::fail('File tidak valid.', ['file' => $v['error']], 422);
            }
            $validated = $v;
        } elseif (!empty($in['file_base64']) || !empty($in['foto_base64'])) {
            $validated = self::decodeBase64File((string) ($in['file_base64'] ?? $in['foto_base64']));
            if ($validated === null || isset($validated['error'])) {
                Api::fail('File base64 tidak valid.', ['file' => $validated['error'] ?? 'Gagal membaca file.'], 422);
            }
        }
        if ($validated === null) {
            Api::fail('File foto wajib dikirim (field multipart `file` atau JSON `file_base64`).', ['file' => 'Wajib diisi.'], 422);
        }

        // Simpan dengan format path & nama file lama
        $waktu = now();
        $idPel = (string) ($keg['id_pelanggan'] ?? 'tanpa_id');
        $rel = Upload::store($instansi, $idPel, $waktu, $validated);
        $old = $keg[$kolom] ?? null;
        Database::instance()->update(
            Kegiatan::table($instansi),
            [$kolom => $rel, 'updated_at' => $waktu],
            'id = ? AND instansi_id = ?',
            [$kegiatanId, (int) $instansi['id']]
        );
        if (!empty($old) && strcasecmp((string) $old, 'null') !== 0) {
            Upload::delete((string) $old);
        }
        Audit::log('kegiatan.upload_foto', Kegiatan::table($instansi), (string) $kegiatanId, ['kolom' => $kolom, 'path' => $rel], Api::actor($instansi));

        Api::ok([
            'kegiatan_id' => $kegiatanId,
            'kolom'       => $kolom,
            'path'        => $rel,
            'url'         => Api::url('foto.php?id=' . $kegiatanId . '&kolom=' . $kolom),
        ], 'Foto diunggah.');
    }

    /** GET /foto.php?id=...&kolom=... — layani foto kegiatan berizin (Bearer atau access_token). */
    public function foto(): void
    {
        Api::authenticate();
        Api::requirePermission('kegiatan.view');
        $instansi = Api::instansi();
        $id = (int) Api::param('id', 0);
        $kolom = trim((string) Api::param('kolom', ''));
        if ($id <= 0 || !isset(Upload::FOTO_FIELDS[$kolom])) {
            Api::fail('Parameter id/kolom tidak valid.', [], 422);
        }
        $keg = Kegiatan::find($instansi, $id);
        if (!$keg || empty($keg[$kolom])) {
            Api::fail('Foto tidak ditemukan.', [], 404);
        }
        $abs = Upload::absolutePath($keg[$kolom]);
        if (!$abs) {
            Api::fail('Berkas foto tidak ditemukan di penyimpanan.', [], 404);
        }
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        $mime = function_exists('mime_content_type') ? (mime_content_type($abs) ?: 'image/jpeg') : 'image/jpeg';
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($abs));
        header('Cache-Control: private, max-age=3600');
        readfile($abs);
        exit;
    }

    /* ------------------------------------------------------------------ */
    /* Dashboard, export, import                                          */
    /* ------------------------------------------------------------------ */

    /** GET /dashboard.php — ringkasan statistik instansi. */
    public function dashboard(): void
    {
        Api::authenticate();
        Api::requirePermission('dashboard.view');
        $instansi = Api::instansi();
        $db = Database::instance();
        $tPel = Instansi::pelangganTable($instansi);
        $tKeg = Instansi::kegiatanTable($instansi);

        $nPel = (int) $db->value("SELECT COUNT(*) FROM `$tPel` WHERE deleted_at IS NULL", [], 0);
        $stats = Kegiatan::stats($instansi);

        $terbaru = $db->query(
            "SELECT id, id_pelanggan, nama, kegiatan_jenis, petugas, created_at
             FROM `$tKeg` WHERE deleted_at IS NULL ORDER BY created_at DESC, id DESC LIMIT 10"
        );

        Api::ok([
            'instansi' => Api::instansiPayload($instansi),
            'pelanggan' => ['total' => $nPel],
            'kegiatan' => [
                'total'       => (int) $stats['total'],
                'bulan_ini'   => (int) $stats['bulan_ini'],
                'hari_ini'    => (int) $stats['hari_ini'],
                'per_jenis'   => array_map(static function (array $r): array {
                    return ['jenis' => (string) $r['jenis'], 'total' => (int) $r['total']];
                }, $stats['per_jenis']),
            ],
            'terbaru' => $terbaru,
        ], 'Ringkasan dashboard.');
    }

    /** GET /export_pelanggan.php — unduh CSV pelanggan (19 kolom). */
    public function exportPelanggan(): void
    {
        Api::authenticate();
        Api::requirePermission('pelanggan.export');
        $instansi = Api::instansi();
        $q = trim((string) Api::param('q', ''));
        // catat audit
        $db = Database::instance();
        $t = Pelanggan::table($instansi);
        $n = (int) $db->value("SELECT COUNT(*) FROM `$t` WHERE deleted_at IS NULL", [], 0);
        Audit::log('pelanggan.export', $t, null, ['rows' => $n, 'q' => $q, 'via' => 'api'], Api::actor($instansi));
        ExportCsv::stream(ExportCsv::pelangganFilename($instansi), ExportCsv::PELANGGAN_HEADERS, ExportCsv::pelangganRows($instansi, $q));
        exit;
    }

    /** GET /export_kegiatan.php?dari=&sampai= — unduh CSV kegiatan (64 kolom). */
    public function exportKegiatan(): void
    {
        Api::authenticate();
        Api::requirePermission('kegiatan.export');
        $instansi = Api::instansi();
        $filters = [
            'dari'    => trim((string) Api::param('dari', '')),
            'sampai'  => trim((string) Api::param('sampai', '')),
            'q'       => trim((string) Api::param('q', '')),
            'petugas' => trim((string) Api::param('petugas', '')),
            'jenis'   => (int) Api::param('jenis', 0),
        ];
        Audit::log('kegiatan.export', Instansi::kegiatanTable($instansi), null, [
            'dari' => $filters['dari'], 'sampai' => $filters['sampai'], 'via' => 'api',
        ], Api::actor($instansi));
        $filename = ExportCsv::kegiatanFilename($instansi, $filters['dari'], $filters['sampai']);
        ExportCsv::stream($filename, ExportCsv::KEGIATAN_HEADERS, ExportCsv::kegiatanRows($instansi, $filters));
        exit;
    }

    /** POST /import_pelanggan.php — multipart file CSV → upsert pelanggan. */
    public function importPelanggan(): void
    {
        Api::authenticate();
        Api::requirePermission('pelanggan.import');
        if (Api::method() !== 'POST') {
            Api::fail('Gunakan method POST.', [], 405);
        }
        $instansi = Api::instansi();
        $file = $_FILES['file'] ?? null;
        if ($file === null || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            Api::fail('File CSV wajib dikirim di field multipart `file`.', ['file' => 'Wajib diisi.'], 422);
        }
        if ($file['error'] !== UPLOAD_ERR_OK) {
            Api::fail('File gagal diunggah (kode ' . (int) $file['error'] . ').', ['file' => 'Upload gagal.'], 400);
        }
        if ((int) $file['size'] <= 0 || (int) $file['size'] > ImportCsv::MAX_FILE_SIZE) {
            Api::fail('Ukuran file maksimal ' . (int) (ImportCsv::MAX_FILE_SIZE / 1048576) . ' MB.', ['file' => 'Ukuran tidak valid.'], 422);
        }
        if (!is_uploaded_file($file['tmp_name'])) {
            Api::fail('File upload tidak valid.', ['file' => 'Tidak valid.'], 400);
        }
        $ext = strtolower((string) pathinfo((string) $file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['csv', 'txt'], true)) {
            Api::fail('File harus berekstensi .csv.', ['file' => 'Ekstensi salah.'], 422);
        }
        try {
            $result = ImportCsv::import($instansi, $file['tmp_name'], (string) $file['name'], Api::actor($instansi));
        } catch (Throwable $e) {
            Api::fail('Import gagal: ' . $e->getMessage(), [], 422);
        }
        Api::ok($result, 'Import selesai.');
    }

    /* ------------------------------------------------------------------ */
    /* Helper internal                                                    */
    /* ------------------------------------------------------------------ */

    private static function permissionsFor(string $role): array
    {
        $out = [];
        foreach ([
            'pelanggan.view', 'pelanggan.create', 'pelanggan.update', 'pelanggan.delete',
            'pelanggan.import', 'pelanggan.export',
            'kegiatan.view', 'kegiatan.create', 'kegiatan.update', 'kegiatan.delete',
            'kegiatan.export', 'kegiatan.upload_foto',
        ] as $perm) {
            if (Acl::can($role, $perm)) {
                $out[] = $perm;
            }
        }
        return $out;
    }

    private static function fotoMap(array $row): array
    {
        $map = [];
        foreach (Upload::FOTO_FIELDS as $col => $label) {
            $rel = trim((string) ($row[$col] ?? ''));
            if ($rel !== '' && strcasecmp($rel, 'null') !== 0) {
                $map[$col] = $rel;
            }
        }
        return $map;
    }

    /**
     * Normalisasi input pelanggan: dukung `tarif`+`daya` terpisah, `no_*` alias, dan nested `data`.
     */
    private static function normalizePelangganInput(array $in): array
    {
        if (isset($in['data']) && is_array($in['data'])) {
            $in = array_merge($in, $in['data']);
        }
        $map = [
            'id_pelanggan' => 'id_pelanggan',
            'nama'         => 'nama',
            'alamat'       => 'alamat',
            'nomor_meter'  => 'nomor_meter',
            'merk_meter'   => 'merk_meter',
            'type_meter'   => 'type_meter',
            'tipe_meter'   => 'type_meter',
            'gsm'          => 'gsm',
            'provider'     => 'provider',
            'nomor_modem'  => 'nomor_modem',
            'merk_modem'   => 'merk_modem',
            'type_modem'   => 'type_modem',
            'tipe_modem'   => 'type_modem',
            'tarif_daya'   => 'tarif_daya',
            'berkas'       => 'berkas',
            'data_box'     => 'berkas',
            'nomor_box'    => 'nomor_box',
            'nomor_urut'   => 'nomor_urut',
            'kode_box'     => 'kode_box',
            'nomor_map'    => 'nomor_map',
        ];
        $out = [];
        foreach ($map as $src => $dst) {
            if (array_key_exists($src, $in)) {
                $v = trim((string) $in[$src]);
                $out[$dst] = $v === '' ? null : $v;
            }
        }
        // tarif + daya terpisah → tarif_daya
        if ((array_key_exists('tarif', $in) || array_key_exists('daya', $in)) && !array_key_exists('tarif_daya', $out)) {
            $td = Pelanggan::joinTarifDaya($in['tarif'] ?? null, $in['daya'] ?? null);
            if ($td !== null) {
                $out['tarif_daya'] = $td;
            }
        }
        return $out;
    }

    /**
     * Normalisasi input kegiatan: dukung nested `data`, `hapus_foto`, alias `lokasi` → koordinat.
     */
    private static function normalizeKegiatanInput(array $in): array
    {
        if (isset($in['data']) && is_array($in['data'])) {
            $in = array_merge($in, $in['data']);
        }
        // alias umum dari aplikasi mobile
        $aliases = [
            'lokasi'        => 'koordinat',
            'gps'           => 'koordinat',
            'tarif_daya'    => null,
            'nomor_gsm_baru' => 'gsm_baru',
            'no_modem_baru' => 'nomor_modem_baru',
            'merk_modem'    => null,
        ];
        foreach ($aliases as $src => $dst) {
            if ($dst !== null && array_key_exists($src, $in) && !array_key_exists($dst, $in)) {
                $in[$dst] = $in[$src];
            }
        }
        $out = [];
        foreach (Kegiatan::TEXT_FIELDS as $f) {
            if (array_key_exists($f, $in)) {
                $v = $in[$f];
                if (is_array($v) || is_object($v)) {
                    $v = '';
                }
                $out[$f] = trim((string) $v);
            }
        }
        if (array_key_exists('id_pelanggan', $in)) {
            $out['id_pelanggan'] = trim((string) $in['id_pelanggan']);
        }
        if (array_key_exists('petugas', $in)) {
            $out['petugas'] = trim((string) $in['petugas']);
        }
        if (array_key_exists('hapus_foto', $in)) {
            $out['hapus_foto'] = Api::normalizeHapusFoto($in['hapus_foto']);
        }
        return $out;
    }

    /**
     * Decode file base64 (JSON) → struktur seperti hasil Upload::validateUploadedFile.
     * @return array{tmp_name?:string,ext?:string,name?:string,error?:string}|null
     */
    private static function decodeBase64File(string $b64): ?array
    {
        $b64 = trim($b64);
        if ($b64 === '') {
            return ['error' => 'Data base64 kosong.'];
        }
        if (preg_match('/^data:image\/([a-zA-Z0-9.+-]+);base64,(.*)$/s', $b64, $m)) {
            $b64 = $m[2];
        }
        $bin = base64_decode(preg_replace('/\s+/', '', $b64) ?? '', true);
        if ($bin === false || $bin === '') {
            return ['error' => 'Base64 tidak valid.'];
        }
        $max = (int) config('upload.max_size', 5 * 1024 * 1024);
        if (strlen($bin) > $max) {
            return ['error' => 'Ukuran file terlalu besar (maks ' . round($max / 1048576, 1) . ' MB).'];
        }
        $tmp = tempnam(sys_get_temp_dir(), 'lisna_api_');
        if ($tmp === false) {
            return ['error' => 'Gagal membuat file sementara.'];
        }
        file_put_contents($tmp, $bin);
        $info = @getimagesize($tmp);
        $map = [IMAGETYPE_JPEG => 'jpeg', IMAGETYPE_PNG => 'png'];
        if ($info === false || !isset($map[$info[2]])) {
            @unlink($tmp);
            return ['error' => 'Format gambar harus JPEG atau PNG.'];
        }
        return ['tmp_name' => $tmp, 'ext' => $map[$info[2]], 'name' => 'upload.' . $map[$info[2]]];
    }
}
