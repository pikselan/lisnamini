<?php
/** @var string $_content */
$appName = config('app.name');
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title ?? 'Masuk') ?> — <?= e($appName) ?></title>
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
<body class="auth-body">
    <main class="auth-wrap">
        <div class="auth-theme-row">
            <button type="button" class="theme-toggle" id="theme-toggle" aria-label="Ganti tema gelap/terang" title="Ganti tema gelap/terang">
                <span class="theme-icon" aria-hidden="true">☀️</span><span class="theme-label">Terang</span>
            </button>
        </div>
        <?= $_content ?>
    </main>
    <script src="<?= e(asset('js/app.js')) ?>"></script>
</body>
</html>
