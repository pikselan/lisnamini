<?php
/** @var array $user */
/** @var string $scope */
/** @var ?array $activeInstansi */
/** @var array $stats */
/** @var bool $hasData */
/** @var array $monthOptions */
/** @var string $selectedMonth */
/** @var string $selectedMonthLabel */
/** @var string $todayLabel */
$isSuper = ($user['role'] ?? '') === 'superadmin';
$monthOptions = $monthOptions ?? [];
$selectedMonth = $selectedMonth ?? date('Y-m');
$selectedMonthLabel = $selectedMonthLabel ?? $selectedMonth;
$todayLabel = $todayLabel ?? date('d/m/Y');
$dailyStaff = $stats['per_petugas_hari'] ?? [];
$dailyMax = max(1, (int) (max($dailyStaff ?: [0])));
$trend = $stats['tren_bulanan'] ?? ['days' => (int) date('t'), 'series' => []];
$trendDays = max(1, (int) ($trend['days'] ?? date('t')));
$trendSeries = $trend['series'] ?? [];
$trendColors = ['#16aee0', '#ff6947', '#cd5a87', '#6c8bd0', '#ff5875', '#0879b7', '#a8e3d9', '#ed82ba', '#008bc9', '#79ad45', '#9c6ade', '#d18c2f'];
$trendMax = 0;
foreach ($trendSeries as $series) {
    foreach (($series['values'] ?? []) as $pointValue) {
        $trendMax = max($trendMax, (int) $pointValue);
    }
}
$trendStep = max(1, (int) ceil(max(1, $trendMax) / 5));
$trendYMax = $trendStep * 5;
$svgWidth = 1200;
$svgHeight = 390;
$plotLeft = 58;
$plotRight = 20;
$plotTop = 28;
$plotBottom = 62;
$plotWidth = $svgWidth - $plotLeft - $plotRight;
$plotHeight = $svgHeight - $plotTop - $plotBottom;
$xForDay = static function (int $day) use ($plotLeft, $plotWidth, $trendDays): float {
    return $plotLeft + (($day - 1) / max(1, $trendDays - 1)) * $plotWidth;
};
$yForValue = static function (int $value) use ($plotTop, $plotHeight, $trendYMax): float {
    return $plotTop + (1 - ($value / $trendYMax)) * $plotHeight;
};
$monthShort = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'][(int) substr($selectedMonth, 5, 2)] ?? '';
?>
<div class="page-head">
    <div>
        <h1>Dashboard</h1>
        <p class="muted">
            Halo, <strong><?= e($user['name']) ?></strong> —
            <?= $scope === 'all' ? 'menampilkan seluruh instansi' : 'subsistem aktif: ' . e($activeInstansi['nama'] ?? '-') ?>
        </p>
    </div>
    <?php if ($isSuper): ?>
        <div class="tabs">
            <a class="tab <?= $scope === 'active' ? 'active' : '' ?>" href="<?= e(url('dashboard', ['scope' => 'active'])) ?>">Instansi Aktif</a>
            <a class="tab <?= $scope === 'all' ? 'active' : '' ?>" href="<?= e(url('dashboard', ['scope' => 'all'])) ?>">Semua Instansi</a>
        </div>
    <?php endif; ?>
</div>

<?php if (!$hasData): ?>
    <div class="alert alert-warning">
        Tabel data instansi belum tersedia. Jalankan <code>php tools/install.php</code> atau periksa konfigurasi database.
    </div>
<?php endif; ?>

<section class="stat-grid">
    <div class="stat-card">
        <div class="stat-label">Total Pelanggan</div>
        <div class="stat-value"><?= number_format((int) $stats['pelanggan'], 0, ',', '.') ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Total Kegiatan</div>
        <div class="stat-value"><?= number_format((int) $stats['kegiatan'], 0, ',', '.') ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Kegiatan Bulan Ini</div>
        <div class="stat-value"><?= number_format((int) $stats['kegiatan_bulan_ini'], 0, ',', '.') ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-label">Kegiatan Hari Ini</div>
        <div class="stat-value"><?= number_format((int) $stats['kegiatan_hari_ini'], 0, ',', '.') ?></div>
    </div>
