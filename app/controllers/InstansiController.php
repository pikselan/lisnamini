<?php
/**
 * Controller Master Instansi / Subsistem (route: index.php?r=instansi).
 * Hanya superadmin (instansi.manage).
 *
 *   GET  (default)          daftar instansi + jumlah user/pelanggan/kegiatan
 *   aksi=create  GET/POST   tambah instansi (otomatis membuat tabel per-instansi)
 *   aksi=edit&id= GET/POST  ubah instansi
 *   POST aksi=delete        hapus instansi (hanya jika belum ada data pelanggan/kegiatan)
 */
class InstansiController
{
    public function index(): void
    {
        Auth::requirePermission('instansi.manage');
        $actor = Auth::user();

        $aksi = (string) ($_GET['aksi'] ?? 'list');
        switch ($aksi) {
            case 'create':
                $this->form(null, $actor);
                return;
            case 'edit':
                $this->form((int) ($_GET['id'] ?? 0), $actor);
                return;
            case 'delete':
                $this->delete($actor);
                return;
            default:
                $this->list($actor);
        }
    }

    private function list(array $actor): void
    {
        $db = Database::instance();
        $list = Instansi::all(false);

        foreach ($list as &$inst) {
            $inst['stats'] = ['user' => 0, 'pelanggan' => 0, 'kegiatan' => 0];
            try {
                $inst['stats']['user'] = (int) $db->value('SELECT COUNT(*) FROM user_instansi WHERE instansi_id = ?', [(int) $inst['id']], 0);
                $inst['stats']['pelanggan'] = (int) $db->value('SELECT COUNT(*) FROM `' . Instansi::pelangganTable($inst) . '` WHERE deleted_at IS NULL', [], 0);
                $inst['stats']['kegiatan'] = (int) $db->value('SELECT COUNT(*) FROM `' . Instansi::kegiatanTable($inst) . '` WHERE deleted_at IS NULL', [], 0);
            } catch (Throwable $e) {
                // tabel per-instansi belum ada → biarkan 0
            }
        }
        unset($inst);

        View::render('instansi/index', [
            'title'   => 'Master Instansi',
            'actor'   => $actor,
            'list'    => $list,
        ]);
    }

    private function form(?int $id, array $actor): void
    {
        $inst = null;
        $errors = [];
        $old = [];

        if ($id) {
            $inst = Instansi::find($id);
            if (!$inst) {
                flash('danger', 'Instansi tidak ditemukan.');
                redirect(url('instansi'));
            }
            $old = $inst;
        }

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            Csrf::requireValid();
            $input = $_POST;
            $errors = Instansi::validate($input, $id ?: null);
            $old = $input;
            if (!$errors) {
                try {
                    if ($id) {
                        $oldInst = Instansi::find($id);
                        Instansi::update($id, $input);
                        Audit::log('instansi.update', 'instansi', (string) $id, [
                            'kode' => $input['kode'] ?? null,
                            'prefix_lama' => $oldInst['prefix_tabel'] ?? null,
                            'prefix_baru' => $input['prefix_tabel'] ?? null,
                        ], $actor);
                        flash('success', 'Instansi berhasil diperbarui.');
                    } else {
                        $newId = Instansi::create($input);
                        Audit::log('instansi.create', 'instansi', (string) $newId, [
                            'kode' => $input['kode'] ?? null,
                            'prefix' => $input['prefix_tabel'] ?? null,
                        ], $actor);
                        flash('success', 'Instansi baru dibuat beserta tabel pelanggan & kegiatannya.');
                    }
                    redirect(url('instansi'));
                } catch (Throwable $e) {
                    $errors['_global'] = $e->getMessage();
                }
            }
            http_response_code(422);
        }

        View::render('instansi/form', [
            'title'  => $id ? 'Ubah Instansi' : 'Tambah Instansi',
            'actor'  => $actor,
            'inst'   => $inst,
            'old'    => $old,
            'errors' => $errors,
        ]);
    }

    private function delete(array $actor): void
    {
        Auth::requirePermission('instansi.manage');
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            redirect(url('instansi'));
        }
        Csrf::requireValid();
        $id = (int) ($_POST['id'] ?? 0);
        $inst = $id > 0 ? Instansi::find($id) : null;
        if (!$inst) {
            flash('danger', 'Instansi tidak ditemukan.');
            redirect(url('instansi'));
        }
        if ((int) $inst['id'] === (int) Auth::instansiId()) {
            flash('danger', 'Instansi yang sedang aktif tidak dapat dihapus. Ganti subsistem aktif terlebih dahulu.');
            redirect(url('instansi'));
        }
        try {
            $prefix = $inst['prefix_tabel'];
            Instansi::delete($id);
            Audit::log('instansi.delete', 'instansi', (string) $id, ['kode' => $inst['kode'], 'prefix' => $prefix], $actor);
            flash('success', 'Instansi dihapus.');
        } catch (Throwable $e) {
            flash('danger', $e->getMessage());
        }
        redirect(url('instansi'));
    }
}
