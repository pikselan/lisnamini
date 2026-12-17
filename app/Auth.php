<?php
/**
 * Autentikasi & session (web) + user management dasar.
 *
 * Aturan login web:
 *  - user memasukkan email + password + memilih subsistem/instansi (dropdown)
 *  - user harus memiliki hak akses ke instansi tersebut (tabel user_instansi);
 *    superadmin boleh memilih semua instansi aktif
 */
class Auth
{
    public const SESSION_KEY = 'lisna_user';

    /**
     * Mulai session web dengan atribut cookie aman.
     */
    public static function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $cfg = config('session');
        $life = max(300, (int) ($cfg['lifetime'] ?? (90 * 24 * 3600)));
        $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
        session_name($cfg['name'] ?? 'lisna_session');
        // Sinkronkan umur cookie browser dengan retensi session server-side.
        ini_set('session.gc_maxlifetime', (string) $life);
        session_set_cookie_params([
            'lifetime' => $life,
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure'   => $secure,
        ]);
        ini_set('session.use_strict_mode', '1');
        session_start();

        // Idle timeout: sesi berakhir setelah 90 hari tidak aktif.
        if (isset($_SESSION['_last_activity']) && (time() - (int) $_SESSION['_last_activity']) > $life) {
            self::logout();
            session_start();
            flash('warning', 'Sesi berakhir karena tidak ada aktivitas selama 3 bulan. Silakan masuk kembali.');
        }