</section>

<div class="activity-chart-grid">
    <section class="card activity-chart-card">
        <div class="chart-card-head">
            <div>
                <h2>Kegiatan Hari Ini</h2>
                <p class="muted small">Jumlah data harian per petugas · <?= e($todayLabel) ?></p>
            </div>
        </div>
        <?php if (!$dailyStaff): ?>
            <p class="chart-empty muted">Belum ada kegiatan hari ini.</p>
        <?php else: ?>
            <div class="activity-bar-list" role="list" aria-label="Kegiatan harian per petugas">
                <?php foreach ($dailyStaff as $staffName => $total): ?>
                    <?php $barWidth = (int) round(((int) $total / $dailyMax) * 100); ?>
                    <div class="activity-bar-row" role="listitem">
                        <span class="activity-bar-label" title="<?= e($staffName) ?>"><?= e($staffName) ?></span>
                        <span class="activity-bar-track"><span class="activity-bar-fill" style="width:<?= $barWidth ?>%"></span></span>
                        <strong class="activity-bar-value"><?= number_format((int) $total, 0, ',', '.') ?> <small>data</small></strong>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

<?php if (count($stats['per_instansi']) > 1): ?>
<section class="card">
    <h2>Ringkasan per Instansi</h2>
    <div class="table-wrap">
        <table class="table">
            <thead>
            <tr>
                <th>Instansi</th>
                <th>Jenis</th>
                <th class="num">Pelanggan</th>
                <th class="num">Kegiatan</th>
                <th class="num">Kegiatan Bulan Ini</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($stats['per_instansi'] as $row): ?>
                <tr>
                    <td><?= e($row['instansi']['nama']) ?> <small class="muted">(<?= e($row['instansi']['kode']) ?>)</small></td>
                    <td><span class="badge"><?= e($row['instansi']['jenis']) ?></span></td>
                    <td class="num"><?= number_format((int) $row['pelanggan'], 0, ',', '.') ?></td>
                    <td class="num"><?= number_format((int) $row['kegiatan'], 0, ',', '.') ?></td>
                    <td class="num"><?= number_format((int) $row['kegiatan_bulan_ini'], 0, ',', '.') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>

