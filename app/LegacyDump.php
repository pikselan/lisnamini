<?php
/**
 * Pembaca dump SQL legacy (database lama) untuk migrasi ke database tunggal.
 *
 * Mendukung dua bentuk:
 *  1. Dump SQL standar MySQL/MariaDB — `USE db;`, `CREATE TABLE`, `INSERT INTO t VALUES (...),(...);`
 *     atau `INSERT INTO t (kolom, ...) VALUES (...)`.
 *  2. Bagian "data dipertahankan" hasil edit (dipakai file database-2026-09-26_edited.sql):
 *     tuple tanpa koma `('v1''v2''v3')` yang hanya memuat kolom berisi nilai dengan urutan kolom
 *     sesuai skema. Baris seperti ini disejajarkan otomatis ke kolom tabel lewat `align()`.
 *
 * Tidak mengeksekusi SQL dump — hanya mengekstrak skema + baris data menjadi array PHP.
 */
class LegacyDump
{
    /** @var string[] nama jenis kegiatan dari master (untuk skor kolom kegiatan_jenis) */
    private static array $jenisNames = [];

    /** @param string[] $names */
    public static function setJenisNames(array $names): void
    {
        self::$jenisNames = array_values(array_map('strval', $names));
    }

    /**
     * @return array{
     *   tables: array<string,array<string,string[]>>,   // db => table => kolom
     *   inserts: array<int,array{db:?string,table:string,columns:?string[],rows:array<int,array<int,?string>>}>
     * }
     */
    public static function parse(string $path): array
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException('File dump tidak ditemukan: ' . $path);
        }
        $fh = fopen($path, 'rb');
        if (!$fh) {
            throw new RuntimeException('File dump tidak dapat dibuka: ' . $path);
        }

        $out = ['tables' => [], 'inserts' => []];
        $currentDb = null;
        $pending = null;   // ['db','table','columns','buf','rows'] — bagian INSERT yang sedang dikumpulkan
        $lineNo = 0;

        $finish = static function () use (&$pending, &$out): void {
            if ($pending === null) {
                return;
            }
            $buf = $pending['buf'];
            // buang akhiran ';' dan spasi
            $buf = rtrim($buf);
            if ($buf !== '' && substr($buf, -1) === ';') {
                $buf = rtrim(substr($buf, 0, -1));
            }
            if ($buf !== '') {
                $rows = self::parseValues($buf);
                if ($rows) {
                    $out['inserts'][] = [
                        'db'      => $pending['db'],
                        'table'   => $pending['table'],
                        'columns' => $pending['columns'],
                        'rows'    => $rows,
                    ];
                }
            }
            $pending = null;
        };

        while (($line = fgets($fh)) !== false) {
            $lineNo++;
            $t = trim($line);
            if ($pending !== null) {
                $pending['buf'] .= "\n" . $line;
                // akhir statement: baris (di luar kutip) berakhir dengan ';'
                if (self::lineEndsStatement($pending['buf'])) {
                    $finish();
                }
                continue;
            }
            if ($t === '' || strpos($t, '--') === 0) {
                continue;
            }
            if (preg_match('/^USE\s+`([^`]+)`\s*;/i', $t, $m)) {
                $currentDb = $m[1];
                continue;
            }
            if (preg_match('/^CREATE TABLE\s+(?:IF NOT EXISTS\s+)?`([^`]+)`/i', $t, $m)) {
                $table = $m[1];
                $cols = [];
                while (($l2 = fgets($fh)) !== false) {
                    $lineNo++;
                    $t2 = ltrim((string) $l2);
                    if ($t2 !== '' && $t2[0] === ')') {
                        break;
                    }
                    if ($t2 !== '' && $t2[0] === '`') {
                        $end = strpos($t2, '`', 1);
                        if ($end !== false) {
                            $cols[] = substr($t2, 1, $end - 1);
                        }
                    }
                }
                $out['tables'][(string) $currentDb][$table] = $cols;
                continue;
            }
            if (preg_match('/^INSERT INTO\s+`([^`]+)`\s*(?:\(([^)]*)\))?\s*VALUES\s*(.*)$/is', $t, $m)) {
                $table = $m[1];
                $colList = null;
                if (isset($m[2]) && trim((string) $m[2]) !== '') {
                    $colList = array_map(static function (string $c): string {
                        return trim(trim($c), '` ');
                    }, explode(',', (string) $m[2]));
                }
                $pending = [
                    'db'      => $currentDb,
                    'table'   => $table,
                    'columns' => $colList,
                    'buf'     => (string) $m[3],
                ];
                if (self::lineEndsStatement($pending['buf'])) {
                    $finish();
                }
                continue;
            }
        }
        fclose($fh);
        $finish();

        return $out;
    }

    /**
     * Apakah buffer statement INSERT sudah berakhir (';' di luar string)?
     */
    private static function lineEndsStatement(string $buf): bool
    {
        $t = rtrim($buf);
        if ($t === '' || substr($t, -1) !== ';') {
            return false;
        }
        return true;
    }

    /**
     * Pecah teks VALUES (tanpa kata VALUES) menjadi daftar baris (tuple).
     * Mendukung format standar `('a','b'),('c','d')` dan format hasil edit `('a''b''c')`.
     *
     * @return array<int,array<int,?string>>
     */
    public static function parseValues(string $text): array
    {
        $text = trim($text);
        if ($text === '') {
            return [];
        }
        // Format hasil edit: pemisah antar-field adalah dua kutip tunggal berdempet (`''`)
        // tanpa koma, sehingga jumlah `''` jauh lebih banyak daripada `','`.
        if (substr_count($text, "''") > substr_count($text, "','")) {
            return self::parseQuirkyValues($text);
        }
        return self::parseStandardValues($text);
    }

    /**
     * Parser tuple SQL standar: ('a', 'b', NULL, 12.5), (...).
     * @return array<int,array<int,?string>>
     */
    private static function parseStandardValues(string $text): array
    {
        $rows = [];
        $len = strlen($text);
        $i = 0;
        while ($i < $len) {
            $cur = $text[$i];
            if ($cur === '(') {
                $i++;
                $row = [];
                $field = null;
                while ($i <= $len) {
                    // skip whitespace
                    while ($i < $len && ($text[$i] === ' ' || $text[$i] === "\t" || $text[$i] === "\n" || $text[$i] === "\r")) {
                        $i++;
                    }
                    if ($i >= $len) {
                        break;
                    }
                    $c = $text[$i];
                    if ($c === "'") {
                        $i++;
                        $buf = '';
                        while ($i < $len) {
                            $ch = $text[$i];
                            if ($ch === '\\' && $i + 1 < $len) {
                                $buf .= $text[$i + 1];
                                $i += 2;
                                continue;
                            }
                            if ($ch === "'") {
                                if ($i + 1 < $len && $text[$i + 1] === "'") {
                                    $buf .= "'";
                                    $i += 2;
                                    continue;
                                }
                                $i++;
                                break;
                            }
                            $buf .= $ch;
                            $i++;
                        }
                        $field = $buf;
                    } else {
                        $start = $i;
                        while ($i < $len && $text[$i] !== ',' && $text[$i] !== ')') {
                            $i++;
                        }
                        $raw = trim(substr($text, $start, $i - $start));
                        $field = (strcasecmp($raw, 'NULL') === 0 || $raw === '') ? null : $raw;
                    }
                    $row[] = $field;
                    while ($i < $len && ($text[$i] === ' ' || $text[$i] === "\t")) {
                        $i++;
                    }
                    if ($i < $len && $text[$i] === ',') {
                        $i++;
                        continue;
                    }
                    if ($i < $len && $text[$i] === ')') {
                        $i++;
                        break;
                    }
                    // akhir data tak terduga
                    break;
                }
                $rows[] = $row;
                continue;
            }
            $i++;
        }
        return $rows;
    }

    /**
     * Parser format hasil edit: ('nilai1''nilai2''nilai3'),(...).
     * Tiap nilai diapit tanda kutip tunggal dan dipisahkan `''` tanpa koma.
     * @return array<int,array<int,?string>>
     */
    private static function parseQuirkyValues(string $text): array
    {
        $rows = [];
        $len = strlen($text);
        $i = 0;
        while ($i < $len) {
            $open = strpos($text, "('", $i);
            if ($open === false) {
                break;
            }
            $start = $open + 2;
            $end = strpos($text, "')", $start);
            if ($end === false) {
                break;
            }
            $content = substr($text, $start, $end - $start);
            $rows[] = explode("''", $content);
            $i = $end + 2;
        }
        return $rows;
    }

    /* ------------------------------------------------------------------ */
    /* Penjajaran nilai → kolom (untuk baris tanpa daftar kolom lengkap)   */
    /* ------------------------------------------------------------------ */

    /**
     * Sejajarkan daftar nilai dengan kolom tabel secara berurutan (urutan kolom dipertahankan),
     * memakai skor kecocokan tipe/nilai. Dipakai untuk baris "data dipertahankan" yang hanya
     * memuat kolom berisi nilai.
     *
     * @param string[] $columns kolom tabel sesuai skema
     * @param array<int,?string> $values
     * @return array<string,?string> kolom => nilai (hanya yang berhasil dipetakan)
     */
    public static function align(array $columns, array $values): array
    {
        $values = array_values($values);
        $n = count($values);
        $m = count($columns);
        if ($n === 0) {
            return [];
        }
        if ($n === $m) {
            return array_combine($columns, $values) ?: [];
        }
        if ($n > $m) {
            // lebih banyak nilai daripada kolom → potong dari awal (kolom internal tidak ada di data edit)
            $values = array_slice($values, $n - $m);
            $n = $m;
        }

        $NEG = -1000000.0;
        // dp[i][j] = skor terbaik memasangkan i nilai pertama dengan j kolom pertama
        $dp = array_fill(0, $n + 1, array_fill(0, $m + 1, $NEG));
        $take = array_fill(0, $n + 1, array_fill(0, $m + 1, 0)); // 1 = nilai i dipasangkan ke kolom j
        for ($j = 0; $j <= $m; $j++) {
            $dp[0][$j] = 0.0;
        }
        for ($i = 1; $i <= $n; $i++) {
            for ($j = 1; $j <= $m; $j++) {
                // opsi 1: lewati kolom j
                $best = $dp[$i][$j - 1];
                $choice = 0;
                // opsi 2: pasangkan nilai i dengan kolom j (skor 0 tetap boleh, diberi bobot kecil)
                $sc = self::score($columns[$j - 1], $values[$i - 1]);
                if ($dp[$i - 1][$j - 1] > $NEG / 2) {
                    $cand = $dp[$i - 1][$j - 1] + $sc + 0.01;
                    if ($cand > $best) {
                        $best = $cand;
                        $choice = 1;
                    }
                }
                $dp[$i][$j] = $best;
                $take[$i][$j] = $choice;
            }
        }
        if ($dp[$n][$m] <= $NEG / 2) {
            return [];
        }
        $map = [];
        $i = $n;
        $j = $m;
        while ($i > 0 && $j > 0) {
            if ($take[$i][$j] === 1) {
                $map[$columns[$j - 1]] = $values[$i - 1];
                $i--;
                $j--;
            } else {
                $j--;
            }
        }
        // urutan kolom dipertahankan
        $ordered = [];
        foreach ($columns as $col) {
            if (array_key_exists($col, $map)) {
                $ordered[$col] = $map[$col];
            }
        }
        return $ordered;
    }

    /** Tipe semantik kolom berdasarkan nama. */
    private static function columnKind(string $col): string
    {
        if (preg_match('/^foto_/', $col)) {
            return 'photo';
        }
        if (preg_match('/_at$/', $col)) {
            return 'datetime';
        }
        if (in_array($col, ['id', 'kegiatan_id', 'pelanggan_id', 'user_id', 'role_id'], true)) {
            return 'internal';
        }
        if ($col === 'avatar') {
            return 'avatar';
        }
        if (in_array($col, ['name', 'email', 'password', 'remember_token', 'settings'], true)) {
            return 'user_' . $col;
        }
        if ($col === 'id_pelanggan') {
            return 'idpel';
        }
        if ($col === 'nomor_meter') {
            return 'meter';
        }
        if (in_array($col, ['nomor_modem', 'nomor_modem_baru'], true)) {
            return 'modem';
        }
        if (in_array($col, ['gsm', 'gsm_baru', 'telepon_pelanggan'], true)) {
            return 'phone';
        }
        if ($col === 'tarif_daya') {
            return 'tarif';
        }
        if ($col === 'koordinat') {
            return 'coord';
        }
        if ($col === 'no_ba') {
            return 'ba';
        }
        if (in_array($col, ['arus_pembatas', 'arus_r', 'arus_s', 'arus_t', 'tegangan_r', 'tegangan_s', 'tegangan_t',
                            'wbp', 'lwbp1', 'lwbp2', 'total', 'kvarh', 'bulk_stage'], true)) {
            return 'number';
        }
        return 'text';
    }

    /** Skor kecocokan satu nilai dengan satu kolom (0 = tidak cocok). */
    private static function score(string $col, $value): float
    {
        if ($value === null) {
            return 0.0;
        }
        $v = trim((string) $value);
        if ($v === '') {
            return 0.0;
        }
        $kind = self::columnKind($col);
        $isDate = (bool) preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $v);
        $isDateOnly = (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $v);
        $isNumeric = (bool) preg_match('/^-?\d+([.,]\d+)?$/', $v);
        $isPhoto = (bool) (strpos($v, 'data_kegiatans/') === 0);
        $isNullWord = (strcasecmp($v, 'null') === 0);

        if ($isNullWord) {
            return ($kind === 'text' || $kind === 'photo') ? 0.5 : 0.0;
        }

        switch ($kind) {
            case 'avatar':
                return preg_match('/\.(png|jpe?g|webp|gif)$/i', $v) ? 100.0 : 0.0;

            case 'user_email':
                return (strpos($v, '@') !== false && strpos($v, ' ') === false) ? 100.0 : 0.0;

            case 'user_password':
                return preg_match('/^\$2[aby]\$\d{2}\$/', $v) ? 100.0 : 0.0;

            case 'user_settings':
                return (strpos($v, '{') === 0) ? 100.0 : 0.0;

            case 'user_remember_token':
                return (preg_match('/^[A-Za-z0-9]{20,100}$/', $v) && !$isPhoto && !$isNumeric && strpos($v, '.') === false) ? 40.0 : 0.0;

            case 'user_name':
                return (!$isDate && !$isPhoto && !$isNumeric && strpos($v, '@') === false && preg_match('/^[A-Za-z][A-Za-z0-9 .()\'-]{1,80}$/', $v) && str_word_count($v) <= 4) ? 30.0 : 0.0;

            case 'datetime':
                if ($isDate) {
                    return 100.0;
                }
                if ($isDateOnly) {
                    return 40.0;
                }
                return 0.0;

            case 'photo':
                return $isPhoto ? 100.0 : 0.0;

            case 'coord':
                return preg_match('/^-?\d{1,3}(?:[.,]\d+)?\s*[, ]\s*-?\d{1,3}(?:[.,]\d+)?$/', $v) ? 100.0 : 0.0;

            case 'tarif':
                return preg_match('/^[A-Z]{1,2}\d\s*\/\s*\d+/i', $v) ? 100.0 : 0.0;

            case 'ba':
                if (preg_match('/BA/i', $v) && preg_match('/\d/', $v) && !$isDate) {
                    return 100.0;
                }
                if ($isNumeric && preg_match('/^\d{3,6}$/', $v)) {
                    return 60.0;
                }
                return 0.0;

            case 'idpel':
                if (preg_match('/^\d{12}$/', $v) || preg_match('/^\d{10,13}$/', $v)) {
                    return 100.0;
                }
                if (preg_match('/^\d{14,16}$/', $v)) {
                    return 25.0;
                }
                return 0.0;

            case 'modem':
                if (preg_match('/^(86|35|62)\d{13}$/', $v)) {
                    return 100.0;
                }
                if (preg_match('/^\d{14,16}$/', $v)) {
                    return 70.0;
                }
                if (preg_match('/^\d{12}$/', $v)) {
                    return 20.0;
                }
                return 0.0;

            case 'phone':
                if (preg_match('/^(\+?62|0)8\d{7,12}$/', $v)) {
                    return 100.0;
                }
                if (preg_match('/^\(?0\d{1,3}\)?[ -]?\d{6,10}$/', $v)) {
                    return 50.0;
                }
                return 0.0;

            case 'meter':
                if (preg_match('/^\d{6,13}$/', $v)) {
                    return 75.0;
                }
                return 0.0;

            case 'number':
                if ($isNumeric) {
                    // angka dengan awalan nol (00700) adalah kode (segel/pintu), bukan hasil ukur
                    if (preg_match('/^0\d{2,}$/', $v)) {
                        return 0.0;
                    }
                    return preg_match('/^\d{1,5}$/', $v) ? 50.0 : 60.0;
                }
                return 0.0;

            case 'internal':
                return 0.0;

            case 'text':
            default:
                // skor khusus berdasarkan nama kolom
                $boost = self::textBoost($col, $v, $isDate, $isNumeric, $isPhoto);
                if ($boost > 0) {
                    return $boost;
                }
                if ($isDate || $isPhoto) {
                    return 0.0;
                }
                return 10.0;
        }
    }

    /** Skor tambahan untuk kolom teks berdasarkan pola nilai khas. */
    private static function textBoost(string $col, string $v, bool $isDate, bool $isNumeric, bool $isPhoto): float
    {
        if ($isDate || $isPhoto) {
            return 0.0;
        }
        $lower = strtolower($v);
        if ($col === 'kondisi_box' && (stripos($v, 'box') === 0 || $lower === 'karatan')) {
            return 100.0;
        }
        if ($col === 'kondisi_meter' && in_array($lower, ['baik', 'blank', 'terbakar', 'rusak'], true)) {
            return 100.0;
        }
        if ($col === 'shuntrip' && in_array($lower, ['terpasang', 'tidak_terpasang', 'tidak terpasang'], true)) {
            return 100.0;
        }
        if ($col === 'pembatas' && in_array($lower, ['mcb', 'mccb', 'relay', 'nh fuse', 'nh', 'fuse'], true)) {
            return 100.0;
        }
        if ($col === 'pemakaian' && in_array($lower, ['isi', 'kosong'], true)) {
            return 100.0;
        }
        if (in_array($col, ['pintu_luar_atas', 'pintu_luar_bawah'], true)) {
            if (preg_match('/^0\d{2,}$/', $v) || preg_match('/^\d{3,8}$/', $v)) {
                return 65.0;
            }
            return 0.0;
        }
        if (in_array($col, ['data_box', 'nomor_box'], true)) {
            if (preg_match('/^\d{2,8}(,\s*\d{2,8})*,?$/', $v)) {
                return 70.0;
            }
            return 0.0;
        }
        if ($col === 'nomor_urut') {
            if (preg_match('/^\d{1,4}$/', $v)) {
                return 20.0;
            }
            return 0.0;
        }
        if ($col === 'peruntukan') {
            if (preg_match('/^[A-Za-z0-9][A-Za-z0-9 .()\/&,-]{2,40}$/', $v) && str_word_count($v) <= 5 && !$isNumeric) {
                return 35.0;
            }
            return 0.0;
        }
        if ($col === 'kesimpulan') {
            if (str_word_count($v) >= 3 || mb_strlen($v) >= 25) {
                return 45.0;
            }
            return 0.0;
        }
        if (in_array($col, ['terminal_kwh', 'modem', 'input_tegangan', 'data_sesudah'], true)) {
            if (preg_match('/(kwh|modem|tegangan|terminal)/i', $v)) {
                return 30.0;
            }
            return 0.0;
        }
        if ($col === 'kondisi_sr' && in_array($lower, ['transparan', 'dalam_bangunan', 'dalam bangunan'], true)) {
            return 100.0;
        }
        if (in_array($col, ['provider', 'provider_baru'], true) && in_array($lower, ['xl', 'telkomsel', 'indosat', 'im3', 'tri', 'smartfren', 'axis', 'by.u', 'pln'], true)) {
            return 90.0;
        }
        if ($col === 'kegiatan_jenis') {
            foreach (self::$jenisNames as $jn) {
                if (strcasecmp($jn, $v) === 0) {
                    return 150.0;
                }
            }
            if (preg_match('/^(ganti|gnti|pasang|restart|reset|perbaikan|pemeriksaan)/i', $v)) {
                return 95.0;
            }
        }
        if ($col === 'petugas') {
            if (preg_match('/^(ganti|gnti|pasang|restart|reset|perbaikan|pemeriksaan)/i', $v)) {
                return 0.0;
            }
            if (preg_match('/^[A-Za-z][A-Za-z.\' ]{2,29}$/', $v) && !$isNumeric && str_word_count($v) <= 3) {
                return 40.0;
            }
        }
        if (in_array($col, ['error_kwh', 'error_ct_r', 'error_ct_s', 'error_ct_t'], true)) {
            if (preg_match('/^[+-]\s?\d+([.,]\d+)?$/', $v)) {
                return 95.0;
            }
            if (preg_match('/^\d+,\d{1,4}$/', $v)) {
                return 15.0;
            }
        }
        if (in_array($col, ['segel_lama', 'segel_baru'], true)) {
            if (preg_match('/(AMR|segel|P2TL|TNGA|Tnga)/i', $v)) {
                return 70.0;
            }
            if (preg_match('/^0\d{2,}$/', $v) || preg_match('/^\d{2,8}(,\s*\d{2,8})*$/', $v)) {
                return 55.0;
            }
            return 0.0;
        }
        if (in_array($col, ['ratio_ct'], true) && preg_match('/^\d+\s*\/\s*\d+[A-Za-z]?$/', $v)) {
            return 90.0;
        }
        if (in_array($col, ['cosphi'], true) && preg_match('/^0?[.,]\d{1,3}$/', $v)) {
            return 80.0;
        }
        if ($col === 'nomor_urut' && $isNumeric && preg_match('/^\d{1,4}$/', $v)) {
            return 25.0;
        }
        if (in_array($col, ['nama', 'alamat'], true)) {
            if ($col === 'alamat' && preg_match('/\b(JL|KP|PR|DK|KEC|RU|PE|PERG|BLOK|BLK|RT|RW|KM|JALAN)\b/i', $v)) {
                return 70.0;
            }
            if ($col === 'nama' && preg_match('/^[A-Z0-9][A-Za-z0-9.,()\'& -]{2,}$/', $v) && !$isNumeric && preg_match('/[A-Za-z]{2,}/', $v)) {
                return 35.0;
            }
        }
        return 0.0;
    }

    /**
     * Rapikan nilai hasil migrasi: string "null" (huruf apa pun) → null; trim spasi.
     */
    public static function cleanValue($value): ?string
    {
        if ($value === null) {
            return null;
        }
        $v = trim((string) $value);
        if ($v === '' || strcasecmp($v, 'null') === 0) {
            return null;
        }
        return $v;
    }
}
