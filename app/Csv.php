<?php
/**
 * Utilitas CSV: deteksi delimiter, normalisasi header, baca/tulis baris.
 *
 * Format file mengikuti file contoh pengguna:
 *  - delimiter titik koma (;), fallback koma (,)
 *  - akhir baris CRLF (\r\n)
 *  - UTF-8 (BOM di header diabaikan saat dibaca)
 */
class Csv
{
    /**
     * Deteksi delimiter dari baris header.
     */
    public static function detectDelimiter(string $headerLine): string
    {
        $counts = [
            ';'  => substr_count($headerLine, ';'),
            ','  => substr_count($headerLine, ','),
            "\t" => substr_count($headerLine, "\t"),
        ];
        arsort($counts);
        $best = key($counts);
        return ((int) $counts[$best]) > 0 ? (string) $best : ';';
    }

    /**
     * Normalisasi nama kolom header: buang BOM, rapikan spasi, huruf besar.
     */
    public static function normalizeHeader(?string $header): string
    {
        $h = self::stripBom((string) $header);
        $h = preg_replace('/\s+/u', ' ', $h) ?? $h;
        return mb_strtoupper(trim($h));
    }

    /**
     * Buang UTF-8 BOM di awal string.
     */
    public static function stripBom(string $value): string
    {
        return preg_replace('/^\xEF\xBB\xBF/', '', $value) ?? $value;
    }

    /**
     * Tulis satu baris CSV (delimiter ';', akhir baris CRLF).
     * Field yang berisi delimiter/kutip/baris baru dibungkus tanda kutip.
     *
     * @param resource $out
     */
    public static function writeRow($out, array $row): void
    {
        $cells = [];
        foreach ($row as $value) {
            $v = (string) $value;
            if ($v !== '' && (preg_match('/[;"\r\n]/', $v) || preg_match('/^\s|\s$/u', $v))) {
                $v = '"' . str_replace('"', '""', $v) . '"';
            }
            $cells[] = $v;
        }
        fwrite($out, implode(';', $cells) . "\r\n");
    }

    /**
     * Apakah nilai berupa notasi ilmiah (mis. "5.664E+11" hasil ekspor Excel)?
     */
    public static function isScientific(string $value): bool
    {
        return (bool) preg_match('/^[+-]?\d+(?:\.\d+)?[eE][+-]?\d+$/', trim($value));
    }

    /**
     * Ubah notasi ilmiah angka menjadi teks angka biasa (best effort),
     * mis. "8.66496E+14" -> "866496000000000".
     * Nilai yang bukan notasi ilmiah dikembalikan apa adanya.
     */
    public static function expandScientific(string $value): string
    {
        $v = trim($value);
        if (!preg_match('/^([+-]?)(\d+)(?:\.(\d+))?[eE]([+-]?\d+)$/', $v, $m)) {
            return $value;
        }
        $sign = $m[1] === '-' ? '-' : '';
        $int = $m[2];
        $frac = $m[3] ?? '';
        $exp = (int) $m[4];
        $digits = $int . $frac;
        $pointPos = strlen($int) + $exp;
        if ($pointPos <= 0) {
            return $sign . '0.' . str_repeat('0', -$pointPos) . $digits;
        }
        if ($pointPos >= strlen($digits)) {
            return $sign . $digits . str_repeat('0', $pointPos - strlen($digits));
        }
        return $sign . substr($digits, 0, $pointPos) . '.' . substr($digits, $pointPos);
    }

    /**
     * Bersihkan nilai sel hasil baca CSV:
     *  - baris baru -> spasi, spasi berulang dirapikan, trim
     *  - nilai "null" literal (artefak data lama) -> string kosong
     *  - akhiran " null" berulang (mis. "KP KAWARON ILIR null null") -> dibuang
     */
    public static function cleanValue($value): string
    {
        $v = (string) $value;
        $v = str_replace(["\r\n", "\r", "\n"], ' ', $v);
        $v = preg_replace('/\s+/u', ' ', $v) ?? $v;
        $v = trim($v);
        if (strcasecmp($v, 'null') === 0) {
            return '';
        }
        while (preg_match('/\s+null$/i', $v)) {
            $v = preg_replace('/\s+null$/i', '', $v) ?? $v;
            $v = trim($v);
        }
        return $v;
    }
}