<section class="card staff-trend-card">
    <div class="chart-card-head">
        <div>
            <h2>Grafik Pekerjaan Bulan <?= e($selectedMonthLabel) ?></h2>
            <p class="muted small">Total kegiatan harian berdasarkan petugas</p>
        </div>
        <form method="get" action="index.php" class="chart-month-filter">
            <input type="hidden" name="r" value="dashboard">
            <?php if ($isSuper && $scope === 'all'): ?>
                <input type="hidden" name="scope" value="all">
            <?php endif; ?>
            <label class="visually-hidden" for="dashboard-chart-month">Pilih bulan dan tahun</label>
            <select id="dashboard-chart-month" name="bulan" onchange="this.form.submit()" aria-label="Pilih bulan dan tahun">
                <?php foreach ($monthOptions as $monthKey => $monthLabel): ?>
                    <option value="<?= e($monthKey) ?>" <?= $selectedMonth === $monthKey ? 'selected' : '' ?>><?= e($monthLabel) ?></option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>
    <?php if (!$trendSeries): ?>
        <p class="chart-empty muted">Belum ada kegiatan pada bulan <?= e($selectedMonthLabel) ?>.</p>
    <?php else: ?>
        <div class="staff-trend-scroll">
            <svg class="staff-trend-svg" viewBox="0 0 <?= $svgWidth ?> <?= $svgHeight ?>" role="img" aria-label="Grafik garis total pekerjaan harian per petugas selama <?= e($selectedMonthLabel) ?>">
                <?php for ($tick = 0; $tick <= $trendYMax; $tick += $trendStep): ?>
                    <?php $tickY = $yForValue($tick); ?>
                    <line class="trend-grid-line" x1="<?= $plotLeft ?>" y1="<?= $tickY ?>" x2="<?= $svgWidth - $plotRight ?>" y2="<?= $tickY ?>" />
                    <text class="trend-axis-text" x="<?= $plotLeft - 10 ?>" y="<?= $tickY + 4 ?>" text-anchor="end"><?= (int) $tick ?></text>
                <?php endfor; ?>
                <?php $xStride = $trendDays > 20 ? 2 : 2; ?>
                <?php for ($day = 1; $day <= $trendDays; $day += $xStride): ?>
                    <?php $tickX = $xForDay($day); ?>
                    <line class="trend-x-tick" x1="<?= $tickX ?>" y1="<?= $svgHeight - $plotBottom ?>" x2="<?= $tickX ?>" y2="<?= $svgHeight - $plotBottom + 5 ?>" />
                    <text class="trend-axis-text" x="<?= $tickX ?>" y="<?= $svgHeight - $plotBottom + 22 ?>" text-anchor="middle"><?= sprintf('%02d', $day) ?> <?= e($monthShort) ?></text>
                <?php endfor; ?>
                <?php if (($trendDays % $xStride) !== 1): ?>
                    <?php $lastX = $xForDay($trendDays); ?>
                    <text class="trend-axis-text" x="<?= $lastX ?>" y="<?= $svgHeight - $plotBottom + 22 ?>" text-anchor="middle"><?= $trendDays ?> <?= e($monthShort) ?></text>
                <?php endif; ?>
                <text class="trend-axis-title" x="18" y="<?= $plotTop + ($plotHeight / 2) ?>" text-anchor="middle" transform="rotate(-90 18 <?= $plotTop + ($plotHeight / 2) ?>)">Total Pekerjaan</text>
                <text class="trend-axis-title" x="<?= $plotLeft + ($plotWidth / 2) ?>" y="<?= $svgHeight - 8 ?>" text-anchor="middle">Tanggal</text>

                <?php foreach ($trendSeries as $seriesIndex => $series): ?>
                    <?php
                    $seriesColor = $trendColors[$seriesIndex % count($trendColors)];
                    $linePoints = [];
                    foreach ($series['values'] as $pointIndex => $pointValue) {
                        $linePoints[] = round($xForDay($pointIndex + 1), 2) . ',' . round($yForValue((int) $pointValue), 2);
                    }
                    ?>
                    <polyline class="trend-line" points="<?= e(implode(' ', $linePoints)) ?>" style="--series-color:<?= e($seriesColor) ?>" />
                <?php endforeach; ?>
                <?php foreach ($trendSeries as $seriesIndex => $series): ?>
                    <?php $seriesColor = $trendColors[$seriesIndex % count($trendColors)]; ?>
                    <?php foreach ($series['values'] as $pointIndex => $pointValue): ?>
                        <?php if ((int) $pointValue <= 0) continue; ?>
                        <?php
                        $day = $pointIndex + 1;
                        $pointX = $xForDay($day);
                        $pointY = $yForValue((int) $pointValue);
                        $labelY = ($pointY - $plotTop < 20) ? $pointY + 19 : $pointY - 8;
                        $labelWidth = max(20, strlen((string) $pointValue) * 8 + 6);
                        ?>
                        <circle class="trend-point" cx="<?= $pointX ?>" cy="<?= $pointY ?>" r="3.5" style="--series-color:<?= e($seriesColor) ?>" />
                        <rect class="trend-value-bg" x="<?= $pointX - ($labelWidth / 2) ?>" y="<?= $labelY - 12 ?>" width="<?= $labelWidth ?>" height="16" rx="2" style="--series-color:<?= e($seriesColor) ?>" />
                        <text class="trend-value-text" x="<?= $pointX ?>" y="<?= $labelY ?>" text-anchor="middle"><?= (int) $pointValue ?></text>
                    <?php endforeach; ?>
                <?php endforeach; ?>
            </svg>
        </div>
        <div class="staff-trend-legend" aria-label="Legenda petugas">
            <?php foreach ($trendSeries as $seriesIndex => $series): ?>
                <?php $seriesColor = $trendColors[$seriesIndex % count($trendColors)]; ?>
                <span class="staff-trend-legend-item"><i style="--series-color:<?= e($seriesColor) ?>"></i><?= e($series['name']) ?></span>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php if (!empty($stats['per_jenis'])): ?>
