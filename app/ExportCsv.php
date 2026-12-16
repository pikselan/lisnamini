<?php
/**
 * Export CSV: pelanggan (19 kolom) dan kegiatan range tanggal (64 kolom).
 * Format kolom & urutan mengikuti file contoh dari pengguna:
 *   export_semua_data_pelanggan.csv
 *   export_data_kegiatan_range_tanggal.csv
 * Delimiter `;`, akhir baris CRLF, UTF-8.
 */
class ExportCsv
{
    /** Header export semua pelanggan (19 kolom). */
    public const PELANGGAN_HEADERS = [
        'No', 'ID Pel', 'Nama Pelanggan', 'Alamat', 'Tarif', 'Daya',
        'Nomor Meter', 'Merk Meter', 'Tipe Meter',
        'Nomor Modem', 'Merk Modem', 'Tipe Modem',
        'Provider GSM', 'Nomor GSM', 'Berkas',
        'Nomor Box', 'Nomor Urut', 'Kode Box', 'Nomor Map',
    ];

    /** Header export kegiatan range tanggal (64 kolom). */
    public const KEGIATAN_HEADERS = [
        'No', 'No BA', 'Jenis Kegiatan', 'ID Pel', 'Tarif', 'Daya', 'Nama Pelanggan', 'Alamat',
        'Merk Meter', 'Tipe Meter', 'Nomor Meter',
        'Merk Modem', 'Tipe Modem', 'Nomor Modem',
        'Provider GSM', 'Nomor GSM', 'Lokasi', 'Telepon Pelanggan', 'Berkas',
        'Nomor Box', 'Nomor Urut', 'Segel Lama', 'Segel Baru',
        'Nomor Modem Baru', 'Merk Modem Baru', 'Tipe Modem Baru',
        'Provider GSM Baru', 'Nomor GSM Baru',
        'Jenis Box', 'Kondisi Meter', 'Kondisi SR', 'Shuntrip', 'Pembatas', 'Merek Pembatas',
        'Arus Pembatas', 'Ratio CT', 'Cosphi', 'Pemakaian', 'Kode Box', 'Nomor Map',
        'Arus R', 'Arus S', 'Arus T', 'Tegangan R', 'Tegangan S', 'Tegangan T',
        'Error KWH', 'Error CT R', 'Error CT S', 'Error CT T', 'Input Tegangan',
        'WBP', 'LWBP1', 'LWBP2', 'Total', 'kVarh',
        'Pintu Luar Atas', 'Pintu Luar Bawah', 'Terminal kWh', 'Modem',
        'Peruntukan', 'Kesimpulan', 'Tanggal', 'Petugas',
    ];

    /* ------------------------------------------------------------------ */
    /* Pelanggan                                                           */
    /* ------------------------------------------------------------------ */

    /**
     * Ambil baris pelanggan per potongan (keyset pagination id > lastId) agar hemat memori
     * untuk data besar. Mengembalikan generator baris siap tulis CSV (tanpa header).
     *
     * @return Generator<int, array<int, string>>
     */
    public static function pelangganRows(array $instansi, string $q = ''): Generator
    {
        $db = Database::instance();
        $t = Instansi::pelangganTable($instansi);

        $baseWhere = ['deleted_at IS NULL'];
        $baseParams = [];
        $q = trim($q);
        if ($q !== '') {
            $like = '%' . $q . '%';
            $baseWhere[] = '(id_pelanggan LIKE ? OR nama LIKE ? OR alamat LIKE ? OR nomor_meter LIKE ? OR nomor_modem LIKE ? OR gsm LIKE ?)';
            array_push($baseParams, $like, $like, $like, $like, $like, $like);
        }
        $whereSql = implode(' AND ', $baseWhere);

        $no = 0;
        $chunk = 100;
        $lastId = 0;
        do {
            // $lastId di-cast int (aman) agar query tanpa filter berjalan sebagai query langsung
            $rows = $db->query(
                "SELECT * FROM `$t` WHERE $whereSql AND id > " . (int) $lastId . " ORDER BY id ASC LIMIT " . $chunk,
                $baseParams
            );
            foreach ($rows as $p) {
                $lastId = (int) $p['id'];
                $no++;
                $td = Pelanggan::splitTarifDaya($p['tarif_daya'] ?? null);
                yield [
                    (string) $no,
                    (string) ($p['id_pelanggan'] ?? ''),
                    (string) ($p['nama'] ?? ''),
                    (string) ($p['alamat'] ?? ''),
                    $td['tarif'],
                    $td['daya'],
                    (string) ($p['nomor_meter'] ?? ''),
                    (string) ($p['merk_meter'] ?? ''),
                    (string) ($p['type_meter'] ?? ''),
                    (string) ($p['nomor_modem'] ?? ''),
                    (string) ($p['merk_modem'] ?? ''),
                    (string) ($p['type_modem'] ?? ''),
                    (string) ($p['provider'] ?? ''),
                    (string) ($p['gsm'] ?? ''),
                    (string) ($p['berkas'] ?? ''),
                    (string) ($p['nomor_box'] ?? ''),
                    (string) ($p['nomor_urut'] ?? ''),
                    (string) ($p['kode_box'] ?? ''),
                    (string) ($p['nomor_map'] ?? ''),
                ];
            }
        } while (count($rows) === $chunk);
    }

