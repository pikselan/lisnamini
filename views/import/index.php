<?php
/** @var array $instansi */
/** @var array $logs */
/** @var bool $hasLogs */
/** @var ?array $lastResult */
/** @var array $templateHead */
/** @var int $maxSizeMb */
/** @var int $totalPelanggan */
?>
<div class="page-head">
    <div>
        <h1>Import Pelanggan</h1>
        <p class="muted">Subsistem aktif: <strong><?= e($instansi['nama']) ?></strong> — saat ini <strong><?= number_format($totalPelanggan, 0, ',', '.') ?></strong> pelanggan terdaftar</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-ghost" href="<?= e(url('laporan')) ?>">Laporan &amp; Export →</a>
    </div>
</div>

<?php if ($lastResult): ?>
    <section class="card">
        <h2>Hasil Import Terakhir</h2>
        <div class="stat-grid stat-grid-4">
            <div class="stat-card"><div class="stat-label">Total Baris</div><div class="stat-value"><?= number_format((int) $lastResult['total'], 0, ',', '.') ?></div></div>
            <div class="stat-card"><div class="stat-label">Baru</div><div class="stat-value"><?= number_format((int) $lastResult['inserted'], 0, ',', '.') ?></div></div>
            <div class="stat-card"><div class="stat-label">Diperbarui</div><div class="stat-value"><?= number_format((int) $lastResult['updated'], 0, ',', '.') ?></div></div>
            <div class="stat-card"><div class="stat-label">Dilewati</div><div class="stat-value"><?= number_format((int) $lastResult['skipped'], 0, ',', '.') ?></div></div>
        </div>
        <p class="small muted" style="margin-top:8px">
            Delimiter terdeteksi: <code><?= e($lastResult['delimiter']) ?></code> ·
            Kolom terbaca: <?= count($lastResult['headers']) ?>
        </p>
        <?php if (!empty($lastResult['errors'])): ?>
            <h3>Contoh baris bermasalah (maks 50)</h3>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Baris</th><th>Keterangan</th></tr></thead>
                    <tbody>
                    <?php foreach ($lastResult['errors'] as $err): ?>
                        <tr><td class="mono"><?= (int) $err['line'] ?></td><td><?= e($err['message']) ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>

<div class="detail-grid">
    <section class="card">
        <h2>Upload CSV Pelanggan Terbaru</h2>
        <form method="post" action="<?= e(url('import', ['aksi' => 'upload'])) ?>" enctype="multipart/form-data" class="form-card" data-once-submit>
            <?= Csrf::field() ?>
            <label class="field">
                <span class="required">File CSV</span>
                <input type="file" name="file" accept=".csv,text/csv" required>
                <small class="muted">Maks <?= (int) $maxSizeMb ?> MB, delimiter <code>;</code> atau <code>,</code>, UTF-8.</small>
            </label>
            <div class="form-actions" style="justify-content:flex-start">
                <button type="submit" class="btn btn-primary">Import Sekarang</button>
                <a class="btn btn-secondary" href="<?= e(url('import', ['aksi' => 'template'])) ?>">Unduh Template CSV</a>
            </div>
        </form>
        <p class="small muted" style="margin-top:12px">
            Aturan import: pelanggan dicocokkan berdasarkan <strong>ID Pelanggan</strong> di instansi aktif —
            jika sudah ada datanya <strong>diperbarui</strong> (hanya kolom yang berisi nilai di CSV yang menimpa),
            jika belum ada <strong>ditambahkan</strong>. Baris tanpa ID Pelanggan dilewati.
            Pelanggan yang sebelumnya dihapus akan dipulihkan.
        </p>
    </section>

    <section class="card">
        <h2>Format Kolom CSV</h2>
        <p class="small muted">Header sesuai file <code>import_data_pelanggan_terbaru.csv</code>. Alias header format export (ID Pel, Nama Pelanggan, Nomor Modem, dst.) juga dikenali.</p>
        <ol class="header-list">
            <?php foreach ($templateHead as $i => $h): ?>
                <li><code><?= e($h) ?></code></li>
            <?php endforeach; ?>
        </ol>
        <p class="small muted">
            Kolom <code>TARIF</code> dan <code>DAYA</code> digabung menjadi <code>tarif_daya</code> (mis. <code>B2/16500</code>).<br>
            <code>NO COMM DEVICE</code> → nomor modem · <code>MERK/TYPE COMM DEVICE</code> → merk/tipe modem · <code>NO SIM</code> → nomor GSM · <code>BERKAS</code> → data box.
        </p>
    </section>
</div>

<section class="card">
    <h2>Riwayat Import</h2>
    <?php if (!$hasLogs): ?>
        <div class="alert alert-warning">Tabel <code>import_logs</code> belum tersedia. Jalankan installer untuk membuat tabel master.</div>
    <?php elseif (!$logs): ?>
        <p class="muted empty-state">Belum ada riwayat import untuk instansi ini.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table table-striped">
                <thead>
                <tr>
                    <th>Waktu</th>
                    <th>File</th>
                    <th>Oleh</th>
                    <th class="num">Total</th>
                    <th class="num">Baru</th>
                    <th class="num">Diperbarui</th>
                    <th class="num">Dilewati</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($logs as $log): ?>
                    <tr>
                        <td><?= e(format_tanggal($log['created_at'])) ?></td>
                        <td class="wrap-cell"><?= e($log['filename'] ?? '-') ?></td>
                        <td><?= e($log['user_name'] ?? '-') ?></td>
                        <td class="num"><?= number_format((int) $log['total'], 0, ',', '.') ?></td>
                        <td class="num"><?= number_format((int) $log['inserted'], 0, ',', '.') ?></td>
                        <td class="num"><?= number_format((int) $log['updated'], 0, ',', '.') ?></td>
                        <td class="num"><?= number_format((int) $log['skipped'], 0, ',', '.') ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
