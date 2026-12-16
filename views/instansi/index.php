<?php
/** @var array $actor */
/** @var array $list */
$currentInstansiId = (int) Auth::instansiId();
?>
<div class="page-head">
    <div>
        <h1>Master Instansi / Subsistem</h1>
        <p class="muted">Daftar subsistem yang tampil di dropdown login. Menambah instansi otomatis membuat tabel <code>{prefix}_pelanggans</code>, <code>{prefix}_data_kegiatans</code>, <code>{prefix}_kegiatans</code> di database tunggal.</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-primary" href="<?= e(url('instansi', ['aksi' => 'create'])) ?>">+ Tambah Instansi</a>
    </div>
</div>

<section class="card">
    <?php if (!$list): ?>
        <p class="muted empty-state">Belum ada instansi.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table table-striped">
                <thead>
                <tr>
                    <th>Urutan</th>
                    <th>Kode</th>
                    <th>Nama</th>
                    <th>Jenis</th>
                    <th>Prefix Tabel</th>
                    <th>Direktori Upload</th>
                    <th class="num">User</th>
                    <th class="num">Pelanggan</th>
                    <th class="num">Kegiatan</th>
                    <th>Status</th>
                    <th class="actions-col">Aksi</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($list as $inst): ?>
                    <tr>
                        <td class="num"><?= (int) $inst['urutan'] ?></td>
                        <td class="mono"><?= e($inst['kode']) ?></td>
                        <td>
                            <strong><?= e($inst['nama']) ?></strong>
                            <?php if ((int) $inst['id'] === $currentInstansiId): ?> <span class="badge">Aktif dipakai</span><?php endif; ?>
                            <?php if (!empty($inst['keterangan'])): ?><br><small class="muted"><?= e($inst['keterangan']) ?></small><?php endif; ?>
                        </td>
                        <td><span class="badge"><?= e($inst['jenis']) ?></span></td>
                        <td class="mono"><?= e($inst['prefix_tabel']) ?></td>
                        <td class="mono"><?= e($inst['direktori_upload']) ?></td>
                        <td class="num"><?= number_format((int) $inst['stats']['user'], 0, ',', '.') ?></td>
                        <td class="num"><?= number_format((int) $inst['stats']['pelanggan'], 0, ',', '.') ?></td>
                        <td class="num"><?= number_format((int) $inst['stats']['kegiatan'], 0, ',', '.') ?></td>
                        <td>
                            <?= ((int) $inst['aktif'] === 1) ? '<span class="badge badge-success">Aktif</span>' : '<span class="badge">Nonaktif</span>' ?>
                        </td>
                        <td class="actions-col">
                            <a class="btn btn-sm btn-secondary" href="<?= e(url('instansi', ['aksi' => 'edit', 'id' => $inst['id']])) ?>">Ubah</a>
                            <form method="post" action="<?= e(url('instansi', ['aksi' => 'delete'])) ?>" class="inline-form" data-confirm="Hapus instansi <?= e($inst['nama']) ?>? Hanya bisa bila belum ada data pelanggan/kegiatan.">
                                <?= Csrf::field() ?>
                                <input type="hidden" name="id" value="<?= (int) $inst['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
