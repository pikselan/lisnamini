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
    <script>
        // Terapkan tema sebelum CSS dimuat agar tidak berkedip (FOUC).
        // Urutan: pilihan tersimpan > preferensi sistem > gelap (default).
        (function () {
            var t = null;
            try { t = localStorage.getItem('lisna-theme'); } catch (e) {}
            if (t !== 'dark' && t !== 'light') {
                t = (window.matchMedia && window.matchMedia('(prefers-color-scheme: light)').matches) ? 'light' : 'dark';
            }
            document.documentElement.setAttribute('data-theme', t);
        })();
    </script>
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
        <button type="button" class="theme-toggle" id="theme-toggle" aria-label="Ganti tema gelap/terang" title="Ganti tema gelap/terang">
            <span class="theme-icon" aria-hidden="true">☀️</span><span class="theme-label">Terang</span>
        </button>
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
                        <span class="nav-icon"><?= Navigation::icon((string) $item['icon']) ?></span>
                        <span><?= e($item['label']) ?></span>
                        <em class="soon-tag">soon</em>
                    </span>
                <?php else: ?>
                    <a href="<?= e(url($item['r'])) ?>" class="nav-link <?= $currentRoute === $item['r'] ? 'active' : '' ?>">
                        <span class="nav-icon"><?= Navigation::icon((string) $item['icon']) ?></span>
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
