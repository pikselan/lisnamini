<?php
/** @var array $instansi */
/** @var array $kegiatan */
/** @var array $fotoFields */
$canEdit = Auth::can('kegiatan.update');
$canDelete = Auth::can('kegiatan.delete');
$k = $kegiatan;
$pel = $k['pelanggan'] ?? null;
$fotoAda = [];
foreach ($fotoFields as $col => $label) {
    if (!empty($k[$col])) {
        $fotoAda[$col] = $label;
    }
}
$show = static function ($value, string $unit = ''): string {
    if ($value === null || $value === '') {
        return '-';
    }
    return e((string) $value . ($unit !== '' ? ' ' . $unit : ''));
};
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

<div class="detail-grid detail-overview-grid">
    <section class="card">
        <h2>Data Pelanggan (snapshot)</h2>
        <dl class="detail-list">
            <div><dt>ID Pelanggan</dt><dd class="mono"><?= e($k['id_pelanggan']) ?></dd></div>
            <div><dt>Nama</dt><dd><?= e($k['nama']) ?></dd></div>
            <div><dt>Alamat</dt><dd><?= e($k['alamat'] ?? '-') ?></dd></div>
            <div><dt>Tarif/Daya</dt><dd><?= e($k['tarif_daya'] ?? '-') ?></dd></div>
            <div><dt>No Meter</dt><dd class="mono"><?= e($k['nomor_meter'] ?? '-') ?></dd></div>
            <div><dt>Merk / Tipe Meter</dt><dd><?= e(trim(($k['merk_meter'] ?? '') . ' ' . ($k['type_meter'] ?? '')) ?: '-') ?></dd></div>
            <div><dt>No Modem</dt><dd class="mono"><?= e($k['nomor_modem'] ?? '-') ?></dd></div>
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
            <div><dt>Jenis Kegiatan</dt><dd><?= e($k['kegiatan_jenis'] ?? '-') ?></dd></div>
            <div><dt>No BA</dt><dd><?= e($k['no_ba'] ?? '-') ?></dd></div>
            <div><dt>Data Sesudah Perubahan</dt><dd><?= e($k['data_sesudah'] ?? '-') ?></dd></div>
            <div><dt>Lokasi GPS</dt><dd><?= e($k['koordinat'] ?? '-') ?></dd></div>
            <div><dt>Kondisi Box</dt><dd><?= e($k['kondisi_box'] ?? '-') ?></dd></div>
            <div><dt>Kondisi Meter</dt><dd><?= e($k['kondisi_meter'] ?? '-') ?></dd></div>
            <div><dt>Kondisi SR</dt><dd><?= e($k['kondisi_sr'] ?? '-') ?></dd></div>
            <div><dt>Shuntrip</dt><dd><?= e($k['shuntrip'] ?? '-') ?></dd></div>
            <div><dt>Pembatas</dt><dd><?= e($k['pembatas'] ?? '-') ?></dd></div>
            <div><dt>Merek Pembatas</dt><dd><?= e($k['merek_pembatas'] ?? '-') ?></dd></div>
            <div><dt>Arus Pembatas</dt><dd><?= e($k['arus_pembatas'] ?? '-') ?></dd></div>
            <div><dt>Ratio CT</dt><dd><?= e($k['ratio_ct'] ?? '-') ?></dd></div>
            <div><dt>Cosphi</dt><dd><?= e($k['cosphi'] ?? '-') ?></dd></div>
            <div><dt>Pemakaian</dt><dd><?= e($k['pemakaian'] ?? '-') ?></dd></div>
        </dl>
    </section>
</div>

