<?php
/** @var array $actor */
/** @var ?array $target */
/** @var array $old */
/** @var array $errors */
/** @var array $roleChoices */
/** @var array $instansiChoices */
$isEdit = $target !== null;
$val = static function (string $k, string $default = '') use ($old) {
    return (string) ($old[$k] ?? $default);
};
$err = static function (string $k) use ($errors): string {
    return isset($errors[$k]) ? '<span class="field-error">' . e($errors[$k]) . '</span>' : '';
};
$hasErr = static function (string $k) use ($errors): string {
    return isset($errors[$k]) ? 'has-error' : '';
};
$selectedInstansi = array_map('intval', (array) ($old['instansi_ids'] ?? []));
$roleLabels = [];
foreach (Acl::ROLES as $r) {
    $roleLabels[$r] = Acl::label($r);
}
$activeVal = array_key_exists('aktif', $old) ? (int) $old['aktif'] : 1;
?>
<div class="page-head">
    <div>
        <h1><?= $isEdit ? 'Ubah Pengguna' : 'Tambah Pengguna' ?></h1>
        <p class="muted">
            <?= $actor['role'] === 'staff'
                ? 'Staff hanya dapat menambah pengguna dengan role Petugas Lapangan untuk instansinya.'
                : 'Role yang dapat Anda kelola: ' . e(implode(', ', array_map(static fn($r) => $roleLabels[$r] ?? $r, $roleChoices))) ?>
        </p>
    </div>
    <div class="page-actions">
        <a class="btn btn-ghost" href="<?= e(url('users')) ?>">← Kembali</a>
    </div>
</div>

<?php if (!empty($errors['_global'])): ?>
    <div class="alert alert-danger"><?= e($errors['_global']) ?></div>
<?php endif; ?>
<?php if ($errors && empty($errors['_global'])): ?>
    <div class="alert alert-danger">Periksa kembali isian yang ditandai merah.</div>
<?php endif; ?>

<form method="post" class="form-card"
      action="<?= e(url('users', $isEdit ? ['aksi' => 'edit', 'id' => $target['id']] : ['aksi' => 'create'])) ?>" novalidate>
    <?= Csrf::field() ?>

    <fieldset>
        <legend>Akun</legend>
        <div class="field-row">
            <label class="field <?= $hasErr('name') ?>">
                <span class="required">Nama</span>
                <input type="text" name="name" value="<?= e($val('name')) ?>" required>
                <?= $err('name') ?>
            </label>
            <label class="field <?= $hasErr('email') ?>">
                <span class="required">Email</span>
                <input type="email" name="email" value="<?= e($val('email')) ?>" required autocomplete="off">
                <?= $err('email') ?>
            </label>
        </div>
        <div class="field-row">
            <label class="field <?= $hasErr('password') ?>">
                <span class="<?= $isEdit ? '' : 'required' ?>"><?= $isEdit ? 'Password Baru (kosongkan bila tidak diubah)' : 'Password' ?></span>
                <input type="password" name="password" value="" autocomplete="new-password" <?= $isEdit ? '' : 'required' ?>>
                <small class="muted">Minimal 6 karakter.</small>
                <?= $err('password') ?>
            </label>
            <label class="field <?= $hasErr('role') ?>">
                <span class="required">Role</span>
                <?php if (count($roleChoices) <= 1): ?>
                    <input type="hidden" name="role" value="<?= e($roleChoices[0] ?? 'petugas') ?>">
                    <input type="text" value="<?= e($roleLabels[$roleChoices[0] ?? 'petugas'] ?? '') ?>" disabled>
                <?php else: ?>
                    <select name="role" required>
                        <?php foreach ($roleChoices as $r): ?>
                            <option value="<?= e($r) ?>" <?= $val('role', $roleChoices[0] ?? '') === $r ? 'selected' : '' ?>><?= e($roleLabels[$r] ?? $r) ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>
                <?= $err('role') ?>
            </label>
        </div>
        <div class="field-row">
            <label class="field">
                <span>Status</span>
                <select name="aktif">
                    <option value="1" <?= $activeVal === 1 ? 'selected' : '' ?>>Aktif</option>
                    <option value="0" <?= $activeVal === 0 ? 'selected' : '' ?>>Nonaktif</option>
                </select>
                <small class="muted">Pengguna nonaktif tidak dapat login.</small>
            </label>
        </div>
    </fieldset>

    <fieldset>
        <legend>Hak Akses Instansi (subsistem)</legend>
        <p class="muted small">Superadmin otomatis memiliki akses ke semua instansi (termasuk instansi baru). Untuk role lain, centang instansi yang boleh diakses.</p>
        <?php if (!$instansiChoices): ?>
            <div class="alert alert-warning small">Tidak ada instansi yang dapat Anda tetapkan.</div>
        <?php endif; ?>
        <div class="checkbox-grid <?= $hasErr('instansi_ids') ?>">
            <?php foreach ($instansiChoices as $inst): ?>
                <label class="checkbox-item">
                    <input type="checkbox" name="instansi_ids[]" value="<?= (int) $inst['id'] ?>"
                        <?= in_array((int) $inst['id'], $selectedInstansi, true) ? 'checked' : '' ?>>
                    <span>
                        <strong><?= e($inst['nama']) ?></strong>
                        <small class="muted"><?= e($inst['kode']) ?> · <?= e($inst['jenis']) ?><?= (int) $inst['aktif'] === 1 ? '' : ' · nonaktif' ?></small>
                    </span>
                </label>
            <?php endforeach; ?>
        </div>
        <?= $err('instansi_ids') ?>
    </fieldset>

    <div class="form-actions">
        <button type="submit" class="btn btn-primary"><?= $isEdit ? 'Simpan Perubahan' : 'Buat Pengguna' ?></button>
        <a class="btn btn-ghost" href="<?= e(url('users')) ?>">Batal</a>
    </div>
</form>
