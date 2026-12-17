<?php
/**
 * Data pelanggan per instansi (tabel {prefix}_pelanggans).
 *
 * Struktur kolom mengikuti tabel `pelanggans` database lama:
 * id, id_pelanggan, nama, alamat, nomor_meter, merk_meter, type_meter, gsm, provider,
 * nomor_modem, merk_modem, type_modem, bulk_stage, created_at, updated_at, deleted_at,
 * tarif_daya, berkas, nomor_box, nomor_urut, kode_box, nomor_map  (+ instansi_id)
 */
class Pelanggan
{
    /** Kolom yang boleh diisi dari form (di luar id/instansi/timestamp). */
    public const FIELDS = [
        'id_pelanggan', 'nama', 'alamat', 'nomor_meter', 'merk_meter', 'type_meter',
        'gsm', 'provider', 'nomor_modem', 'merk_modem', 'type_modem',
        'tarif_daya', 'berkas', 'nomor_box', 'nomor_urut', 'kode_box', 'nomor_map',
    ];

    /** Jumlah baris per halaman daftar pelanggan. */
    public const PER_PAGE = 25;

    /** Kolom whitelist untuk sort tabel pelanggan. */
    public const SORTABLE = [
        'id_pelanggan' => 'id_pelanggan', 'nama' => 'nama', 'alamat' => 'alamat',
        'tarif_daya' => 'tarif_daya', 'nomor_meter' => 'nomor_meter',
        'nomor_modem' => 'nomor_modem', 'gsm' => 'gsm', 'kode_box' => 'kode_box',
        'created_at' => 'created_at',
    ];

    public static function table(array $instansi): string
    {
        return Instansi::pelangganTable($instansi);
    }

    /**
     * Daftar pelanggan dengan pencarian, pengurutan & paginasi.
     * @return array{rows: array, total: int, page: int, pages: int, per_page: int}
     */
    public static function paginate(array $instansi, string $q = '', int $page = 1, int $perPage = self::PER_PAGE, array $sort = []): array
    {
        $db = Database::instance();
        $t = self::table($instansi);
        $where = ['deleted_at IS NULL'];
        $params = [];

        $q = trim($q);
        if ($q !== '') {
            $like = '%' . $q . '%';
            $where[] = '(id_pelanggan LIKE ? OR nama LIKE ? OR alamat LIKE ? OR nomor_meter LIKE ? OR nomor_modem LIKE ? OR gsm LIKE ?)';
            array_push($params, $like, $like, $like, $like, $like, $like);
        }
        $whereSql = implode(' AND ', $where);

        $total = (int) $db->value("SELECT COUNT(*) FROM `$t` WHERE $whereSql", $params, 0);
        $perPage = max(1, $perPage);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);
        $offset = ($page - 1) * $perPage;

