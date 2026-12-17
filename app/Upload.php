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
 *
 * Setiap foto yang diunggah otomatis dikompresi sebelum disimpan:
 *  - sisi terpanjang maksimal 1024px (proporsi asli dipertahankan, tidak diperbesar)
 *  - di-encode ulang sebagai JPEG quality 30%
 *  - seluruh metadata (EXIF/XMP/GPS) terhapus karena gambar ditulis ulang via GD
 *  - orientasi EXIF diterapkan dulu agar foto tidak miring setelah metadata dibuang
 * Pengaturan dapat diubah lewat config 'upload.max_dimension' & 'upload.quality'.
 * Bila ekstensi GD tidak tersedia, file disimpan apa adanya (fallback) agar
 * upload tetap berfungsi.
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
     * Foto dikompresi (maks 1024px sisi terpanjang, JPEG quality 30%, tanpa metadata)
     * sebelum disimpan; hasil kompresi selalu berformat JPEG (.jpeg).
     * Mengembalikan path relatif (tanpa "uploads/") yang siap disimpan ke DB.
     */
    public static function store(array $instansi, string $idPelanggan, string $waktu, array $validated): string
    {
        $relativeDir = self::relativeDir($instansi, $idPelanggan, $waktu);
        $absDir = self::baseDir() . '/' . $relativeDir;
        if (!is_dir($absDir) && !@mkdir($absDir, 0775, true) && !is_dir($absDir)) {
            throw new RuntimeException('Direktori upload tidak dapat dibuat: ' . $relativeDir);
        }
        $tmpName = (string) $validated['tmp_name'];

        // Coba kompres via GD. Bila berhasil, file hasil kompresi yang disimpan.
        $compressed = self::compressToJpeg($tmpName, $absDir);
        if ($compressed !== null) {
            return $relativeDir . '/' . $compressed;
        }

        // Fallback (GD tidak tersedia / gambar tidak dapat diproses):
        // simpan file asli apa adanya dengan ekstensi aslinya.
        $filename = self::randomName($validated['ext']);
        $dest = $absDir . '/' . $filename;
        $moved = is_uploaded_file($tmpName)
            ? @move_uploaded_file($tmpName, $dest)
            : (@rename($tmpName, $dest) || (@copy($tmpName, $dest) && @unlink($tmpName)));
        if (!$moved) {
            throw new RuntimeException('Gagal menyimpan file foto.');
        }
        @chmod($dest, 0644);
        return $relativeDir . '/' . $filename;
    }

    /**
     * Kompresi gambar menjadi JPEG: sisi terpanjang maks 1024px, quality 30%,
     * metadata EXIF/XMP dihapus (gambar ditulis ulang dari pikselnya saja).
     * Orientasi EXIF diterapkan sebelum resize agar hasil tidak miring.
     *
     * @return string|null nama file hasil kompresi (di dalam $absDir), atau null bila
     *                     GD tidak tersedia / gambar tidak dapat diproses
     */
    private static function compressToJpeg(string $tmpName, string $absDir): ?string
    {
        if (!extension_loaded('gd') || !function_exists('imagecreatefromstring')
            || !function_exists('imagejpeg') || !function_exists('imagecreatetruecolor')) {
            return null;
        }
        $raw = @file_get_contents($tmpName);
        if ($raw === false || $raw === '') {
            return null;
        }
        $src = @imagecreatefromstring($raw);
        if ($src === false) {
            return null;
        }

        try {
            // Terapkan orientasi EXIF (foto HP) sebelum metadata dibuang.
            $src = self::applyExifOrientation($src, $tmpName);

            $w = imagesx($src);
            $h = imagesy($src);
            if ($w <= 0 || $h <= 0) {
                return null;
            }

            $maxDim = max(1, (int) config('upload.max_dimension', 1024));
            $quality = max(1, min(100, (int) config('upload.quality', 30)));

            $scale = min(1.0, $maxDim / max($w, $h));
            $newW = max(1, (int) round($w * $scale));
            $newH = max(1, (int) round($h * $scale));

            $dst = imagecreatetruecolor($newW, $newH);
            if ($dst === false) {
                return null;
            }
            // Latar putih untuk PNG transparan (JPEG tidak mendukung alpha).
            $white = imagecolorallocate($dst, 255, 255, 255);
            if ($white !== false) {
                imagefilledrectangle($dst, 0, 0, $newW, $newH, $white);
            }
            imagealphablending($dst, true);
            $ok = imagecopyresampled($dst, $src, 0, 0, 0, 0, $newW, $newH, $w, $h);
            if ($ok === false) {
                imagedestroy($dst);
                return null;
            }

            $filename = self::randomName('jpeg');
            $dest = $absDir . '/' . $filename;
            // imagejpeg menulis piksel saja → EXIF/XMP/GPS ikut terhapus.
            $written = @imagejpeg($dst, $dest, $quality);
            imagedestroy($dst);
            if ($written !== true || !is_file($dest)) {
                @unlink($dest);
                return null;
            }
            @chmod($dest, 0644);
            // File sumber sudah dikompresi → bersihkan file sementara
            // (untuk upload asli PHP juga membersihkannya otomatis).
            @unlink($tmpName);
            return $filename;
        } finally {
            if (is_resource($src) || $src instanceof \GdImage) {
                imagedestroy($src);
            }
        }
    }

    /**
     * Putar/balik gambar sesuai tag Orientation EXIF (1-8).
     * Mengembalikan gambar baru (gambar asli dihancurkan) atau gambar asli
     * bila tidak ada orientasi yang perlu diterapkan.
     * @param resource|\GdImage $img
     * @return resource|\GdImage
     */
    private static function applyExifOrientation($img, string $tmpName)
    {
        if (!function_exists('exif_read_data')) {
            return $img;
        }
        $exif = @exif_read_data($tmpName);
        if ($exif === false || empty($exif['Orientation'])) {
            return $img;
        }
        $orientation = (int) $exif['Orientation'];
        if ($orientation < 2 || $orientation > 8) {
            return $img;
        }
        $w = imagesx($img);
        $h = imagesy($img);
        $out = imagecreatetruecolor($w, $h);
        if ($out === false) {
            return $img;
        }
        imagecopy($out, $img, 0, 0, 0, 0, $w, $h);
        imagedestroy($img);
        switch ($orientation) {
            case 2: // flip horizontal
                imageflip($out, IMG_FLIP_HORIZONTAL);
                return $out;
            case 3: // putar 180
                $rot = imagerotate($out, 180, 0);
                if ($rot === false) {
                    return $out;
                }
                imagedestroy($out);
                return $rot;
            case 4: // flip vertikal
                imageflip($out, IMG_FLIP_VERTICAL);
                return $out;
            case 5: // transpose (flip horizontal + putar 90 CW)
                imageflip($out, IMG_FLIP_HORIZONTAL);
                $rot = imagerotate($out, -90, 0);
                if ($rot === false) {
                    return $out;
                }
                imagedestroy($out);
                return $rot;
            case 6: // putar 90 CW
                $rot = imagerotate($out, -90, 0);
                if ($rot === false) {
                    return $out;
                }
                imagedestroy($out);
                return $rot;
            case 7: // transverse (flip vertikal + putar 90 CW)
                imageflip($out, IMG_FLIP_VERTICAL);
                $rot = imagerotate($out, -90, 0);
                if ($rot === false) {
                    return $out;
                }
                imagedestroy($out);
                return $rot;
            case 8: // putar 90 CCW
                $rot = imagerotate($out, 90, 0);
                if ($rot === false) {
                    return $out;
                }
                imagedestroy($out);
                return $rot;
        }
        return $out;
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
