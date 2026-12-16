<?php
/**
 * Master instansi / subsistem.
 *
 * Setiap instansi memiliki nama prefix tabel laporan lama:
 *   teluknaga_amr     -> lisnatel_laporan
 *   cikupa_amr        -> lisnatel_laporan_cikupa
 *   cikupa_assessment -> lisnatel_laporan_cikupaassesent
 *   banter_amr        -> lisnatel_laporan_bantenutara
 *
 * Tabel yang dibuat per instansi:
 *   {prefix}_pelanggans        (struktur = tabel `pelanggans` lama + instansi_id)
 *   {prefix}_data_kegiatans    (struktur = tabel `data_kegiatans` lama + instansi_id)
 *   {prefix}_kegiatans         (kategori kegiatan lama; dipertahankan untuk kompatibilitas)
 */
class Instansi
{
    /** Kode prefix yang valid: huruf kecil, angka, underscore. */
    public const PREFIX_PATTERN = '/^[a-z0-9_]{3,50}$/';

    public static function all(bool $onlyActive = false): array
    {
        $sql = 'SELECT * FROM instansi';
        if ($onlyActive) {
            $sql .= ' WHERE aktif = 1';
        }
        $sql .= ' ORDER BY urutan ASC, nama ASC';
        return Database::instance()->query($sql);
    }

    public static function find(int $id): ?array
    {
        return Database::instance()->first('SELECT * FROM instansi WHERE id = ?', [$id]);
    }

    public static function findByKode(string $kode): ?array
    {
        return Database::instance()->first('SELECT * FROM instansi WHERE kode = ?', [$kode]);
    }

    /**
     * Instansi yang boleh diakses user.
     * superadmin: semua instansi aktif (dan nonaktif bila $includeInactive).
     */
    public static function forUser(int $userId, string $role, bool $onlyActive = true): array
    {
        if ($role === 'superadmin') {
            return self::all($onlyActive);
        }
        $sql = 'SELECT i.* FROM instansi i
                INNER JOIN user_instansi ui ON ui.instansi_id = i.id
                WHERE ui.user_id = ?';
        if ($onlyActive) {
            $sql .= ' AND i.aktif = 1';
        }
        $sql .= ' ORDER BY i.urutan ASC, i.nama ASC';
        return Database::instance()->query($sql, [$userId]);
    }

    /**
     * Apakah user boleh mengakses instansi ini?
     */
    public static function allowedFor(array $user, int $instansiId): bool
    {
        if (($user['role'] ?? '') === 'superadmin') {
            return true;
        }
        $n = Database::instance()->value(
            'SELECT COUNT(*) FROM user_instansi WHERE user_id = ? AND instansi_id = ?',
            [(int) $user['id'], $instansiId],
            0
        );
        return ((int) $n) > 0;
    }

    public static function pelangganTable(array $instansi): string
    {
        return self::safePrefix($instansi['prefix_tabel']) . '_pelanggans';
    }

    public static function kegiatanTable(array $instansi): string
    {
        return self::safePrefix($instansi['prefix_tabel']) . '_data_kegiatans';
    }

    public static function kategoriTable(array $instansi): string
    {
        return self::safePrefix($instansi['prefix_tabel']) . '_kegiatans';
    }

    private static function safePrefix(string $prefix): string
    {
        if (!preg_match(self::PREFIX_PATTERN, $prefix)) {
            throw new InvalidArgumentException('Prefix tabel instansi tidak valid: ' . $prefix);
        }
        return $prefix;
    }

