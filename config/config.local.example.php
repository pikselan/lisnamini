<?php
/**
 * Contoh konfigurasi lokal.
 * Salin file ini menjadi config/config.local.php lalu sesuaikan nilainya.
 * File config.local.php TIDAK di-commit ke git.
 */
return [
    'app' => [
        'debug' => false,
    ],
    'db' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'lisnatel_single',
        'user' => 'root',
        'pass' => '',
        'socket' => '',
    ],
    'upload' => [
        // Default: <root aplikasi>/uploads
        // 'dir' => '/home/username/public_html/lisna/uploads',
        // Kompresi foto otomatis: sisi terpanjang (px) & JPEG quality (1-100).
        // 'max_dimension' => 1024,
        // 'quality' => 30,
    ],
];
