<?php
/** @var array $instansi */
/** @var array $kegiatan */
/** @var array $fotoFields */
$canEdit = Auth::can('kegiatan.update');
$canDelete = Auth::can('kegiatan.delete');
$k = $kegiatan;
$pel = $k['pelanggan'] ?? null;
$rows = [
    'Jenis Kegiatan' => $k['kegiatan_jenis'] ?? '-',
    'No BA' => $k['no_ba'] ?? '-',
    'Data Sesudah Perubahan' => $k['data_sesudah'] ?? '-',
    'Lokasi GPS' => $k['koordinat'] ?? '-',
    'No Modem Baru' => $k['nomor_modem_baru'] ?? '-',
    'Merk Modem Baru' => $k['merk_modem_baru'] ?? '-',
    'Tipe Modem Baru' => $k['type_modem_baru'] ?? '-',
    'Provider GSM Baru' => $k['provider_baru'] ?? '-',
    'Nomor GSM Baru' => $k['gsm_baru'] ?? '-',
    'Segel Lama' => $k['segel_lama'] ?? '-',
    'Segel Baru' => $k['segel_baru'] ?? '-',
    'Kondisi Box' => $k['kondisi_box'] ?? '-',
    'Kondisi Meter' => $k['kondisi_meter'] ?? '-',
    'Kondisi SR' => $k['kondisi_sr'] ?? '-',
    'Shuntrip' => $k['shuntrip'] ?? '-',
    'Pembatas' => $k['pembatas'] ?? '-',
    'Merek Pembatas' => $k['merek_pembatas'] ?? '-',
    'Arus Pembatas' => $k['arus_pembatas'] ?? '-',
    'Ratio CT' => $k['ratio_ct'] ?? '-',
    'Cosphi' => $k['cosphi'] ?? '-',
    'Pemakaian' => $k['pemakaian'] ?? '-',
    'Tegangan R / S / T' => trim(($k['tegangan_r'] ?? '-') . ' / ' . ($k['tegangan_s'] ?? '-') . ' / ' . ($k['tegangan_t'] ?? '-')),
    'Arus R / S / T' => trim(($k['arus_r'] ?? '-') . ' / ' . ($k['arus_s'] ?? '-') . ' / ' . ($k['arus_t'] ?? '-')),
    'WBP / LWBP 1 / LWBP 2' => trim(($k['wbp'] ?? '-') . ' / ' . ($k['lwbp1'] ?? '-') . ' / ' . ($k['lwbp2'] ?? '-')),
    'Total / Kvarh' => trim(($k['total'] ?? '-') . ' / ' . ($k['kvarh'] ?? '-')),
    'Error CT R / S / T' => trim(($k['error_ct_r'] ?? '-') . ' / ' . ($k['error_ct_s'] ?? '-') . ' / ' . ($k['error_ct_t'] ?? '-')),
    'Error KWH' => $k['error_kwh'] ?? '-',
    'Pintu Luar Atas' => $k['pintu_luar_atas'] ?? '-',
    'Pintu Luar Bawah' => $k['pintu_luar_bawah'] ?? '-',
    'Terminal KWH' => $k['terminal_kwh'] ?? '-',
    'Modem' => $k['modem'] ?? '-',
    'Peruntukan' => $k['peruntukan'] ?? '-',
    'Telepon Pelanggan' => $k['telepon_pelanggan'] ?? '-',
    'Kesimpulan' => $k['kesimpulan'] ?? '-',
    'Petugas' => $k['petugas'] ?? '-',
];
$fotoAda = [];
foreach ($fotoFields as $col => $label) {
    if (!empty($k[$col])) {
        $fotoAda[$col] = $label;
    }
}
?>
<div class="page-head">
    <div>
        <h1>Detail Kegiatan</h1>
        <p class="muted">Subsistem: <strong><?= e($instansi['nama']) ?></strong> · dicatat <?= e(format_tanggal($k['created_at'])) ?> oleh <?= e($k['petugas'] ?? '-') ?></p>
    </div>
    <div class="page-actions">
        <?php if ($canEdit): ?>
            <a class="btn btn-primary" href="<?= e(url('kegiatan', ['aksi' => 'edit', 'id' => $k['id']])) ?>">Ubah</a>
        <?php endif; ?>
        <?php if ($canDelete): ?>
            <form method="post" action="<?= e(url('kegiatan', ['aksi' => 'delete'])) ?>" class="inline-form" data-confirm="Hapus data kegiatan ini?">
                <?= Csrf::field() ?>
                <input type="hidden" name="id" value="<?= (int) $k['id'] ?>">
                <input type="hidden" name="back" value="<?= e(url('kegiatan')) ?>">
                <button type="submit" class="btn btn-danger">Hapus</button>
            </form>
        <?php endif; ?>
        <a class="btn btn-ghost" href="<?= e(url('kegiatan')) ?>">← Kembali</a>
    </div>
