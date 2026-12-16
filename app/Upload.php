<?php
/**
 * Penyimpanan foto kegiatan.
 *
 * Format direktori & nama file dipertahankan sama seperti aplikasi lama:
 *   uploads/data_kegiatans/{YYYY} {M}/{id_pelanggan}/{YYYY-MM-DD HH.MM.SS}/{16-char-random}.jpeg
 * contoh:
 *   uploads/data_kegiatans/2026 9/546100032853/2026-09-17 07.53.26/LovAqIJanizBXXBURAq9.jpeg
 *
 * Nilai yang disimpan ke kolom foto_* adalah path relatif tanpa awalan "uploads/":
 *   data_kegiatans/2026 9/546100032853/2026-09-17 07.53.26/LovAqIJanizBXXBURAq9.jpeg
 */
class Upload
{
    /** Kolom foto pada tabel data kegiatans => label form (urutan sesuai screenshot Android). */
    public const FOTO_FIELDS = [
        'foto_kwh'       => 'Foto KWH',
        'foto_mcb'       => 'Foto MCB',
        'foto_box_app'   => 'Foto Box',
        'foto_modem'     => 'Foto Modem',
        'foto_ba'        => 'Foto BA',
        'foto_bangunan'  => 'Foto Bangunan',
        'foto_1'         => 'Foto Modem Sesudah',
        'foto_2'         => 'Foto Error KWH',
        'foto_3'         => 'Foto Error CT',
        'foto_4'         => 'Foto Faser',
    ];

    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';

    /**
     * Direktori upload absolut (dari config).
     */
    public static function baseDir(): string
    {
        return rtrim((string) config('upload.dir'), '/');
    }

    /**
     * Direktori relatif per-instansi: mis. "data_kegiatans".
     */
    public static function direktori(array $instansi): string
    {
        $dir = trim((string) ($instansi['direktori_upload'] ?? 'data_kegiatans'), '/');
        // sanitasi: hanya segmen aman
        $parts = array_filter(explode('/', $dir), static function ($s) {
            return $s !== '' && $s !== '.' && $s !== '..' && preg_match('/^[A-Za-z0-9 _-]+$/', $s);
        });
        return $parts ? implode('/', $parts) : 'data_kegiatans';
    }

    /**
     * Path relatif (bagian dinamis) untuk kegiatan pada waktu tertentu.
     * @param string $waktu format 'Y-m-d H:i:s'
     */
    public static function relativeDir(array $instansi, string $idPelanggan, string $waktu): string
    {
        $ts = strtotime($waktu) ?: time();
        $tahun = date('Y', $ts);
        $bulan = (int) date('n', $ts);
        $idPel = self::safeSegment($idPelanggan);
        return self::direktori($instansi) . "/{$tahun} {$bulan}/{$idPel}/" . date('Y-m-d H.i.s', $ts);
    }

    /**
     * Nama file acak 16 karakter alfanumerik + ekstensi.
     */
    public static function randomName(string $ext): string
    {
        $len = strlen(self::ALPHABET);
        $name = '';
        $bytes = random_bytes(16);
        for ($i = 0; $i < 16; $i++) {
            $name .= self::ALPHABET[ord($bytes[$i]) % $len];
        }
        return $name . '.' . strtolower($ext);
    }

    private static function safeSegment(string $value): string
    {
        $v = trim($value);
        $v = preg_replace('/[^A-Za-z0-9._-]/', '_', $v);
        $v = trim((string) $v, '.');
        return $v === '' ? 'tanpa_id' : $v;
    }

    /**
     * Validasi file upload dari $_FILES[$field].
     * Mengembalikan null jika tidak ada file, atau array error jika tidak valid.
     *
     * @return array{error?:string, tmp_name?:string, ext?:string, name?:string}|null
     */
    public static function validateUploadedFile(?array $file): ?array
    {
        if ($file === null || !isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if ($file['error'] !== UPLOAD_ERR_OK) {
            return ['error' => 'File gagal diunggah (kode ' . (int) $file['error'] . ').'];
        }
        $max = (int) config('upload.max_size', 5 * 1024 * 1024);
        if ((int) $file['size'] <= 0 || (int) $file['size'] > $max) {
            return ['error' => 'Ukuran file terlalu besar (maks ' . round($max / 1048576, 1) . ' MB).'];
        }
        if (!is_uploaded_file($file['tmp_name'])) {
            return ['error' => 'File upload tidak valid.'];
        }
        $info = @getimagesize($file['tmp_name']);
        if ($info === false) {
            return ['error' => 'File bukan gambar yang valid.'];
        }
        $map = [
            IMAGETYPE_JPEG => 'jpeg',
            IMAGETYPE_PNG  => 'png',
        ];
        if (!isset($map[$info[2]])) {
            return ['error' => 'Format gambar harus JPEG atau PNG.'];
        }
        return [
            'tmp_name' => $file['tmp_name'],
            'ext'      => $map[$info[2]],
            'name'     => (string) ($file['name'] ?? ''),
        ];
    }

    /**
     * Pindahkan file upload ke direktori tujuan dengan format nama lama.
     * Mengembalikan path relatif (tanpa "uploads/") yang siap disimpan ke DB.
     */
    public static function store(array $instansi, string $idPelanggan, string $waktu, array $validated): string
    {
        $relativeDir = self::relativeDir($instansi, $idPelanggan, $waktu);
        $absDir = self::baseDir() . '/' . $relativeDir;
        if (!is_dir($absDir) && !@mkdir($absDir, 0775, true) && !is_dir($absDir)) {
            throw new RuntimeException('Direktori upload tidak dapat dibuat: ' . $relativeDir);
        }
        $filename = self::randomName($validated['ext']);
        $dest = $absDir . '/' . $filename;
        $moved = is_uploaded_file($validated['tmp_name'])
            ? @move_uploaded_file($validated['tmp_name'], $dest)
            : (@rename($validated['tmp_name'], $dest) || (@copy($validated['tmp_name'], $dest) && @unlink($validated['tmp_name'])));
        if (!$moved) {
            throw new RuntimeException('Gagal menyimpan file foto.');
        }
        @chmod($dest, 0644);
        return $relativeDir . '/' . $filename;
    }

    /**
     * Hapus file foto (jika ada) berdasarkan path relatif.
     */
    public static function delete(?string $relative): void
    {
        $relative = trim((string) $relative);
        if ($relative === '' || $relative === 'null') {
            return;
        }
        $abs = self::baseDir() . '/' . ltrim($relative, '/');
        $real = realpath($abs);
        $base = realpath(self::baseDir());
        if ($real && $base && strpos($real, $base . DIRECTORY_SEPARATOR) === 0 && is_file($real)) {
            @unlink($real);
        }
    }

    /**
     * File absolut dari path relatif (dengan cek agar tidak keluar dari folder upload).
     */
    public static function absolutePath(?string $relative): ?string
    {
        $relative = trim((string) $relative);
        if ($relative === '' || $relative === 'null') {
            return null;
        }
        $abs = self::baseDir() . '/' . ltrim(str_replace('\\', '/', $relative), '/');
        $real = realpath($abs);
        $base = realpath(self::baseDir());
        if ($real && $base && strpos($real, $base . DIRECTORY_SEPARATOR) === 0 && is_file($real)) {
            return $real;
        }
        return null;
    }
}