<section class="card">
    <h2>Kegiatan per Jenis (Instansi Aktif)</h2>
    <div class="table-wrap">
        <table class="table">
            <thead>
            <tr><th>Jenis Kegiatan</th><th class="num">Jumlah</th></tr>
            </thead>
            <tbody>
            <?php foreach ($stats['per_jenis'] as $row): ?>
                <tr>
                    <td><?= e($row['jenis']) ?></td>
                    <td class="num"><?= number_format((int) $row['total'], 0, ',', '.') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>

<?php if ($stats['terbaru']): ?>
<section class="card">
    <h2>Kegiatan Terbaru</h2>
    <div class="table-wrap">
        <table class="table">
            <thead>
            <tr>
                <th>ID Pelanggan</th>
                <th>Nama</th>
                <th>Jenis Kegiatan</th>
                <th>Petugas</th>
                <th>Waktu</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($stats['terbaru'] as $k): ?>
                <tr>
                    <td class="mono"><a href="<?= e(url('kegiatan', ['aksi' => 'view', 'id' => $k['id']])) ?>"><?= e($k['id_pelanggan']) ?></a></td>
                    <td><?= e($k['nama']) ?></td>
                    <td><?= e($k['kegiatan_jenis'] ?? '-') ?></td>
                    <td><?= e($k['petugas'] ?? '-') ?></td>
                    <td><?= e(format_tanggal($k['created_at'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php endif; ?>

<?php if ($isSuper): ?>
<section class="card">
    <h2>Status Modul</h2>
    <div class="table-wrap">
        <table class="table">
            <thead>
            <tr><th>Modul</th><th>Status</th><th>Batch</th></tr>
            </thead>
            <tbody>
            <?php
            $batches = [
                'dashboard' => ['Selesai', '1'],
                'pelanggan' => ['Selesai', '2'],
                'kegiatan'  => ['Selesai', '2'],
                'import'    => ['Selesai', '3'],
                'laporan'   => ['Selesai', '3'],
                'users'     => ['Selesai', '4'],
                'instansi'  => ['Selesai', '4'],
                'master'    => ['Selesai', '4'],
            ];
            foreach (Navigation::menu() as $item):
                if (!Auth::can($item['perm'])) continue;
                $st = $batches[$item['r']] ?? ['Direncanakan', '-'];
            ?>
                <tr>
                    <td><?= e($item['label']) ?></td>
                    <td>
                        <?php if ($item['ready']): ?>
                            <span class="badge badge-success"><?= e($st[0]) ?></span>
                        <?php else: ?>
                            <span class="badge"><?= e($st[0]) ?></span>
                        <?php endif; ?>
                    </td>
                    <td class="num"><?= e($st[1]) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <p class="muted small" style="margin-top:10px">
        Batch 1–5 aktif: database tunggal, login subsistem, dashboard, Data Pelanggan, Data Kegiatan (form lengkap + upload foto),
        Import Pelanggan CSV, Laporan &amp; Export CSV, Manajemen Pengguna, Master Instansi, Master Form (jenis kegiatan &amp; opsi dropdown),
        serta <strong>API v1</strong> untuk aplikasi Android (<code>/api/v1/</code> — lihat <code>docs/API.md</code>).
    </p>
</section>
<?php endif; ?>
