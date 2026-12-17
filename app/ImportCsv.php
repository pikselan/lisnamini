<?php
/**
 * Import data pelanggan dari CSV (upsert per id_pelanggan, per instansi).
 *
 * Header mengikuti file contoh `import_data_pelanggan_terbaru.csv`:
 *   BERKAS;NOMOR BOX;NOMOR URUT;ID PELANGGAN;NAME;ADDRESS;TARIF;DAYA;NO METER;MERK METER;
 *   TYPE METER;NO COMM DEVICE;MERK COMM DEVICE;TYPE COMM DEVICE;NO SIM;PROVIDER;KODE BOX;NOMOR MAP
 *
 * Alias header format export (`ID Pel`, `Nama Pelanggan`, `Nomor Modem`, ...) juga dikenali
 * sehingga file hasil export dapat diimpor ulang.
 *
 * Aturan:
 *  - delimiter dideteksi otomatis (`;` atau `,`), BOM UTF-8 diabaikan
 *  - baris tanpa ID PELANGGAN / baris kosong dilewati (skipped)
 *  - ID PELANGGAN sudah ada di instansi → update (hanya kolom yang berisi nilai; kolom kosong
 *    di CSV tidak menimpa data lama); belum ada → insert
 *  - pelanggan yang pernah dihapus (soft delete) dipulihkan (deleted_at = NULL)
 *  - notasi ilmiah pada ID/nomor (mis. "8.66496E+14") diubah ke bentuk angka biasa
 *
 * Performa: daftar pelanggan yang ada dimuat sekali di awal (1 query), baris baru ditampung
 * lalu di-INSERT batch (100 baris per perintah) sehingga ribuan baris selesai dalam hitungan
 * detik. Import tidak memakai transaksi database — baris yang gagal hanya dilewati dan
 * dilaporkan, baris lain tetap masuk.
 */
class ImportCsv
{
    public const MAX_FILE_SIZE = 20 * 1024 * 1024; // 20 MB

    /** Jumlah baris baru per INSERT batch. */
    private const INSERT_BATCH_SIZE = 100;

    /** Batas panjang kolom (mengikuti struktur tabel pelanggans). */
    private const MAX_LENGTH = [
        'id_pelanggan' => 64,
        'nama'         => 255,
        'nomor_meter'  => 255,
        'merk_meter'   => 255,
        'type_meter'   => 255,
        'gsm'          => 255,
        'provider'     => 255,
        'nomor_modem'  => 255,
        'merk_modem'   => 255,
        'type_modem'   => 255,
        'tarif_daya'   => 255,
        'berkas'       => 255,
        'nomor_box'    => 255,
        'nomor_urut'   => 255,
        'kode_box'     => 255,
        'nomor_map'    => 255,
    ];

    /** Kolom yang nilainya bisa berupa angka panjang (rawan notasi ilmiah dari Excel). */
    private const NUMERIC_TEXT_FIELDS = ['id_pelanggan', 'nomor_meter', 'nomor_modem', 'gsm'];

    /** Kolom tabel pelanggans yang bisa diperbarui lewat import. */
    private const UPDATE_COLUMNS = [
        'nama', 'alamat', 'nomor_meter', 'merk_meter', 'type_meter', 'gsm', 'provider',
        'nomor_modem', 'merk_modem', 'type_modem', 'tarif_daya', 'berkas',
        'nomor_box', 'nomor_urut', 'kode_box', 'nomor_map',
    ];

