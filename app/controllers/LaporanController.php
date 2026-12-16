<?php
/**
 * Controller Laporan & Export (route: index.php?r=laporan).
 *
 *   GET (default)              halaman laporan: rekap per jenis/petugas/tanggal + form export
 *   GET aksi=export_pelanggan  unduh CSV semua pelanggan instansi aktif (19 kolom)
 *   GET aksi=export_kegiatan   unduh CSV kegiatan range tanggal (64 kolom) dengan filter dari/sampai/jenis/petugas/q
 */
class LaporanController
{
    public function index(): void
    {
        Auth::requirePermission('kegiatan.view');
        $instansi = Auth::instansi();
        if (!$instansi) {
            render_error(403, 'Instansi tidak aktif', 'Pilih subsistem terlebih dahulu.');
            return;
        }

        $aksi = (string) ($_GET['aksi'] ?? 'index');
        switch ($aksi) {
            case 'export_pelanggan':
                $this->exportPelanggan($instansi);
                return;
            case 'export_kegiatan':
                $this->exportKegiatan($instansi);
                return;
            default:
                $this->dashboard($instansi);
        }
    }

    private function dashboard(array $instansi): void
    {
        $db = Database::instance();
        $tKeg = Instansi::kegiatanTable($instansi);
        $tPel = Instansi::pelangganTable($instansi);

        $dari = trim((string) ($_GET['dari'] ?? ''));
        $sampai = trim((string) ($_GET['sampai'] ?? ''));
        $where = ['deleted_at IS NULL'];
        $params = [];
        if ($dari !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dari)) {
            $where[] = 'created_at >= ?';
            $params[] = $dari . ' 00:00:00';
        }
        if ($sampai !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $sampai)) {
            $where[] = 'created_at <= ?';
            $params[] = $sampai . ' 23:59:59';
        }
        $whereSql = implode(' AND ', $where);

        $totalKegiatan = (int) $db->value("SELECT COUNT(*) FROM `$tKeg` WHERE $whereSql", $params, 0);
        $totalPelanggan = (int) $db->value("SELECT COUNT(*) FROM `$tPel` WHERE deleted_at IS NULL", [], 0);

        $perJenis = $db->query(
            "SELECT COALESCE(NULLIF(kegiatan_jenis, ''), '(tanpa jenis)') AS label, COUNT(*) AS total
             FROM `$tKeg` WHERE $whereSql
             GROUP BY COALESCE(NULLIF(kegiatan_jenis, ''), '(tanpa jenis)') ORDER BY total DESC, label ASC LIMIT 15",
            $params
        );
        $perPetugas = $db->query(
            "SELECT COALESCE(NULLIF(petugas, ''), '(tanpa petugas)') AS label, COUNT(*) AS total
             FROM `$tKeg` WHERE $whereSql
             GROUP BY COALESCE(NULLIF(petugas, ''), '(tanpa petugas)') ORDER BY total DESC, label ASC LIMIT 15",
            $params
        );
        $perTanggal = $db->query(
            "SELECT DATE(created_at) AS label, COUNT(*) AS total
             FROM `$tKeg` WHERE $whereSql
             GROUP BY DATE(created_at) ORDER BY label DESC LIMIT 15",
            $params
        );

        View::render('laporan/index', [
            'title'          => 'Laporan & Export',
            'instansi'       => $instansi,
            'dari'           => $dari,
            'sampai'         => $sampai,
            'totalKegiatan'  => $totalKegiatan,
            'totalPelanggan' => $totalPelanggan,
            'perJenis'       => $perJenis,
            'perPetugas'     => $perPetugas,
            'perTanggal'     => $perTanggal,
            'jenisList'      => Options::jenisKegiatan(true),
            'canExportPelanggan' => Auth::can('pelanggan.export'),
            'canExportKegiatan'  => Auth::can('kegiatan.export'),
        ]);
    }

    private function exportPelanggan(array $instansi): void
    {
        Auth::requirePermission('pelanggan.export');
        $q = trim((string) ($_GET['q'] ?? ''));
        $db = Database::instance();
        $t = Pelanggan::table($instansi);
        $countSql = "SELECT COUNT(*) FROM `$t` WHERE deleted_at IS NULL";
        $countParams = [];
        if ($q !== '') {
            $like = '%' . $q . '%';
            $countSql .= ' AND (id_pelanggan LIKE ? OR nama LIKE ? OR alamat LIKE ? OR nomor_meter LIKE ? OR nomor_modem LIKE ? OR gsm LIKE ?)';
            $countParams = [$like, $like, $like, $like, $like, $like];
        }
        $total = (int) $db->value($countSql, $countParams, 0);
        Audit::log('pelanggan.export', $t, null, ['rows' => $total, 'q' => $q]);
        // Generator: baris dibaca bertahap (keyset pagination) agar aman untuk data besar
        ExportCsv::stream(ExportCsv::pelangganFilename($instansi), ExportCsv::PELANGGAN_HEADERS, ExportCsv::pelangganRows($instansi, $q));
        exit;
    }

    private function exportKegiatan(array $instansi): void
    {
        Auth::requirePermission('kegiatan.export');
        $filters = [
            'dari'    => trim((string) ($_GET['dari'] ?? '')),
            'sampai'  => trim((string) ($_GET['sampai'] ?? '')),
            'q'       => trim((string) ($_GET['q'] ?? '')),
            'petugas' => trim((string) ($_GET['petugas'] ?? '')),
            'jenis'   => (int) ($_GET['jenis'] ?? 0),
        ];
        // Hitung total baris (kriteria sama dengan ExportCsv::kegiatanRows) untuk audit log
        $db = Database::instance();
        $t = Instansi::kegiatanTable($instansi);
        $where = ['deleted_at IS NULL'];
        $params = [];
        if ($filters['q'] !== '') {
            $like = '%' . $filters['q'] . '%';
            $where[] = '(id_pelanggan LIKE ? OR nama LIKE ? OR no_ba LIKE ? OR petugas LIKE ? OR kegiatan_jenis LIKE ?)';
            array_push($params, $like, $like, $like, $like, $like);
        }
        if ($filters['jenis'] > 0) {
            $where[] = 'kegiatan_id = ?';
            $params[] = $filters['jenis'];
        }
        if ($filters['petugas'] !== '') {
            $where[] = 'petugas LIKE ?';
            $params[] = '%' . $filters['petugas'] . '%';
        }
        if ($filters['dari'] !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters['dari'])) {
            $where[] = 'created_at >= ?';
            $params[] = $filters['dari'] . ' 00:00:00';
        }
        if ($filters['sampai'] !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters['sampai'])) {
            $where[] = 'created_at <= ?';
            $params[] = $filters['sampai'] . ' 23:59:59';
        }
        $total = (int) $db->value("SELECT COUNT(*) FROM `$t` WHERE " . implode(' AND ', $where), $params, 0);
        Audit::log('kegiatan.export', $t, null, [
            'rows' => $total, 'dari' => $filters['dari'], 'sampai' => $filters['sampai'],
        ]);
        $filename = ExportCsv::kegiatanFilename($instansi, $filters['dari'], $filters['sampai']);
        ExportCsv::stream($filename, ExportCsv::KEGIATAN_HEADERS, ExportCsv::kegiatanRows($instansi, $filters));
        exit;
    }
}