<div class="detail-report-grid">
    <section class="card report-panel">
        <h2>Stand KWH Meter</h2>
        <div class="report-scroll">
            <table class="report-table meter-readings">
                <thead><tr><th>Stand</th><th>WBP</th><th>LWBP 1</th><th>LWBP 2</th></tr></thead>
                <tbody><tr>
                    <th>Nilai</th>
                    <td><?= $show($k['wbp'] ?? null, 'Kwh') ?></td>
                    <td><?= $show($k['lwbp1'] ?? null, 'Kwh') ?></td>
                    <td><?= $show($k['lwbp2'] ?? null, 'Kwh') ?></td>
                </tr></tbody>
            </table>
        </div>
        <div class="report-summary-values">
            <div><span>Total</span><strong><?= $show($k['total'] ?? null, 'Kwh') ?></strong></div>
            <div><span>Kvarh</span><strong><?= $show($k['kvarh'] ?? null, 'Kvarh') ?></strong></div>
        </div>
        <h3 class="report-subtitle">Pengukuran Error</h3>
        <div class="report-summary-values error-kwh-row">
            <div><span>Error KWH</span><strong><?= $show($k['error_kwh'] ?? null) ?></strong></div>
        </div>
        <div class="report-scroll">
            <table class="report-table error-ct-table">
                <thead><tr><th>Error CT</th><th>R</th><th>S</th><th>T</th></tr></thead>
                <tbody><tr>
                    <th>Nilai</th>
                    <td><?= $show($k['error_ct_r'] ?? null, 'V') ?></td>
                    <td><?= $show($k['error_ct_s'] ?? null, 'V') ?></td>
                    <td><?= $show($k['error_ct_t'] ?? null, 'V') ?></td>
                </tr></tbody>
            </table>
        </div>
    </section>

    <section class="card report-panel">
        <h2>Hasil Pengukuran</h2>
        <div class="report-scroll">
            <table class="report-table voltage-readings">
                <thead><tr><th>Input Tegangan</th><th>R</th><th>S</th><th>T</th></tr></thead>
                <tbody>
                <tr><th>Tegangan</th><td><?= $show($k['tegangan_r'] ?? null, 'V') ?></td><td><?= $show($k['tegangan_s'] ?? null, 'V') ?></td><td><?= $show($k['tegangan_t'] ?? null, 'V') ?></td></tr>
                <tr><th>Arus</th><td><?= $show($k['arus_r'] ?? null, 'A') ?></td><td><?= $show($k['arus_s'] ?? null, 'A') ?></td><td><?= $show($k['arus_t'] ?? null, 'A') ?></td></tr>
                </tbody>
            </table>
        </div>
    </section>

    <section class="card report-panel">
        <h2>Nomor Segel</h2>
        <dl class="detail-list report-detail-list">
            <div><dt>Pintu Luar Atas</dt><dd><?= e($k['pintu_luar_atas'] ?? '-') ?></dd></div>
            <div><dt>Pintu Luar Bawah</dt><dd><?= e($k['pintu_luar_bawah'] ?? '-') ?></dd></div>
            <div><dt>Terminal KWH</dt><dd><?= e($k['terminal_kwh'] ?? '-') ?></dd></div>
            <div><dt>Modem</dt><dd><?= e($k['modem'] ?? '-') ?></dd></div>
            <div><dt>Segel Lama</dt><dd><?= e($k['segel_lama'] ?? '-') ?></dd></div>
            <div><dt>Segel Baru</dt><dd><?= e($k['segel_baru'] ?? '-') ?></dd></div>
        </dl>
    </section>

    <section class="card report-panel">
        <h2>Rincian</h2>
        <dl class="detail-list report-detail-list">
            <div><dt>Peruntukan</dt><dd><?= e($k['peruntukan'] ?? '-') ?></dd></div>
            <div><dt>Kesimpulan</dt><dd><?= e($k['kesimpulan'] ?? '-') ?></dd></div>
            <div><dt>Dibuat</dt><dd><?= e(format_tanggal($k['created_at'])) ?></dd></div>
            <div><dt>Petugas</dt><dd><?= e($k['petugas'] ?? '-') ?></dd></div>
            <div><dt>Telepon Pelanggan</dt><dd><?= e($k['telepon_pelanggan'] ?? '-') ?></dd></div>
            <div><dt>Modem Baru</dt><dd><?= e($k['nomor_modem_baru'] ?? '-') ?></dd></div>
            <div><dt>Merk / Tipe Modem Baru</dt><dd><?= e(trim(($k['merk_modem_baru'] ?? '') . ' / ' . ($k['type_modem_baru'] ?? '')) ?: '-') ?></dd></div>
            <div><dt>GSM / Provider Baru</dt><dd><?= e(trim(($k['gsm_baru'] ?? '') . ' / ' . ($k['provider_baru'] ?? '')) ?: '-') ?></dd></div>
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
