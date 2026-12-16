<?php
/**
 * Data kegiatan lapangan per instansi (tabel {prefix}_data_kegiatans).
 *
 * Struktur kolom mengikuti tabel `data_kegiatans` database lama (79 kolom) + instansi_id.
 * Field form mengikuti screenshot aplikasi Android "Form Data Kegiatan".
 */
class Kegiatan
{
    /** Kolom teks/angka yang boleh diisi dari form (di luar foto). */
    public const TEXT_FIELDS = [
        'kegiatan_id', 'kegiatan_jenis', 'no_ba', 'data_sesudah', 'koordinat',
        'nomor_modem_baru', 'merk_modem_baru', 'type_modem_baru', 'provider_baru', 'gsm_baru',
        'segel_lama', 'segel_baru',
        'kondisi_box', 'kondisi_meter', 'shuntrip', 'pembatas', 'merek_pembatas', 'arus_pembatas',
        'ratio_ct', 'cosphi', 'pemakaian', 'kondisi_sr',
        'tegangan_r', 'tegangan_s', 'tegangan_t',
        'arus_r', 'arus_s', 'arus_t',
        'wbp', 'lwbp1', 'lwbp2', 'total', 'kvarh',
        'error_kwh', 'error_ct_r', 'error_ct_s', 'error_ct_t',
        'pintu_luar_atas', 'pintu_luar_bawah', 'terminal_kwh', 'modem',
        'peruntukan', 'telepon_pelanggan', 'kesimpulan',
    ];

    /** Kolom yang bertipe float di database. */
    public const NUMERIC_FIELDS = [
        'arus_pembatas', 'tegangan_r', 'tegangan_s', 'tegangan_t',
        'arus_r', 'arus_s', 'arus_t',
        'wbp', 'lwbp1', 'lwbp2', 'total', 'kvarh',
    ];

    public const PER_PAGE = 25;

    public const SORTABLE = [
        'created_at' => 'created_at',
        'id_pelanggan' => 'id_pelanggan',
        'nama' => 'nama',
        'kegiatan_jenis' => 'kegiatan_jenis',
        'kondisi_box' => 'kondisi_box',
        'petugas' => 'petugas',
    ];

    public static function table(array $instansi): string
    {
        return Instansi::kegiatanTable($instansi);
    }

