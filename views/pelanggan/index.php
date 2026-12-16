<?php
/** @var array $instansi */
/** @var string $q */
/** @var array $result {rows,total,page,pages,per_page} */
$canCreate = Auth::can('pelanggan.create');
$canEdit   = Auth::can('pelanggan.update');
$canDelete = Auth::can('pelanggan.delete');
$backUrl = url('pelanggan', array_filter(['q' => $q, 'page' => $result['page'] > 1 ? $result['page'] : null]));
?>
<div class="page-head">
    <div>
        <h1>Data Pelanggan</h1>
        <p class="muted">Subsistem aktif: <strong><?= e($instansi['nama']) ?></strong> — total <strong><?= number_format($result['total'], 0, ',', '.') ?></strong> pelanggan</p>
    </div>
    <div class="page-actions">
        <?php if ($canCreate): ?>
            <a class="btn btn-primary" href="<?= e(url('pelanggan', ['aksi' => 'create'])) ?>">+ Tambah Pelanggan</a>
        <?php endif; ?>
    </div>
</div>

<section class="card">
    <form method="get" action="index.php" class="filter-bar">
        <input type="hidden" name="r" value="pelanggan">
        <input type="text" name="q" value="<?= e($q) ?>" placeholder="Cari ID pelanggan, nama, alamat, no meter, no modem, GSM…" class="grow">
        <button type="submit" class="btn btn-secondary">Cari</button>
        <?php if ($q !== ''): ?>
            <a class="btn btn-ghost" href="<?= e(url('pelanggan')) ?>">Reset</a>
        <?php endif; ?>
    </form>
</section>

<section class="card">
    <?php if (!$result['rows']): ?>
        <p class="muted empty-state">
            <?= $q !== '' ? 'Tidak ada pelanggan yang cocok dengan pencarian "' . e($q) . '".' : 'Belum ada data pelanggan di instansi ini.' ?>
        </p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table table-striped">
                <thead>
                <tr>
                    <th>ID Pelanggan</th>
                    <th>Nama</th>
                    <th>Alamat</th>
                    <th>Tarif/Daya</th>
                    <th>No Meter</th>
                    <th>No Modem</th>
                    <th>GSM / Provider</th>
                    <th>Box / Map</th>
                    <th>Tanggal</th>
                    <th class="actions-col">Aksi</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($result['rows'] as $p): ?>
                    <tr>
                        <td class="mono"><?= e($p['id_pelanggan']) ?></td>
                        <td><strong><?= e($p['nama']) ?></strong></td>
                        <td class="wrap-cell"><?= e($p['alamat']) ?></td>
                        <td><?= e($p['tarif_daya'] ?? '-') ?></td>
                        <td class="mono"><?= e($p['nomor_meter'] ?? '-') ?></td>
                        <td class="mono"><?= e($p['nomor_modem'] ?? '-') ?></td>
                        <td><?= e($p['gsm'] ?? '-') ?> <small class="muted"><?= e($p['provider'] ?? '') ?></small></td>
                        <td>
                            <?= e($p['kode_box'] ?? '-') ?>
                            <small class="muted"><?= e($p['nomor_map'] ?? '') ?></small>
                        </td>
                        <td><?= e(format_tanggal($p['created_at'] ?? null, 'd/m/Y H:i')) ?></td>
                        <td class="actions-col">
                            <?php if ($canEdit): ?>
                                <a class="btn btn-sm btn-secondary" href="<?= e(url('pelanggan', ['aksi' => 'edit', 'id' => $p['id']])) ?>">Ubah</a>
                            <?php endif; ?>
                            <?php if ($canDelete): ?>
                                <form method="post" action="<?= e(url('pelanggan', ['aksi' => 'delete'])) ?>" class="inline-form" data-confirm="Hapus pelanggan <?= e($p['nama']) ?>?">
                                    <?= Csrf::field() ?>
                                    <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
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
                $baseParams = array_filter(['r' => 'pelanggan', 'q' => $q]);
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
