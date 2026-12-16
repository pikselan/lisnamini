<?php
/**
 * Jejak audit sederhana (tabel activity_logs).
 */
class Audit
{
    public static function log(string $aksi, ?string $tabel = null, ?string $recordId = null, array $detail = [], ?array $actor = null): void
    {
        try {
            $actor = $actor ?? Auth::user();
            $detailJson = $detail ? json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null;
            Database::instance()->insert('activity_logs', [
                'user_id'     => $actor['id'] ?? null,
                'instansi_id' => $actor['instansi_id'] ?? null,
                'aksi'        => $aksi,
                'tabel'       => $tabel,
                'record_id'   => $recordId,
                'detail'      => $detailJson,
                'ip'          => client_ip(),
                'created_at'  => now(),
            ]);
        } catch (Throwable $e) {
            // audit tidak boleh menggagalkan operasi utama
        }
    }
}