    /**
     * Buat tabel per-instansi (idempoten: CREATE TABLE IF NOT EXISTS).
     * Dipanggil oleh installer dan saat superadmin menambah instansi baru.
     */
    public static function createTables(string $prefix): void
    {
        $db = Database::instance();
        $p = self::safePrefix($prefix);

        $db->execute("CREATE TABLE IF NOT EXISTS `{$p}_pelanggans` (
            `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
            `instansi_id` int(10) unsigned NOT NULL,
            `id_pelanggan` varchar(64) DEFAULT NULL,
            `nama` varchar(255) DEFAULT NULL,
            `alamat` text DEFAULT NULL,
            `nomor_meter` varchar(255) DEFAULT NULL,
            `merk_meter` varchar(255) DEFAULT NULL,
            `type_meter` varchar(255) DEFAULT NULL,
            `gsm` varchar(255) DEFAULT NULL,
            `provider` varchar(255) DEFAULT NULL,
            `nomor_modem` varchar(255) DEFAULT NULL,
            `merk_modem` varchar(255) DEFAULT NULL,
            `type_modem` varchar(255) DEFAULT NULL,
            `bulk_stage` int(11) DEFAULT NULL,
            `tarif_daya` varchar(255) DEFAULT NULL,
            `berkas` varchar(255) DEFAULT NULL,
            `nomor_box` varchar(255) DEFAULT NULL,
            `nomor_urut` varchar(255) DEFAULT NULL,
            `kode_box` varchar(255) DEFAULT NULL,
            `nomor_map` varchar(255) DEFAULT NULL,
            `created_at` datetime DEFAULT NULL,
            `updated_at` datetime DEFAULT NULL,
            `deleted_at` datetime DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `idx_instansi_pelanggan` (`instansi_id`,`id_pelanggan`),
            KEY `idx_pelanggan_nama` (`nama`),
            KEY `idx_pelanggan_nometer` (`nomor_meter`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $db->execute("CREATE TABLE IF NOT EXISTS `{$p}_data_kegiatans` (
            `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
            `instansi_id` int(10) unsigned NOT NULL,
            `kegiatan_id` int(11) DEFAULT NULL,
            `data_sesudah` varchar(255) DEFAULT NULL,
            `no_ba` varchar(255) DEFAULT NULL,
            `pelanggan_id` int(11) DEFAULT NULL,
            `koordinat` text DEFAULT NULL,
            `kondisi_box` varchar(255) DEFAULT NULL,
            `kondisi_meter` varchar(255) DEFAULT NULL,
            `shuntrip` varchar(255) DEFAULT NULL,
            `pembatas` varchar(255) DEFAULT NULL,
            `merek_pembatas` varchar(255) DEFAULT NULL,
            `arus_pembatas` float DEFAULT NULL,
            `ratio_ct` varchar(255) DEFAULT NULL,
            `cosphi` varchar(255) DEFAULT NULL,
            `arus_r` float DEFAULT NULL,
            `arus_s` float DEFAULT NULL,
            `arus_t` float DEFAULT NULL,
            `tegangan_r` float DEFAULT NULL,
            `tegangan_s` float DEFAULT NULL,
            `tegangan_t` float DEFAULT NULL,
            `wbp` float DEFAULT NULL,
            `lwbp1` float DEFAULT NULL,
            `lwbp2` float DEFAULT NULL,
            `total` float DEFAULT NULL,
            `kvarh` float DEFAULT NULL,
            `pintu_luar_atas` varchar(255) DEFAULT NULL,
            `pintu_luar_bawah` varchar(255) DEFAULT NULL,
            `terminal_kwh` varchar(255) DEFAULT NULL,
            `modem` varchar(255) DEFAULT NULL,
            `peruntukan` text DEFAULT NULL,
            `kesimpulan` text DEFAULT NULL,
            `foto_kwh` varchar(255) DEFAULT NULL,
            `foto_mcb` varchar(255) DEFAULT NULL,
            `foto_box_app` varchar(255) DEFAULT NULL,
            `foto_modem` varchar(255) DEFAULT NULL,
            `foto_ba` varchar(255) DEFAULT NULL,
            `foto_bangunan` varchar(255) DEFAULT NULL,
            `foto_1` varchar(255) DEFAULT NULL,
            `foto_2` varchar(255) DEFAULT NULL,
            `foto_3` varchar(255) DEFAULT NULL,
            `foto_4` varchar(255) DEFAULT NULL,
            `created_at` datetime DEFAULT NULL,
            `updated_at` datetime DEFAULT NULL,
            `deleted_at` datetime DEFAULT NULL,
            `user_id` int(11) DEFAULT 1,
            `nomor_modem_baru` varchar(255) DEFAULT NULL,
            `merk_modem_baru` varchar(255) DEFAULT NULL,
            `type_modem_baru` varchar(255) DEFAULT NULL,
            `gsm_baru` varchar(255) DEFAULT NULL,
            `provider_baru` varchar(255) DEFAULT NULL,
            `telepon_pelanggan` varchar(255) DEFAULT NULL,
            `id_pelanggan` varchar(255) DEFAULT NULL,
            `nama` varchar(255) DEFAULT NULL,
            `alamat` text DEFAULT NULL,
            `nomor_meter` varchar(255) DEFAULT NULL,
            `merk_meter` varchar(255) DEFAULT NULL,
            `type_meter` varchar(255) DEFAULT NULL,
            `gsm` varchar(255) DEFAULT NULL,
            `provider` varchar(255) DEFAULT NULL,
            `nomor_modem` varchar(255) DEFAULT NULL,
            `merk_modem` varchar(255) DEFAULT NULL,
            `type_modem` varchar(255) DEFAULT NULL,
            `tarif_daya` varchar(255) DEFAULT NULL,
            `data_box` varchar(255) DEFAULT NULL,
            `nomor_box` varchar(255) DEFAULT NULL,
            `nomor_urut` varchar(255) DEFAULT NULL,
            `segel_lama` varchar(255) DEFAULT NULL,
            `segel_baru` varchar(255) DEFAULT NULL,
            `kondisi_sr` varchar(255) DEFAULT NULL,
            `pemakaian` varchar(255) DEFAULT NULL,
            `kode_box` varchar(255) DEFAULT NULL,
            `nomor_map` varchar(255) DEFAULT NULL,
            `input_tegangan` varchar(255) DEFAULT NULL,
            `petugas` varchar(255) DEFAULT NULL,
            `kegiatan_jenis` varchar(255) DEFAULT NULL,
            `error_kwh` varchar(255) DEFAULT NULL,
            `error_ct_r` varchar(255) DEFAULT NULL,
            `error_ct_s` varchar(255) DEFAULT NULL,
            `error_ct_t` varchar(255) DEFAULT NULL,
            PRIMARY KEY (`id`),
            KEY `idx_instansi_pelanggan` (`instansi_id`,`pelanggan_id`),
            KEY `idx_instansi_created` (`instansi_id`,`created_at`),
            KEY `idx_kegiatan_idpel` (`id_pelanggan`),
            KEY `idx_kegiatan_id` (`kegiatan_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $db->execute("CREATE TABLE IF NOT EXISTS `{$p}_kegiatans` (
            `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
            `nama` varchar(255) DEFAULT NULL,
            `created_at` datetime DEFAULT NULL,
            `updated_at` datetime DEFAULT NULL,
            `deleted_at` datetime DEFAULT NULL,
            PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    /**
     * Validasi data instansi (create/update).
     * @return array<string,string> pesan error per field
     */
    public static function validate(array $data, ?int $ignoreId = null): array
    {
        $errors = [];
        $db = Database::instance();

        $kode = strtolower(trim((string) ($data['kode'] ?? '')));
        if ($kode === '') {
            $errors['kode'] = 'Kode instansi wajib diisi.';
        } elseif (!preg_match('/^[a-z0-9_]{3,50}$/', $kode)) {
            $errors['kode'] = 'Kode hanya huruf kecil, angka, underscore (3-50 karakter).';
        } else {
            $row = $db->first('SELECT id FROM instansi WHERE kode = ?', [$kode]);
            if ($row && (int) $row['id'] !== (int) $ignoreId) {
                $errors['kode'] = 'Kode instansi sudah dipakai.';
            }
        }

        if (trim((string) ($data['nama'] ?? '')) === '') {
            $errors['nama'] = 'Nama instansi wajib diisi.';
        }

        $jenis = strtoupper((string) ($data['jenis'] ?? 'AMR'));
        if (!in_array($jenis, ['AMR', 'ASSESSMENT'], true)) {
            $errors['jenis'] = 'Jenis harus AMR atau ASSESSMENT.';
        }

        $prefix = strtolower(trim((string) ($data['prefix_tabel'] ?? '')));
        if ($prefix === '') {
            $errors['prefix_tabel'] = 'Prefix tabel wajib diisi.';
        } elseif (!preg_match(self::PREFIX_PATTERN, $prefix)) {
            $errors['prefix_tabel'] = 'Prefix hanya huruf kecil, angka, underscore (3-50 karakter).';
        } else {
            $row = $db->first('SELECT id FROM instansi WHERE prefix_tabel = ?', [$prefix]);
            if ($row && (int) $row['id'] !== (int) $ignoreId) {
                $errors['prefix_tabel'] = 'Prefix tabel sudah dipakai instansi lain.';
            }
        }

        return $errors;
    }

    /**
     * Tambah instansi baru + otomatis buat tabel per-instansinya.
     */
    public static function create(array $data): int
    {
        $db = Database::instance();
        $prefix = strtolower(trim((string) $data['prefix_tabel']));
        $id = $db->insert('instansi', [
            'kode'             => strtolower(trim((string) $data['kode'])),
            'nama'             => trim((string) $data['nama']),
            'jenis'            => strtoupper((string) ($data['jenis'] ?? 'AMR')),
            'prefix_tabel'     => $prefix,
            'direktori_upload' => trim((string) ($data['direktori_upload'] ?? 'data_kegiatans')) ?: 'data_kegiatans',
            'keterangan'       => trim((string) ($data['keterangan'] ?? '')) ?: null,
            'aktif'            => isset($data['aktif']) ? (int) (bool) $data['aktif'] : 1,
            'urutan'           => (int) ($data['urutan'] ?? 0),
            'created_at'       => now(),
            'updated_at'       => now(),
        ]);
        self::createTables($prefix);
        return $id;
    }

    public static function update(int $id, array $data): void
    {
        $db = Database::instance();
        $old = self::find($id);
        if (!$old) {
            throw new RuntimeException('Instansi tidak ditemukan.');
        }
        $prefix = strtolower(trim((string) $data['prefix_tabel']));
        if ($prefix !== $old['prefix_tabel']) {
            // Ganti prefix berarti ganti tabel: hanya boleh jika tabel baru belum ada.
            if ($db->tableExists($prefix . '_pelanggans') || $db->tableExists($prefix . '_data_kegiatans')) {
                throw new RuntimeException('Tabel dengan prefix baru sudah ada; tidak dapat mengganti prefix.');
            }
            self::createTables($prefix);
        }
        $db->update('instansi', [
            'kode'             => strtolower(trim((string) $data['kode'])),
            'nama'             => trim((string) $data['nama']),
            'jenis'            => strtoupper((string) ($data['jenis'] ?? 'AMR')),
            'prefix_tabel'     => $prefix,
            'direktori_upload' => trim((string) ($data['direktori_upload'] ?? 'data_kegiatans')) ?: 'data_kegiatans',
            'keterangan'       => trim((string) ($data['keterangan'] ?? '')) ?: null,
            'aktif'            => isset($data['aktif']) ? (int) (bool) $data['aktif'] : 1,
            'urutan'           => (int) ($data['urutan'] ?? 0),
            'updated_at'       => now(),
        ], 'id = ?', [$id]);
    }

    /**
     * Hapus instansi hanya jika belum memiliki data pelanggan/kegiatan.
     */
    public static function delete(int $id): void
    {
        $inst = self::find($id);
        if (!$inst) {
            return;
        }
        $db = Database::instance();
        $p = self::pelangganTable($inst);
        $k = self::kegiatanTable($inst);
        $nPel = (int) $db->value("SELECT COUNT(*) FROM `$p`", [], 0);
        $nKeg = (int) $db->value("SELECT COUNT(*) FROM `$k`", [], 0);
        if ($nPel > 0 || $nKeg > 0) {
            throw new RuntimeException('Instansi tidak dapat dihapus karena masih memiliki data pelanggan/kegiatan. Nonaktifkan saja.');
        }
        $db->execute('DELETE FROM user_instansi WHERE instansi_id = ?', [$id]);
        $db->execute('DELETE FROM instansi WHERE id = ?', [$id]);
    }
}
