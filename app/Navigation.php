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
            ['r' => 'dashboard', 'label' => 'Dashboard',          'icon' => 'dashboard', 'perm' => 'dashboard.view',   'ready' => true],
            ['r' => 'pelanggan', 'label' => 'Data Pelanggan',     'icon' => 'users',     'perm' => 'pelanggan.view',   'ready' => true],
            ['r' => 'kegiatan',  'label' => 'Data Kegiatan',      'icon' => 'clipboard', 'perm' => 'kegiatan.view',    'ready' => true],
            ['r' => 'import',    'label' => 'Import Pelanggan',   'icon' => 'upload',    'perm' => 'pelanggan.import', 'ready' => true],
            ['r' => 'laporan',   'label' => 'Laporan & Export',   'icon' => 'chart',     'perm' => 'kegiatan.view',    'ready' => true],
            ['r' => 'users',     'label' => 'Pengguna',           'icon' => 'user',      'perm' => 'user.view',        'ready' => true],
            ['r' => 'instansi',  'label' => 'Instansi',           'icon' => 'building',  'perm' => 'instansi.manage',  'ready' => true],
            ['r' => 'master',    'label' => 'Master Form',        'icon' => 'sliders',   'perm' => 'master.manage',    'ready' => true],
        ];
    }

    /** SVG line-art konsisten untuk seluruh ikon sidebar. Nama ikon hanya berasal dari menu statis. */
    public static function icon(string $name): string
    {
        $icons = [
            'dashboard' => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
            'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="10" cy="7" r="4"/><path d="M20 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
            'clipboard' => '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4.5h6a1.5 1.5 0 0 0-3-1.5h0a1.5 1.5 0 0 0-3 1.5ZM9 11h6M9 15h6"/>',
            'upload' => '<path d="M12 16V4m-5 5 5-5 5 5"/><path d="M5 14v5a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-5"/>',
            'chart' => '<path d="M4 19V5m0 14h17"/><path d="m7 15 4-4 3 2 5-6"/><circle cx="7" cy="15" r="1"/><circle cx="11" cy="11" r="1"/><circle cx="14" cy="13" r="1"/><circle cx="19" cy="7" r="1"/>',
            'user' => '<circle cx="12" cy="8" r="4"/><path d="M5 21a7 7 0 0 1 14 0"/>',
            'building' => '<path d="M4 21V5l8-3 8 3v16M2 21h20"/><path d="M9 21v-4h6v4M8 8h1m6 0h1M8 12h1m6 0h1"/>',
            'sliders' => '<path d="M4 21v-7m0-4V3m8 18v-9m0-4V3m8 18v-5m0-4V3"/><path d="M2 14h4m4-6h4m4 8h4"/>',
        ];
        $paths = $icons[$name] ?? $icons['dashboard'];
        return '<svg class="nav-svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths . '</svg>';
    }

    public static function quickMenu(): array
    {
        return array_values(array_filter(self::menu(), static function (array $item): bool {
            return $item['r'] !== 'dashboard' && $item['ready'] && Auth::can($item['perm']);
        }));
    }
}