    /** Header CSV (dinormalisasi) => field internal. */
    private const HEADER_MAP = [
        // format import_data_pelanggan_terbaru.csv
        'BERKAS'            => 'berkas',
        'NOMOR BOX'         => 'nomor_box',
        'NOMOR URUT'        => 'nomor_urut',
        'ID PELANGGAN'      => 'id_pelanggan',
        'NAME'              => 'nama',
        'ADDRESS'           => 'alamat',
        'TARIF'             => 'tarif',
        'DAYA'              => 'daya',
        'NO METER'          => 'nomor_meter',
        'MERK METER'        => 'merk_meter',
        'TYPE METER'        => 'type_meter',
        'NO COMM DEVICE'    => 'nomor_modem',
        'MERK COMM DEVICE'  => 'merk_modem',
        'TYPE COMM DEVICE'  => 'type_modem',
        'NO SIM'            => 'gsm',
        'PROVIDER'          => 'provider',
        'KODE BOX'          => 'kode_box',
        'NOMOR MAP'         => 'nomor_map',
        // alias format export_semua_data_pelanggan.csv
        'ID PEL'            => 'id_pelanggan',
        'NAMA PELANGGAN'    => 'nama',
        'ALAMAT'            => 'alamat',
        'NOMOR METER'       => 'nomor_meter',
        'TIPE METER'        => 'type_meter',
        'NOMOR MODEM'       => 'nomor_modem',
        'MERK MODEM'        => 'merk_modem',
        'TIPE MODEM'        => 'type_modem',
        'PROVIDER GSM'      => 'provider',
        'NOMOR GSM'         => 'gsm',
    ];

    /** Header CSV template (18 kolom, sama dengan file contoh). */
    public const TEMPLATE_HEADERS = [
        'BERKAS', 'NOMOR BOX', 'NOMOR URUT', 'ID PELANGGAN', 'NAME', 'ADDRESS', 'TARIF', 'DAYA',
        'NO METER', 'MERK METER', 'TYPE METER', 'NO COMM DEVICE', 'MERK COMM DEVICE', 'TYPE COMM DEVICE',
        'NO SIM', 'PROVIDER', 'KODE BOX', 'NOMOR MAP',
    ];

