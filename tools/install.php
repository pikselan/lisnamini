<?php
/**
 * Installer database — buat database tunggal, tabel master, tabel per-instansi, dan seed awal.
 *
 * Pemakaian (CLI):
 *   php tools/install.php               # install (aman dijalankan ulang; tidak menimpa data)
 *   php tools/install.php --fresh       # DROP database lalu buat ulang (HATI-HATI: hapus data!)
 *   php tools/install.php --seed=0      # tanpa seed akun/instansi
 *
 * Atau lewat browser: buka /tools/install.php (pastikan sudah set config/config.local.php).
 */

if (PHP_SAPI !== 'cli') {
    header('Content-Type: text/plain; charset=utf-8');
}

require_once dirname(__DIR__) . '/app/bootstrap.php';

$isCli = PHP_SAPI === 'cli';
$args = [];
if ($isCli) {
    foreach (array_slice($argv, 1) as $a) {
        if (preg_match('/^--([a-z0-9_-]+)(?:=(.*))?$/i', $a, $m)) {
            $args[$m[1]] = $m[2] ?? '1';
        }
    }
} else {
    $args = $_GET;
}

$fresh = !empty($args['fresh']);
$withSeed = !isset($args['seed']) || $args['seed'] !== '0';

$dbCfg = config('db');
$dbName = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $dbCfg['name']);
if ($dbName === '') {
    fwrite(STDERR, "Nama database tidak valid di konfigurasi.\n");
    exit(1);
}

function out(string $msg): void
{
    echo $msg . PHP_EOL;
}

try {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

    // 1. Koneksi ke server tanpa memilih database
    $conn = mysqli_init();
    $conn->options(MYSQLI_OPT_CONNECT_TIMEOUT, 10);
    if (!empty($dbCfg['socket'])) {
        $conn->real_connect('localhost', $dbCfg['user'], $dbCfg['pass'], null, 0, $dbCfg['socket']);
    } else {
        $conn->real_connect($dbCfg['host'], $dbCfg['user'], $dbCfg['pass'], null, (int) $dbCfg['port']);
    }
    $conn->set_charset('utf8mb4');

    if ($fresh) {
        out("DROP DATABASE `$dbName` (fresh install)");
        $conn->query("DROP DATABASE IF EXISTS `$dbName`");
    }
    $conn->query("CREATE DATABASE IF NOT EXISTS `$dbName` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $conn->select_db($dbName);
    $conn->set_charset('utf8mb4');
    out("Database siap: $dbName");

    // 2. Jalankan schema.sql (tabel master)
    $schemaFile = LISNA_ROOT . '/sql/schema.sql';
    $sql = file_get_contents($schemaFile);
    if ($sql === false) {
        throw new RuntimeException('Tidak dapat membaca ' . $schemaFile);
    }
    // Buang komentar baris lalu pecah per statement (cukup untuk file schema kita)
    $statements = split_sql_statements($sql);
    foreach ($statements as $stmt) {
        $conn->query($stmt);
    }
    out('Tabel master dibuat/diperiksa (' . count($statements) . ' statement).');

    // 3. Seed
    if ($withSeed) {
        $seedFile = LISNA_ROOT . '/sql/seed.sql';
        $seedSql = file_get_contents($seedFile);
        if ($seedSql === false) {
            throw new RuntimeException('Tidak dapat membaca ' . $seedFile);
        }
        $seedStatements = split_sql_statements($seedSql);
        foreach ($seedStatements as $stmt) {
            $conn->query($stmt);
        }
        out('Seed awal dijalankan (' . count($seedStatements) . ' statement).');
    }

    $conn->close();

    // 4. Buat tabel per-instansi berdasarkan master instansi
    $db = Database::instance();
    $instansiList = $db->query('SELECT * FROM instansi ORDER BY urutan ASC, nama ASC');
    foreach ($instansiList as $inst) {
        Instansi::createTables($inst['prefix_tabel']);
        out('  - tabel instansi dibuat: ' . $inst['kode'] . ' [' . $inst['prefix_tabel'] . ']');
    }

    // 5. Direktori upload
    $uploadDir = config('upload.dir');
    if (!is_dir($uploadDir)) {
        @mkdir($uploadDir, 0775, true);
        out('Direktori upload dibuat: ' . $uploadDir);
    }

    out('');
    out('✅ Instalasi selesai.');
    out('   Buka aplikasi di browser lalu login dengan akun demo (ganti password segera):');
    out('   - superadmin@lisna.test / Superadmin@2026');
    out('   - admin@lisna.test      / Admin@2026');
    out('   - staff@lisna.test      / Staff@2026');
    out('   - petugas@lisna.test    / Petugas@2026');
} catch (Throwable $e) {
    fwrite(STDERR, '❌ Instalasi gagal: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

/**
 * Pecah file SQL menjadi statement dengan membuang komentar baris (-- ...).
 */
function split_sql_statements(string $sql): array
{
    $lines = preg_split('/\r\n|\r|\n/', $sql);
    $clean = [];
    foreach ($lines as $line) {
        $trim = ltrim($line);
        if ($trim === '' || strpos($trim, '--') === 0) {
            continue;
        }
        // buang komentar inline "-- ..." yang tidak berada di dalam string sederhana
        if (strpos($line, '--') !== false && strpos($line, "'") === false) {
            $line = substr($line, 0, strpos($line, '--'));
        }
        $clean[] = $line;
    }
    $joined = implode("\n", $clean);
    $parts = [];
    $buf = '';
    $inStr = false;
    $len = strlen($joined);
    for ($i = 0; $i < $len; $i++) {
        $ch = $joined[$i];
        if ($inStr) {
            $buf .= $ch;
            if ($ch === '\\' && $i + 1 < $len) {
                $buf .= $joined[++$i];
            } elseif ($ch === "'") {
                if ($i + 1 < $len && $joined[$i + 1] === "'") {
                    $buf .= $joined[++$i];
                } else {
                    $inStr = false;
                }
            }
            continue;
        }
        if ($ch === "'") {
            $inStr = true;
            $buf .= $ch;
            continue;
        }
        if ($ch === ';') {
            $t = trim($buf);
            if ($t !== '') {
                $parts[] = $t;
            }
            $buf = '';
            continue;
        }
        $buf .= $ch;
    }
    $t = trim($buf);
    if ($t !== '') {
        $parts[] = $t;
    }
    return $parts;
}