    /**
     * Daftar kegiatan dengan filter & paginasi.
     * Filter: dari, sampai (Y-m-d pada created_at), q (id_pelanggan/nama/no_ba/petugas), jenis (id), petugas
     * @return array{rows: array, total: int, page: int, pages: int, per_page: int}
     */
    public static function paginate(array $instansi, array $filters = [], int $page = 1, int $perPage = self::PER_PAGE, array $sort = []): array
    {
        $db = Database::instance();
        $t = self::table($instansi);
        $where = ['deleted_at IS NULL'];
        $params = [];

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . $q . '%';
            $where[] = '(id_pelanggan LIKE ? OR nama LIKE ? OR no_ba LIKE ? OR petugas LIKE ? OR kegiatan_jenis LIKE ?)';
            array_push($params, $like, $like, $like, $like, $like);
        }
        $jenis = (int) ($filters['jenis'] ?? 0);
        if ($jenis > 0) {
            $where[] = 'kegiatan_id = ?';
            $params[] = $jenis;
        }
        $dari = trim((string) ($filters['dari'] ?? ''));
        if ($dari !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dari)) {
            $where[] = 'created_at >= ?';
            $params[] = $dari . ' 00:00:00';
        }
        $sampai = trim((string) ($filters['sampai'] ?? ''));
        if ($sampai !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $sampai)) {
            $where[] = 'created_at <= ?';
            $params[] = $sampai . ' 23:59:59';
        }
        $petugas = trim((string) ($filters['petugas'] ?? ''));
        if ($petugas !== '') {
            $where[] = 'petugas LIKE ?';
            $params[] = '%' . $petugas . '%';
        }
        $whereSql = implode(' AND ', $where);

        $total = (int) $db->value("SELECT COUNT(*) FROM `$t` WHERE $whereSql", $params, 0);
        $perPage = max(1, $perPage);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);
        $offset = ($page - 1) * $perPage;

        $orderExpr = self::SORTABLE[$sort['key'] ?? ''] ?? 'created_at';
        $orderDir = (($sort['dir'] ?? 'desc') === 'asc') ? 'ASC' : 'DESC';
        $rows = $db->query(
            "SELECT id, id_pelanggan, nama, no_ba, kegiatan_id, kegiatan_jenis, kondisi_box, kondisi_meter,
                    petugas, created_at, foto_kwh, foto_mcb, foto_box_app, foto_modem, foto_ba,
                    foto_bangunan, foto_1, foto_2, foto_3, foto_4
             FROM `$t` WHERE $whereSql ORDER BY $orderExpr $orderDir, id $orderDir
             LIMIT " . (int) $perPage . ' OFFSET ' . (int) $offset,
            $params
        );

        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages, 'per_page' => $perPage];
    }

    public static function find(array $instansi, int $id): ?array
    {
        $t = self::table($instansi);
        return Database::instance()->first(
            "SELECT * FROM `$t` WHERE id = ? AND instansi_id = ? AND deleted_at IS NULL",
            [$id, (int) $instansi['id']]
        );
    }

    /**
     * Kegiatan + data pelanggan terkait (untuk detail).
     */
    public static function withPelanggan(array $instansi, int $id): ?array
    {
        $keg = self::find($instansi, $id);
        if (!$keg) {
            return null;
        }
        $tPel = Instansi::pelangganTable($instansi);
        $pel = null;
        if (!empty($keg['pelanggan_id'])) {
            $pel = Database::instance()->first("SELECT * FROM `$tPel` WHERE id = ?", [$keg['pelanggan_id']]);
        }
        $keg['pelanggan'] = $pel;
        return $keg;
    }

    /**
     * Aturan field kondisional berdasarkan nama jenis kegiatan.
     * @return array{modem:bool,gsm:bool,segel:bool}
     */
    public static function conditionalRules(?string $jenisNama): array
    {
        $j = mb_strtolower(trim((string) $jenisNama));
        $isModem = (strpos($j, 'ganti modem') !== false) || (strpos($j, 'pasang modem') !== false);
        $isGsm = (strpos($j, 'ganti gsm') !== false) || (strpos($j, 'pasang gsm') !== false);
        $isSegel = (strpos($j, 'segel') !== false);
        return ['modem' => $isModem, 'gsm' => $isGsm, 'segel' => $isSegel];
    }

    /**
     * Bersihkan angka format Indonesia: "0,85" -> 0.85; kosong / "-" -> null.
     */
    public static function toFloat($value): ?float
    {
        $v = trim((string) $value);
        if ($v === '' || $v === '-' || $v === 'null') {
            return null;
        }
        $v = str_replace(' ', '', $v);
        // hapus pemisah ribuan titik jika diikuti 3 digit (mis. 1.250,5 -> 1250,5)
        if (strpos($v, ',') !== false) {
            $v = str_replace('.', '', $v);
            $v = str_replace(',', '.', $v);
        }
        if (!is_numeric($v)) {
            return null;
        }
        return (float) $v;
    }

    /**
     * Validasi data kegiatan.
     *
     * @param array $instansi instansi aktif
     * @param array $data input POST/JSON
     * @param array $files $_FILES-like untuk foto (opsional)
     * @return array{errors: array<string,string>, pelanggan: ?array, jenis: ?array}
     */
    public static function validate(array $instansi, array $data, array $files = []): array
    {
        $errors = [];
        $db = Database::instance();
        $t = self::table($instansi);

        // --- Pelanggan ---
        $idPel = trim((string) ($data['id_pelanggan'] ?? ''));
        $pelanggan = null;
        if ($idPel === '') {
            $errors['id_pelanggan'] = 'ID Pelanggan wajib diisi.';
        } else {
            $pelanggan = Pelanggan::findByPelangganId($instansi, $idPel);
            if (!$pelanggan) {
                $errors['id_pelanggan'] = 'ID Pelanggan tidak ditemukan di daftar pelanggan instansi ini.';
            }
        }

        // --- Jenis kegiatan ---
        $jenis = null;
        $kegiatanId = (int) ($data['kegiatan_id'] ?? 0);
        if ($kegiatanId > 0) {
            $jenis = Options::jenisKegiatanById($kegiatanId);
        }
        $jenisNama = trim((string) ($data['kegiatan_jenis'] ?? ($jenis['nama'] ?? '')));
        if ($jenisNama === '' && $jenis) {
            $jenisNama = $jenis['nama'];
        }
        if ($jenisNama === '') {
            $errors['kegiatan_id'] = 'Jenis kegiatan wajib dipilih.';
        } elseif (!$jenis) {
            // jenis manual (mis. dari API) — cari id berdasarkan nama
            $row = $db->first('SELECT * FROM jenis_kegiatan WHERE nama = ?', [$jenisNama]);
            if ($row) {
                $jenis = $row;
                $kegiatanId = (int) $row['id'];
            }
        }
        if ($jenis) {
            $jenisNama = $jenis['nama'];
        }

        // --- Field kondisional ---
        $rules = self::conditionalRules($jenisNama);
        if ($rules['modem']) {
            if (trim((string) ($data['nomor_modem_baru'] ?? '')) === '') {
                $errors['nomor_modem_baru'] = 'No Modem Baru wajib diisi untuk pergantian modem.';
            }
            if (trim((string) ($data['merk_modem_baru'] ?? '')) === '') {
                $errors['merk_modem_baru'] = 'Merk Modem Baru wajib diisi untuk pergantian modem.';
            }
            if (trim((string) ($data['type_modem_baru'] ?? '')) === '') {
                $errors['type_modem_baru'] = 'Tipe Modem Baru wajib diisi untuk pergantian modem.';
            }
        }
        if ($rules['gsm']) {
            if (trim((string) ($data['provider_baru'] ?? '')) === '') {
                $errors['provider_baru'] = 'Provider GSM Baru wajib diisi untuk pergantian nomor GSM.';
            }
            $gsmBaru = trim((string) ($data['gsm_baru'] ?? ''));
            if ($gsmBaru === '') {
                $errors['gsm_baru'] = 'Nomor GSM Baru wajib diisi untuk pergantian nomor GSM.';
            } elseif (!preg_match('/^[0-9+\-\s]{6,20}$/', $gsmBaru)) {
                $errors['gsm_baru'] = 'Nomor GSM Baru harus berupa angka (6-20 digit).';
            }
        }
        if ($rules['segel']) {
            if (trim((string) ($data['segel_lama'] ?? '')) === '') {
                $errors['segel_lama'] = 'Segel Lama wajib diisi untuk pergantian segel.';
            }
            if (trim((string) ($data['segel_baru'] ?? '')) === '') {
                $errors['segel_baru'] = 'Segel Baru wajib diisi untuk pergantian segel.';
            }
        }

        // --- Angka ---
        foreach (self::NUMERIC_FIELDS as $f) {
            $raw = trim((string) ($data[$f] ?? ''));
            if ($raw === '' || $raw === '-') {
                continue;
            }
            if (self::toFloat($raw) === null) {
                $errors[$f] = 'Harus berupa angka.';
            }
        }

        // --- Koordinat GPS (opsional; format "lat,lng") ---
        $koordinat = trim((string) ($data['koordinat'] ?? ''));
        if ($koordinat !== '') {
            if (mb_strlen($koordinat) > 100) {
                $errors['koordinat'] = 'Koordinat terlalu panjang.';
            } elseif (preg_match('/^\s*(-?\d+(?:[.,]\d+)?)\s*[,; ]\s*(-?\d+(?:[.,]\d+)?)\s*$/', $koordinat, $m)) {
                $lat = (float) str_replace(',', '.', $m[1]);
                $lng = (float) str_replace(',', '.', $m[2]);
                if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
                    $errors['koordinat'] = 'Koordinat di luar rentang valid (lat -90..90, lng -180..180).';
                }
            } else {
                $errors['koordinat'] = 'Format koordinat tidak valid. Gunakan "lat,lng" mis. -6.233418,106.522042.';
            }
        }

        // --- Panjang teks ---
        foreach (['no_ba', 'data_sesudah', 'nomor_modem_baru', 'merk_modem_baru', 'type_modem_baru',
                     'provider_baru', 'gsm_baru', 'segel_lama', 'segel_baru', 'kondisi_box', 'kondisi_meter',
                     'shuntrip', 'pembatas', 'merek_pembatas', 'ratio_ct', 'cosphi', 'pemakaian', 'kondisi_sr',
                     'error_kwh', 'error_ct_r', 'error_ct_s', 'error_ct_t', 'pintu_luar_atas', 'pintu_luar_bawah',
                     'terminal_kwh', 'modem', 'telepon_pelanggan'] as $f) {
            $v = trim((string) ($data[$f] ?? ''));
            if (mb_strlen($v) > 255) {
                $errors[$f] = 'Maksimal 255 karakter.';
            }
        }

        // --- Foto: validasi file yang diunggah (jika ada) ---
        foreach (Upload::FOTO_FIELDS as $col => $label) {
            if (!empty($files[$col])) {
                $v = Upload::validateUploadedFile($files[$col]);
                if ($v !== null && isset($v['error'])) {
                    $errors[$col] = $label . ': ' . $v['error'];
                }
            }
        }

        return ['errors' => $errors, 'pelanggan' => $pelanggan, 'jenis' => $jenis, 'jenis_nama' => $jenisNama];
    }

    /**
     * Susun array kolom => nilai untuk INSERT/UPDATE (termasuk snapshot pelanggan).
     */
    private static function buildRow(array $instansi, array $data, ?array $pelanggan, ?array $jenis, string $jenisNama, int $userId, ?string $petugasNama): array
    {
        $row = [];
        foreach (self::TEXT_FIELDS as $f) {
            $raw = trim((string) ($data[$f] ?? ''));
            if (in_array($f, self::NUMERIC_FIELDS, true)) {
                $row[$f] = self::toFloat($raw);
            } else {
                $row[$f] = $raw === '' ? null : $raw;
            }
        }
        // paksa jenis dari master
        $row['kegiatan_id'] = $jenis ? (int) $jenis['id'] : ((int) ($data['kegiatan_id'] ?? 0) ?: null);
        $row['kegiatan_jenis'] = $jenisNama !== '' ? $jenisNama : null;
        $row['instansi_id'] = (int) $instansi['id'];
        $row['user_id'] = $userId;
        if ($petugasNama !== null && $petugasNama !== '') {
            $row['petugas'] = $petugasNama;
        }
        if ($pelanggan) {
            $row['pelanggan_id'] = (int) $pelanggan['id'];
            $row = array_merge($row, Pelanggan::snapshot($pelanggan));
        }
        return $row;
    }

    /**
     * Buat kegiatan baru + simpan foto.
     * @return array{id:int, errors:array<string,string>}
     */
    public static function create(array $instansi, array $data, array $files, array $actor): array
    {
        $db = Database::instance();
        $v = self::validate($instansi, $data, $files);
        if ($v['errors']) {
            return ['id' => 0, 'errors' => $v['errors']];
        }
        $pelanggan = $v['pelanggan'];
        $jenis = $v['jenis'];
        $jenisNama = (string) $v['jenis_nama'];

        $petugas = trim((string) ($data['petugas'] ?? ''));
        if ($petugas === '') {
            $petugas = (string) ($actor['name'] ?? '');
        }

        $waktu = now();
        $row = self::buildRow($instansi, $data, $pelanggan, $jenis, $jenisNama, (int) ($actor['id'] ?? 1), $petugas);
        $row['created_at'] = $waktu;
        $row['updated_at'] = $waktu;

        // simpan foto terlebih dahulu ke folder sesuai waktu & id pelanggan
        $idPelangganForPath = (string) ($pelanggan['id_pelanggan'] ?? ($data['id_pelanggan'] ?? 'tanpa_id'));
        $savedFiles = [];
        try {
            foreach (Upload::FOTO_FIELDS as $col => $label) {
                if (empty($files[$col])) {
                    continue;
                }
                $f = Upload::validateUploadedFile($files[$col]);
                if ($f === null || isset($f['error'])) {
                    continue;
                }
                $rel = Upload::store($instansi, $idPelangganForPath, $waktu, $f);
                $savedFiles[] = $rel;
                $row[$col] = $rel;
            }
        } catch (Throwable $e) {
            foreach ($savedFiles as $rel) {
                Upload::delete($rel);
            }
            throw $e;
        }

        try {
            $id = $db->insert(self::table($instansi), $row);
        } catch (Throwable $e) {
            foreach ($savedFiles as $rel) {
                Upload::delete($rel);
            }
            throw $e;
        }
        Audit::log('kegiatan.create', self::table($instansi), (string) $id, [
            'id_pelanggan' => $pelanggan['id_pelanggan'] ?? null,
            'jenis' => $jenisNama,
            'foto' => count($savedFiles),
        ], $actor);
        return ['id' => $id, 'errors' => []];
    }

    /**
     * Ubah kegiatan + ganti foto yang diunggah ulang (file lama dihapus).
     */
    public static function update(array $instansi, int $id, array $data, array $files, array $actor): array
    {
        $db = Database::instance();
        $existing = self::find($instansi, $id);
        if (!$existing) {
            return ['errors' => ['_global' => 'Data kegiatan tidak ditemukan.']];
        }
        $v = self::validate($instansi, $data, $files);
        if ($v['errors']) {
            return ['errors' => $v['errors']];
        }
        $pelanggan = $v['pelanggan'];
        $jenis = $v['jenis'];
        $jenisNama = (string) $v['jenis_nama'];

        $petugas = trim((string) ($data['petugas'] ?? ''));
        if ($petugas === '') {
            $petugas = (string) ($existing['petugas'] ?? ($actor['name'] ?? ''));
        }

        $waktu = now();
        $row = self::buildRow($instansi, $data, $pelanggan, $jenis, $jenisNama, (int) ($existing['user_id'] ?? ($actor['id'] ?? 1)), $petugas);
        $row['updated_at'] = $waktu;

        $idPelangganForPath = (string) ($pelanggan['id_pelanggan'] ?? ($data['id_pelanggan'] ?? 'tanpa_id'));
        $oldToDelete = [];
        $newFiles = [];

        try {
            foreach (Upload::FOTO_FIELDS as $col => $label) {
                // Hapus foto yang diminta
                $remove = !empty($data['hapus_foto'][$col]);
                if ($remove && !empty($existing[$col])) {
                    $oldToDelete[] = $existing[$col];
                    $row[$col] = null;
                }
                if (!empty($files[$col])) {
                    $f = Upload::validateUploadedFile($files[$col]);
                    if ($f === null || isset($f['error'])) {
                        continue;
                    }
                    $rel = Upload::store($instansi, $idPelangganForPath, $waktu, $f);
                    $newFiles[] = $rel;
                    $row[$col] = $rel;
                    if (!empty($existing[$col])) {
                        $oldToDelete[] = $existing[$col];
                    }
                }
            }
        } catch (Throwable $e) {
            foreach ($newFiles as $rel) {
                Upload::delete($rel);
            }
            throw $e;
        }

        try {
            $db->update(self::table($instansi), $row, 'id = ? AND instansi_id = ?', [$id, (int) $instansi['id']]);
        } catch (Throwable $e) {
            foreach ($newFiles as $rel) {
                Upload::delete($rel);
            }
            throw $e;
        }

        foreach (array_unique($oldToDelete) as $rel) {
            if ($rel && !in_array($rel, $newFiles, true)) {
                Upload::delete($rel);
            }
        }
        Audit::log('kegiatan.update', self::table($instansi), (string) $id, ['jenis' => $jenisNama], $actor);
        return ['errors' => []];
    }

    /**
     * Soft delete kegiatan (foto tetap disimpan agar arsip tidak hilang).
     */
    public static function delete(array $instansi, int $id, array $actor = []): bool
    {
        $db = Database::instance();
        $affected = $db->update(
            self::table($instansi),
            ['deleted_at' => now(), 'updated_at' => now()],
            'id = ? AND instansi_id = ? AND deleted_at IS NULL',
            [$id, (int) $instansi['id']]
        );
        if ($affected > 0) {
            Audit::log('kegiatan.delete', self::table($instansi), (string) $id, [], $actor ?: null);
            return true;
        }
        return false;
    }

    /**
     * Ringkasan statistik kegiatan per instansi (dashboard).
     * @return array{total:int, bulan_ini:int, hari_ini:int, per_jenis:array}
     */
    public static function stats(array $instansi): array
    {
        $db = Database::instance();
        $t = self::table($instansi);
        return [
            'total' => (int) $db->value("SELECT COUNT(*) FROM `$t` WHERE deleted_at IS NULL", [], 0),
            'bulan_ini' => (int) $db->value(
                "SELECT COUNT(*) FROM `$t` WHERE deleted_at IS NULL AND DATE_FORMAT(created_at, '%Y-%m') = ?",
                [date('Y-m')],
                0
            ),
            'hari_ini' => (int) $db->value(
                "SELECT COUNT(*) FROM `$t` WHERE deleted_at IS NULL AND DATE(created_at) = ?",
                [date('Y-m-d')],
                0
            ),
            'per_jenis' => $db->query(
                "SELECT COALESCE(kegiatan_jenis, '(tanpa jenis)') AS jenis, COUNT(*) AS total
                 FROM `$t` WHERE deleted_at IS NULL
                 GROUP BY COALESCE(kegiatan_jenis, '(tanpa jenis)') ORDER BY total DESC LIMIT 10"
            ),
        ];
    }
}
