<?php
/** @var int $code */
/** @var string $title */
/** @var string $message */
$appName = config('app.name');
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= (int) $code ?> — <?= e($title) ?></title>
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body class="auth-body">
<main class="auth-wrap">
    <div class="auth-card error-card">
        <img src="<?= e(asset('img/logo.png')) ?>" alt="Logo" class="auth-logo">
        <h1><?= (int) $code ?> — <?= e($title) ?></h1>
        <p class="muted"><?= e($message) ?></p>
        <p><a class="btn btn-primary" href="<?= e(url('dashboard')) ?>">Kembali ke Dashboard</a></p>
        <p class="small muted"><?= e($appName) ?></p>
    </div>
</main>
</body>
</html>
