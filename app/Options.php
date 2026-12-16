<?php
/**
 * Master opsi dropdown form kegiatan & jenis kegiatan.
 */
class Options
{
    public const GROUP_LABELS = [
        'kondisi_box'   => 'Kondisi Box',
        'kondisi_meter' => 'Kondisi Meter',
        'kondisi_sr'    => 'Kondisi SR',
        'shuntrip'      => 'Shuntrip',
        'pembatas'      => 'Pembatas',
        'pemakaian'     => 'Pemakaian',
        'provider'      => 'Provider GSM',
    ];

    /**
     * Daftar jenis kegiatan aktif (dropdown "Pilih Jenis Kegiatan").
     * @return array<int, array{id:int|string,nama:string}>
     */
    public static function jenisKegiatan(bool $onlyActive = true): array
    {
        $sql = 'SELECT id, nama FROM jenis_kegiatan';
        if ($onlyActive) {
            $sql .= ' WHERE aktif = 1';
        }
        $sql .= ' ORDER BY urutan ASC, nama ASC';
        return Database::instance()->query($sql);
    }

    public static function jenisKegiatanById(int $id): ?array
    {
        return Database::instance()->first('SELECT * FROM jenis_kegiatan WHERE id = ?', [$id]);
    }

    /**
     * Opsi per grup (mis. kondisi_box) untuk dropdown form.
     * @return array<int, array{id:int|string,nama:string}>
     */
    public static function byGroup(string $grup): array
    {
        return Database::instance()->query(
            'SELECT id, nama FROM form_options WHERE grup = ? AND aktif = 1 ORDER BY urutan ASC, nama ASC',
            [$grup]
        );
    }

    /**
     * Semua grup sekaligus: ['kondisi_box' => [...], ...].
     */
    public static function allGroups(): array
    {
        $rows = Database::instance()->query(
            'SELECT id, grup, nama FROM form_options WHERE aktif = 1 ORDER BY grup ASC, urutan ASC, nama ASC'
        );
        $out = [];
        foreach ($rows as $row) {
            $out[$row['grup']][] = ['id' => $row['id'], 'nama' => $row['nama']];
        }
        return $out;
    }

    /**
     * Daftar nilai teks saja per grup (untuk validasi).
     */
    public static function values(string $grup): array
    {
        return array_column(self::byGroup($grup), 'nama');
    }
}
