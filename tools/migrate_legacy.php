<?php
/**
 * Migrasi data legacy dari dump SQL ke database tunggal (lisnatel_single).
 *
 * Membaca dump SQL (mis. database-2026-09-26_edited.sql) lalu memindahkan data
 * aplikasi lama ke tabel per-instansi + tabel master aplikasi baru:
 *
 *   Tabel lama                   → Tabel baru
 *   ---------------------------    ---------------------------------------------
 *   pelanggans                  → {prefix}_pelanggans      (+ instansi_id)
 *   data_kegiatans              → {prefix}_data_kegiatans  (+ instansi_id, kegiatan_id baru)
 *   kegiatans (daftar jenis)    → {prefix}_kegiatans       (kolom `jenis` → `nama`)
 *   users                       → users                    (+ pemetaan role, user_instansi)
 *
 * Mendukung dua bentuk baris pada dump:
 *  1. dump SQL standar  : INSERT INTO `t` VALUES ('a','b'),('c','d');
 *     atau INSERT INTO `t` (`a`,`b`) VALUES (...);
 *  2. bagian "data dipertahankan" (file *_edited.sql): tuple `('v1''v2'…)` tanpa koma
 *     yang hanya memuat kolom berisi nilai → disejajarkan otomatis ke kolom tabel
 *     lewat LegacyDump::align().
 *
 * Pemakaian (CLI):
 *   php tools/migrate_legacy.php --file=database-2026-09-26_edited.sql --instansi=teluknaga_amr --dry-run
 *   php tools/migrate_legacy.php --file=... --instansi=teluknaga_amr --users
 *   php tools/migrate_legacy.php --file=... --semua --baca=db --dry-run
 *   php tools/migrate_legacy.php --file=... --instansi=cikupa_amr --only=pelanggans,kegiatans
 *
 * Keamanan migrasi ulang (idempoten — tidak redundan):
 *  - pelanggans   : duplikat per id_pelanggan → diperbarui (bukan insert baru).
 *                   Data lama yang updated_at-nya lebih lama dari data saat ini
 *                   (mis. hasil edit via UI setelah migrasi pertama) dilewati.
 *  - data_kegiatans: duplikat per kunci id_pelanggan|created_at|no_ba|kegiatan_jenis
 *                   → dilewati. Kegiatan yang diinput via UI sesudah migrasi pertama
 *                   ikut dimuat sebagai kunci, jadi dump lanjutan tidak menggandakan
 *                   kegiatan yang sudah ada; baris lama yang benar-benar belum
 *                   termigrasi tetap masuk sebagai data baru.
 *  - kegiatans/users: duplikat per nama/email → diperbarui/dilewati.
 *  - created_at kosong memakai fallback deterministik (bukan waktu migrasi)
 *    sehingga migrasi ulang pada dump yang sama tidak membuat baris baru.
 *
 * Opsi:
 *   --file=PATH            file dump SQL (wajib)
 *   --instansi=KODE        kode instansi tujuan (lihat tabel instansi)
 *   --semua                migrasi semua instansi aktif (pemetaan DB lama otomatis)
 *   --users                ikut migrasi akun users (otomatis bila --semua atau --only=users)
 *   --only=t1,t2           batasi tabel: pelanggans, data_kegiatans, kegiatans, users
 *   --baca=auto|retained|db|semua
 *                          sumber baris. auto: pakai INSERT per-DB bila ada datanya,
 *                          ditambah bagian "data dipertahankan" bila ada; jika tidak, retained.
 *   --dari-db=NAMA         paksa nama database lama di dump (untuk --baca=db)
 *   --role-default=KODE    role untuk user yang tidak bisa ditentukan (petugas|staff|admin)
 *   --no-update            lewati baris yang sudah ada (id_pelanggan / email sama)
 *   --restore              pulihkan baris soft-deleted saat bentrok dengan data lama
 *   --limit=N              batasi jumlah baris per tabel (uji coba)
 *   --dry-run              rencanakan saja, tidak menulis ke database
 *   --verbose              tampilkan detail baris
 *   --force                izinkan instansi nonaktif
 */

if (PHP_SAPI !== 'cli') {
    header('Content-Type: text/plain; charset=utf-8');
    http_response_code(403);
    echo "Tool ini hanya dapat dijalankan dari CLI.\n";
    exit(1);
}

require_once dirname(__DIR__) . '/app/bootstrap.php';

date_default_timezone_set('Asia/Jakarta');

// Dump besar (mis. lisnatel_laporan) butuh memori & waktu yang cukup.
// Baris data diproses streaming per blok INSERT sehingga pemakaian memori
// tetap kecil; batas ini hanya pengaman.
@ini_set('memory_limit', '2G');
@set_time_limit(0);

/* ------------------------------------------------------------------------- */
/* Argumen & helper                                                          */
/* ------------------------------------------------------------------------- */

$args = [];
foreach (array_slice($argv, 1) as $a) {
    if (preg_match('/^--([a-z0-9_-]+)(?:=(.*))?$/i', $a, $m)) {
        $args[strtolower($m[1])] = $m[2] ?? '1';
    }
}

$opt = static function (string $key, $default = null) use ($args) {
    return array_key_exists($key, $args) ? $args[$key] : $default;
};
$flag = static function (string $key) use ($args): bool {
    if (!array_key_exists($key, $args)) {
        return false;
    }
    return !in_array(strtolower((string) $args[$key]), ['0', 'false', 'no', 'off'], true);
};

function out(string $msg = ''): void
{
    echo $msg . PHP_EOL;
}

function fail(string $msg, int $code = 1): void
{
    fwrite(STDERR, '❌ ' . $msg . PHP_EOL);
    exit($code);
}

function clean_val($v): ?string
{
    if ($v === null) {
        return null;
    }
    $v = trim((string) $v);
    if ($v === '' || strcasecmp($v, 'null') === 0 || $v === '-') {
        return null;
    }
    return $v;
}

function to_datetime(?string $v): ?string
{
    $v = trim((string) $v);
    if ($v === '' || strpos($v, '0000-00-00') === 0) {
        return null;
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
        return $v . ' 00:00:00';
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $v)) {
        return $v . ':00';
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $v)) {
        return $v;
    }
    $ts = strtotime($v);
    return $ts ? date('Y-m-d H:i:s', $ts) : null;
}

