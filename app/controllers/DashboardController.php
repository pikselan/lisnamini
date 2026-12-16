<?php
/**
 * Dashboard: ringkasan data untuk instansi aktif (atau semua instansi untuk superadmin).
 */
class DashboardController
{
    public function index(): void
    {
        Auth::requirePermission('dashboard.view');
        $user = Auth::user();

        $monthNames = [
            1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
            'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
        ];
        $monthOptions = [];
        $monthCursor = new DateTimeImmutable(date('Y-m-01'));
        for ($i = 0; $i < 12; $i++) {
            $month = $monthCursor->modify('-' . $i . ' months');
            $monthKey = $month->format('Y-m');
            $monthOptions[$monthKey] = $monthNames[(int) $month->format('n')] . ' ' . $month->format('Y');
        }
        $rawRequestedMonth = $_GET['bulan'] ?? '';
        $requestedMonth = is_scalar($rawRequestedMonth) ? (string) $rawRequestedMonth : '';
        $selectedMonth = isset($monthOptions[$requestedMonth]) ? $requestedMonth : date('Y-m');
        $monthStart = DateTimeImmutable::createFromFormat('!Y-m-d', $selectedMonth . '-01');
        if (!$monthStart) {
            $monthStart = new DateTimeImmutable(date('Y-m-01'));
            $selectedMonth = $monthStart->format('Y-m');
        }
        $monthEnd = $monthStart->modify('+1 month');
        $todayStart = new DateTimeImmutable(date('Y-m-d'));
        $tomorrowStart = $todayStart->modify('+1 day');

        // Superadmin dapat melihat semua instansi; user lain hanya instansi aktifnya
        $scope = (string) ($_GET['scope'] ?? 'active');
        if ($scope === 'all' && $user['role'] === 'superadmin') {
            $instansiList = Instansi::all(false);
            $activeInstansi = null;
        } else {
            $activeInstansi = Auth::instansi();
            $instansiList = $activeInstansi ? [$activeInstansi] : [];
            $scope = 'active';
        }

        $db = Database::instance();
        $stats = [
            'pelanggan' => 0,
            'kegiatan'  => 0,
            'kegiatan_bulan_ini' => 0,
            'kegiatan_hari_ini'  => 0,
            'per_instansi' => [],
            'terbaru' => [],
            'per_jenis' => [],
            'per_petugas_bulan' => [],
            'per_petugas_hari' => [],
        ];

        $hasData = true;
        try {
            foreach ($instansiList as $inst) {
                $tPel = Instansi::pelangganTable($inst);
                $tKeg = Instansi::kegiatanTable($inst);

                $nPel = (int) $db->value("SELECT COUNT(*) FROM `$tPel` WHERE deleted_at IS NULL", [], 0);
                $nKeg = (int) $db->value("SELECT COUNT(*) FROM `$tKeg` WHERE deleted_at IS NULL", [], 0);
                $nBulan = (int) $db->value(
                    "SELECT COUNT(*) FROM `$tKeg` WHERE deleted_at IS NULL AND DATE_FORMAT(created_at, '%Y-%m') = ?",
                    [date('Y-m')],
                    0
                );
                $nHari = (int) $db->value(
                    "SELECT COUNT(*) FROM `$tKeg` WHERE deleted_at IS NULL AND DATE(created_at) = ?",
                    [date('Y-m-d')],
                    0
                );

                $stats['pelanggan'] += $nPel;
                $stats['kegiatan'] += $nKeg;
                $stats['kegiatan_bulan_ini'] += $nBulan;
                $stats['kegiatan_hari_ini'] += $nHari;
                $stats['per_instansi'][] = [
                    'instansi' => $inst,
                    'pelanggan' => $nPel,
                    'kegiatan' => $nKeg,
                    'kegiatan_bulan_ini' => $nBulan,
                ];

                $monthRows = $db->query(
                    "SELECT COALESCE(NULLIF(TRIM(petugas), ''), '(tanpa petugas)') AS petugas, COUNT(*) AS total
                     FROM `$tKeg` WHERE deleted_at IS NULL AND created_at >= ? AND created_at < ?
                     GROUP BY COALESCE(NULLIF(TRIM(petugas), ''), '(tanpa petugas)')",
                    [$monthStart->format('Y-m-d 00:00:00'), $monthEnd->format('Y-m-d 00:00:00')]
                );
                foreach ($monthRows as $row) {
                    $name = (string) $row['petugas'];
                    $stats['per_petugas_bulan'][$name] = ($stats['per_petugas_bulan'][$name] ?? 0) + (int) $row['total'];
                }

                $dailyRows = $db->query(
                    "SELECT COALESCE(NULLIF(TRIM(petugas), ''), '(tanpa petugas)') AS petugas, COUNT(*) AS total
                     FROM `$tKeg` WHERE deleted_at IS NULL AND created_at >= ? AND created_at < ?
                     GROUP BY COALESCE(NULLIF(TRIM(petugas), ''), '(tanpa petugas)')",
                    [$todayStart->format('Y-m-d 00:00:00'), $tomorrowStart->format('Y-m-d 00:00:00')]
                );
                foreach ($dailyRows as $row) {
                    $name = (string) $row['petugas'];
                    $stats['per_petugas_hari'][$name] = ($stats['per_petugas_hari'][$name] ?? 0) + (int) $row['total'];
                }

                if (count($instansiList) === 1) {
                    $stats['terbaru'] = $db->query(
                        "SELECT k.id, k.id_pelanggan, k.nama, k.kegiatan_jenis, k.petugas, k.created_at
                         FROM `$tKeg` k
                         WHERE k.deleted_at IS NULL
                         ORDER BY k.created_at DESC, k.id DESC LIMIT 8"
                    );
                    $stats['per_jenis'] = $db->query(
                        "SELECT COALESCE(NULLIF(kegiatan_jenis, ''), '(tanpa jenis)') AS jenis, COUNT(*) AS total
                         FROM `$tKeg` WHERE deleted_at IS NULL
                         GROUP BY COALESCE(NULLIF(kegiatan_jenis, ''), '(tanpa jenis)')
                         ORDER BY total DESC, jenis ASC LIMIT 12"
                    );
                }
            }
        } catch (Throwable $e) {
            $hasData = false;
            error_log('[lisna] dashboard: ' . $e->getMessage());
        }

        arsort($stats['per_petugas_bulan']);
        arsort($stats['per_petugas_hari']);

        View::render('dashboard/index', [
            'title'          => 'Dashboard',
            'user'           => $user,
            'scope'          => $scope,
            'activeInstansi' => $activeInstansi,
            'stats'          => $stats,
            'hasData'        => $hasData,
            'monthOptions'   => $monthOptions,
            'selectedMonth'  => $selectedMonth,
            'selectedMonthLabel' => $monthOptions[$selectedMonth] ?? $selectedMonth,
            'todayLabel'     => $todayStart->format('d/m/Y'),
        ]);
    }
}
