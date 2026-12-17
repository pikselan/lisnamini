<?php
/**
 * Controller Manajemen Pengguna (route: index.php?r=users).
 *
 * Hak akses:
 *  - daftar (user.view)  : superadmin (semua user), admin & staff (user pada instansi yang boleh diakses + akun sendiri)
 *  - tambah/ubah/hapus   : user.manage (superadmin, admin) — staff hanya boleh membuat petugas (user.create_petugas)
 *  - per-role aturan     : Acl::canManageRole() / assignableRoles()
 */
class UserController
{
    public function index(): void
    {
        Auth::requirePermission('user.view');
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
        $filters = [
            'q'        => trim((string) ($_GET['q'] ?? '')),
            'role'     => trim((string) ($_GET['role'] ?? '')),
            'instansi' => (int) ($_GET['instansi'] ?? 0),
        ];
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $sort = sort_state(Users::SORTABLE, 'name', 'asc');
        $result = Users::paginate($actor, $filters, $page, Users::PER_PAGE, $sort);

        $roleOptions = [];
        foreach (Acl::ROLES as $r) {
            $roleOptions[$r] = Acl::label($r);
        }

        View::render('users/index', [
            'title'        => 'Manajemen Pengguna',
            'actor'        => $actor,
            'filters'      => $filters,
            'result'       => $result,
            'sort'         => $sort,
            'roleOptions'  => $roleOptions,
            'instansiList' => Users::instansiChoices($actor),
            'canManage'    => Auth::can('user.manage') || Auth::can('user.create_petugas'),
        ]);
    }

    private function form(?int $id, array $actor): void
    {
        if ($id) {
            // superadmin: semua user; admin: staff & petugas; staff: tidak boleh mengubah user
            if (!Acl::canManageRole((string) $actor['role'], 'staff')) {
                render_error(403, 'Akses ditolak', 'Anda tidak memiliki izin untuk mengubah pengguna.');
                exit;
            }
            Auth::requirePermission('user.manage');
        } else {
            // staff boleh menambah petugas (user.create_petugas); selain itu butuh user.manage
            if (!Auth::can('user.manage') && !Auth::can('user.create_petugas')) {
                render_error(403, 'Akses ditolak', 'Anda tidak memiliki izin untuk membuka halaman ini.');
                exit;
            }
        }

        $target = null;
        $errors = [];
        $old = [];

        if ($id) {
            $target = Users::find($id);
            if (!$target) {
                flash('danger', 'Pengguna tidak ditemukan.');
                redirect(url('users'));
            }
            if (!Acl::canManageRole((string) $actor['role'], (string) $target['role'])) {
                render_error(403, 'Akses ditolak', 'Anda tidak berhak mengubah pengguna dengan role ini.');
                return;
            }
            $old = $target;
            $old['instansi_ids'] = $target['instansi_ids'] ?? [];
        }

        $roleChoices = Users::roleChoices($actor);
        $instansiChoices = Users::instansiChoices($actor);

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            Csrf::requireValid();
            $input = $_POST;

            // staff: hanya boleh membuat petugas — paksa role (form staff hanya punya pilihan petugas).
            // Untuk role lain (admin/superadmin), Auth::createUser()/updateUser() memvalidasi
            // batas wewenang lewat Acl::canManageRole() sehingga permintaan role terlarang ditolak.
            if (($actor['role'] ?? '') === 'staff') {
                $input['role'] = 'petugas';
            }
            // normalisasi instansi: hanya yang boleh diakses aktor
            $allowedIds = array_map('intval', array_column($instansiChoices, 'id'));
            $picked = array_map('intval', (array) ($input['instansi_ids'] ?? []));
            $input['instansi_ids'] = array_values(array_intersect($picked, $allowedIds));

            if ($id) {
                $errors = Auth::updateUser($id, $input, $actor);
                if (!$errors) {
                    flash('success', 'Data pengguna berhasil diperbarui.');
                    redirect(url('users'));
                }
            } else {
                $errors = Auth::createUser($input, $actor);
                if (!$errors) {
                    flash('success', 'Pengguna baru berhasil dibuat.');
                    redirect(url('users'));
                }
            }
            $old = array_merge($old, $input);
            http_response_code(422);
        }

        View::render('users/form', [
            'title'           => $id ? 'Ubah Pengguna' : 'Tambah Pengguna',
            'actor'           => $actor,
            'target'          => $target,
            'old'             => $old,
            'errors'          => $errors,
            'roleChoices'     => $roleChoices,
            'instansiChoices' => $instansiChoices,
        ]);
    }

    private function delete(array $actor): void
    {
        Auth::requirePermission('user.manage');
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            redirect(url('users'));
        }
        Csrf::requireValid();
        $id = (int) ($_POST['id'] ?? 0);
        if ($id <= 0) {
            flash('danger', 'Pengguna tidak ditemukan.');
            redirect(url('users'));
        }
        $errors = Auth::deleteUser($id, $actor);
        if ($errors) {
            flash('danger', reset($errors));
        } else {
            flash('success', 'Pengguna dihapus.');
        }
        $back = trim((string) ($_POST['back'] ?? ''));
        redirect(strpos($back, 'index.php?') === 0 ? $back : url('users'));
    }
}
