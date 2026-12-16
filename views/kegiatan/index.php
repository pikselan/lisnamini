<?php
/** @var array $instansi */
/** @var array $filters */
/** @var array $result */
/** @var array $jenisList */
/** @var array $fotoFields */
$sort = $sort ?? ['key' => 'created_at', 'dir' => 'desc'];
$sortParams = array_filter([
    'r' => 'kegiatan', 'q' => $filters['q'], 'jenis' => $filters['jenis'] ?: null,
    'dari' => $filters['dari'], 'sampai' => $filters['sampai'], 'petugas' => $filters['petugas'],
]);
$canCreate = Auth::can('kegiatan.create');
$canEdit   = Auth::can('kegiatan.update');
$canDelete = Auth::can('kegiatan.delete');
$backUrl = 'index.php?' . http_build_query(array_filter([
    'r' => 'kegiatan', 'q' => $filters['q'], 'jenis' => $filters['jenis'] ?: null,
    'dari' => $filters['dari'], 'sampai' => $filters['sampai'], 'petugas' => $filters['petugas'],
    'page' => $result['page'] > 1 ? $result['page'] : null,
    'sort' => $sort['key'], 'dir' => $sort['dir'],
]));
$hasFilter = $filters['q'] !== '' || $filters['jenis'] > 0 || $filters['dari'] !== '' || $filters['sampai'] !== '' || $filters['petugas'] !== '';
?>
<div class="page-head">
    <div>
        <h1>Data Kegiatan</h1>
        <p class="muted">Subsistem aktif: <strong><?= e($instansi['nama']) ?></strong> — total <strong><?= number_format($result['total'], 0, ',', '.') ?></strong> kegiatan</p>
    </div>
    <div class="page-actions">
        <?php if ($canCreate): ?>
            <a class="btn btn-primary" href="<?= e(url('kegiatan', ['aksi' => 'create'])) ?>">+ Input Data Kegiatan</a>
        <?php endif; ?>
    </div>
</div>

<section class="card">
    <form method="get" action="index.php" class="filter-bar filter-wrap">
        <input type="hidden" name="r" value="kegiatan">
        <input type="text" name="q" value="<?= e($filters['q']) ?>" placeholder="Cari ID pelanggan, nama, no BA, petugas…" class="grow">
        <select name="jenis">
            <option value="">Semua Jenis</option>
            <?php foreach ($jenisList as $j): ?>
                <option value="<?= (int) $j['id'] ?>" <?= $filters['jenis'] === (int) $j['id'] ? 'selected' : '' ?>><?= e($j['nama']) ?></option>
            <?php endforeach; ?>
        </select>
        <label class="filter-date"><span class="muted small">Dari</span><input type="date" name="dari" value="<?= e($filters['dari']) ?>"></label>
        <label class="filter-date"><span class="muted small">Sampai</span><input type="date" name="sampai" value="<?= e($filters['sampai']) ?>"></label>
        <button type="submit" class="btn btn-secondary">Terapkan</button>
        <?php if ($hasFilter): ?>
            <a class="btn btn-ghost" href="<?= e(url('kegiatan')) ?>">Reset</a>
        <?php endif; ?>
    </form>
</section>

<section class="card">
    <?php if (!$result['rows']): ?>
        <p class="muted empty-state">
            <?= $hasFilter ? 'Tidak ada kegiatan yang cocok dengan filter.' : 'Belum ada data kegiatan di instansi ini.' ?>
        </p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table table-striped">
                <thead>
                <tr>
                    <?= sort_th('Tanggal', 'created_at', $sort, $sortParams) ?>
                    <?= sort_th('ID Pelanggan', 'id_pelanggan', $sort, $sortParams) ?>
                    <?= sort_th('Nama', 'nama', $sort, $sortParams) ?>
                    <?= sort_th('Jenis Kegiatan', 'kegiatan_jenis', $sort, $sortParams) ?>
                    <?= sort_th('Kondisi Box / Meter', 'kondisi_box', $sort, $sortParams) ?>
                    <?= sort_th('Petugas', 'petugas', $sort, $sortParams) ?>
                    <th>Foto</th>
                    <th class="actions-col">Aksi</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($result['rows'] as $k): ?>
                    <?php
                    $fotoCount = 0;
                    foreach (array_keys($fotoFields) as $col) {
                        if (!empty($k[$col])) $fotoCount++;
                    }
                    ?>
                    <tr>
                        <td><?= e(format_tanggal($k['created_at'], 'd/m/Y H:i')) ?></td>
                        <td class="mono"><?= e($k['id_pelanggan']) ?></td>
                        <td><strong><?= e($k['nama']) ?></strong></td>
                        <td>
                            <?= e($k['kegiatan_jenis'] ?? '-') ?>
                            <?php if (!empty($k['no_ba'])): ?><br><small class="muted">BA: <?= e($k['no_ba']) ?></small><?php endif; ?>
                        </td>
                        <td>
                            <small><?= e($k['kondisi_box'] ?? '-') ?></small><br>
                            <small class="muted"><?= e($k['kondisi_meter'] ?? '') ?></small>
                        </td>
                        <td><?= e($k['petugas'] ?? '-') ?></td>
                        <td><?= $fotoCount > 0 ? '<span class="badge">' . $fotoCount . ' foto</span>' : '<small class="muted">-</small>' ?></td>
                        <td class="actions-col">
                            <a class="btn btn-sm btn-secondary" href="<?= e(url('kegiatan', ['aksi' => 'view', 'id' => $k['id']])) ?>">Detail</a>
                            <?php if ($canEdit): ?>
                                <a class="btn btn-sm btn-secondary" href="<?= e(url('kegiatan', ['aksi' => 'edit', 'id' => $k['id']])) ?>">Ubah</a>
                            <?php endif; ?>
                            <?php if ($canDelete): ?>
                                <form method="post" action="<?= e(url('kegiatan', ['aksi' => 'delete'])) ?>" class="inline-form" data-confirm="Hapus data kegiatan <?= e($k['id_pelanggan']) ?> (<?= e($k['kegiatan_jenis'] ?? '-') ?>)?">
                                    <?= Csrf::field() ?>
                                    <input type="hidden" name="id" value="<?= (int) $k['id'] ?>">
                                    <input type="hidden" name="back" value="<?= e($backUrl) ?>">
                                    <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($result['pages'] > 1): ?>
            <nav class="pagination">
                <?php
                $baseParams = array_filter([
                    'r' => 'kegiatan', 'q' => $filters['q'], 'jenis' => $filters['jenis'] ?: null,
                    'dari' => $filters['dari'], 'sampai' => $filters['sampai'], 'petugas' => $filters['petugas'],
                    'sort' => $sort['key'], 'dir' => $sort['dir'],
                ]);
                $mk = static function (int $p) use ($baseParams): string {
                    return 'index.php?' . http_build_query(array_merge($baseParams, ['page' => $p]));
                };
                ?>
                <?php if ($result['page'] > 1): ?>
                    <a class="btn btn-sm btn-ghost" href="<?= e($mk($result['page'] - 1)) ?>">‹ Sebelumnya</a>
                <?php endif; ?>
                <span class="muted small">Halaman <?= (int) $result['page'] ?> dari <?= (int) $result['pages'] ?></span>
                <?php if ($result['page'] < $result['pages']): ?>
                    <a class="btn btn-sm btn-ghost" href="<?= e($mk($result['page'] + 1)) ?>">Berikutnya ›</a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</section>