</div>

<div class="detail-grid">
    <section class="card">
        <h2>Data Pelanggan (snapshot)</h2>
        <dl class="detail-list">
            <div><dt>ID Pelanggan</dt><dd class="mono"><?= e($k['id_pelanggan']) ?></dd></div>
            <div><dt>Nama</dt><dd><?= e($k['nama']) ?></dd></div>
            <div><dt>Alamat</dt><dd><?= e($k['alamat'] ?? '-') ?></dd></div>
            <div><dt>Tarif/Daya</dt><dd><?= e($k['tarif_daya'] ?? '-') ?></dd></div>
            <div><dt>No Meter</dt><dd><?= e($k['nomor_meter'] ?? '-') ?></dd></div>
            <div><dt>Merk / Tipe Meter</dt><dd><?= e(trim(($k['merk_meter'] ?? '') . ' ' . ($k['type_meter'] ?? '')) ?: '-') ?></dd></div>
            <div><dt>No Modem</dt><dd><?= e($k['nomor_modem'] ?? '-') ?></dd></div>
            <div><dt>Merk / Tipe Modem</dt><dd><?= e(trim(($k['merk_modem'] ?? '') . ' ' . ($k['type_modem'] ?? '')) ?: '-') ?></dd></div>
            <div><dt>No GSM / Provider</dt><dd><?= e(($k['gsm'] ?? '-') . ' / ' . ($k['provider'] ?? '-')) ?></dd></div>
            <div><dt>Data Box</dt><dd><?= e($k['data_box'] ?? '-') ?></dd></div>
            <div><dt>Kode Box</dt><dd><?= e($k['kode_box'] ?? '-') ?></dd></div>
            <div><dt>Nomor Map</dt><dd><?= e($k['nomor_map'] ?? '-') ?></dd></div>
        </dl>
        <?php if ($pel): ?>
            <p class="small muted">Data pelanggan saat ini tersedia di daftar pelanggan —
                <a href="<?= e(url('pelanggan', ['q' => $k['id_pelanggan']])) ?>">lihat pelanggan</a>.
            </p>
        <?php else: ?>
            <div class="alert alert-warning small">Pelanggan dengan ID ini tidak lagi ada di daftar pelanggan (data di atas adalah snapshot saat input).</div>
        <?php endif; ?>
    </section>

    <section class="card">
        <h2>Data Kegiatan</h2>
        <dl class="detail-list">
            <?php foreach ($rows as $label => $value): ?>
                <div>
                    <dt><?= e($label) ?></dt>
                    <dd><?= e($value !== null && $value !== '' ? $value : '-') ?></dd>
                </div>
            <?php endforeach; ?>
        </dl>
    </section>
</div>

<section class="card">
    <h2>Foto Kegiatan (<?= count($fotoAda) ?>)</h2>
    <?php if (!$fotoAda): ?>
        <p class="muted">Tidak ada foto yang diunggah untuk kegiatan ini.</p>
    <?php else: ?>
        <div class="foto-gallery">
            <?php foreach ($fotoAda as $col => $label): ?>
                <figure class="foto-item">
                    <a href="<?= e('index.php?' . http_build_query(['r' => 'kegiatan', 'aksi' => 'foto', 'id' => $k['id'], 'kolom' => $col])) ?>" target="_blank" rel="noopener">
                        <img loading="lazy" src="<?= e('index.php?' . http_build_query(['r' => 'kegiatan', 'aksi' => 'foto', 'id' => $k['id'], 'kolom' => $col])) ?>" alt="<?= e($label) ?>">
                    </a>
                    <figcaption><?= e($label) ?></figcaption>
                </figure>
            <?php endforeach; ?>
        </div>
        <?php $firstFotoCol = array_key_first($fotoAda); ?>
        <p class="small muted">Path relatif tersimpan: <code><?= e($k[$firstFotoCol] ?? '') ?></code> (contoh kolom <?= e($firstFotoCol) ?>).</p>
    <?php endif; ?>
</section>
