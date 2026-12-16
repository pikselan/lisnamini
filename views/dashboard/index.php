<?php
/** @var array $user */
/** @var string $scope */
/** @var ?array $activeInstansi */
/** @var array $stats */
/** @var bool $hasData */
$isSuper = ($user['role'] ?? '') === 'superadmin';
?>
<div class="page-head">
    <div>
        <h1>Dashboard</h1>
        <p class="muted">
            Halo, <strong><?= e($user['name']) ?></strong> —
            <?= $scope === 'all' ? 'menampilkan seluruh instansi' : 'subsistem aktif: ' . e($activeInstansi['nama'] ?? '-') ?>
        </p>
    </div>
    <?php if ($isSuper): ?>
        <div class="tabs">
            <a class="tab <?= $scope === 'active' ? 'active' : '' ?>" href="<?= e(url('dashboard', ['scope' => 'active'])) ?>">Instansi Aktif</a>
            <a class="tab <?= $scope === 'all' ? 'active' : '' ?>" href="<?= e(url('dashboard', ['scope' => 'all'])) ?>">Semua Instansi</a>
        </div>
    <?php endif; ?>
</div>

<?php if (!$hasData): ?>
    <div class="alert alert-warning">
        Tabel data instansi belum tersedia. Jalankan <code>php tools/install.php</code> atau periksa konfigurasi database.
    </div>
<?php endif; ?>

<section class="stat-grid">
    <div class="stat-card">
        <div class="stat-label">Total Pelanggan</div>
        <div class="stat-value"><?= number_format((int) $stats['pelanggan'], 0, ',', '.') ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Total Kegiatan</div>
        <div class="stat-value"><?= number_format((int) $stats['kegiatan'], 0, ',', '.') ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Kegiatan Bulan Ini</div>
        <div class="stat-value"><?= number_format((int) $stats['kegiatan_bulan_ini'], 0, ',', '.') ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Kegiatan Hari Ini</div>
        <div class="stat-value"><?= number_format((int) $stats['kegiatan_hari_ini'], 0, ',', '.') ?></div>
    </div>
</section>

<?php if (count($stats['per_instansi']) > 1): ?>
<section class="card">
    <h2>Ringkasan per Instansi</h2>
    <div class="table-wrap">
        <table class="table">
            <thead>
            <tr>
                <th>Instansi</th>
                <th>Jenis</th>
                <th class="num">Pelanggan</th>
                <th class="num">Kegiatan</th>
                <th class="num">Kegiatan Bulan Ini</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($stats['per_instansi'] as $row): ?>
                <tr>
                    <td><?= e($row['instansi']['nama']) ?> <small class="muted">(<?= e($row['instansi']['kode']) ?>)</small></td>
                    <td><span class="badge"><?= e($row['instansi']['jenis']) ?></span></td>
                    <td class="num"><?= number_format((int) $row['pelanggan'], 0, ',', '.') ?></td>
                    <td class="num"><?= number_format((int) $row['kegiatan'], 0, ',', '.') ?></td>
                    <td class="num"><?= number_format((int) $row['kegiatan_bulan_ini'], 0, ',', '.') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>

<?php if (!empty($stats['per_jenis'])): ?>
<section class="card">
    <h2>Kegiatan per Jenis (Instansi Aktif)</h2>
    <div class="table-wrap">
        <table class="table">
            <thead>
            <tr><th>Jenis Kegiatan</th><th class="num">Jumlah</th></tr>
            </thead>
            <tbody>
            <?php foreach ($stats['per_jenis'] as $row): ?>
                <tr>
                    <td><?= e($row['jenis']) ?></td>
                    <td class="num"><?= number_format((int) $row['total'], 0, ',', '.') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>

<?php if ($stats['terbaru']): ?>
<section class="card">
    <h2>Kegiatan Terbaru</h2>
    <div class="table-wrap">
        <table class="table">
            <thead>
            <tr>
                <th>ID Pelanggan</th>
                <th>Nama</th>
                <th>Jenis Kegiatan</th>
                <th>Petugas</th>
                <th>Waktu</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($stats['terbaru'] as $k): ?>
                <tr>
                    <td class="mono"><a href="<?= e(url('kegiatan', ['aksi' => 'view', 'id' => $k['id']])) ?>"><?= e($k['id_pelanggan']) ?></a></td>
                    <td><?= e($k['nama']) ?></td>
                    <td><?= e($k['kegiatan_jenis'] ?? '-') ?></td>
                    <td><?= e($k['petugas'] ?? '-') ?></td>
                    <td><?= e(format_tanggal($k['created_at'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>

<?php if ($isSuper): ?>
<section class="card">
    <h2>Status Modul</h2>
    <div class="table-wrap">
        <table class="table">
            <thead>
            <tr><th>Modul</th><th>Status</th><th>Batch</th></tr>
            </thead>
            <tbody>
            <?php
            $batches = [
                'dashboard' => ['Selesai', '1'],
                'pelanggan' => ['Selesai', '2'],
                'kegiatan'  => ['Selesai', '2'],
                'import'    => ['Selesai', '3'],
                'laporan'   => ['Selesai', '3'],
                'users'     => ['Selesai', '4'],
                'instansi'  => ['Selesai', '4'],
                'master'    => ['Selesai', '4'],
            ];
            foreach (Navigation::menu() as $item):
                if (!Auth::can($item['perm'])) continue;
                $st = $batches[$item['r']] ?? ['Direncanakan', '-'];
            ?>
                <tr>
                    <td><?= e($item['label']) ?></td>
                    <td>
                        <?php if ($item['ready']): ?>
                            <span class="badge badge-success"><?= e($st[0]) ?></span>
                        <?php else: ?>
                            <span class="badge"><?= e($st[0]) ?></span>
                        <?php endif; ?>
                    </td>
                    <td class="num"><?= e($st[1]) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <p class="muted small" style="margin-top:10px">
        Batch 1–5 aktif: database tunggal, login subsistem, dashboard, Data Pelanggan, Data Kegiatan (form lengkap + upload foto),
        Import Pelanggan CSV, Laporan &amp; Export CSV, Manajemen Pengguna, Master Instansi, Master Form (jenis kegiatan &amp; opsi dropdown),
        serta <strong>API v1</strong> untuk aplikasi Android (<code>/api/v1/</code> — lihat <code>docs/API.md</code>).
    </p>
</section>
<?php endif; ?>
