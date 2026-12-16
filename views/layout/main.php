<?php
/** @var string $_content */
$appName = config('app.name');
$u = Auth::user() ?? [];
$inst = Auth::instansi();
$instList = $u['instansi_list'] ?? [];
$currentRoute = (string) ($_GET['r'] ?? 'dashboard');
$nav = Navigation::menu();
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title ?? 'Dashboard') ?> — <?= e($appName) ?></title>
    <link rel="icon" type="image/png" href="<?= e(asset('img/favicon.png')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body class="app-body">
<header class="topbar">
    <div class="topbar-left">
        <button type="button" class="menu-toggle" aria-label="Menu" onclick="document.body.classList.toggle('nav-open')">☰</button>
        <a class="brand" href="<?= e(url('dashboard')) ?>">
            <img src="<?= e(asset('img/logo.png')) ?>" alt="Logo" class="brand-logo">
            <span class="brand-name"><?= e($appName) ?></span>
        </a>
    </div>
    <div class="topbar-right">
        <?php if ($instList && count($instList) > 1): ?>
            <form method="post" action="<?= e(url('switch-instansi')) ?>" class="switch-form">
                <?= Csrf::field() ?>
                <input type="hidden" name="back" value="<?= e($_SERVER['REQUEST_URI'] ?? '') ?>">
                <select name="instansi_id" onchange="this.form.submit()" title="Ganti subsistem aktif">
                    <?php foreach ($instList as $opt): ?>
                        <option value="<?= (int) $opt['id'] ?>" <?= ((int) $opt['id'] === (int) Auth::instansiId()) ? 'selected' : '' ?>>
                            <?= e($opt['nama']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>
        <?php elseif ($inst): ?>
            <span class="pill"><?= e($inst['nama']) ?></span>
        <?php endif; ?>
        <span class="user-chip" title="<?= e($u['email'] ?? '') ?>">
            <strong><?= e($u['name'] ?? '') ?></strong>
            <small><?= e($u['role_label'] ?? '') ?></small>
        </span>
        <a class="btn btn-ghost btn-sm" href="<?= e(url('logout')) ?>">Keluar</a>
    </div>
</header>

<div class="layout">
    <aside class="sidebar">
        <nav>
            <?php foreach ($nav as $item): ?>
                <?php if (!Auth::can($item['perm'])) continue; ?>
                <?php if (!$item['ready']): ?>
                    <span class="nav-link nav-soon" title="Modul disiapkan pada batch berikutnya">
                        <span class="nav-icon"><?= $item['icon'] ?></span>
                        <span><?= e($item['label']) ?></span>
                        <em class="soon-tag">soon</em>
                    </span>
                <?php else: ?>
                    <a href="<?= e(url($item['r'])) ?>" class="nav-link <?= $currentRoute === $item['r'] ? 'active' : '' ?>">
                        <span class="nav-icon"><?= $item['icon'] ?></span>
                        <span><?= e($item['label']) ?></span>
                    </a>
                <?php endif; ?>
            <?php endforeach; ?>
        </nav>
        <div class="sidebar-foot muted small">
            v<?= e(config('app.version')) ?>
        </div>
    </aside>

    <main class="content">
        <?php foreach (flash_all() as $type => $messages): ?>
            <?php foreach ($messages as $msg): ?>
                <div class="alert alert-<?= e($type) ?>"><?= e($msg) ?></div>
            <?php endforeach; ?>
        <?php endforeach; ?>

        <?= $_content ?>
    </main>
</div>

<script src="<?= e(asset('js/app.js')) ?>"></script>
</body>
</html>
