<?php
/**
 * Daftar menu aplikasi (dipakai sidebar & menu cepat).
 * 'ready' = false berarti modul sedang dalam rencana batch berikutnya.
 */
class Navigation
{
    public static function menu(): array
    {
        return [
            ['r' => 'dashboard', 'label' => 'Dashboard',          'icon' => '▦', 'perm' => 'dashboard.view',   'ready' => true],
            ['r' => 'pelanggan', 'label' => 'Data Pelanggan',     'icon' => '👥', 'perm' => 'pelanggan.view',   'ready' => true],
            ['r' => 'kegiatan',  'label' => 'Data Kegiatan',      'icon' => '📋', 'perm' => 'kegiatan.view',    'ready' => true],
            ['r' => 'import',    'label' => 'Import Pelanggan',   'icon' => '⬆',  'perm' => 'pelanggan.import', 'ready' => true],
            ['r' => 'laporan',   'label' => 'Laporan & Export',   'icon' => '⇩',  'perm' => 'kegiatan.view',    'ready' => true],
            ['r' => 'users',     'label' => 'Pengguna',           'icon' => '⚙',  'perm' => 'user.view',        'ready' => true],
            ['r' => 'instansi',  'label' => 'Instansi',           'icon' => '🏢', 'perm' => 'instansi.manage',  'ready' => true],
            ['r' => 'master',    'label' => 'Master Form',        'icon' => '✎',  'perm' => 'master.manage',    'ready' => true],
        ];
    }

    public static function quickMenu(): array
    {
        return array_values(array_filter(self::menu(), static function (array $item): bool {
            return $item['r'] !== 'dashboard' && $item['ready'] && Auth::can($item['perm']);
        }));
    }
}