        // Default tetap tanggal terbaru; nilai ORDER BY berasal dari whitelist kolom.
        $orderExpr = self::SORTABLE[$sort['key'] ?? ''] ?? 'created_at';
        $orderDir = (($sort['dir'] ?? 'desc') === 'asc') ? 'ASC' : 'DESC';
        $rows = $db->query(
            "SELECT * FROM `$t` WHERE $whereSql ORDER BY $orderExpr $orderDir, id $orderDir LIMIT " . (int) $perPage . ' OFFSET ' . (int) $offset,
            $params
        );

        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages, 'per_page' => $perPage];
    }

    public static function find(array $instansi, int $id): ?array
    {
        $t = self::table($instansi);
        return Database::instance()->first("SELECT * FROM `$t` WHERE id = ? AND deleted_at IS NULL", [$id]);
    }

    /**
     * Cari pelanggan berdasarkan ID Pelanggan (tombol "Cek" di form kegiatan).
     *
     * Bila ada beberapa baris dengan id_pelanggan yang sama (mis. hasil import CSV /
     * migrasi dump lama), yang dikembalikan adalah data TERBARU: created_at paling
     * baru, lalu id terbesar sebagai tie-breaker. Baris soft-deleted tidak ikut.
     */
    public static function findByPelangganId(array $instansi, string $idPelanggan): ?array
    {
        $t = self::table($instansi);
        $idPelanggan = trim($idPelanggan);
        if ($idPelanggan === '') {
            return null;
        }
        return Database::instance()->first(
            "SELECT * FROM `$t` WHERE id_pelanggan = ? AND deleted_at IS NULL ORDER BY created_at DESC, id DESC LIMIT 1",
            [$idPelanggan]
        );
    }

    /**
     * Pisahkan tarif_daya "B2/23000" menjadi ['tarif' => 'B2', 'daya' => '23000'].
     */
    public static function splitTarifDaya(?string $tarifDaya): array
    {
        $val = trim((string) $tarifDaya);
        if ($val === '') {
            return ['tarif' => '', 'daya' => ''];
        }
        if (strpos($val, '/') !== false) {
            [$tarif, $daya] = explode('/', $val, 2);
            return ['tarif' => trim($tarif), 'daya' => trim($daya)];
        }
        return ['tarif' => $val, 'daya' => ''];
    }

    public static function joinTarifDaya(?string $tarif, ?string $daya): ?string
    {
        $tarif = trim((string) $tarif);
        $daya = trim((string) $daya);
        if ($tarif === '' && $daya === '') {
            return null;
        }
        if ($daya === '') {
            return $tarif;
        }
        if ($tarif === '') {
            return $daya;
        }
        return $tarif . '/' . $daya;
    }

    /**
     * Validasi input pelanggan.
     * @return array<string,string> errors
     */
    public static function validate(array $instansi, array $data, ?int $ignoreId = null): array
    {
        $errors = [];
        $idPel = trim((string) ($data['id_pelanggan'] ?? ''));
        $nama = trim((string) ($data['nama'] ?? ''));

        if ($idPel === '') {
            $errors['id_pelanggan'] = 'ID Pelanggan wajib diisi.';
        } elseif (mb_strlen($idPel) > 64) {
            $errors['id_pelanggan'] = 'ID Pelanggan maksimal 64 karakter.';
        } else {
            $t = self::table($instansi);
            $dup = Database::instance()->first(
                "SELECT id FROM `$t` WHERE id_pelanggan = ? AND deleted_at IS NULL AND id <> ?",
                [$idPel, (int) $ignoreId]
            );
            if ($dup) {
                $errors['id_pelanggan'] = 'ID Pelanggan sudah terdaftar di instansi ini.';
            }
        }
        if ($nama === '') {
            $errors['nama'] = 'Nama pelanggan wajib diisi.';
        } elseif (mb_strlen($nama) > 255) {
            $errors['nama'] = 'Nama maksimal 255 karakter.';
        }
        return $errors;
    }

    /**
     * Ambil data bersih dari input form (hanya kolom yang dikenal).
     */
    public static function cleanInput(array $input): array
    {
        $data = [];
        foreach (self::FIELDS as $f) {
            if (!array_key_exists($f, $input)) {
                continue;
            }
            $v = trim((string) $input[$f]);
            $data[$f] = $v === '' ? null : $v;
        }
        return $data;
    }

    public static function create(array $instansi, array $data): int
    {
        $db = Database::instance();
        $row = self::cleanInput($data);
        $row['instansi_id'] = (int) $instansi['id'];
        $row['created_at'] = now();
        $row['updated_at'] = now();
        $id = $db->insert(self::table($instansi), $row);
        Audit::log('pelanggan.create', self::table($instansi), (string) $id, ['id_pelanggan' => $row['id_pelanggan'] ?? null]);
        return $id;
    }

    public static function update(array $instansi, int $id, array $data): void
    {
        $db = Database::instance();
        $row = self::cleanInput($data);
        $row['updated_at'] = now();
        $db->update(self::table($instansi), $row, 'id = ? AND instansi_id = ?', [$id, (int) $instansi['id']]);
        Audit::log('pelanggan.update', self::table($instansi), (string) $id, ['id_pelanggan' => $row['id_pelanggan'] ?? null]);
    }

    /**
     * Hapus (soft delete) pelanggan.
     */
    public static function delete(array $instansi, int $id): bool
    {
        $db = Database::instance();
        $affected = $db->update(
            self::table($instansi),
            ['deleted_at' => now(), 'updated_at' => now()],
            'id = ? AND instansi_id = ? AND deleted_at IS NULL',
            [$id, (int) $instansi['id']]
        );
        if ($affected > 0) {
            Audit::log('pelanggan.delete', self::table($instansi), (string) $id);
            return true;
        }
        return false;
    }

    /**
     * Snapshot field pelanggan untuk disalin ke tabel kegiatan.
     */
    public static function snapshot(array $p): array
    {
        return [
            'id_pelanggan' => $p['id_pelanggan'] ?? null,
            'nama'         => $p['nama'] ?? null,
            'alamat'       => $p['alamat'] ?? null,
            'nomor_meter'  => $p['nomor_meter'] ?? null,
            'merk_meter'   => $p['merk_meter'] ?? null,
            'type_meter'   => $p['type_meter'] ?? null,
            'gsm'          => $p['gsm'] ?? null,
            'provider'     => $p['provider'] ?? null,
            'nomor_modem'  => $p['nomor_modem'] ?? null,
            'merk_modem'   => $p['merk_modem'] ?? null,
            'type_modem'   => $p['type_modem'] ?? null,
            'tarif_daya'   => $p['tarif_daya'] ?? null,
            'data_box'     => $p['berkas'] ?? null,
            'nomor_box'    => $p['nomor_box'] ?? null,
            'nomor_urut'   => $p['nomor_urut'] ?? null,
            'kode_box'     => $p['kode_box'] ?? null,
            'nomor_map'    => $p['nomor_map'] ?? null,
        ];
    }
}
