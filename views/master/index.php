<?php
/** @var array $actor */
/** @var array $jenis */
/** @var array $byGroup */
/** @var array $groupLabels */
/** @var array $usedJenis */
/** @var string $tab */
$tab = $tab === 'opsi' ? 'opsi' : 'jenis';
?>
<div class="page-head">
    <div>
        <h1>Master Form</h1>
        <p class="muted">Sumber dropdown <strong>Pilih Jenis Kegiatan</strong> dan opsi kondisi pada form Data Kegiatan. Perubahan langsung berlaku untuk form &amp; API.</p>
    </div>
    <div class="tabs">
        <a class="tab <?= $tab === 'jenis' ? 'active' : '' ?>" href="<?= e(url('master', ['tab' => 'jenis'])) ?>">Jenis Kegiatan (<?= count($jenis) ?>)</a>
        <a class="tab <?= $tab === 'opsi' ? 'active' : '' ?>" href="<?= e(url('master', ['tab' => 'opsi'])) ?>">Opsi Dropdown</a>
    </div>
</div>

<?php if ($tab === 'jenis'): ?>
    <section class="card">
        <h2>Tambah Jenis Kegiatan</h2>
        <form method="post" action="<?= e(url('master')) ?>" class="filter-bar filter-wrap">
            <?= Csrf::field() ?>
            <input type="hidden" name="aksi" value="jenis_add">
            <input type="hidden" name="tab" value="jenis">
            <input type="text" name="nama" placeholder="Nama jenis kegiatan (mis. Ganti Modem)" required class="grow">
            <input type="number" name="urutan" value="0" step="1" style="width:90px" title="Urutan">
            <select name="aktif"><option value="1" selected>Aktif</option><option value="0">Nonaktif</option></select>
            <button type="submit" class="btn btn-primary">+ Tambah</button>
        </form>
    </section>

    <section class="card">
        <div class="table-wrap">
            <table class="table table-striped">
                <thead>
                <tr>
                    <th>Urutan</th>
                    <th>Nama Jenis Kegiatan</th>
                    <th>Status</th>
                    <th class="num">Dipakai</th>
                    <th class="actions-col">Aksi</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($jenis as $j): ?>
                    <?php $fid = 'jenis-' . (int) $j['id']; ?>
                    <tr>
                        <td class="num"><?= (int) $j['urutan'] ?></td>
                        <td>
                            <form method="post" action="<?= e(url('master')) ?>" class="inline-edit" id="f-<?= $fid ?>">
                                <?= Csrf::field() ?>
                                <input type="hidden" name="aksi" value="jenis_update">
                                <input type="hidden" name="tab" value="jenis">
                                <input type="hidden" name="id" value="<?= (int) $j['id'] ?>">
                                <input type="hidden" name="urutan" value="<?= (int) $j['urutan'] ?>">
                                <input type="text" name="nama" value="<?= e($j['nama']) ?>" required class="inline-input grow">
                                <input type="hidden" name="aktif" value="<?= (int) $j['aktif'] ?>">
                            </form>
                        </td>
                        <td>
                            <span class="badge <?= (int) $j['aktif'] === 1 ? 'badge-success' : '' ?>"><?= (int) $j['aktif'] === 1 ? 'Aktif' : 'Nonaktif' ?></span>
                        </td>
                        <td class="num"><?= number_format((int) ($usedJenis[(int) $j['id']] ?? 0), 0, ',', '.') ?></td>
                        <td class="actions-col">
                            <button type="submit" form="f-<?= $fid ?>" class="btn btn-sm btn-secondary">Simpan</button>
                            <form method="post" action="<?= e(url('master', ['tab' => 'jenis'])) ?>" class="inline-form" data-confirm="Hapus jenis kegiatan &quot;<?= e($j['nama']) ?>&quot;?">
                                <?= Csrf::field() ?>
                                <input type="hidden" name="aksi" value="jenis_delete">
                                <input type="hidden" name="tab" value="jenis">
                                <input type="hidden" name="id" value="<?= (int) $j['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php else: ?>
    <?php foreach ($groupLabels as $grup => $label): ?>
        <section class="card">
            <h2><?= e($label) ?> <small class="muted">(<code><?= e($grup) ?></code>)</small></h2>
            <form method="post" action="<?= e(url('master', ['tab' => 'opsi'])) ?>" class="filter-bar filter-wrap" style="margin-bottom:10px">
                <?= Csrf::field() ?>
                <input type="hidden" name="aksi" value="opsi_add">
                <input type="hidden" name="tab" value="opsi">
                <input type="hidden" name="grup" value="<?= e($grup) ?>">
                <input type="text" name="nama" placeholder="Tambah opsi <?= e($label) ?>…" required class="grow">
                <input type="number" name="urutan" value="0" step="1" style="width:90px" title="Urutan">
                <select name="aktif"><option value="1" selected>Aktif</option><option value="0">Nonaktif</option></select>
                <button type="submit" class="btn btn-primary btn-sm">+ Tambah</button>
            </form>
            <?php if (empty($byGroup[$grup])): ?>
                <p class="muted small">Belum ada opsi.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>Urutan</th><th>Nama Opsi</th><th>Status</th><th class="actions-col">Aksi</th></tr></thead>
                        <tbody>
                        <?php foreach ($byGroup[$grup] as $o): ?>
                            <?php $fid = 'opsi-' . (int) $o['id']; ?>
                            <tr>
                                <td class="num"><?= (int) $o['urutan'] ?></td>
                                <td>
                                    <form method="post" action="<?= e(url('master')) ?>" class="inline-edit" id="f-<?= $fid ?>">
                                        <?= Csrf::field() ?>
                                        <input type="hidden" name="aksi" value="opsi_update">
                                        <input type="hidden" name="tab" value="opsi">
                                        <input type="hidden" name="id" value="<?= (int) $o['id'] ?>">
                                        <input type="hidden" name="grup" value="<?= e($grup) ?>">
                                        <input type="hidden" name="urutan" value="<?= (int) $o['urutan'] ?>">
                                        <input type="text" name="nama" value="<?= e($o['nama']) ?>" required class="inline-input grow">
                                        <input type="hidden" name="aktif" value="<?= (int) $o['aktif'] ?>">
                                    </form>
                                </td>
                                <td><span class="badge <?= (int) $o['aktif'] === 1 ? 'badge-success' : '' ?>"><?= (int) $o['aktif'] === 1 ? 'Aktif' : 'Nonaktif' ?></span></td>
                                <td class="actions-col">
                                    <button type="submit" form="f-<?= $fid ?>" class="btn btn-sm btn-secondary">Simpan</button>
                                    <form method="post" action="<?= e(url('master', ['tab' => 'opsi'])) ?>" class="inline-form" data-confirm="Hapus opsi &quot;<?= e($o['nama']) ?>&quot;?">
                                        <?= Csrf::field() ?>
                                        <input type="hidden" name="aksi" value="opsi_delete">
                                        <input type="hidden" name="tab" value="opsi">
                                        <input type="hidden" name="id" value="<?= (int) $o['id'] ?>">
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
    <?php endforeach; ?>
<?php endif; ?>