    /**
     * Import file CSV pelanggan ke instansi aktif.
     *
     * @param array $instansi baris instansi (prefix_tabel)
     * @param string $filePath path absolut file CSV (temporary upload)
     * @param string $originalName nama file asli (untuk log)
     * @param array $actor user pelaku
     * @return array{total:int,inserted:int,updated:int,skipped:int,errors:array<int,array{line:int,message:string}>,delimiter:string,headers:array<int,string>}
     */
    public static function import(array $instansi, string $filePath, string $originalName, array $actor): array
    {
        $db = Database::instance();
        $table = Pelanggan::table($instansi);
        $instansiId = (int) $instansi['id'];

        $handle = @fopen($filePath, 'rb');
        if (!$handle) {
            throw new RuntimeException('File CSV tidak dapat dibuka.');
        }

        @set_time_limit(0);
        ignore_user_abort(true);

        $firstLine = (string) fgets($handle);
        rewind($handle);
        $delimiter = Csv::detectDelimiter(Csv::stripBom($firstLine));

        $rawHeaders = fgetcsv($handle, 0, $delimiter, '"', '');
        if (!is_array($rawHeaders) || !$rawHeaders) {
            fclose($handle);
            throw new RuntimeException('File CSV kosong atau header tidak terbaca.');
        }
        $headers = [];
        $colMap = []; // indeks kolom => field internal
        foreach ($rawHeaders as $i => $h) {
            $norm = Csv::normalizeHeader($h);
            $headers[] = $norm;
            if (isset(self::HEADER_MAP[$norm])) {
                $colMap[$i] = self::HEADER_MAP[$norm];
            }
        }
        if (!in_array('id_pelanggan', $colMap, true)) {
            fclose($handle);
            throw new RuntimeException('Kolom "ID PELANGGAN" tidak ditemukan di baris header CSV. Gunakan template yang tersedia.');
        }

        $summary = [
            'total'     => 0,
            'inserted'  => 0,
            'updated'   => 0,
            'skipped'   => 0,
            'errors'    => [],
            'delimiter' => $delimiter,
            'headers'   => $headers,
        ];
        $maxErrors = 50;
        $lineNo = 1;          // baris header = baris 1

        // Peta pelanggan yang sudah ada: id_pelanggan => ['id' => int, 'deleted_at' => ?string].
        // Dimuat sekali di awal agar tidak ada SELECT per baris.
        $existingMap = self::loadExistingMap($table);
        $pending = [];              // antrean baris baru: [id_pelanggan => data]
        $pendingOrder = [];         // urutan id_pelanggan pada antrean insert
        $pendingUpdates = [];       // antrean baris lama: [id_pelanggan => ['id','restore','data']]
        $pendingUpdateOrder = [];   // urutan id_pelanggan pada antrean update

        while (($row = fgetcsv($handle, 0, $delimiter, '"', '')) !== false) {
            $lineNo++;
            // fgetcsv mengembalikan [null] untuk baris kosong
            if ($row === [null] || $row === false) {
                continue;
            }
            // lewati baris yang seluruh selnya kosong
            if (trim(implode('', array_map('strval', $row))) === '') {
                continue;
            }
            $summary['total']++;

            try {
                $data = self::rowToData($row, $colMap);
                $idPel = $data['id_pelanggan'] ?? '';
                if ($idPel === '') {
                    $summary['skipped']++;
                    continue;
                }
                if (isset($existingMap[$idPel])) {
                    // Baris lama → antrean UPDATE batch (baris terakhir di file menang bila duplikat)
                    if (!isset($pendingUpdates[$idPel])) {
                        $pendingUpdateOrder[] = $idPel;
                    }
                    $pendingUpdates[$idPel] = [
                        'id'          => (int) $existingMap[$idPel]['id'],
                        'restore'     => !empty($existingMap[$idPel]['deleted_at']),
                        'data'        => $data,
                    ];
                    if (count($pendingUpdates) >= self::INSERT_BATCH_SIZE) {
                        $ok = self::flushUpdates($table, $pendingUpdates, $pendingUpdateOrder);
                        $summary['updated'] += $ok;
                        $summary['skipped'] += max(0, count($pendingUpdates) - $ok);
                        $pendingUpdates = [];
                        $pendingUpdateOrder = [];
                    }
                    continue;
                }
                // Baris baru → tampung di antrean batch. Duplikat di dalam file yang sama
                // menimpa baris antrean sebelumnya (baris terakhir menang).
                if (!isset($pending[$idPel])) {
                    $pendingOrder[] = $idPel;
                }
                $pending[$idPel] = $data;
                if (count($pending) >= self::INSERT_BATCH_SIZE) {
                    $ok = self::flushInserts($table, $instansiId, $pending, $pendingOrder);
                    $summary['inserted'] += $ok;
                    $summary['skipped'] += max(0, count($pending) - $ok);
                    $pending = [];
                    $pendingOrder = [];
                }
            } catch (Throwable $e) {
                $summary['skipped']++;
                if (count($summary['errors']) < $maxErrors) {
                    $summary['errors'][] = ['line' => $lineNo, 'message' => $e->getMessage()];
                }
            }
        }
        fclose($handle);

        // Sisa antrean update
        if ($pendingUpdates) {
            try {
                $ok = self::flushUpdates($table, $pendingUpdates, $pendingUpdateOrder);
                $summary['updated'] += $ok;
                $summary['skipped'] += max(0, count($pendingUpdates) - $ok);
            } catch (Throwable $e) {
                $summary['skipped'] += count($pendingUpdates);
                if (count($summary['errors']) < $maxErrors) {
                    $summary['errors'][] = ['line' => $lineNo, 'message' => $e->getMessage()];
                }
            }
        }

        // Sisa antrean insert
        if ($pending) {
            try {
                $ok = self::flushInserts($table, $instansiId, $pending, $pendingOrder);
                $summary['inserted'] += $ok;
                $summary['skipped'] += max(0, count($pending) - $ok);
            } catch (Throwable $e) {
                $summary['skipped'] += count($pending);
                if (count($summary['errors']) < $maxErrors) {
                    $summary['errors'][] = ['line' => $lineNo, 'message' => $e->getMessage()];
                }
            }
        }

        // Catat ringkasan import
        try {
            $db->insert('import_logs', [
                'user_id'     => (int) ($actor['id'] ?? 0) ?: null,
                'instansi_id' => $instansiId,
                'filename'    => mb_substr($originalName, 0, 255),
                'total'       => $summary['total'],
                'inserted'    => $summary['inserted'],
                'updated'     => $summary['updated'],
                'skipped'     => $summary['skipped'],
                'created_at'  => now(),
            ]);
        } catch (Throwable $e) {
            // log import tidak boleh menggagalkan import
        }
        Audit::log('pelanggan.import', $table, null, [
            'filename' => $originalName,
            'total'    => $summary['total'],
            'inserted' => $summary['inserted'],
            'updated'  => $summary['updated'],
            'skipped'  => $summary['skipped'],
        ], $actor);

        return $summary;
    }

