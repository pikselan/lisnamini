<?php
/** @var array $instansi */
/** @var ?array $pelanggan */
/** @var array $old */
/** @var array $errors */
$isEdit = $pelanggan !== null;
$val = static function (string $k, string $default = '') use ($old) {
    return (string) ($old[$k] ?? $default);
};
$err = static function (string $k) use ($errors): string {
    return isset($errors[$k]) ? '<span class="field-error">' . e($errors[$k]) . '</span>' : '';
};
?>
<div class="page-head">
    <div>
        <h1><?= $isEdit ? 'Ubah Pelanggan' : 'Tambah Pelanggan' ?></h1>
        <p class="muted">Subsistem: <strong><?= e($instansi['nama']) ?></strong></p>
    </div>
    <div class="page-actions">
        <a class="btn btn-ghost" href="<?= e(url('pelanggan')) ?>">← Kembali</a>
    </div>
</div>

<?php if (!empty($errors['_global'])): ?>
    <div class="alert alert-danger"><?= e($errors['_global']) ?></div>
<?php endif; ?>
<?php if ($errors && empty($errors['_global'])): ?>
    <div class="alert alert-danger">Periksa kembali isian yang ditandai merah di bawah.</div>
<?php endif; ?>

<form method="post" action="<?= e(url('pelanggan', $isEdit ? ['aksi' => 'edit', 'id' => $pelanggan['id']] : ['aksi' => 'create'])) ?>" class="form-card" novalidate>
    <?= Csrf::field() ?>

    <fieldset>
        <legend>Data Pelanggan</legend>
        <div class="field-row">
            <label class="field <?= isset($errors['id_pelanggan']) ? 'has-error' : '' ?>">
                <span class="required">ID Pelanggan</span>
                <input type="text" name="id_pelanggan" value="<?= e($val('id_pelanggan')) ?>" required placeholder="mis. 546401377028">
                <?= $err('id_pelanggan') ?>
            </label>
            <label class="field <?= isset($errors['nama']) ? 'has-error' : '' ?>">
                <span class="required">Nama</span>
                <input type="text" name="nama" value="<?= e($val('nama')) ?>" required>
                <?= $err('nama') ?>
            </label>
        </div>
        <label class="field">
            <span>Alamat</span>
            <textarea name="alamat" rows="2"><?= e($val('alamat')) ?></textarea>
        </label>
        <div class="field-row">
            <label class="field">
                <span>Tarif / Daya</span>
                <input type="text" name="tarif_daya" value="<?= e($val('tarif_daya')) ?>" placeholder="mis. B2/23000">
                <small class="muted">Format: TARIF/DAYA (contoh B2/23000)</small>
            </label>
            <label class="field">
                <span>Nomor Meter</span>
                <input type="text" name="nomor_meter" value="<?= e($val('nomor_meter')) ?>">
            </label>
        </div>
        <div class="field-row">
            <label class="field">
                <span>Merk Meter</span>
                <input type="text" name="merk_meter" value="<?= e($val('merk_meter')) ?>" placeholder="mis. EDMI">
            </label>
            <label class="field">
                <span>Tipe Meter</span>
                <input type="text" name="type_meter" value="<?= e($val('type_meter')) ?>" placeholder="mis. MK10E">
            </label>
        </div>
    </fieldset>

    <fieldset>
        <legend>Modem &amp; GSM</legend>
        <div class="field-row">
            <label class="field">
                <span>Nomor Modem</span>
                <input type="text" name="nomor_modem" value="<?= e($val('nomor_modem')) ?>">
            </label>
            <label class="field">
                <span>Merk Modem</span>
                <input type="text" name="merk_modem" value="<?= e($val('merk_modem')) ?>" placeholder="mis. EDMI">
            </label>
            <label class="field">
                <span>Tipe Modem</span>
                <input type="text" name="type_modem" value="<?= e($val('type_modem')) ?>" placeholder="mis. TM87-SMART">
            </label>
        </div>
        <div class="field-row">
            <label class="field">
                <span>Nomor GSM</span>
                <input type="text" name="gsm" value="<?= e($val('gsm')) ?>">
            </label>
            <label class="field">
                <span>Provider GSM</span>
                <input type="text" name="provider" value="<?= e($val('provider')) ?>" placeholder="mis. TELKOMSEL / XL / INDOSAT" list="dl-provider">
            </label>
        </div>
    </fieldset>

    <fieldset>
        <legend>Data Box &amp; Arsip</legend>
        <div class="field-row">
            <label class="field">
                <span>Data Box / Berkas</span>
                <input type="text" name="berkas" value="<?= e($val('berkas')) ?>" placeholder="isi data box">
            </label>
            <label class="field">
                <span>Kode Box</span>
                <input type="text" name="kode_box" value="<?= e($val('kode_box')) ?>">
            </label>
            <label class="field">
                <span>Nomor Box</span>
                <input type="text" name="nomor_box" value="<?= e($val('nomor_box')) ?>">
            </label>
            <label class="field">
                <span>Nomor Urut</span>
                <input type="text" name="nomor_urut" value="<?= e($val('nomor_urut')) ?>">
            </label>
            <label class="field">
                <span>Nomor Map</span>
                <input type="text" name="nomor_map" value="<?= e($val('nomor_map')) ?>">
            </label>
        </div>
    </fieldset>

    <div class="form-actions">
        <button type="submit" class="btn btn-primary">Simpan</button>
        <a class="btn btn-ghost" href="<?= e(url('pelanggan')) ?>">Batal</a>
    </div>
</form>

<datalist id="dl-provider">
    <option value="TELKOMSEL"></option>
    <option value="XL"></option>
    <option value="INDOSAT"></option>
</datalist>