        // Perpanjang cookie secara rolling: saat pengguna aktif, masa berlaku
        // cookie selalu 90 hari dari request terakhir (bukan hanya dari login awal).
        if (ini_get('session.use_cookies')) {
            setcookie(session_name(), session_id(), [
                'expires' => time() + $life,
                'path' => '/',
                'secure' => $secure,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
        $_SESSION['_last_activity'] = time();
    }

    /**
     * Coba login. Mengembalikan array user (dengan role, instansi terpilih) atau null.
     * $instansiId = instansi yang dipilih pada dropdown login.
     */
    public static function attempt(string $email, string $password, int $instansiId): ?array
    {
        $db = Database::instance();
        $row = $db->first(
            'SELECT u.*, r.kode AS role FROM users u INNER JOIN roles r ON r.id = u.role_id WHERE u.email = ?',
            [strtolower(trim($email))]
        );
        if (!$row || (int) $row['aktif'] !== 1) {
            return null;
        }
        if (!password_verify($password, $row['password'])) {
            return null;
        }

        $user = self::normalize($row);

        // Validasi hak akses instansi terpilih
        $instansi = Instansi::find($instansiId);
        if (!$instansi || (int) $instansi['aktif'] !== 1 || !Instansi::allowedFor($user, $instansiId)) {
            return null;
        }

        // Rehash bila algoritma berubah
        if (password_needs_rehash($row['password'], PASSWORD_BCRYPT)) {
            $db->update('users', ['password' => password_hash($password, PASSWORD_BCRYPT)], 'id = ?', [$row['id']]);
        }
        $db->update('users', ['last_login_at' => now()], 'id = ?', [$row['id']]);

        $user['instansi_id'] = (int) $instansi['id'];
        $user['instansi'] = $instansi;

        // Daftar instansi yang boleh diakses (untuk switcher)
        $user['instansi_list'] = Instansi::forUser($user['id'], $user['role'], true);

        return $user;
    }

    public static function login(array $user): void
    {
        session_regenerate_id(true);
        $_SESSION[self::SESSION_KEY] = [
            'id'            => (int) $user['id'],
            'name'          => $user['name'],
            'email'         => $user['email'],
            'role'          => $user['role'],
            'role_label'    => Acl::label($user['role']),
            'instansi_id'   => (int) $user['instansi_id'],
            'instansi'      => $user['instansi'],
            'instansi_list' => $user['instansi_list'] ?? [],
        ];
        $_SESSION['_last_activity'] = time();
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }

    public static function user(): ?array
    {
        return $_SESSION[self::SESSION_KEY] ?? null;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function id(): int
    {
        return (int) (self::user()['id'] ?? 0);
    }

    public static function role(): ?string
    {
        return self::user()['role'] ?? null;
    }

    public static function instansiId(): int
    {
        return (int) (self::user()['instansi_id'] ?? 0);
    }

    /**
     * Data instansi aktif pada session (lengkap dengan prefix_tabel).
     */
    public static function instansi(): ?array
    {
        $list = self::user()['instansi_list'] ?? [];
        $activeId = self::instansiId();
        foreach ($list as $inst) {
            if ((int) $inst['id'] === $activeId) {
                return $inst;
            }
        }
        // fallback ambil dari DB (mis. setelah instansi diperbarui)
        $inst = Instansi::find($activeId);
        if ($inst) {
            self::setInstansi($inst);
        }
        return $inst;
    }

    /**
     * Ganti instansi aktif di session (switcher / setelah login ulang).
     */
    public static function setInstansi(array $instansi): bool
    {
        $user = self::user();
        if (!$user || !Instansi::allowedFor($user, (int) $instansi['id'])) {
            return false;
        }
        $_SESSION[self::SESSION_KEY]['instansi_id'] = (int) $instansi['id'];
        $_SESSION[self::SESSION_KEY]['instansi'] = $instansi;
        return true;
    }

    public static function can(string $permission): bool
    {
        return Acl::can(self::role(), $permission);
    }

    /**
     * Pastikan user sudah login, jika tidak redirect ke halaman login.
     */
    public static function requireLogin(): void
    {
        if (!self::check()) {
            $route = (string) ($_GET['r'] ?? 'dashboard');
            $params = $_GET;
            unset($params['r']);
            $_SESSION['_after_login'] = url($route, $params);
            redirect(url('login'));
        }
        // Validasi ulang: user masih aktif & masih punya akses instansi
        $db = Database::instance();
        $row = $db->first(
            'SELECT u.id, u.aktif, r.kode AS role FROM users u INNER JOIN roles r ON r.id = u.role_id WHERE u.id = ?',
            [self::id()]
        );
        if (!$row || (int) $row['aktif'] !== 1) {
            self::logout();
            session_start();
            flash('warning', 'Akun Anda tidak aktif. Hubungi administrator.');
            redirect(url('login'));
        }
        // Sinkronkan role dari DB (bisa berubah oleh admin)
        if ($row['role'] !== self::role()) {
            $_SESSION[self::SESSION_KEY]['role'] = $row['role'];
            $_SESSION[self::SESSION_KEY]['role_label'] = Acl::label($row['role']);
        }
    }

    /**
     * Pastikan user punya izin; jika tidak, 403.
     */
    public static function requirePermission(string $permission): void
    {
        self::requireLogin();
        if (!self::can($permission)) {
            http_response_code(403);
            render_error(403, 'Akses ditolak', 'Anda tidak memiliki izin untuk membuka halaman ini.');
            exit;
        }
    }

    private static function normalize(array $row): array
    {
        return [
            'id'       => (int) $row['id'],
            'name'     => $row['name'],
            'email'    => $row['email'],
            'role'     => $row['role'],
            'avatar'   => $row['avatar'] ?? null,
        ];
    }

    /* ------------------------------------------------------------------ */
    /* Manajemen user (dipakai web & API)                                  */
    /* ------------------------------------------------------------------ */

    public static function findUser(int $id): ?array
    {
        $row = Database::instance()->first(
            'SELECT u.*, r.kode AS role, r.nama AS role_nama FROM users u INNER JOIN roles r ON r.id = u.role_id WHERE u.id = ?',
            [$id]
        );
        if (!$row) {
            return null;
        }
        $row['instansi_ids'] = array_map('intval', array_column(
            Database::instance()->query('SELECT instansi_id FROM user_instansi WHERE user_id = ?', [$id]),
            'instansi_id'
        ));
        return $row;
    }

    public static function roleId(string $kode): int
    {
        $id = Database::instance()->value('SELECT id FROM roles WHERE kode = ?', [$kode]);
        if ($id === null) {
            throw new RuntimeException('Role tidak dikenal: ' . $kode);
        }
        return (int) $id;
    }

    /**
     * Buat user baru + set instansi.
     * @return array<string,string> errors (kosong jika sukses)
     */
    public static function createUser(array $data, array $actor): array
    {
        $db = Database::instance();
        $errors = [];

        $name = trim((string) ($data['name'] ?? ''));
        $email = strtolower(trim((string) ($data['email'] ?? '')));
        $password = (string) ($data['password'] ?? '');
        $role = (string) ($data['role'] ?? '');
        $instansiIds = array_values(array_unique(array_map('intval', (array) ($data['instansi_ids'] ?? []))));

        if ($name === '') {
            $errors['name'] = 'Nama wajib diisi.';
        }
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Email tidak valid.';
        } elseif ($db->first('SELECT id FROM users WHERE email = ?', [$email])) {
            $errors['email'] = 'Email sudah terdaftar.';
        }
        if (strlen($password) < 6) {
            $errors['password'] = 'Password minimal 6 karakter.';
        }
        if (!Acl::canManageRole($actor['role'], $role)) {
            $errors['role'] = 'Anda tidak berhak membuat user dengan role ini.';
        }
        if ($role !== 'superadmin') {
            if (!$instansiIds) {
                $errors['instansi_ids'] = 'Pilih minimal satu instansi.';
            } else {
                // non-superadmin hanya boleh menetapkan instansi yang boleh ia akses
                if ($actor['role'] !== 'superadmin') {
                    foreach ($instansiIds as $iid) {
                        if (!Instansi::allowedFor($actor, $iid)) {
                            $errors['instansi_ids'] = 'Instansi yang dipilih di luar hak akses Anda.';
                            break;
                        }
                    }
                }
                foreach ($instansiIds as $iid) {
                    if (!Instansi::find($iid)) {
                        $errors['instansi_ids'] = 'Instansi tidak ditemukan.';
                        break;
                    }
                }
            }
        }
        if ($errors) {
            return $errors;
        }

        $db->begin();
        try {
            $id = $db->insert('users', [
                'role_id'    => self::roleId($role),
                'name'       => $name,
                'email'      => $email,
                'password'   => password_hash($password, PASSWORD_BCRYPT),
                'aktif'      => isset($data['aktif']) ? (int) (bool) $data['aktif'] : 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            if ($role !== 'superadmin') {
                foreach ($instansiIds as $iid) {
                    $db->execute('INSERT IGNORE INTO user_instansi (user_id, instansi_id) VALUES (?, ?)', [$id, $iid]);
                }
            }
            $db->commit();
        } catch (Throwable $e) {
            $db->rollback();
            throw $e;
        }
        Audit::log('user.create', 'users', (string) $id, ['email' => $email, 'role' => $role], $actor);
        return [];
    }

    /**
     * Ubah user. Password kosong = tidak diubah.
     */
    public static function updateUser(int $id, array $data, array $actor): array
    {
        $db = Database::instance();
        $errors = [];
        $target = self::findUser($id);
        if (!$target) {
            return ['_global' => 'User tidak ditemukan.'];
        }
        if (!Acl::canManageRole($actor['role'], $target['role'])) {
            return ['_global' => 'Anda tidak berhak mengubah user dengan role ini.'];
        }

        $name = trim((string) ($data['name'] ?? ''));
        $email = strtolower(trim((string) ($data['email'] ?? '')));
        $password = (string) ($data['password'] ?? '');
        $role = (string) ($data['role'] ?? $target['role']);
        $instansiIds = array_values(array_unique(array_map('intval', (array) ($data['instansi_ids'] ?? []))));

        if ($name === '') {
            $errors['name'] = 'Nama wajib diisi.';
        }
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Email tidak valid.';
        } else {
            $dup = $db->first('SELECT id FROM users WHERE email = ? AND id <> ?', [$email, $id]);
            if ($dup) {
                $errors['email'] = 'Email sudah terdaftar.';
            }
        }
        if ($password !== '' && strlen($password) < 6) {
            $errors['password'] = 'Password minimal 6 karakter.';
        }
        if ($role !== $target['role'] && !Acl::canManageRole($actor['role'], $role)) {
            $errors['role'] = 'Anda tidak berhak menetapkan role ini.';
        }
        if ($actor['id'] === $id && $role !== $target['role']) {
            $errors['role'] = 'Anda tidak dapat mengubah role akun sendiri.';
        }
        if ($role !== 'superadmin') {
            if ($instansiIds) {
                foreach ($instansiIds as $iid) {
                    if (!Instansi::find($iid)) {
                        $errors['instansi_ids'] = 'Instansi tidak ditemukan.';
                        break;
                    }
                    if ($actor['role'] !== 'superadmin' && !Instansi::allowedFor($actor, $iid)) {
                        $errors['instansi_ids'] = 'Instansi di luar hak akses Anda.';
                        break;
                    }
                }
            } elseif ($target['role'] !== 'superadmin') {
                $errors['instansi_ids'] = 'Pilih minimal satu instansi.';
            }
        }
        if ($errors) {
            return $errors;
        }

        $update = [
            'role_id'    => self::roleId($role),
            'name'       => $name,
            'email'      => $email,
            'aktif'      => isset($data['aktif']) ? (int) (bool) $data['aktif'] : (int) $target['aktif'],
            'updated_at' => now(),
        ];
        if ($password !== '') {
            $update['password'] = password_hash($password, PASSWORD_BCRYPT);
        }
        // jangan sampai superadmin terakhir dinonaktifkan / diturunkan
        if ($target['role'] === 'superadmin' && ($role !== 'superadmin' || (int) $update['aktif'] !== 1)) {
            $n = (int) $db->value(
                "SELECT COUNT(*) FROM users u INNER JOIN roles r ON r.id = u.role_id WHERE r.kode = 'superadmin' AND u.aktif = 1 AND u.id <> ?",
                [$id],
                0
            );
            if ($n === 0) {
                return ['_global' => 'Harus ada minimal satu superadmin aktif.'];
            }
        }

        $db->begin();
        try {
            $db->update('users', $update, 'id = ?', [$id]);
            $db->execute('DELETE FROM user_instansi WHERE user_id = ?', [$id]);
            if ($role !== 'superadmin') {
                foreach ($instansiIds as $iid) {
                    $db->execute('INSERT IGNORE INTO user_instansi (user_id, instansi_id) VALUES (?, ?)', [$id, $iid]);
                }
            }
            $db->commit();
        } catch (Throwable $e) {
            $db->rollback();
            throw $e;
        }
        Audit::log('user.update', 'users', (string) $id, ['email' => $email, 'role' => $role], $actor);
        return [];
    }

    public static function deleteUser(int $id, array $actor): array
    {
        $db = Database::instance();
        $target = self::findUser($id);
        if (!$target) {
            return ['_global' => 'User tidak ditemukan.'];
        }
        if (!Acl::canManageRole($actor['role'], $target['role'])) {
            return ['_global' => 'Anda tidak berhak menghapus user dengan role ini.'];
        }
        if ((int) $actor['id'] === $id) {
            return ['_global' => 'Anda tidak dapat menghapus akun sendiri.'];
        }
        if ($target['role'] === 'superadmin') {
            $n = (int) $db->value(
                "SELECT COUNT(*) FROM users u INNER JOIN roles r ON r.id = u.role_id WHERE r.kode = 'superadmin' AND u.aktif = 1 AND u.id <> ?",
                [$id],
                0
            );
            if ($n === 0) {
                return ['_global' => 'Harus ada minimal satu superadmin aktif.'];
            }
        }
        $db->execute('DELETE FROM api_tokens WHERE user_id = ?', [$id]);
        $db->execute('DELETE FROM user_instansi WHERE user_id = ?', [$id]);
        $db->execute('DELETE FROM users WHERE id = ?', [$id]);
        Audit::log('user.delete', 'users', (string) $id, ['email' => $target['email']], $actor);
        return [];
    }
}