    /**
     * Muat peta pelanggan yang sudah ada di instansi: id_pelanggan => [id, deleted_at].
     * Bila ada lebih dari satu baris dengan id_pelanggan sama, yang dipakai adalah
     * baris TERBARU (created_at paling baru, lalu id terbesar) — konsisten dengan
     * Pelanggan::findByPelangganId() yang dipakai tombol "Cek" di form kegiatan.
     */
    private static function loadExistingMap(string $table): array
    {
        $db = Database::instance();
        $map = [];
        $chunk = 500;
        $lastId = 0;
        do {
            $rows = $db->query(
                "SELECT id, id_pelanggan, deleted_at, created_at FROM `$table` WHERE id > " . (int) $lastId . " ORDER BY id ASC LIMIT " . $chunk
            );
            foreach ($rows as $r) {
                $lastId = (int) $r['id'];
                $key = (string) $r['id_pelanggan'];
                if ($key === '') {
                    continue;
                }
                $created = (string) ($r['created_at'] ?? '');
                if (!isset($map[$key])
                    || $created > (string) $map[$key]['created_at']
                    || ($created === (string) $map[$key]['created_at'] && (int) $r['id'] > (int) $map[$key]['id'])) {
                    $map[$key] = ['id' => (int) $r['id'], 'deleted_at' => $r['deleted_at'] ?? null, 'created_at' => $created];
                }
            }
        } while (count($rows) === $chunk);
        return $map;
    }

    /**
     * UPDATE batch untuk pelanggan yang sudah ada. Kolom yang tidak berisi nilai di CSV
     * tidak menimpa data lama (COALESCE dengan nilai lama). Mengembalikan jumlah baris diproses.
     */
    private static function flushUpdates(string $table, array $pending, array $order): int
    {
        if (!$pending) {
            return 0;
        }
        $db = Database::instance();
        $rows = [];
        $restoreIds = [];
        foreach ($order as $key) {
            if (!isset($pending[$key])) {
                continue;
            }
            $item = $pending[$key];
            $rows[] = $item;
            if (!empty($item['restore'])) {
                $restoreIds[] = (int) $item['id'];
            }
        }
        if (!$rows) {
            return 0;
        }
        $now = now();

        $chunkSize = 50; // 16 kolom x 50 baris = 800 parameter (aman di bawah batas 65535)
        $chunks = array_chunk($rows, $chunkSize);
        $updated = 0;
        $failedChunks = 0;
        foreach ($chunks as $chunk) {
            try {
                $setParts = [];
                $params = [];
                foreach (self::UPDATE_COLUMNS as $col) {
                    $case = 'CASE `id`';
                    foreach ($chunk as $item) {
                        $case .= ' WHEN ' . (int) $item['id'] . ' THEN ?';
                        $value = $item['data'][$col] ?? '';
                        $params[] = $value === '' ? null : $value;
                    }
                    $case .= ' END';
                    $setParts[] = "`$col` = COALESCE($case, `$col`)";
                }
                $setParts[] = '`updated_at` = ?';
                $params[] = $now;
                $chunkRestore = [];
                foreach ($chunk as $item) {
                    if (!empty($item['restore'])) {
                        $chunkRestore[] = (int) $item['id'];
                    }
                }
                $setParts[] = '`deleted_at` = CASE WHEN `id` IN (' . implode(',', array_map('intval', $chunkRestore ?: [0])) . ') THEN NULL ELSE `deleted_at` END';
                $idList = implode(',', array_map(static function ($item) {
                    return (int) $item['id'];
                }, $chunk));
                $sql = "UPDATE `$table` SET " . implode(', ', $setParts) . " WHERE `id` IN ($idList)";
                $db->execute($sql, $params);
                $updated += count($chunk);
            } catch (Throwable $e) {
                $failedChunks++;
            }
        }
        if ($failedChunks === 0) {
            return $updated;
        }
        // Ada chunk yang gagal → ulangi per baris untuk seluruh baris agar baris lain tetap terproses
        {
            $updated = 0;
            foreach ($rows as $item) {
                $update = [];
                foreach (self::UPDATE_COLUMNS as $col) {
                    if (isset($item['data'][$col]) && $item['data'][$col] !== '') {
                        $update[$col] = $item['data'][$col];
                    }
                }
                $update['updated_at'] = $now;
                if (!empty($item['restore'])) {
                    $update['deleted_at'] = null;
                }
                try {
                    $db->update($table, $update, 'id = ?', [(int) $item['id']]);
                    $updated++;
                } catch (Throwable $inner) {
                    // lewati baris yang gagal
                }
            }
            return $updated;
        }
    }

