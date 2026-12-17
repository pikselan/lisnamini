<?php
/**
 * Query daftar pengguna untuk modul Manajemen Pengguna.
 *
 * Scope daftar:
 *  - superadmin : semua user
 *  - admin/staff: user yang terdaftar pada instansi yang boleh diakses aktor
 *                 (tanpa superadmin) + akun sendiri
 */
class Users
{
    public const PER_PAGE = 25;

    public const SORTABLE = [
        'name' => 'u.name',
        'email' => 'u.email',
        'role' => 'r.nama',
        'instansi' => 'instansi_nama',
        'status' => 'u.aktif',
        'last_login_at' => 'u.last_login_at',
    ];

    /**
     * Daftar user dengan filter & paginasi.
     *
     * @param array $actor user login (id, role, instansi_list)
     * @param array $filters q, role, instansi (id)
     * @return array{rows: array, total: int, page: int, pages: int, per_page: int}
     */
    public static function paginate(array $actor, array $filters = [], int $page = 1, int $perPage = self::PER_PAGE, array $sort = []): array
    {
        $db = Database::instance();
        $where = ['1 = 1'];
        $params = [];

        $isSuper = ($actor['role'] ?? '') === 'superadmin';
        if (!$isSuper) {
            $allowedIds = array_map('intval', array_column($actor['instansi_list'] ?? [], 'id'));
            $allowedIds = array_values(array_filter($allowedIds));
            $scope = ["u.id = ?"];
            $params[] = (int) ($actor['id'] ?? 0);
            if ($allowedIds) {
                $ph = implode(',', array_fill(0, count($allowedIds), '?'));
                $scope[] = "(r.kode <> 'superadmin' AND EXISTS (SELECT 1 FROM user_instansi ui WHERE ui.user_id = u.id AND ui.instansi_id IN ($ph)))";
                foreach ($allowedIds as $iid) {
                    $params[] = $iid;
                }
            } else {
                $scope[] = "r.kode <> 'superadmin' AND 1 = 0";
            }
            $where[] = '(' . implode(' OR ', $scope) . ')';
        }

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . $q . '%';
            $where[] = '(u.name LIKE ? OR u.email LIKE ?)';
            array_push($params, $like, $like);
        }
        $role = trim((string) ($filters['role'] ?? ''));
        if ($role !== '') {
            $where[] = 'r.kode = ?';
            $params[] = $role;
        }
        $instansi = (int) ($filters['instansi'] ?? 0);
        if ($instansi > 0) {
            $where[] = 'EXISTS (SELECT 1 FROM user_instansi ui2 WHERE ui2.user_id = u.id AND ui2.instansi_id = ?)';
            $params[] = $instansi;
        }

        $whereSql = implode(' AND ', $where);
        $from = "FROM users u INNER JOIN roles r ON r.id = u.role_id";

        $total = (int) $db->value("SELECT COUNT(*) $from WHERE $whereSql", $params, 0);
        $perPage = max(1, $perPage);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);
        $offset = ($page - 1) * $perPage;

        $orderExpr = self::SORTABLE[$sort['key'] ?? ''] ?? 'u.name';
        $orderDir = (($sort['dir'] ?? 'asc') === 'desc') ? 'DESC' : 'ASC';
        $rows = $db->query(
            "SELECT u.id, u.name, u.email, u.aktif, u.last_login_at, u.created_at,
                    r.kode AS role, r.nama AS role_nama,
                    (SELECT GROUP_CONCAT(i.nama ORDER BY i.nama SEPARATOR ', ')
                       FROM user_instansi ui INNER JOIN instansi i ON i.id = ui.instansi_id
                      WHERE ui.user_id = u.id) AS instansi_nama,
                    (SELECT COUNT(*) FROM user_instansi ui3 WHERE ui3.user_id = u.id) AS instansi_count
             $from WHERE $whereSql
             ORDER BY $orderExpr $orderDir, u.id $orderDir
             LIMIT " . (int) $perPage . ' OFFSET ' . (int) $offset,
            $params
        );

        return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages, 'per_page' => $perPage];
    }

    /**
     * Data user lengkap (termasuk instansi_ids) untuk form edit.
     */
    public static function find(int $id): ?array
    {
        return Auth::findUser($id);
    }

    /**
     * Pilihan instansi yang boleh ditetapkan aktor ke user.
     */
    public static function instansiChoices(array $actor): array
    {
        if (($actor['role'] ?? '') === 'superadmin') {
            return Instansi::all(false);
        }
        return Instansi::forUser((int) $actor['id'], (string) $actor['role'], false);
    }

    /**
     * Role yang boleh dipilih aktor (dipakai form).
     */
    public static function roleChoices(array $actor): array
    {
        $roles = Acl::assignableRoles((string) $actor['role']);
        if (($actor['role'] ?? '') === 'staff') {
            $roles = ['petugas'];
        }
        return $roles;
    }
}
