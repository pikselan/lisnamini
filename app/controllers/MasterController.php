<?php
/**
 * Controller Master Form — jenis kegiatan & opsi dropdown form (superadmin, master.manage).
 *
 * Route: index.php?r=master
 *   GET  (default)          halaman master: tab jenis kegiatan + opsi form
 *   POST aksi=jenis_add     tambah jenis kegiatan
 *   POST aksi=jenis_update  ubah jenis kegiatan (id, nama, urutan, aktif)
 *   POST aksi=jenis_delete  hapus/nonaktifkan jenis kegiatan
 *   POST aksi=opsi_add      tambah opsi dropdown (grup, nama, urutan)
 *   POST aksi=opsi_update   ubah opsi dropdown
 *   POST aksi=opsi_delete   hapus/nonaktifkan opsi dropdown
 */
class MasterController
{
    public function index(): void
    {
        Auth::requirePermission('master.manage');
        $db = Database::instance();
        $actor = Auth::user();

        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            Csrf::requireValid();
            $this->handlePost($actor);
        }

        $jenis = $db->query('SELECT * FROM jenis_kegiatan ORDER BY urutan ASC, nama ASC');
        $options = $db->query('SELECT * FROM form_options ORDER BY grup ASC, urutan ASC, nama ASC');

        // hitung pemakaian jenis kegiatan di semua tabel instansi
        $usedJenis = [];
        foreach (Instansi::all(false) as $inst) {
            try {
                $t = Instansi::kegiatanTable($inst);
                $rows = $db->query("SELECT kegiatan_id, COUNT(*) AS n FROM `$t` WHERE deleted_at IS NULL AND kegiatan_id IS NOT NULL GROUP BY kegiatan_id");
                foreach ($rows as $r) {
                    $usedJenis[(int) $r['kegiatan_id']] = ($usedJenis[(int) $r['kegiatan_id']] ?? 0) + (int) $r['n'];
                }
            } catch (Throwable $e) {
                // tabel belum ada
            }
        }

        $byGroup = [];
        foreach ($options as $o) {
            $byGroup[$o['grup']][] = $o;
        }
        // pastikan semua grup tampil walau belum ada opsi
        foreach (Options::GROUP_LABELS as $g => $label) {
            if (!isset($byGroup[$g])) {
                $byGroup[$g] = [];
            }
        }

        View::render('master/index', [
            'title'      => 'Master Form',
            'actor'      => $actor,
            'jenis'      => $jenis,
            'byGroup'    => $byGroup,
            'groupLabels' => Options::GROUP_LABELS,
            'usedJenis'  => $usedJenis,
            'tab'        => (string) ($_GET['tab'] ?? 'jenis'),
        ]);
    }

    private function handlePost(array $actor): void
    {
        $db = Database::instance();
        $aksi = (string) ($_POST['aksi'] ?? '');
        $id = (int) ($_POST['id'] ?? 0);
        $back = url('master', ['tab' => (string) ($_POST['tab'] ?? 'jenis')]);

        switch ($aksi) {
            case 'jenis_add':
            case 'jenis_update':
                $nama = trim((string) ($_POST['nama'] ?? ''));
                $urutan = (int) ($_POST['urutan'] ?? 0);
                $aktif = isset($_POST['aktif']) ? (int) (bool) $_POST['aktif'] : 1;
                if ($nama === '') {
                    flash('danger', 'Nama jenis kegiatan wajib diisi.');
                    redirect($back);
                }
                $dup = $db->first('SELECT id FROM jenis_kegiatan WHERE nama = ? AND id <> ?', [$nama, $id]);
                if ($dup) {
                    flash('danger', 'Nama jenis kegiatan sudah ada.');
                    redirect($back);
                }
                if ($aksi === 'jenis_add') {
                    $db->insert('jenis_kegiatan', [
                        'nama' => $nama, 'aktif' => $aktif, 'urutan' => $urutan,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                    Audit::log('master.jenis_add', 'jenis_kegiatan', null, ['nama' => $nama], $actor);
                    flash('success', 'Jenis kegiatan ditambahkan.');
                } else {
                    $db->update('jenis_kegiatan', [
                        'nama' => $nama, 'aktif' => $aktif, 'urutan' => $urutan, 'updated_at' => now(),
                    ], 'id = ?', [$id]);
                    Audit::log('master.jenis_update', 'jenis_kegiatan', (string) $id, ['nama' => $nama], $actor);
                    flash('success', 'Jenis kegiatan diperbarui.');
                }
                break;

            case 'jenis_delete':
                if ($id > 0) {
                    $db->execute('DELETE FROM jenis_kegiatan WHERE id = ?', [$id]);
                    Audit::log('master.jenis_delete', 'jenis_kegiatan', (string) $id, [], $actor);
                    flash('success', 'Jenis kegiatan dihapus (data kegiatan lama tetap menyimpan nama jenisnya).');
                }
                break;

            case 'opsi_add':
            case 'opsi_update':
                $grup = trim((string) ($_POST['grup'] ?? ''));
                $nama = trim((string) ($_POST['nama'] ?? ''));
                $urutan = (int) ($_POST['urutan'] ?? 0);
                $aktif = isset($_POST['aktif']) ? (int) (bool) $_POST['aktif'] : 1;
                if (!isset(Options::GROUP_LABELS[$grup])) {
                    flash('danger', 'Grup opsi tidak dikenal.');
                    redirect($back);
                }
                if ($nama === '') {
                    flash('danger', 'Nama opsi wajib diisi.');
                    redirect($back);
                }
                $dup = $db->first('SELECT id FROM form_options WHERE grup = ? AND nama = ? AND id <> ?', [$grup, $nama, $id]);
                if ($dup) {
                    flash('danger', 'Opsi dengan nama tersebut sudah ada di grup ini.');
                    redirect($back);
                }
                if ($aksi === 'opsi_add') {
                    $db->insert('form_options', [
                        'grup' => $grup, 'nama' => $nama, 'aktif' => $aktif, 'urutan' => $urutan,
                    ]);
                    Audit::log('master.opsi_add', 'form_options', null, ['grup' => $grup, 'nama' => $nama], $actor);
                    flash('success', 'Opsi dropdown ditambahkan.');
                } else {
                    $db->update('form_options', [
                        'grup' => $grup, 'nama' => $nama, 'aktif' => $aktif, 'urutan' => $urutan,
                    ], 'id = ?', [$id]);
                    Audit::log('master.opsi_update', 'form_options', (string) $id, ['grup' => $grup, 'nama' => $nama], $actor);
                    flash('success', 'Opsi dropdown diperbarui.');
                }
                break;

            case 'opsi_delete':
                if ($id > 0) {
                    $db->execute('DELETE FROM form_options WHERE id = ?', [$id]);
                    Audit::log('master.opsi_delete', 'form_options', (string) $id, [], $actor);
                    flash('success', 'Opsi dropdown dihapus (data kegiatan lama tetap menyimpan nilainya).');
                }
                break;

            default:
                flash('danger', 'Aksi tidak dikenal.');
        }
        redirect($back);
    }
}
