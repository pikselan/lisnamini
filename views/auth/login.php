<?php
/** @var array $instansiList */
/** @var ?string $error */
/** @var string $email */
/** @var int $selectedInstansi */
$appName = config('app.name');
?>
<div class="auth-card">
    <div class="auth-brand">
        <img src="<?= e(asset('img/logo.png')) ?>" alt="Logo Lisna" class="auth-logo">
        <div>
            <h1><?= e($appName) ?></h1>
            <p class="muted">Pencatatan &amp; pengelolaan kegiatan lapangan kWh meter / AMR</p>
        </div>
    </div>

    <?php foreach (flash_all() as $type => $messages): ?>
        <?php foreach ($messages as $msg): ?>
            <div class="alert alert-<?= e($type) ?>"><?= e($msg) ?></div>
        <?php endforeach; ?>
    <?php endforeach; ?>

    <?php if ($error): ?>
        <div class="alert alert-danger"><?= e($error) ?></div>
    <?php endif; ?>

    <?php if (!$instansiList): ?>
        <div class="alert alert-warning">
            Belum ada subsistem/instansi aktif yang terdaftar. Hubungi superadmin atau jalankan
            <a href="install.php">instalasi</a> terlebih dahulu.
        </div>
    <?php else: ?>
        <form method="post" action="<?= e(url('login')) ?>" class="form" novalidate>
            <?= Csrf::field() ?>
            <label class="field">
                <span>Subsistem / Instansi</span>
                <select name="instansi_id" required>
                    <option value="">— Pilih Subsistem —</option>
                    <?php foreach ($instansiList as $inst): ?>
                        <option value="<?= (int) $inst['id'] ?>" <?= ((int) $inst['id'] === (int) $selectedInstansi) ? 'selected' : '' ?>>
                            <?= e($inst['nama']) ?> (<?= e($inst['jenis']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>

            <label class="field">
                <span>Email</span>
                <input type="email" name="email" value="<?= e($email) ?>" autocomplete="username" required autofocus placeholder="nama@lisnagroup.com">
            </label>

            <label class="field">
                <span>Password</span>
                <input type="password" name="password" autocomplete="current-password" required placeholder="••••••••">
            </label>

            <button type="submit" class="btn btn-primary btn-block">Masuk</button>
        </form>
    <?php endif; ?>

    <p class="auth-foot muted small">
        Aplikasi internal — gunakan akun yang diberikan admin instansi Anda.
    </p>
</div>
