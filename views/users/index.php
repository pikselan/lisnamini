<?php
/** @var array $actor */
/** @var array $filters */
/** @var array $result */
/** @var array $roleOptions */
/** @var array $instansiList */
/** @var bool $canManage */
$sort = $sort ?? ['key' => 'name', 'dir' => 'asc'];
$sortParams = array_filter([
    'r' => 'users', 'q' => $filters['q'], 'role' => $filters['role'],
    'instansi' => $filters['instansi'] ?: null,
]);
$canManageFull = Auth::can('user.manage');
$canCreate = Auth::can('user.manage') || Auth::can('user.create_petugas');
$hasFilter = $filters['q'] !== '' || $filters['role'] !== '' || $filters['instansi'] > 0;
$backUrl = 'index.php?' . http_build_query(array_filter([
    'r' => 'users', 'q' => $filters['q'], 'role' => $filters['role'],
    'instansi' => $filters['instansi'] ?: null,
    'page' => $result['page'] > 1 ? $result['page'] : null,
    'sort' => $sort['key'], 'dir' => $sort['dir'],
]));
?>
<div class="page-head">
    <div>
        <h1>Manajemen Pengguna</h1>
        <p class="muted">
            Total <strong><?= number_format($result['total'], 0, ',', '.') ?></strong> pengguna
            <?= $actor['role'] === 'superadmin' ? '· semua instansi' : '· instansi yang Anda akses' ?>
        </p>
    </div>
    <div class="page-actions">
        <?php if ($canCreate): ?>
            <a class="btn btn-primary" href="<?= e(url('users', ['aksi' => 'create'])) ?>">
                <?= $actor['role'] === 'staff' ? '+ Tambah Petugas' : '+ Tambah Pengguna' ?>
            </a>
        <?php endif; ?>
    </div>
</div>

<section class="card">
    <form method="get" action="index.php" class="filter-bar filter-wrap">
        <input type="hidden" name="r" value="users">
        <input type="text" name="q" value="<?= e($filters['q']) ?>" placeholder="Cari nama atau email…" class="grow">
        <select name="role">
            <option value="">Semua Role</option>
            <?php foreach ($roleOptions as $kode => $label): ?>
                <option value="<?= e($kode) ?>" <?= $filters['role'] === $kode ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select>
        <?php if (count($instansiList) > 1 || $actor['role'] === 'superadmin'): ?>
            <select name="instansi">
                <option value="">Semua Instansi</option>
                <?php foreach ($instansiList as $inst): ?>
                    <option value="<?= (int) $inst['id'] ?>" <?= $filters['instansi'] === (int) $inst['id'] ? 'selected' : '' ?>><?= e($inst['nama']) ?></option>
                <?php endforeach; ?>
            </select>
        <?php endif; ?>
        <button type="submit" class="btn btn-secondary">Terapkan</button>
        <?php if ($hasFilter): ?>
            <a class="btn btn-ghost" href="<?= e(url('users')) ?>">Reset</a>
        <?php endif; ?>
    </form>
</section>

<section class="card">
    <?php if (!$result['rows']): ?>
        <p class="muted empty-state"><?= $hasFilter ? 'Tidak ada pengguna yang cocok dengan filter.' : 'Belum ada pengguna.' ?></p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table table-striped">
                <thead>
                <tr>
                    <?= sort_th('Nama', 'name', $sort, $sortParams) ?>
                    <?= sort_th('Email', 'email', $sort, $sortParams) ?>
                    <?= sort_th('Role', 'role', $sort, $sortParams) ?>
                    <?= sort_th('Instansi', 'instansi', $sort, $sortParams) ?>
                    <?= sort_th('Status', 'status', $sort, $sortParams) ?>
                    <?= sort_th('Login Terakhir', 'last_login_at', $sort, $sortParams) ?>
                    <th class="actions-col">Aksi</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($result['rows'] as $u): ?>
                    <?php
                    $isSuper = $u['role'] === 'superadmin';
                    $canEditThis = Acl::canManageRole((string) $actor['role'], (string) $u['role']);
                    $isSelf = (int) $u['id'] === (int) $actor['id'];
                    ?>
                    <tr>
                        <td><strong><?= e($u['name']) ?></strong><?= $isSelf ? ' <span class="badge">Anda</span>' : '' ?></td>
                        <td class="wrap-cell"><?= e($u['email']) ?></td>
                        <td><span class="badge <?= $u['role'] === 'superadmin' ? 'badge-success' : '' ?>"><?= e($u['role_nama'] ?? Acl::label((string) $u['role'])) ?></span></td>
                        <td class="wrap-cell">
                            <?= $isSuper ? '<em class="muted">Semua instansi</em>' : e($u['instansi_nama'] ?? '-') ?>
                        </td>
                        <td>
                            <?= ((int) $u['aktif'] === 1) ? '<span class="badge badge-success">Aktif</span>' : '<span class="badge">Nonaktif</span>' ?>
                        </td>
                        <td><?= e(format_tanggal($u['last_login_at'])) ?></td>
                        <td class="actions-col">
                            <?php if ($canManageFull && $canEditThis): ?>
                                <a class="btn btn-sm btn-secondary" href="<?= e(url('users', ['aksi' => 'edit', 'id' => $u['id']])) ?>">Ubah</a>
                            <?php endif; ?>
                            <?php if ($canManageFull && $canEditThis && !$isSelf): ?>
                                <form method="post" action="<?= e(url('users', ['aksi' => 'delete'])) ?>" class="inline-form" data-confirm="Hapus pengguna <?= e($u['name']) ?> (<?= e($u['email']) ?>)?">
                                    <?= Csrf::field() ?>
                                    <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                                    <input type="hidden" name="back" value="<?= e($backUrl) ?>">
                                    <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($result['pages'] > 1): ?>
            <nav class="pagination">
                <?php
                $baseParams = array_filter([
                    'r' => 'users', 'q' => $filters['q'], 'role' => $filters['role'],
                    'instansi' => $filters['instansi'] ?: null,
                    'sort' => $sort['key'], 'dir' => $sort['dir'],
                ]);
                $mk = static function (int $p) use ($baseParams): string {
                    return 'index.php?' . http_build_query(array_merge($baseParams, ['page' => $p]));
                };
                ?>
                <?php if ($result['page'] > 1): ?>
                    <a class="btn btn-sm btn-ghost" href="<?= e($mk($result['page'] - 1)) ?>">‹ Sebelumnya</a>
                <?php endif; ?>
                <span class="muted small">Halaman <?= (int) $result['page'] ?> dari <?= (int) $result['pages'] ?></span>
                <?php if ($result['page'] < $result['pages']): ?>
                    <a class="btn btn-sm btn-ghost" href="<?= e($mk($result['page'] + 1)) ?>">Berikutnya ›</a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</section>