function to_float_or_null($v): ?float
{
    $v = trim((string) $v);
    if ($v === '' || $v === '-') {
        return null;
    }
    $v = str_replace(' ', '', $v);
    if (strpos($v, ',') !== false) {
        $v = str_replace('.', '', $v);
        $v = str_replace(',', '.', $v);
    }
    return is_numeric($v) ? (float) $v : null;
}

$file      = (string) $opt('file', '');
$dryRun    = $flag('dry-run');
$verbose   = $flag('verbose');
$noUpdate  = $flag('no-update');
$restore   = $flag('restore');
$semua     = $flag('semua');
$force     = $flag('force');
$limit     = max(0, (int) $opt('limit', '0'));
$onlyRaw   = trim((string) $opt('only', ''));
$only      = $onlyRaw === '' ? [] : array_values(array_filter(array_map('trim', explode(',', strtolower($onlyRaw)))));
$withUsers = $flag('users') || $semua || in_array('users', $only, true);
$readMode  = strtolower((string) $opt('baca', 'auto'));
$roleDefault = strtolower(trim((string) $opt('role-default', 'petugas')));
$dariDb    = trim((string) $opt('dari-db', ''));

$allowedTables = ['pelanggans', 'data_kegiatans', 'kegiatans', 'users'];

if ($file === '') {
    fail("Opsi --file=PATH wajib diisi.\nContoh: php tools/migrate_legacy.php --file=database.sql --instansi=teluknaga_amr --dry-run");
}
if (!is_file($file) && is_file(LISNA_ROOT . '/' . ltrim($file, '/'))) {
    $file = LISNA_ROOT . '/' . ltrim($file, '/');
}
if (!is_file($file)) {
    fail('File dump tidak ditemukan: ' . $file);
}
foreach ($only as $o) {
    if (!in_array($o, $allowedTables, true)) {
        fail('Nilai --only tidak dikenal: ' . $o . ' (pilihan: ' . implode(', ', $allowedTables) . ')');
    }
}
if (!in_array($readMode, ['auto', 'retained', 'db', 'semua'], true)) {
    fail('Nilai --baca harus auto|retained|db|semua');
}
if (!in_array($roleDefault, ['petugas', 'staff', 'admin'], true)) {
    fail('Nilai --role-default harus petugas|staff|admin');
}

/* ------------------------------------------------------------------------- */
/* Helper database                                                           */
/* ------------------------------------------------------------------------- */

/**
 * Batch INSERT multi-baris. $rows = daftar array kolom=>nilai (kolom boleh berbeda
 * antar baris; digabung jadi satu daftar kolom, nilai kosong = NULL).
 *
 * @param array<int,array<string,mixed>> $rows
 * @return array{ok:int, failed:array<int,string>} failed = daftar pesan error per baris gagal
 */
function batch_insert(Database $db, string $table, array $rows): array
{
    if (!$rows) {
        return ['ok' => 0, 'failed' => []];
    }
    $cols = [];
    foreach ($rows as $r) {
        foreach ($r as $c => $_) {
            $cols[$c] = true;
        }
    }
    $cols = array_keys($cols);
    if (count($cols) === 0) {
        return ['ok' => 0, 'failed' => []];
    }
    $colSql = '`' . implode('`,`', $cols) . '`';
    $rowPh = '(' . implode(',', array_fill(0, count($cols), '?')) . ')';
    $params = [];
    foreach ($rows as $r) {
        foreach ($cols as $c) {
            $params[] = array_key_exists($c, $r) ? $r[$c] : null;
        }
    }
    $sql = "INSERT INTO `$table` ($colSql) VALUES " . implode(',', array_fill(0, count($rows), $rowPh));
    try {
        $db->execute($sql, $params);
        return ['ok' => count($rows), 'failed' => []];
    } catch (Throwable $e) {
        // batch gagal → ulangi per baris agar baris lain tetap masuk
        $ok = 0;
        $failed = [];
        foreach ($rows as $r) {
            try {
                $db->insert($table, $r);
                $ok++;
            } catch (Throwable $inner) {
                $failed[] = $inner->getMessage();
            }
        }
        return ['ok' => $ok, 'failed' => $failed];
    }
}

/* ------------------------------------------------------------------------- */
/* Main                                                                      */
/* ------------------------------------------------------------------------- */