    /**
     * INSERT batch untuk baris baru. Mengembalikan jumlah baris yang berhasil di-insert.
     */
    private static function flushInserts(string $table, int $instansiId, array $pending, array $pendingOrder): int
    {
        if (!$pending) {
            return 0;
        }
        $db = Database::instance();
        $now = now();

        $rows = [];
        foreach ($pendingOrder as $key) {
            if (isset($pending[$key])) {
                $rows[] = $pending[$key];
            }
        }
        if (!$rows) {
            return 0;
        }

        $cols = [];
        foreach ($rows as $row) {
            foreach (array_keys($row) as $c) {
                $cols[$c] = true;
            }
        }
        $cols['instansi_id'] = true;
        $cols['created_at'] = true;
        $cols['updated_at'] = true;
        $cols = array_keys($cols);

        $colSql = '`' . implode('`,`', $cols) . '`';
        $rowPh = '(' . implode(',', array_fill(0, count($cols), '?')) . ')';
        $values = [];
        foreach ($rows as $row) {
            foreach ($cols as $c) {
                if ($c === 'instansi_id') {
                    $values[] = $instansiId;
                } elseif ($c === 'created_at' || $c === 'updated_at') {
                    $values[] = $now;
                } else {
                    $values[] = $row[$c] ?? null;
                }
            }
        }
        $sql = "INSERT INTO `$table` ($colSql) VALUES " . implode(',', array_fill(0, count($rows), $rowPh));
        try {
            $db->execute($sql, $values);
            return count($rows);
        } catch (Throwable $e) {
            // Satu baris bermasalah menggagalkan seluruh batch → ulangi per baris
            // agar baris lain tetap masuk; baris gagal dilewati.
            $inserted = 0;
            foreach ($rows as $row) {
                $single = [];
                foreach ($cols as $c) {
                    if ($c === 'instansi_id') {
                        $single[$c] = $instansiId;
                    } elseif ($c === 'created_at' || $c === 'updated_at') {
                        $single[$c] = $now;
                    } else {
                        $single[$c] = $row[$c] ?? null;
                    }
                }
                try {
                    $db->insert($table, $single);
                    $inserted++;
                } catch (Throwable $inner) {
                    // lewati baris yang gagal
                }
            }
            return $inserted;
        }
    }

    /**
     * Ubah satu baris CSV menjadi array field => nilai bersih.
     */
    private static function rowToData(array $row, array $colMap): array
    {
        $data = [];
        foreach ($colMap as $idx => $field) {
            $cell = $row[$idx] ?? '';
            if (!mb_check_encoding((string) $cell, 'UTF-8')) {
                $cell = mb_convert_encoding((string) $cell, 'UTF-8', 'Windows-1252');
            }
            $value = Csv::cleanValue($cell);
            if ($value === '') {
                continue;
            }
            if (in_array($field, self::NUMERIC_TEXT_FIELDS, true) && Csv::isScientific($value)) {
                $value = Csv::expandScientific($value);
            }
            if ($field === 'alamat') {
                $value = mb_substr($value, 0, 2000);
            } elseif (isset(self::MAX_LENGTH[$field])) {
                $value = mb_substr($value, 0, self::MAX_LENGTH[$field]);
            }
            $data[$field] = $value;
        }

        // Gabungkan tarif + daya → tarif_daya ("B2/23000")
        $tarifDaya = Pelanggan::joinTarifDaya($data['tarif'] ?? '', $data['daya'] ?? '');
        unset($data['tarif'], $data['daya']);
        if ($tarifDaya !== null) {
            $data['tarif_daya'] = $tarifDaya;
        }
        return $data;
    }
}
