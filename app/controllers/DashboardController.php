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

        View::render('dashboard/index', [
            'title'          => 'Dashboard',
            'user'           => $user,
            'scope'          => $scope,
            'activeInstansi' => $activeInstansi,
            'stats'          => $stats,
            'hasData'        => $hasData,
        ]);
    }
}
