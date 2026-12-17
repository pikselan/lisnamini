<?php
/**
 * Controller modul Data Kegiatan (per instansi aktif).
 *
 * Route (index.php?r=kegiatan):
 *   GET  (default)            daftar + filter + paginasi
 *   aksi=create  GET/POST     form input kegiatan (sesuai screenshot Android)
 *   aksi=edit&id= GET/POST    ubah kegiatan
 *   aksi=view&id= detail kegiatan
 *   POST aksi=delete          hapus (soft)
 *   aksi=petugas              JSON daftar nama petugas (saran input)
 *   aksi=foto&id=&kolom=      layani foto (dengan cek hak akses instansi)
 */
class KegiatanController
{
    public function index(): void
    {
        Auth::requirePermission('kegiatan.view');
        $instansi = Auth::instansi();
        if (!$instansi) {
            render_error(403, 'Instansi tidak aktif', 'Pilih subsistem terlebih dahulu.');
            return;
        }

        $aksi = (string) ($_GET['aksi'] ?? 'list');
        switch ($aksi) {
            case 'create':
                $this->form(null, $instansi);
                return;
            case 'edit':
                $this->form((int) ($_GET['id'] ?? 0), $instansi);
                return;
            case 'view':
                $this->view((int) ($_GET['id'] ?? 0), $instansi);
                return;
            case 'delete':
                $this->delete($instansi);
                return;
            case 'foto':
                $this->foto($instansi);
                return;
            default:
                $this->list($instansi);
        }
    }

    private function list(array $instansi): void
    {
        $filters = [
            'q'       => trim((string) ($_GET['q'] ?? '')),
            'jenis'   => (int) ($_GET['jenis'] ?? 0),
            'dari'    => trim((string) ($_GET['dari'] ?? '')),
            'sampai'  => trim((string) ($_GET['sampai'] ?? '')),
            'petugas' => trim((string) ($_GET['petugas'] ?? '')),
        ];
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $sort = sort_state(Kegiatan::SORTABLE, 'created_at', 'desc');
        $result = Kegiatan::paginate($instansi, $filters, $page, Kegiatan::PER_PAGE, $sort);

        View::render('kegiatan/index', [
            'title'      => 'Data Kegiatan',
            'instansi'   => $instansi,
            'filters'    => $filters,
            'result'     => $result,
            'sort'       => $sort,
            'jenisList'  => Options::jenisKegiatan(true),
            'fotoFields' => Upload::FOTO_FIELDS,
        ]);
    }

    private function form(?int $id, array $instansi): void
    {
        Auth::requirePermission($id ? 'kegiatan.update' : 'kegiatan.create');

        $kegiatan = null;
        $errors = [];
        $old = [];
        $fotoLama = [];

        if ($id) {
            $kegiatan = Kegiatan::find($instansi, $id);
            if (!$kegiatan) {
                flash('danger', 'Data kegiatan tidak ditemukan.');
                redirect(url('kegiatan'));
            }
            $old = $kegiatan;
            foreach (Upload::FOTO_FIELDS as $col => $label) {
                if (!empty($kegiatan[$col])) {
                    $fotoLama[$col] = $kegiatan[$col];
                }
            }
        }

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            Csrf::requireValid();
            $input = $_POST;
            $files = $_FILES;

            if ($id) {
                $res = Kegiatan::update($instansi, $id, $input, $files, Auth::user());
                if (!$res['errors']) {
                    flash('success', 'Data kegiatan berhasil diperbarui.');
                    redirect(url('kegiatan', ['aksi' => 'view', 'id' => $id]));
                }
                $errors = $res['errors'];
            } else {
                $res = Kegiatan::create($instansi, $input, $files, Auth::user());
                if (!$res['errors']) {
                    flash('success', 'Data kegiatan berhasil disimpan.');
                    redirect(url('kegiatan', ['aksi' => 'view', 'id' => $res['id']]));
                }
                $errors = $res['errors'];
            }
            $old = array_merge($old, $input);
            // Supaya panel "Data Pelanggan" tetap terisi saat validasi gagal,
            // salin snapshot pelanggan dari ID yang diinput.
            if (!empty($input['id_pelanggan'])) {
                $p = Pelanggan::findByPelangganId($instansi, (string) $input['id_pelanggan']);
                if ($p) {
                    $old = array_merge(Pelanggan::snapshot($p), $old);
                }
            }
            http_response_code(422);
            // muat ulang foto lama untuk ditampilkan (edit)
            if ($id && $kegiatan) {
                $fotoLama = [];
                foreach (Upload::FOTO_FIELDS as $col => $label) {
                    if (!empty($kegiatan[$col])) {
                        $fotoLama[$col] = $kegiatan[$col];
                    }
                }
            }
        }

        // Petugas default: nama user login
        if (empty($old['petugas'])) {
            $old['petugas'] = Auth::user()['name'] ?? '';
        }

        View::render('kegiatan/form', [
            'title'      => $id ? 'Ubah Data Kegiatan' : 'Form Data Kegiatan',
            'instansi'   => $instansi,
            'kegiatan'   => $kegiatan,
            'old'        => $old,
            'errors'     => $errors,
            'fotoLama'   => $fotoLama,
            'jenisList'  => Options::jenisKegiatan(true),
            'options'    => Options::allGroups(),
            'fotoFields' => Upload::FOTO_FIELDS,
        ]);
    }

    private function view(int $id, array $instansi): void
    {
        Auth::requirePermission('kegiatan.view');
        $keg = Kegiatan::withPelanggan($instansi, $id);
        if (!$keg) {
            flash('danger', 'Data kegiatan tidak ditemukan.');
            redirect(url('kegiatan'));
        }
        View::render('kegiatan/view', [
            'title'      => 'Detail Kegiatan',
            'instansi'   => $instansi,
            'kegiatan'   => $keg,
            'fotoFields' => Upload::FOTO_FIELDS,
        ]);
    }

    private function delete(array $instansi): void
    {
        Auth::requirePermission('kegiatan.delete');
        Csrf::requireValid();
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0 && Kegiatan::delete($instansi, $id, Auth::user())) {
            flash('success', 'Data kegiatan dihapus.');
        } else {
            flash('danger', 'Data kegiatan tidak ditemukan.');
        }
        $back = trim((string) ($_POST['back'] ?? ''));
        redirect(strpos($back, 'index.php?') === 0 ? $back : url('kegiatan'));
    }

    /**
     * Layani file foto kegiatan dengan pengecekan hak akses instansi.
     * GET index.php?r=kegiatan&aksi=foto&id=123&kolom=foto_kwh
     */
    private function foto(array $instansi): void
    {
        Auth::requirePermission('kegiatan.view');
        $id = (int) ($_GET['id'] ?? 0);
        $kolom = (string) ($_GET['kolom'] ?? '');
        if (!isset(Upload::FOTO_FIELDS[$kolom]) || $id <= 0) {
            http_response_code(404);
            exit;
        }
        $keg = Kegiatan::find($instansi, $id);
        if (!$keg || empty($keg[$kolom])) {
            http_response_code(404);
            exit;
        }
        $abs = Upload::absolutePath($keg[$kolom]);
        if (!$abs) {
            http_response_code(404);
            exit;
        }
        $mime = function_exists('mime_content_type') ? (mime_content_type($abs) ?: 'image/jpeg') : 'image/jpeg';
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($abs));
        header('Cache-Control: private, max-age=3600');
        readfile($abs);
        exit;
    }
}
