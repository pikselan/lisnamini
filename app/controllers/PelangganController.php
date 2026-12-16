<?php
/**
 * Controller modul Data Pelanggan (per instansi aktif).
 *
 * Route (index.php?r=pelanggan):
 *   GET  (default)            daftar + pencarian + paginasi
 *   aksi=create  GET/POST     tambah pelanggan
 *   aksi=edit&id= GET/POST    ubah pelanggan
 *   POST aksi=delete          hapus (soft) pelanggan
 *   aksi=cek&id_pelanggan=    JSON: cari pelanggan (tombol Cek / autocomplete)
 */
class PelangganController
{
    public function index(): void
    {
        Auth::requirePermission('pelanggan.view');
        $instansi = Auth::instansi();
        if (!$instansi) {
            render_error(403, 'Instansi tidak aktif', 'Pilih subsistem terlebih dahulu.');
            return;
        }

        $aksi = (string) ($_GET['aksi'] ?? 'list');
        switch ($aksi) {
            case 'create':
                $this->form(null);
                return;
            case 'edit':
                $this->form((int) ($_GET['id'] ?? 0));
                return;
            case 'delete':
                $this->delete($instansi);
                return;
            case 'cek':
                $this->cek($instansi);
                return;
            default:
                $this->list($instansi);
        }
    }

    private function list(array $instansi): void
    {
        $q = trim((string) ($_GET['q'] ?? ''));
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $sort = sort_state(Pelanggan::SORTABLE, 'created_at', 'desc');
        $result = Pelanggan::paginate($instansi, $q, $page, Pelanggan::PER_PAGE, $sort);

        View::render('pelanggan/index', [
            'title'    => 'Data Pelanggan',
            'instansi' => $instansi,
            'q'        => $q,
            'result'   => $result,
            'sort'     => $sort,
        ]);
    }

    private function form(?int $id): void
    {
        Auth::requirePermission($id ? 'pelanggan.update' : 'pelanggan.create');
        $instansi = Auth::instansi();

        $pelanggan = null;
        $errors = [];
        $old = [];

        if ($id) {
            $pelanggan = Pelanggan::find($instansi, $id);
            if (!$pelanggan) {
                flash('danger', 'Data pelanggan tidak ditemukan.');
                redirect(url('pelanggan'));
            }
            $old = $pelanggan;
        }

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            Csrf::requireValid();
            $input = $_POST;
            $errors = Pelanggan::validate($instansi, $input, $id ?: null);
            $old = $input;
            if (!$errors) {
                if ($id) {
                    Pelanggan::update($instansi, $id, $input);
                    flash('success', 'Data pelanggan berhasil diperbarui.');
                } else {
                    $newId = Pelanggan::create($instansi, $input);
                    flash('success', 'Data pelanggan berhasil ditambahkan.');
                    redirect(url('pelanggan', ['aksi' => 'edit', 'id' => $newId]));
                }
                redirect(url('pelanggan'));
            }
            http_response_code(422);
        }

        View::render('pelanggan/form', [
            'title'     => $id ? 'Ubah Pelanggan' : 'Tambah Pelanggan',
            'instansi'  => $instansi,
            'pelanggan' => $pelanggan,
            'old'       => $old,
            'errors'    => $errors,
        ]);
    }

    private function delete(array $instansi): void
    {
        Auth::requirePermission('pelanggan.delete');
        Csrf::requireValid();
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0 && Pelanggan::delete($instansi, $id)) {
            flash('success', 'Data pelanggan dihapus.');
        } else {
            flash('danger', 'Data pelanggan tidak ditemukan.');
        }
        $back = (string) ($_POST['back'] ?? '');
        redirect($this->safeBack($back) ?: url('pelanggan'));
    }

    /**
     * JSON pencarian pelanggan untuk tombol Cek (dipakai form kegiatan).
     */
    private function cek(array $instansi): void
    {
        header('Content-Type: application/json; charset=utf-8');
        $idPel = trim((string) ($_GET['id_pelanggan'] ?? ''));
        $q = trim((string) ($_GET['q'] ?? ''));

        $db = Database::instance();
        $t = Pelanggan::table($instansi);

        if ($q !== '' && $idPel === '') {
            $like = '%' . $q . '%';
            $rows = $db->query(
                "SELECT id, id_pelanggan, nama, alamat, tarif_daya, nomor_meter, nomor_modem, gsm, berkas, kode_box, nomor_map, created_at
                 FROM `$t` WHERE deleted_at IS NULL AND (id_pelanggan LIKE ? OR nama LIKE ?)
                 ORDER BY created_at DESC, id DESC LIMIT 15",
                [$like, $like]
            );
            echo json_encode(['success' => true, 'data' => $rows]);
            return;
        }

        if ($idPel === '') {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Parameter id_pelanggan wajib diisi.']);
            return;
        }

        $p = Pelanggan::findByPelangganId($instansi, $idPel);
        if (!$p) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Pelanggan dengan ID ' . $idPel . ' tidak ditemukan.']);
            return;
        }
        echo json_encode(['success' => true, 'data' => $p]);
    }

    private function safeBack(string $url): string
    {
        $url = trim($url);
        if ($url !== '' && strpos($url, 'index.php?') === 0) {
            return $url;
        }
        return '';
    }
}
