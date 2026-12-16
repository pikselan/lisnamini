<?php
/** @var array $instansi */
/** @var string $dari */
/** @var string $sampai */
/** @var int $totalKegiatan */
/** @var int $totalPelanggan */
/** @var array $perJenis */
/** @var array $perPetugas */
/** @var array $perTanggal */
/** @var array $jenisList */
/** @var bool $canExportPelanggan */
/** @var bool $canExportKegiatan */
$defaultDari = $dari !== '' ? $dari : date('Y-m-01');
$defaultSampai = $sampai !== '' ? $sampai : date('Y-m-d');
?>
<div class="page-head">
    <div>
        <h1>Laporan &amp; Export</h1>
        <p class="muted">Subsistem aktif: <strong><?= e($instansi['nama']) ?></strong></p>
    </div>
    <div class="page-actions">
        <a class="btn btn-ghost" href="<?= e(url('kegiatan')) ?>">← Data Kegiatan</a>
    </div>
</div>

<section class="card">
    <h2>Rentang Tanggal Laporan</h2>
    <form method="get" action="index.php" class="filter-bar filter-wrap">
        <input type="hidden" name="r" value="laporan">
        <label class="filter-date"><span class="muted small">Dari</span><input type="date" name="dari" value="<?= e($dari) ?>"></label>
        <label class="filter-date"><span class="muted small">Sampai</span><input type="date" name="sampai" value="<?= e($sampai) ?>"></label>
        <button type="submit" class="btn btn-secondary">Tampilkan</button>
        <?php if ($dari !== '' || $sampai !== ''): ?>
            <a class="btn btn-ghost" href="<?= e(url('laporan')) ?>">Reset</a>
        <?php endif; ?>
        <span class="muted small">Kosongkan tanggal untuk menampilkan semua data.</span>
    </form>
</section>

<section class="stat-grid">
    <div class="stat-card">
        <div class="stat-label">Total Kegiatan<?= ($dari !== '' || $sampai !== '') ? ' (rentang)' : '' ?></div>
        <div class="stat-value"><?= number_format($totalKegiatan, 0, ',', '.') ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Total Pelanggan</div>
        <div class="stat-value"><?= number_format($totalPelanggan, 0, ',', '.') ?></div>
    </div>
</section>

<div class="detail-grid">
    <section class="card">
        <h2>Rekap per Jenis Kegiatan</h2>
        <?php if (!$perJenis): ?>
            <p class="muted">Tidak ada data kegiatan pada rentang ini.</p>
        <?php else: ?>
            <table class="table">
                <thead><tr><th>Jenis Kegiatan</th><th class="num">Jumlah</th></tr></thead>
                <tbody>
                <?php foreach ($perJenis as $r): ?>
                    <tr><td><?= e($r['label']) ?></td><td class="num"><?= number_format((int) $r['total'], 0, ',', '.') ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>

    <section class="card">
        <h2>Rekap per Petugas</h2>
        <?php if (!$perPetugas): ?>
            <p class="muted">Belum ada data.</p>
        <?php else: ?>
            <table class="table">
                <thead><tr><th>Petugas</th><th class="num">Jumlah</th></tr></thead>
                <tbody>
                <?php foreach ($perPetugas as $r): ?>
                    <tr><td><?= e($r['label']) ?></td><td class="num"><?= number_format((int) $r['total'], 0, ',', '.') ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>
</div>

<section class="card">
    <h2>Rekap per Tanggal (15 terakhir)</h2>
    <?php if (!$perTanggal): ?>
        <p class="muted">Belum ada data.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Tanggal</th><th class="num">Jumlah Kegiatan</th></tr></thead>
                <tbody>
                <?php foreach ($perTanggal as $r): ?>
                    <tr><td><?= e(format_tanggal((string) $r['label'], 'd/m/Y')) ?></td><td class="num"><?= number_format((int) $r['total'], 0, ',', '.') ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<div class="detail-grid">
    <?php if ($canExportKegiatan): ?>
    <section class="card">
        <h2>Export Kegiatan (Range Tanggal)</h2>
        <p class="small muted">Menghasilkan CSV 64 kolom sesuai format <code>export_data_kegiatan_range_tanggal.csv</code> (termasuk kolom Tanggal &amp; Petugas).</p>
        <form method="get" action="index.php" class="form-card">
            <input type="hidden" name="r" value="laporan">
            <input type="hidden" name="aksi" value="export_kegiatan">
            <div class="field-row">
                <label class="field">
                    <span class="required">Dari Tanggal</span>
                    <input type="date" name="dari" value="<?= e($defaultDari) ?>" required>
                </label>
                <label class="field">
                    <span class="required">Sampai Tanggal</span>
                    <input type="date" name="sampai" value="<?= e($defaultSampai) ?>" required>
                </label>
            </div>
            <div class="field-row">
                <label class="field">
                    <span>Jenis Kegiatan (opsional)</span>
                    <select name="jenis">
                        <option value="">Semua Jenis</option>
                        <?php foreach ($jenisList as $j): ?>
                            <option value="<?= (int) $j['id'] ?>"><?= e($j['nama']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="field">
                    <span>Petugas (opsional)</span>
                    <input type="text" name="petugas" placeholder="nama petugas">
                </label>
            </div>
            <div class="form-actions" style="justify-content:flex-start">
                <button type="submit" class="btn btn-primary">Unduh CSV Kegiatan</button>
            </div>
        </form>
    </section>
    <?php endif; ?>

    <?php if ($canExportPelanggan): ?>
    <section class="card">
        <h2>Export Semua Pelanggan</h2>
        <p class="small muted">Menghasilkan CSV 19 kolom sesuai format <code>export_semua_data_pelanggan.csv</code> (Tarif/Daya dipisah dari <code>tarif_daya</code>).</p>
        <form method="get" action="index.php" class="form-card">
            <input type="hidden" name="r" value="laporan">
            <input type="hidden" name="aksi" value="export_pelanggan">
            <label class="field">
                <span>Kata Kunci (opsional)</span>
                <input type="text" name="q" placeholder="ID pelanggan / nama / alamat / no meter / GSM">
                <small class="muted">Kosongkan untuk mengekspor semua pelanggan instansi aktif.</small>
            </label>
            <div class="form-actions" style="justify-content:flex-start">
                <button type="submit" class="btn btn-primary">Unduh CSV Pelanggan</button>
            </div>
        </form>
    </section>
    <?php endif; ?>
</div>
