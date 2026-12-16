<?php
/**
 * Matriks hak akses (role) untuk web & API.
 *
 * Role:
 *   superadmin — kendali penuh lintas instansi, master instansi, semua user
 *   admin      — instansinya sendiri; kelola user staff/petugas, pelanggan CRUD+import,
 *                kegiatan CRUD+export
 *   staff      — instansinya sendiri; tambah petugas, pelanggan tambah/edit/import,
 *                kegiatan tambah/edit/hapus/export
 *   petugas    — instansinya sendiri; kegiatan tambah/edit/export + upload foto
 */
class Acl
{
    public const ROLES = ['superadmin', 'admin', 'staff', 'petugas'];

    /** @var array<string, string[]> izin => daftar role yang diizinkan */
    private const MATRIX = [
        // master & sistem
        'instansi.manage'        => ['superadmin'],
        'master.manage'          => ['superadmin'],          // jenis kegiatan & opsi form
        'instansi.view_all'      => ['superadmin'],
        'audit.view'             => ['superadmin'],
        'user.view'              => ['superadmin', 'admin', 'staff'],
        'user.manage'            => ['superadmin', 'admin'],  // tambah/edit/hapus user
        'user.create_petugas'    => ['superadmin', 'admin', 'staff'],

        // pelanggan
        'pelanggan.view'         => ['superadmin', 'admin', 'staff', 'petugas'],
        'pelanggan.create'       => ['superadmin', 'admin', 'staff'],
        'pelanggan.update'       => ['superadmin', 'admin', 'staff'],
        'pelanggan.delete'       => ['superadmin', 'admin'],
        'pelanggan.import'       => ['superadmin', 'admin', 'staff'],
        'pelanggan.export'       => ['superadmin', 'admin', 'staff'],

        // kegiatan
        'kegiatan.view'          => ['superadmin', 'admin', 'staff', 'petugas'],
        'kegiatan.create'        => ['superadmin', 'admin', 'staff', 'petugas'],
        'kegiatan.update'        => ['superadmin', 'admin', 'staff', 'petugas'],
        'kegiatan.delete'        => ['superadmin', 'admin', 'staff'],
        'kegiatan.export'        => ['superadmin', 'admin', 'staff', 'petugas'],
        'kegiatan.upload_foto'   => ['superadmin', 'admin', 'staff', 'petugas'],

        // dashboard
        'dashboard.view'         => ['superadmin', 'admin', 'staff', 'petugas'],
    ];

    public static function can(?string $role, string $permission): bool
    {
        if ($role === null) {
            return false;
        }
        $allowed = self::MATRIX[$permission] ?? [];
        return in_array($role, $allowed, true);
    }

    /**
     * Role apa saja yang boleh dikelola (dibuat/diubah/dihapus) oleh $actorRole
     * untuk target user dengan role $targetRole.
     */
    public static function canManageRole(string $actorRole, string $targetRole): bool
    {
        if ($actorRole === 'superadmin') {
            return true;
        }
        if ($actorRole === 'admin') {
            return in_array($targetRole, ['staff', 'petugas'], true);
        }
        if ($actorRole === 'staff') {
            return $targetRole === 'petugas';
        }
        return false;
    }

    /**
     * Role yang boleh dipilih saat membuat user oleh $actorRole.
     */
    public static function assignableRoles(string $actorRole): array
    {
        if ($actorRole === 'superadmin') {
            return ['superadmin', 'admin', 'staff', 'petugas'];
        }
        if ($actorRole === 'admin') {
            return ['staff', 'petugas'];
        }
        if ($actorRole === 'staff') {
            return ['petugas'];
        }
        return [];
    }

    public static function label(string $role): string
    {
        return [
            'superadmin' => 'Super Admin',
            'admin'      => 'Admin Instansi',
            'staff'      => 'Staff',
            'petugas'    => 'Petugas Lapangan',
        ][$role] ?? $role;
    }
}