try {
    $db = Database::instance();
    $instansiList = Instansi::all(false);
    if (!$instansiList) {
        fail('Tabel instansi kosong. Jalankan tools/install.php terlebih dahulu.');
    }

    /* ----- Pilih instansi target ----- */
    $targets = [];
    if ($semua) {
        foreach ($instansiList as $ins) {
            if ((int) $ins['aktif'] === 1 || $force) {
                $targets[] = $ins;
            }
        }
        if (!$targets) {
            fail('Tidak ada instansi aktif untuk dimigrasi.');
        }
    } else {
        $kode = trim((string) $opt('instansi', $opt('kode', '')));
        if ($kode === '') {
            fail("Opsi --instansi=KODE (atau --semua) wajib diisi.\nInstansi tersedia: " . implode(', ', array_column($instansiList, 'kode')));
        }
        $found = null;
        foreach ($instansiList as $ins) {
            if (strcasecmp($ins['kode'], $kode) === 0) {
                $found = $ins;
                break;
            }
        }
        if (!$found) {
            fail('Instansi tidak ditemukan: ' . $kode . "\nInstansi tersedia: " . implode(', ', array_column($instansiList, 'kode')));
        }
        if ((int) $found['aktif'] !== 1 && !$force) {
            fail('Instansi "' . $found['kode'] . '" nonaktif. Gunakan --force bila memang ingin migrasi ke instansi ini.');
        }
        $targets[] = $found;
    }

    out('AMR dan Assessment Lisna — migrasi data legacy');
    out('File dump : ' . $file);
    out('Mode      : ' . ($dryRun ? 'DRY-RUN (tidak menulis ke database)' : 'EKSEKUSI'));
    if ($only) {
        out('Tabel     : ' . implode(', ', $only));
    }
    out('');

    /* ----- Pindai dump (skema + metadata blok, tanpa memuat nilai baris) ----- */
    $t0 = microtime(true);
    $scan = LegacyDump::scan($file);
    $tables = $scan['tables'];
    $blockMetas = $scan['blocks'];
    out(sprintf('Dump terpindai dalam %.2f dtk: %d tabel, %d blok INSERT. Baris data dibaca streaming per blok.', microtime(true) - $t0, count($tables), count($blockMetas)));
    if (!$blockMetas) {
        fail('Tidak ada data INSERT yang bisa dibaca dari dump.');
    }

    try {
        $jenisNames = array_column($db->query('SELECT nama FROM jenis_kegiatan ORDER BY urutan ASC, id ASC'), 'nama');
        LegacyDump::setJenisNames($jenisNames);
    } catch (Throwable $e) {
        // abaikan
    }

    // Indeks metadata blok INSERT: $hasBlock[db][table] = true (tanpa nilai baris)
    $hasBlock = [];
    foreach ($blockMetas as $meta) {
        $hasBlock[(string) $meta['db']][$meta['table']] = true;
    }

    $retainedTables = [];
    foreach (array_keys($hasBlock['mysql'] ?? []) as $tb) {
        if (in_array($tb, $allowedTables, true)) {
            $retainedTables[] = $tb;
        }
    }
    $hasRetained = (bool) $retainedTables;
    $retainedApplied = $hasRetained;

    // Nama DB di dump yang relevan (bukan mysql, bukan backup_*)
    $appDbNames = [];
    foreach (array_keys($hasBlock) as $dbName) {
        $dbName = (string) $dbName;
        if ($dbName === '' || $dbName === 'mysql' || strpos($dbName, 'backup_') === 0) {
            continue;
        }
        $appDbNames[] = $dbName;
    }
    // apakah ada INSERT pada DB aplikasi? (dump "edited" biasanya mengosongkannya)
    $hasDbRows = false;
    foreach ($appDbNames as $dbName) {
        foreach (['pelanggans', 'data_kegiatans', 'kegiatans', 'users'] as $tb) {
            if (!empty($hasBlock[$dbName][$tb])) {
                $hasDbRows = true;
            }
        }
    }

    if ($hasRetained) {
        out('Catatan   : dump memuat bagian "data dipertahankan" (maksimal 10 baris terakhir per tabel) untuk: '
            . implode(', ', $retainedTables));
    }
    if ($hasDbRows) {
        out('Catatan   : dump memuat INSERT per-database lama (' . implode(', ', $appDbNames) . ').');
    }
    if (!$hasDbRows && !$hasRetained) {
        fail('Dump tidak memuat INSERT untuk tabel aplikasi (pelanggans/data_kegiatans/kegiatans/users).');
    }

    // Bagian "data dipertahankan" tidak menyebutkan database asal (posisinya setelah `USE mysql;`).
    // Untuk --semua, jangan menyalin blok ambigu itu ke semua instansi: wajib per-DB atau --instansi tunggal.
    if ($hasRetained && $semua && !$hasDbRows && $readMode !== 'retained') {
        fail("Dump hanya memuat bagian \"data dipertahankan\" yang kepemilikan instansinya ambigu.\n"
            . "Jalankan migrasi satu instansi sekaligus: --instansi=KODE --baca=retained");
    }
    if ($hasRetained && $semua && ($readMode === 'auto' || $readMode === 'semua')) {
        // kalau ada data per-DB, retained diabaikan untuk --semua agar tidak duplikat ke semua instansi
        $retainedApplied = false;
        out('Catatan   : mode --semua mengabaikan bagian "data dipertahankan" (ambigu); hanya baris per-DB yang dimigrasi.');
    }
    out('');

    /**
     * Petakan instansi → nama database lama di dump.
     * @return string[] nama DB di dump yang cocok (urut prioritas)
     */
    $legacyDbFor = static function (array $ins) use ($appDbNames, $tables, $dariDb): array {
        if ($dariDb !== '') {
            return [$dariDb];
        }
        $prefix = strtolower((string) $ins['prefix_tabel']);
        $norm = static fn(string $s): string => preg_replace('/[^a-z0-9]/', '', strtolower($s)) ?? strtolower($s);

        $scored = [];
        foreach ($appDbNames as $dbName) {
            $d = strtolower($dbName);
            if ($d === $prefix) {
                $scored[$dbName] = 1000;
                continue;
            }
            $nd = $norm($dbName);
            $np = $norm($prefix);
            $score = 0;
            if ($nd === $np) {
                $score = 950;
            } elseif (levenshtein($nd, $np) <= 2) {
                // variasi ejaan (mis. cikupaassesent vs cikupa_assessment)
                $score = 900 - levenshtein($nd, $np);
            } elseif (strpos($nd, $np) === 0) {
                // prefix persis diikuti akhiran khas (mis. _assessment / _assesment / _assesent)
                $rest = strtolower(substr($dbName, strlen($prefix)));
                if (strlen($rest) <= 14 && stripos($rest, 'asses') !== false) {
                    $score = 700 - strlen($rest);
                }
            }
            // pastikan DB benar-benar punya struktur tabel aplikasi
            if ($score > 0 && !isset($tables[$dbName])) {
                $score = 0;
            }
            if ($score > 0) {
                $scored[$dbName] = $score;
            }
        }
        arsort($scored);
        // ambil hanya kandidat terbaik (dan yang setara)
        if (!$scored) {
            return [];
        }
        $top = reset($scored);
        $best = [];
        foreach ($scored as $name => $sc) {
            if ($sc >= $top - 30) {
                $best[] = $name;
            }
        }
        return $best;
    };

    /**
     * Sumber baris untuk satu instansi & tabel.
     *
     * @return array{label:string, iter:Generator, count:int|null}
     */
    $sourceFor = static function (array $ins, string $table) use ($file, $tables, $hasBlock, $readMode, $hasRetained, $hasDbRows, $legacyDbFor, $limit, $retainedApplied): array {
        $useRetained = $retainedApplied && $hasRetained && !empty($hasBlock['mysql'][$table])
            && in_array($readMode, ['auto', 'retained', 'semua'], true);
        $useDb = in_array($readMode, ['auto', 'db', 'semua'], true) && ($readMode !== 'auto' || $hasDbRows);

        $dbNames = $useDb ? $legacyDbFor($ins) : [];
        $dbHasRows = false;
        foreach ($dbNames as $dbName) {
            if (!empty($hasBlock[$dbName][$table])) {
                $dbHasRows = true;
            }
        }
        if ($readMode === 'auto' && $hasRetained && !empty($hasBlock['mysql'][$table]) && !$dbHasRows) {
            $useRetained = true;
        } elseif ($readMode === 'auto') {
            $useRetained = $useRetained && $hasRetained && !empty($hasBlock['mysql'][$table]);
        }
        if ($readMode === 'db') {
            $useRetained = false;
        }

        $labelParts = [];
        if ($dbHasRows) {
            $labelParts[] = 'db:' . implode(',', $dbNames);
        }
        if ($useRetained) {
            $labelParts[] = 'retained(mysql)';
        }

        // Baris dibaca streaming dari file (satu blok INSERT dalam memori pada
        // satu waktu) agar dump besar tidak menghabiskan memori. Urutan tetap:
        // baris per-DB dulu, lalu bagian "data dipertahankan" (kecil, ditampung).
        $iter = (static function () use ($file, $tables, $table, $useRetained, $useDb, $dbHasRows, $dbNames, $limit): Generator {
            $yielded = 0;
            $retainedRows = []; // baris retained (sedikit) — dikirim setelah baris per-DB

            foreach (LegacyDump::streamInserts($file, [$table]) as $b) {
                $isRetained = ((string) $b['db'] === 'mysql');
                if ($isRetained && !$useRetained) {
                    continue;
                }
                if (!$isRetained && !($useDb && $dbHasRows && in_array((string) $b['db'], $dbNames, true))) {
                    continue;
                }
                $cols = $b['columns'] ?? ($tables[(string) $b['db']][$table] ?? []);
                if ($isRetained) {
                    // Skema acuan: dari DB utama instansi bila ada, jika tidak skema terlengkap
                    $schema = $cols;
                    if (!$schema) {
                        foreach ($dbNames as $dbName) {
                            if (isset($tables[$dbName][$table])) {
                                $schema = $tables[$dbName][$table];
                                break;
                            }
                        }
                    }
                    if (!$schema) {
                        foreach ($tables as $dbName => $tbls) {
                            if (isset($tbls[$table]) && count($tbls[$table]) > count($schema)) {
                                $schema = $tbls[$table];
                            }
                        }
                    }
                    foreach ($b['rows'] as $rawRow) {
                        $cleaned = array_map(static fn($v) => $v === null ? null : trim((string) $v), $rawRow);
                        if (count($schema) > 0 && count($cleaned) === count($schema)) {
                            $assoc = array_combine($schema, $cleaned) ?: [];
                        } elseif (count($schema) > 0) {
                            $assoc = LegacyDump::align($schema, $cleaned);
                        } else {
                            continue;
                        }
                        $retainedRows[] = $assoc;
                    }
                    continue;
                }
                foreach ($b['rows'] as $rawRow) {
                    if ($limit > 0 && $yielded >= $limit) {
                        return;
                    }
                    if (count($cols) > 0 && count($rawRow) === count($cols)) {
                        $assoc = array_combine($cols, $rawRow) ?: [];
                    } elseif (count($cols) > 0) {
                        $assoc = LegacyDump::align($cols, $rawRow);
                    } else {
                        continue;
                    }
                    $yielded++;
                    yield $assoc;
                }
            }

            foreach ($retainedRows as $assoc) {
                if ($limit > 0 && $yielded >= $limit) {
                    return;
                }
                $yielded++;
                yield $assoc;
            }
        })();

        return ['label' => implode(' + ', $labelParts) ?: '(tidak ada sumber)', 'iter' => $iter];
    };

    /* ----- Proses per instansi ----- */
    $grand = [
        'pelanggans'     => ['inserted' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => 0],
        'kegiatans'      => ['inserted' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => 0],
        'data_kegiatans' => ['inserted' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => 0],
        'users'          => ['inserted' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => 0],
    ];
    $photoRefs = []; // "rekaman foto yang dirujuk" → bool ada file
    $tAll = microtime(true);

    foreach ($targets as $instansi) {
        $instansiId = (int) $instansi['id'];
        $tPel = Instansi::pelangganTable($instansi);
        $tKeg = Instansi::kegiatanTable($instansi);
        $tKat = Instansi::kategoriTable($instansi);

        out('═══════════════════════════════════════════════════════════════════════');
        out(sprintf('Instansi : %s — %s', $instansi['kode'], $instansi['nama']));
        out(sprintf('Prefix   : %s  →  %s, %s, %s', $instansi['prefix_tabel'], $tPel, $tKeg, $tKat));
        out('═══════════════════════════════════════════════════════════════════════');

        /* ================= 1. PELANGGANS ================= */
        $petaPelanggan = []; // id_pelanggan => id baru
        $doPel = !$only || in_array('pelanggans', $only, true);

        if ($doPel) {
            $src = $sourceFor($instansi, 'pelanggans');
            out(sprintf('[pelanggans] sumber: %s', $src['label']));
            $s = ['total' => 0, 'inserted' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => 0];
            $pelCols = array_flip(array_column($db->query("SHOW COLUMNS FROM `$tPel`"), 'Field'));

            // peta yang sudah ada (id_pelanggan => [id, deleted_at, created_at, updated_at]).
            // Bila ada beberapa baris id_pelanggan sama, yang dipakai adalah baris
            // TERBARU (created_at paling baru, lalu id terbesar) — konsisten dengan
            // Pelanggan::findByPelangganId() pada tombol "Cek" form kegiatan.
            $existing = [];
            $lastId = 0;
            do {
                $chunkRows = $db->query(
                    "SELECT id, id_pelanggan, deleted_at, created_at, updated_at FROM `$tPel` WHERE id > " . (int) $lastId . ' ORDER BY id ASC LIMIT 500'
                );
                foreach ($chunkRows as $r) {
                    $lastId = (int) $r['id'];
                    $k = (string) $r['id_pelanggan'];
                    if ($k === '') {
                        continue;
                    }
                    $createdEx = (string) ($r['created_at'] ?? '');
                    if (!isset($existing[$k])
                        || $createdEx > (string) $existing[$k]['created_at']
                        || ($createdEx === (string) $existing[$k]['created_at'] && (int) $r['id'] > (int) $existing[$k]['id'])) {
                        $existing[$k] = [
                            'id' => (int) $r['id'],
                            'deleted_at' => $r['deleted_at'] ?? null,
                            'created_at' => $createdEx,
                            'updated_at' => (string) ($r['updated_at'] ?? ''),
                        ];
                    }
                }
            } while (count($chunkRows) === 500);

            foreach ($src['iter'] as $data) {
                $s['total']++;
                $idPel = clean_val($data['id_pelanggan'] ?? null);
                if ($idPel === null) {
                    $s['skipped']++;
                    continue;
                }
                $row = ['instansi_id' => $instansiId, 'id_pelanggan' => $idPel];
                foreach (['nama', 'alamat', 'nomor_meter', 'merk_meter', 'type_meter', 'gsm', 'provider',
                             'nomor_modem', 'merk_modem', 'type_modem', 'tarif_daya', 'berkas',
                             'nomor_box', 'nomor_urut', 'kode_box', 'nomor_map'] as $c) {
                    $v = clean_val($data[$c] ?? null);
                    if ($v !== null) {
                        $row[$c] = $v;
                    }
                }
                if (isset($data['bulk_stage']) && is_numeric($data['bulk_stage'])) {
                    $row['bulk_stage'] = (int) $data['bulk_stage'];
                }
                $created = to_datetime(clean_val($data['created_at'] ?? null));
                $updated = to_datetime(clean_val($data['updated_at'] ?? null));
                $deleted = to_datetime(clean_val($data['deleted_at'] ?? null));
                // Fallback deterministik (bukan waktu migrasi) agar migrasi ulang
                // pada dump yang sama menghasilkan kunci yang sama → tidak duplikat.
                $row['created_at'] = $created ?? $updated ?? '1970-01-01 00:00:00';
                $row['updated_at'] = $updated ?? $row['created_at'];
                if ($deleted !== null) {
                    $row['deleted_at'] = $deleted;
                }
                $row = array_intersect_key($row, $pelCols);

                $ex = $existing[$idPel] ?? null;
                if ($ex === null) {
                    try {
                        if (!$dryRun) {
                            // insert langsung (bukan batch) agar bisa mengambil id untuk peta
                            $newId = $db->insert($tPel, $row);
                            $petaPelanggan[$idPel] = $newId;
                            $existing[$idPel] = [
                                'id' => $newId,
                                'deleted_at' => $row['deleted_at'] ?? null,
                                'created_at' => (string) $row['created_at'],
                                'updated_at' => (string) $row['updated_at'],
                            ];
                        } else {
                            $petaPelanggan[$idPel] = 0;
                        }
                        $s['inserted']++;
                        if ($verbose) {
                            out(sprintf('  + pelanggan %s %s', $idPel, $row['nama'] ?? ''));
                        }
                    } catch (Throwable $e) {
                        $s['errors']++;
                        out('  ! gagal simpan pelanggan ' . $idPel . ': ' . $e->getMessage());
                    }
                } else {
                    $petaPelanggan[$idPel] = (int) $ex['id'];
                    if ($noUpdate) {
                        $s['skipped']++;
                        continue;
                    }
                    // Jangan timpa data yang lebih baru (mis. hasil input/edit via UI
                    // setelah migrasi pertama) dengan data lama dari dump lanjutan.
                    $legacyUpdated = (string) ($updated ?? $created ?? '');
                    if ($legacyUpdated !== '' && !empty($ex['updated_at']) && $legacyUpdated < (string) $ex['updated_at']) {
                        $s['skipped']++;
                        if ($verbose) {
                            out('  = lewati (data lama lebih lama dari data saat ini): pelanggan ' . $idPel);
                        }
                        continue;
                    }
                    $updateRow = $row;
                    unset($updateRow['instansi_id']);
                    // Bila dump tidak membawa created_at, pertahankan created_at lama
                    // (jangan timpa dengan fallback) agar urutan "terbaru" tidak berubah.
                    if ($created === null) {
                        unset($updateRow['created_at']);
                    }
                    if (!empty($ex['deleted_at'])) {
                        $updateRow['deleted_at'] = ($restore || $deleted === null) ? $deleted : $ex['deleted_at'];
                    }
                    try {
                        if (!$dryRun) {
                            $db->update($tPel, $updateRow, 'id = ?', [(int) $ex['id']]);
                        }
                        $s['updated']++;
                    } catch (Throwable $e) {
                        $s['errors']++;
                        out('  ! gagal perbarui pelanggan ' . $idPel . ': ' . $e->getMessage());
                    }
                }
            }
            out(sprintf('  → total %d | baru %d | diperbarui %d | dilewati %d | gagal %d',
                $s['total'], $s['inserted'], $s['updated'], $s['skipped'], $s['errors']));
            foreach (['inserted', 'updated', 'skipped', 'errors'] as $k) {
                $grand['pelanggans'][$k] += $s[$k];
            }
        } else {
            // muat peta pelanggan yang sudah ada
            $lastId = 0;
            do {
                $chunkRows = $db->query(
                    "SELECT id, id_pelanggan FROM `$tPel` WHERE id > " . (int) $lastId . ' ORDER BY id ASC LIMIT 500'
                );
                foreach ($chunkRows as $r) {
                    $lastId = (int) $r['id'];
                    $k = (string) $r['id_pelanggan'];
                    if ($k !== '') {
                        $petaPelanggan[$k] = (int) $r['id'];
                    }
                }
            } while (count($chunkRows) === 500);
        }

        /* ================= 2. KEGIATANS (kategori lama) ================= */
        if (!$only || in_array('kegiatans', $only, true)) {
            $src = $sourceFor($instansi, 'kegiatans');
            out(sprintf('[kegiatans] sumber: %s', $src['label']));
            $s = ['total' => 0, 'inserted' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => 0];
            $katCols = array_flip(array_column($db->query("SHOW COLUMNS FROM `$tKat`"), 'Field'));
            $katExisting = [];
            foreach ($db->query("SELECT * FROM `$tKat`") as $r) {
                $katExisting[strtolower((string) $r['nama'])] = $r;
            }
            foreach ($src['iter'] as $data) {
                $s['total']++;
                $nama = clean_val($data['jenis'] ?? ($data['nama'] ?? null));
                if ($nama === null) {
                    $s['skipped']++;
                    continue;
                }
                $key = strtolower($nama);
                $created = to_datetime(clean_val($data['created_at'] ?? null));
                $updated = to_datetime(clean_val($data['updated_at'] ?? null));
                $deleted = to_datetime(clean_val($data['deleted_at'] ?? null));
                try {
                    if (!isset($katExisting[$key])) {
                        $row = array_intersect_key([
                            'nama'       => $nama,
                            'created_at' => $created,
                            'updated_at' => $updated ?? $created,
                            'deleted_at' => $deleted,
                        ], $katCols);
                        if (!$dryRun) {
                            $row['id'] = $db->insert($tKat, $row);
                        } else {
                            $row['id'] = 0;
                        }
                        $katExisting[$key] = $row;
                        $s['inserted']++;
                    } else {
                        if ($noUpdate) {
                            $s['skipped']++;
                            continue;
                        }
                        $row = array_intersect_key([
                            'updated_at' => $updated ?? $created,
                            'deleted_at' => $deleted,
                        ], $katCols);
                        if (!$dryRun && !empty($katExisting[$key]['id'])) {
                            $db->update($tKat, $row, 'id = ?', [(int) $katExisting[$key]['id']]);
                        }
                        $s['updated']++;
                    }
                } catch (Throwable $e) {
                    $s['errors']++;
                    out('  ! gagal simpan jenis kegiatan ' . $nama . ': ' . $e->getMessage());
                }
            }
            out(sprintf('  → total %d | baru %d | diperbarui %d | dilewati %d | gagal %d',
                $s['total'], $s['inserted'], $s['updated'], $s['skipped'], $s['errors']));
            foreach (['inserted', 'updated', 'skipped', 'errors'] as $k) {
                $grand['kegiatans'][$k] += $s[$k];
            }
        }

        /* ================= 3. DATA_KEGIATANS ================= */
        if (!$only || in_array('data_kegiatans', $only, true)) {
            $src = $sourceFor($instansi, 'data_kegiatans');
            out(sprintf('[data_kegiatans] sumber: %s', $src['label']));
            $s = ['total' => 0, 'inserted' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => 0];
            $kegCols = array_flip(array_column($db->query("SHOW COLUMNS FROM `$tKeg`"), 'Field'));

            // batas panjang varchar
            $maxLen = [];
            foreach ($db->query("SHOW COLUMNS FROM `$tKeg`") as $c) {
                if (preg_match('/varchar\((\d+)\)/i', (string) $c['Type'], $m)) {
                    $maxLen[$c['Field']] = (int) $m[1];
                }
            }

            // master jenis kegiatan
            $jenisMap = [];
            foreach ($db->query('SELECT id, nama FROM jenis_kegiatan') as $r) {
                $jenisMap[strtolower((string) $r['nama'])] = ['id' => (int) $r['id'], 'nama' => (string) $r['nama']];
            }
            $maxUrutan = (int) $db->value('SELECT COALESCE(MAX(urutan), 0) FROM jenis_kegiatan', [], 0);

            // kunci duplikat yang sudah ada di tabel kegiatan
            $existingKeys = [];
            $lastId = 0;
            do {
                $rows = $db->query(
                    "SELECT id, id_pelanggan, created_at, no_ba, kegiatan_jenis FROM `$tKeg` WHERE id > " . (int) $lastId . ' ORDER BY id ASC LIMIT 500'
                );
                foreach ($rows as $r) {
                    $lastId = (int) $r['id'];
                    $k = strtolower(trim((string) ($r['id_pelanggan'] ?? '')) . '|' . trim((string) ($r['created_at'] ?? ''))
                        . '|' . trim((string) ($r['no_ba'] ?? '')) . '|' . trim((string) ($r['kegiatan_jenis'] ?? '')));
                    $existingKeys[$k] = true;
                }
            } while (count($rows) === 500);

            $textCols = ['nama', 'alamat', 'no_ba', 'data_sesudah', 'koordinat', 'kondisi_box', 'kondisi_meter', 'shuntrip',
                'pembatas', 'merek_pembatas', 'ratio_ct', 'cosphi', 'pemakaian', 'kondisi_sr',
                'nomor_meter', 'merk_meter', 'type_meter', 'gsm', 'provider', 'nomor_modem', 'merk_modem', 'type_modem',
                'tarif_daya', 'data_box', 'nomor_box', 'nomor_urut', 'segel_lama', 'segel_baru', 'kode_box', 'nomor_map',
                'nomor_modem_baru', 'merk_modem_baru', 'type_modem_baru', 'gsm_baru', 'provider_baru', 'telepon_pelanggan',
                'pintu_luar_atas', 'pintu_luar_bawah', 'terminal_kwh', 'modem', 'peruntukan', 'kesimpulan',
                'input_tegangan', 'petugas', 'kegiatan_jenis',
                'error_kwh', 'error_ct_r', 'error_ct_s', 'error_ct_t',
                'foto_kwh', 'foto_mcb', 'foto_box_app', 'foto_modem', 'foto_ba', 'foto_bangunan',
                'foto_1', 'foto_2', 'foto_3', 'foto_4'];
            $numericCols = ['arus_pembatas', 'arus_r', 'arus_s', 'arus_t', 'tegangan_r', 'tegangan_s', 'tegangan_t',
                'wbp', 'lwbp1', 'lwbp2', 'total', 'kvarh'];
            $fotoCols = ['foto_kwh', 'foto_mcb', 'foto_box_app', 'foto_modem', 'foto_ba', 'foto_bangunan',
                'foto_1', 'foto_2', 'foto_3', 'foto_4'];

            $batch = [];
            $flush = static function () use (&$batch, $db, $tKeg, $dryRun, &$s): void {
                if (!$batch) {
                    return;
                }
                if (!$dryRun) {
                    $res = batch_insert($db, $tKeg, $batch);
                    $s['inserted'] += $res['ok'];
                    foreach ($res['failed'] as $msg) {
                        $s['errors']++;
                        out('  ! gagal insert kegiatan: ' . $msg);
                    }
                } else {
                    $s['inserted'] += count($batch);
                }
                $batch = [];
            };

            foreach ($src['iter'] as $data) {
                $s['total']++;
                $idPel = clean_val($data['id_pelanggan'] ?? null);
                if ($idPel === null) {
                    $s['skipped']++;
                    if ($verbose) {
                        out('  - lewati: id_pelanggan kosong');
                    }
                    continue;
                }
                // Fallback deterministik (bukan waktu migrasi): kunci duplikat
                // id_pelanggan|created_at|no_ba|kegiatan_jenis harus sama pada
                // migrasi ulang agar baris yang sama terdeteksi "sudah ada".
                $created = to_datetime(clean_val($data['created_at'] ?? null))
                    ?? to_datetime(clean_val($data['updated_at'] ?? null))
                    ?? '1970-01-01 00:00:00';
                $updated = to_datetime(clean_val($data['updated_at'] ?? null)) ?? $created;
                $deleted = to_datetime(clean_val($data['deleted_at'] ?? null));

                $row = [
                    'instansi_id'  => $instansiId,
                    'id_pelanggan' => $idPel,
                    'created_at'   => $created,
                    'updated_at'   => $updated,
                ];
                if (isset($petaPelanggan[$idPel])) {
                    $row['pelanggan_id'] = $petaPelanggan[$idPel] ?: null;
                }
                if ($deleted !== null) {
                    $row['deleted_at'] = $deleted;
                }
                foreach ($textCols as $c) {
                    $v = clean_val($data[$c] ?? null);
                    if ($v === null) {
                        continue;
                    }
                    if (isset($maxLen[$c]) && mb_strlen($v) > $maxLen[$c]) {
                        $v = mb_substr($v, 0, $maxLen[$c]);
                    }
                    $row[$c] = $v;
                }
                foreach ($numericCols as $c) {
                    if (array_key_exists($c, $row)) {
                        $row[$c] = to_float_or_null($row[$c]);
                    }
                }

                // jenis kegiatan → master jenis_kegiatan
                $jenisNama = $row['kegiatan_jenis'] ?? null;
                if ($jenisNama !== null) {
                    $jKey = strtolower($jenisNama);
                    if (!isset($jenisMap[$jKey])) {
                        $jenisId = 0;
                        try {
                            if (!$dryRun) {
                                $maxUrutan++;
                                $jenisId = $db->insert('jenis_kegiatan', [
                                    'nama' => $jenisNama, 'aktif' => 1, 'urutan' => $maxUrutan,
                                    'created_at' => now(), 'updated_at' => now(),
                                ]);
                            }
                            $jenisMap[$jKey] = ['id' => $jenisId, 'nama' => $jenisNama];
                            if ($verbose) {
                                out('  + jenis kegiatan baru di master: ' . $jenisNama);
                            }
                        } catch (Throwable $e) {
                            $found = $db->first('SELECT id, nama FROM jenis_kegiatan WHERE nama = ?', [$jenisNama]);
                            if ($found) {
                                $jenisMap[$jKey] = ['id' => (int) $found['id'], 'nama' => (string) $found['nama']];
                            }
                        }
                    }
                    if (isset($jenisMap[$jKey])) {
                        $row['kegiatan_jenis'] = $jenisMap[$jKey]['nama'];
                        if ($jenisMap[$jKey]['id']) {
                            $row['kegiatan_id'] = $jenisMap[$jKey]['id'];
                        }
                    }
                }
                if (isset($data['user_id']) && is_numeric($data['user_id']) && (int) $data['user_id'] > 0) {
                    $row['user_id'] = (int) $data['user_id'];
                }
                $row = array_intersect_key($row, $kegCols);

                // duplikat?
                $key = strtolower($idPel . '|' . $created . '|' . trim((string) ($row['no_ba'] ?? ''))
                    . '|' . trim((string) ($row['kegiatan_jenis'] ?? '')));
                if (isset($existingKeys[$key])) {
                    $s['skipped']++;
                    if ($verbose) {
                        out('  = sudah ada: kegiatan ' . $idPel . ' ' . $created);
                    }
                    continue;
                }
                $existingKeys[$key] = true;

                // catat referensi foto
                foreach ($fotoCols as $fc) {
                    if (!empty($row[$fc])) {
                        $photoRefs[$row[$fc]] = $photoRefs[$row[$fc]] ?? false;
                    }
                }

                $batch[] = $row;
                if (count($batch) >= 40) {
                    $flush();
                }
                if ($verbose) {
                    out(sprintf('  + kegiatan %s | %s | %s', $idPel, $row['kegiatan_jenis'] ?? '-', $created));
                }
            }
            $flush();
            out(sprintf('  → total %d | baru %d | dilewati %d | gagal %d',
                $s['total'], $s['inserted'], $s['skipped'], $s['errors']));
            foreach (['inserted', 'updated', 'skipped', 'errors'] as $k) {
                $grand['data_kegiatans'][$k] += $s[$k];
            }
        }

        /* ================= 4. USERS ================= */
        if ($withUsers) {
            $src = $sourceFor($instansi, 'users');
            out(sprintf('[users] sumber: %s', $src['label']));
            $s = ['total' => 0, 'inserted' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => 0];
            $userCols = array_flip(array_column($db->query('SHOW COLUMNS FROM `users`'), 'Field'));
            $roleIds = [];
            foreach ($db->query('SELECT id, kode FROM roles') as $r) {
                $roleIds[strtolower((string) $r['kode'])] = (int) $r['id'];
            }
            if (empty($roleIds[$roleDefault])) {
                fail('Tabel roles tidak memiliki kode "' . $roleDefault . '". Jalankan tools/install.php --seed terlebih dahulu.');
            }

            foreach ($src['iter'] as $data) {
                $s['total']++;
                $email = clean_val($data['email'] ?? null);
                $name = clean_val($data['name'] ?? null) ?? $email;
                $password = clean_val($data['password'] ?? null);
                if ($email === null || $password === null) {
                    $s['skipped']++;
                    continue;
                }
                $email = strtolower($email);
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $s['skipped']++;
                    if ($verbose) {
                        out('  - lewati email tidak valid: ' . $email);
                    }
                    continue;
                }

                // tentukan role dari nama/email
                $roleKode = $roleDefault;
                $hay = strtolower($name . ' ' . $email);
                if (strpos($hay, 'superadmin') !== false || strpos($hay, 'super admin') !== false) {
                    $roleKode = 'superadmin';
                } elseif (preg_match('/\badmin\b/', $hay) || strpos($hay, 'administrator') !== false) {
                    $roleKode = 'admin';
                } elseif (preg_match('/\bstaff\b/', $hay)) {
                    $roleKode = 'staff';
                } elseif (strpos($hay, 'petugas') !== false) {
                    $roleKode = 'petugas';
                }
                $roleId = $roleIds[$roleKode] ?? $roleIds[$roleDefault];

                $avatar = clean_val($data['avatar'] ?? null);
                if ($avatar !== null) {
                    $avatar = basename(str_replace('\\', '/', $avatar));
                    if ($avatar === 'default.png' || $avatar === '' || strcasecmp($avatar, 'null') === 0) {
                        $avatar = null;
                    }
                }
                $created = to_datetime(clean_val($data['created_at'] ?? null));
                $updated = to_datetime(clean_val($data['updated_at'] ?? null));

                $existingUser = $db->first('SELECT id, role_id FROM users WHERE email = ?', [$email]);
                try {
                    if (!$existingUser) {
                        $row = array_intersect_key([
                            'role_id'    => $roleId,
                            'name'       => mb_substr((string) $name, 0, 120),
                            'email'      => $email,
                            'password'   => $password,
                            'avatar'     => $avatar,
                            'aktif'      => 1,
                            'created_at' => $created ?? now(),
                            'updated_at' => $updated ?? now(),
                        ], $userCols);
                        if (!$dryRun) {
                            $uid = $db->insert('users', $row);
                            if ($roleKode !== 'superadmin') {
                                $db->execute('INSERT IGNORE INTO user_instansi (user_id, instansi_id) VALUES (?, ?)', [$uid, $instansiId]);
                            }
                        }
                        $s['inserted']++;
                        if ($verbose) {
                            out(sprintf('  + user %s → role %s', $email, $roleKode));
                        }
                    } else {
                        if ($noUpdate) {
                            $s['skipped']++;
                            continue;
                        }
                        $row = array_intersect_key([
                            'name'       => mb_substr((string) $name, 0, 120),
                            'avatar'     => $avatar,
                            'updated_at' => $updated ?? now(),
                        ], $userCols);
                        if (!$dryRun) {
                            $db->update('users', $row, 'id = ?', [(int) $existingUser['id']]);
                            $isSuper = ((int) $existingUser['role_id'] === ($roleIds['superadmin'] ?? -1));
                            if (!$isSuper) {
                                $db->execute('INSERT IGNORE INTO user_instansi (user_id, instansi_id) VALUES (?, ?)', [(int) $existingUser['id'], $instansiId]);
                            }
                        }
                        $s['updated']++;
                        if ($verbose) {
                            out(sprintf('  ~ user %s sudah ada (id %d)', $email, (int) $existingUser['id']));
                        }
                    }
                } catch (Throwable $e) {
                    $s['errors']++;
                    out('  ! gagal simpan user ' . $email . ': ' . $e->getMessage());
                }
            }
            out(sprintf('  → total %d | baru %d | diperbarui %d | dilewati %d | gagal %d',
                $s['total'], $s['inserted'], $s['updated'], $s['skipped'], $s['errors']));
            foreach (['inserted', 'updated', 'skipped', 'errors'] as $k) {
                $grand['users'][$k] += $s[$k];
            }
        }

        out('');
    }

    /* ----- Cek ketersediaan file foto ----- */
    $uploadBase = rtrim((string) config('upload.dir'), '/');
    $fotoTotal = count($photoRefs);
    $fotoAda = 0;
    foreach (array_keys($photoRefs) as $rel) {
        if (is_file($uploadBase . '/' . ltrim(str_replace('\\', '/', (string) $rel), '/'))) {
            $fotoAda++;
        }
    }

    /* ----- Ringkasan ----- */
    out('═══════════════════════════════════════════════════════════════════════');
    out(sprintf('RINGKASAN (%.2f dtk, %s)', microtime(true) - $tAll, $dryRun ? 'DRY-RUN' : 'EKSEKUSI'));
    foreach ($grand as $tabel => $s) {
        if (!$s['inserted'] && !$s['updated'] && !$s['skipped'] && !$s['errors']) {
            continue;
        }
        out(sprintf('  %-16s baru %-5d diperbarui %-5d dilewati %-5d gagal %d',
            $tabel, $s['inserted'], $s['updated'], $s['skipped'], $s['errors']));
    }
    if ($fotoTotal > 0) {
        out(sprintf('  foto dirujuk    %d (file ditemukan di uploads/: %d)', $fotoTotal, $fotoAda));
    }
    out('═══════════════════════════════════════════════════════════════════════');
    if ($dryRun) {
        out('Mode DRY-RUN: tidak ada perubahan yang ditulis. Jalankan tanpa --dry-run untuk mengeksekusi.');
    } else {
        out('✅ Migrasi selesai.');
        out('');
        out('Catatan:');
        out(' - File foto lama harus disalin ke uploads/ dengan struktur yang sama:');
        out('   uploads/data_kegiatans/{YYYY} {M}/{id_pelanggan}/{YYYY-MM-DD HH.MM.SS}/{acak}.jpeg');
        out(' - Periksa hasil di menu Data Pelanggan / Data Kegiatan tiap instansi.');
    }
} catch (Throwable $e) {
    fwrite(STDERR, '❌ Migrasi gagal: ' . $e->getMessage() . PHP_EOL);
    if (config('app.debug')) {
        fwrite(STDERR, $e->getTraceAsString() . PHP_EOL);
    }
    exit(1);
}
