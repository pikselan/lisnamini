<?php
/**
 * Controller Import Pelanggan dari CSV (route: index.php?r=import).
 *
 *   GET  (default)   halaman upload CSV + template + riwayat import + hasil import terakhir
 *   POST aksi=upload multipart file CSV (field `file`) → ImportCsv::import()
 *   GET  aksi=template unduh template CSV (18 kolom sesuai file contoh)
 *   GET  aksi=log      unduhan riwayat import (CSV)
 */
class ImportController
{
    public function index(): void
    {
        Auth::requirePermission('pelanggan.import');
        $instansi = Auth::instansi();
        if (!$instansi) {
            render_error(403, 'Instansi tidak aktif', 'Pilih subsistem terlebih dahulu.');
            return;
        }

        $aksi = (string) ($_GET['aksi'] ?? 'form');
        switch ($aksi) {
            case 'upload':
                $this->upload($instansi);
                return;
            case 'template':
                $this->template();
                return;
            default:
                $this->form($instansi);
        }
    }

    private function form(array $instansi): void
    {
        $db = Database::instance();
        $logs = [];
        $hasLogs = true;
        try {
            $logs = $db->query(
                'SELECT l.*, u.name AS user_name FROM import_logs l
                 LEFT JOIN users u ON u.id = l.user_id
                 WHERE l.instansi_id = ? ORDER BY l.id DESC LIMIT 20',
                [(int) $instansi['id']]
            );
        } catch (Throwable $e) {
            $hasLogs = false;
        }

        // Hasil import terakhir (disimpan di session sekali tampil)
        $lastResult = $_SESSION['_import_result'] ?? null;
        unset($_SESSION['_import_result']);

        View::render('import/index', [
            'title'        => 'Import Pelanggan',
            'instansi'     => $instansi,
            'logs'         => $logs,
            'hasLogs'      => $hasLogs,
            'lastResult'   => $lastResult,
            'templateHead' => ImportCsv::TEMPLATE_HEADERS,
            'maxSizeMb'    => (int) (ImportCsv::MAX_FILE_SIZE / 1048576),
            'totalPelanggan' => (int) $db->value(
                'SELECT COUNT(*) FROM `' . Pelanggan::table($instansi) . '` WHERE deleted_at IS NULL',
                [],
                0
            ),
        ]);
    }

    private function upload(array $instansi): void
    {
        Auth::requirePermission('pelanggan.import');
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            redirect(url('import'));
        }
        Csrf::requireValid();

        $file = $_FILES['file'] ?? null;
        if ($file === null || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            flash('danger', 'Pilih file CSV yang akan diimpor.');
            redirect(url('import'));
        }
        if ($file['error'] !== UPLOAD_ERR_OK) {
            flash('danger', 'File gagal diunggah (kode ' . (int) $file['error'] . ').');
            redirect(url('import'));
        }
        if ((int) $file['size'] <= 0 || (int) $file['size'] > ImportCsv::MAX_FILE_SIZE) {
            flash('danger', 'Ukuran file harus lebih dari 0 dan maksimal ' . (int) (ImportCsv::MAX_FILE_SIZE / 1048576) . ' MB.');
            redirect(url('import'));
        }
        if (!is_uploaded_file($file['tmp_name'])) {
            flash('danger', 'File upload tidak valid.');
            redirect(url('import'));
        }
        $ext = strtolower((string) pathinfo((string) $file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['csv', 'txt'], true)) {
            flash('danger', 'File harus berekstensi .csv (delimiter titik koma atau koma).');
            redirect(url('import'));
        }

        try {
            $result = ImportCsv::import($instansi, $file['tmp_name'], (string) $file['name'], Auth::user());
            $_SESSION['_import_result'] = $result;
            flash(
                'success',
                'Import selesai: ' . number_format($result['total'], 0, ',', '.') . ' baris diproses — '
                . number_format($result['inserted'], 0, ',', '.') . ' baru, '
                . number_format($result['updated'], 0, ',', '.') . ' diperbarui, '
                . number_format($result['skipped'], 0, ',', '.') . ' dilewati.'
            );
        } catch (Throwable $e) {
            flash('danger', 'Import gagal: ' . $e->getMessage());
        }
        redirect(url('import'));
    }

    private function template(): void
    {
        Auth::requirePermission('pelanggan.import');
        ExportCsv::stream(
            'template_import_pelanggan.csv',
            ImportCsv::TEMPLATE_HEADERS,
            [[
                '', '', '', '546401377028', 'CONTOH NAMA PELANGGAN', 'CONTOH ALAMAT', 'B2', '16500',
                '24331744805', 'WASION', 'AMETER300', '866496078405589', 'SANXING', 'CSI21P',
                '0859199852930', 'XL', '', '',
            ]]
        );
        exit;
    }
}