    public static function pelangganFilename(array $instansi): string
    {
        return 'export_pelanggan_' . self::safeKode($instansi) . '_' . date('Ymd_His') . '.csv';
    }

    /* ------------------------------------------------------------------ */
    /* Kegiatan                                                            */
    /* ------------------------------------------------------------------ */

    /**
     * Ambil baris kegiatan per potongan (keyset id > lastId) → generator baris siap tulis CSV
     * (tanpa header). Filter sama dengan daftar kegiatan.
     *
     * @param array $filters q, jenis (id), dari (Y-m-d), sampai (Y-m-d), petugas
     * @return Generator<int, array<int, string>>
     */
    public static function kegiatanRows(array $instansi, array $filters = []): Generator
    {
        $db = Database::instance();
        $t = Instansi::kegiatanTable($instansi);

        $baseWhere = ['deleted_at IS NULL'];
        $baseParams = [];

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . $q . '%';
            $baseWhere[] = '(id_pelanggan LIKE ? OR nama LIKE ? OR no_ba LIKE ? OR petugas LIKE ? OR kegiatan_jenis LIKE ?)';
            array_push($baseParams, $like, $like, $like, $like, $like);
        }
        $jenis = (int) ($filters['jenis'] ?? 0);
        if ($jenis > 0) {
            $baseWhere[] = 'kegiatan_id = ?';
            $baseParams[] = $jenis;
        }
        $petugas = trim((string) ($filters['petugas'] ?? ''));
        if ($petugas !== '') {
            $baseWhere[] = 'petugas LIKE ?';
            $baseParams[] = '%' . $petugas . '%';
        }
        $dari = trim((string) ($filters['dari'] ?? ''));
        if ($dari !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dari)) {
            $baseWhere[] = 'created_at >= ?';
            $baseParams[] = $dari . ' 00:00:00';
        }
        $sampai = trim((string) ($filters['sampai'] ?? ''));
        if ($sampai !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $sampai)) {
            $baseWhere[] = 'created_at <= ?';
            $baseParams[] = $sampai . ' 23:59:59';
        }
        $whereSql = implode(' AND ', $baseWhere);

        $no = 0;
        $chunk = 100;
        $lastId = 0;
        do {
            // $lastId di-cast int (aman) agar query tanpa filter berjalan sebagai query langsung
            $rows = $db->query(
                "SELECT * FROM `$t` WHERE $whereSql AND id > " . (int) $lastId . " ORDER BY id ASC LIMIT " . $chunk,
                $baseParams
            );
            foreach ($rows as $k) {
                $lastId = (int) $k['id'];
                $no++;
                $td = Pelanggan::splitTarifDaya($k['tarif_daya'] ?? null);
                yield [
                    (string) $no,                                              // No
                    self::str($k['no_ba'] ?? ''),                              // No BA
                    self::str($k['kegiatan_jenis'] ?? ''),                     // Jenis Kegiatan
                    self::str($k['id_pelanggan'] ?? ''),                       // ID Pel
                    $td['tarif'],                                              // Tarif
                    $td['daya'],                                               // Daya
                    self::str($k['nama'] ?? ''),                               // Nama Pelanggan
                    self::str($k['alamat'] ?? ''),                             // Alamat
                    self::str($k['merk_meter'] ?? ''),                         // Merk Meter
                    self::str($k['type_meter'] ?? ''),                         // Tipe Meter
                    self::str($k['nomor_meter'] ?? ''),                        // Nomor Meter
                    self::str($k['merk_modem'] ?? ''),                         // Merk Modem
                    self::str($k['type_modem'] ?? ''),                         // Tipe Modem
                    self::str($k['nomor_modem'] ?? ''),                        // Nomor Modem
                    self::str($k['provider'] ?? ''),                           // Provider GSM
                    self::str($k['gsm'] ?? ''),                                // Nomor GSM
                    self::str($k['koordinat'] ?? ''),                          // Lokasi
                    self::str($k['telepon_pelanggan'] ?? ''),                  // Telepon Pelanggan
                    self::str($k['data_box'] ?? ''),                           // Berkas
                    self::str($k['nomor_box'] ?? ''),                          // Nomor Box
                    self::str($k['nomor_urut'] ?? ''),                         // Nomor Urut
                    self::str($k['segel_lama'] ?? ''),                         // Segel Lama
                    self::str($k['segel_baru'] ?? ''),                         // Segel Baru
                    self::str($k['nomor_modem_baru'] ?? ''),                   // Nomor Modem Baru
                    self::str($k['merk_modem_baru'] ?? ''),                    // Merk Modem Baru
                    self::str($k['type_modem_baru'] ?? ''),                    // Tipe Modem Baru
                    self::str($k['provider_baru'] ?? ''),                      // Provider GSM Baru
                    self::str($k['gsm_baru'] ?? ''),                           // Nomor GSM Baru
                    self::str($k['kondisi_box'] ?? ''),                        // Jenis Box
                    self::str($k['kondisi_meter'] ?? ''),                      // Kondisi Meter
                    self::str($k['kondisi_sr'] ?? ''),                         // Kondisi SR
                    self::str($k['shuntrip'] ?? ''),                           // Shuntrip
                    self::str($k['pembatas'] ?? ''),                           // Pembatas
                    self::str($k['merek_pembatas'] ?? ''),                     // Merek Pembatas
                    self::num($k['arus_pembatas'] ?? null),                    // Arus Pembatas
                    self::str($k['ratio_ct'] ?? ''),                           // Ratio CT
                    self::str($k['cosphi'] ?? ''),                             // Cosphi
                    self::str($k['pemakaian'] ?? ''),                          // Pemakaian
                    self::str($k['kode_box'] ?? ''),                           // Kode Box
                    self::str($k['nomor_map'] ?? ''),                          // Nomor Map
                    self::num($k['arus_r'] ?? null),                           // Arus R
                    self::num($k['arus_s'] ?? null),                           // Arus S
                    self::num($k['arus_t'] ?? null),                           // Arus T
                    self::num($k['tegangan_r'] ?? null),                       // Tegangan R
                    self::num($k['tegangan_s'] ?? null),                       // Tegangan S
                    self::num($k['tegangan_t'] ?? null),                       // Tegangan T
                    self::str($k['error_kwh'] ?? ''),                          // Error KWH
                    self::str($k['error_ct_r'] ?? ''),                         // Error CT R
                    self::str($k['error_ct_s'] ?? ''),                         // Error CT S
                    self::str($k['error_ct_t'] ?? ''),                         // Error CT T
                    self::str($k['input_tegangan'] ?? ''),                     // Input Tegangan
                    self::num($k['wbp'] ?? null),                              // WBP
                    self::num($k['lwbp1'] ?? null),                            // LWBP1
                    self::num($k['lwbp2'] ?? null),                            // LWBP2
                    self::num($k['total'] ?? null),                            // Total
                    self::num($k['kvarh'] ?? null),                            // kVarh
                    self::str($k['pintu_luar_atas'] ?? ''),                    // Pintu Luar Atas
                    self::str($k['pintu_luar_bawah'] ?? ''),                   // Pintu Luar Bawah
                    self::str($k['terminal_kwh'] ?? ''),                       // Terminal kWh
                    self::str($k['modem'] ?? ''),                              // Modem
                    self::str($k['peruntukan'] ?? ''),                         // Peruntukan
                    self::str($k['kesimpulan'] ?? ''),                         // Kesimpulan
                    self::str($k['created_at'] ?? ''),                         // Tanggal
                    self::str($k['petugas'] ?? ''),                            // Petugas
                ];
            }
        } while (count($rows) === $chunk);
    }

    public static function kegiatanFilename(array $instansi, string $dari, string $sampai): string
    {
        $d = $dari !== '' ? $dari : 'awal';
        $s = $sampai !== '' ? $sampai : 'akhir';
        return 'export_kegiatan_' . self::safeKode($instansi) . '_' . $d . '_' . $s . '.csv';
    }

    /* ------------------------------------------------------------------ */
    /* Helper                                                              */
    /* ------------------------------------------------------------------ */

    private static function safeKode(array $instansi): string
    {
        $kode = (string) ($instansi['kode'] ?? 'instansi');
        $kode = preg_replace('/[^A-Za-z0-9_-]/', '_', $kode) ?? 'instansi';
        return $kode;
    }

    private static function str($value): string
    {
        $v = (string) ($value ?? '');
        if (strcasecmp(trim($v), 'null') === 0) {
            return '';
        }
        return trim($v);
    }

    private static function num($value): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        $f = (float) $value;
        if (abs($f - round($f)) < 1e-9) {
            return (string) (int) round($f);
        }
        $s = rtrim(rtrim(number_format($f, 4, '.', ''), '0'), '.');
        return $s;
    }

    /**
     * Streaming satu file CSV ke output (dipakai controller).
     * $rows boleh array biasa atau Generator (dibaca bertahap agar hemat memori).
     *
     * @param iterable $rows
     */
    public static function stream(string $filename, array $headers, iterable $rows): void
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        @set_time_limit(0);
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('Pragma: no-cache');
        header('X-Content-Type-Options: nosniff');

        $out = fopen('php://output', 'wb');
        if ($out === false) {
            return;
        }
        // BOM UTF-8 agar Excel membaca karakter dengan benar
        fwrite($out, "\xEF\xBB\xBF");
        Csv::writeRow($out, $headers);
        foreach ($rows as $row) {
            Csv::writeRow($out, array_map([self::class, 'guardFormula'], $row));
        }
        fclose($out);
    }

    /**
     * Cegah formula injection Excel untuk sel yang diawali =, +, @ (tanda '-' tidak diubah
     * agar koordinat negatif & tanda strip pada data lama tetap apa adanya).
     */
    public static function guardFormula($value): string
    {
        $v = (string) $value;
        if ($v !== '' && in_array($v[0], ['=', '+', '@'], true)) {
            return "'" . $v;
        }
        return $v;
    }
}
