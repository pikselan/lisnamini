<?php
/** @var array $actor */
/** @var ?array $inst */
/** @var array $old */
/** @var array $errors */
$isEdit = $inst !== null;
$val = static function (string $k, string $default = '') use ($old) {
    return (string) ($old[$k] ?? $default);
};
$err = static function (string $k) use ($errors): string {
    return isset($errors[$k]) ? '<span class="field-error">' . e($errors[$k]) . '</span>' : '';
};
$hasErr = static function (string $k) use ($errors): string {
    return isset($errors[$k]) ? 'has-error' : '';
};
$jenisVal = strtoupper($val('jenis', 'AMR'));
$aktifVal = array_key_exists('aktif', $old) ? (int) $old['aktif'] : 1;
?>
<div class="page-head">
    <div>
        <h1><?= $isEdit ? 'Ubah Instansi' : 'Tambah Instansi' ?></h1>
        <p class="muted">Tambah subsistem baru tanpa membuat database baru — tabel per-instansi dibuat otomatis.</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-ghost" href="<?= e(url('instansi')) ?>">← Kembali</a>
    </div>
</div>

<?php if (!empty($errors['_global'])): ?>
    <div class="alert alert-danger"><?= e($errors['_global']) ?></div>
<?php endif; ?>
<?php if ($errors && empty($errors['_global'])): ?>
    <div class="alert alert-danger">Periksa kembali isian yang ditandai merah.</div>
<?php endif; ?>

<form method="post" class="form-card"
      action="<?= e(url('instansi', $isEdit ? ['aksi' => 'edit', 'id' => $inst['id']] : ['aksi' => 'create'])) ?>" novalidate>
    <?= Csrf::field() ?>

    <fieldset>
        <legend>Identitas Subsistem</legend>
        <div class="field-row">
            <label class="field <?= $hasErr('kode') ?>">
                <span class="required">Kode Instansi</span>
                <input type="text" name="kode" value="<?= e($val('kode')) ?>" required placeholder="mis. teluknaga_amr" pattern="[a-z0-9_]+">
                <small class="muted">Huruf kecil, angka, underscore (3–50 karakter). Dipakai di URL/API.</small>
                <?= $err('kode') ?>
            </label>
            <label class="field <?= $hasErr('nama') ?>">
                <span class="required">Nama Instansi</span>
                <input type="text" name="nama" value="<?= e($val('nama')) ?>" required placeholder="mis. Teluk Naga AMR">
                <?= $err('nama') ?>
            </label>
        </div>
        <div class="field-row">
            <label class="field <?= $hasErr('jenis') ?>">
                <span class="required">Jenis</span>
                <select name="jenis">
                    <option value="AMR" <?= $jenisVal === 'AMR' ? 'selected' : '' ?>>AMR</option>
                    <option value="ASSESSMENT" <?= $jenisVal === 'ASSESSMENT' ? 'selected' : '' ?>>ASSESSMENT</option>
                </select>
                <?= $err('jenis') ?>
            </label>
            <label class="field">
                <span>Status</span>
                <select name="aktif">
                    <option value="1" <?= $aktifVal === 1 ? 'selected' : '' ?>>Aktif (tampil di dropdown login)</option>
                    <option value="0" <?= $aktifVal === 0 ? 'selected' : '' ?>>Nonaktif</option>
                </select>
            </label>
            <label class="field">
                <span>Urutan</span>
                <input type="number" name="urutan" value="<?= e($val('urutan', '0')) ?>" min="0" step="1">
            </label>
        </div>
    </fieldset>

    <fieldset>
        <legend>Penyimpanan Data</legend>
        <div class="field-row">
            <label class="field <?= $hasErr('prefix_tabel') ?>">
                <span class="required">Prefix Tabel</span>
                <input type="text" name="prefix_tabel" value="<?= e($val('prefix_tabel')) ?>" required placeholder="mis. lisnatel_laporan_cikupa" pattern="[a-z0-9_]+" <?= $isEdit ? '' : '' ?>>
                <small class="muted">
                    Nama tabel menjadi <code>{prefix}_pelanggans</code>, <code>{prefix}_data_kegiatans</code>, <code>{prefix}_kegiatans</code>.
                    <?php if ($isEdit): ?>Mengganti prefix hanya bisa bila tabel dengan prefix baru belum ada.<?php endif; ?>
                </small>
                <?= $err('prefix_tabel') ?>
            </label>
            <label class="field <?= $hasErr('direktori_upload') ?>">
                <span>Direktori Upload</span>
                <input type="text" name="direktori_upload" value="<?= e($val('direktori_upload', 'data_kegiatans')) ?>" placeholder="data_kegiatans">
                <small class="muted">Folder di dalam <code>uploads/</code> untuk foto kegiatan.</small>
                <?= $err('direktori_upload') ?>
            </label>
        </div>
        <label class="field">
            <span>Keterangan</span>
            <textarea name="keterangan" rows="2" placeholder="opsional"><?= e($val('keterangan')) ?></textarea>
            <?= $err('keterangan') ?>
        </label>
    </fieldset>

    <div class="form-actions">
        <button type="submit" class="btn btn-primary"><?= $isEdit ? 'Simpan Perubahan' : 'Buat Instansi + Tabel' ?></button>
        <a class="btn btn-ghost" href="<?= e(url('instansi')) ?>">Batal</a>
    </div>
</form>
