-- ============================================================================
-- Seed awal AMR dan Assessment Lisna
-- ----------------------------------------------------------------------------
-- Akun demo (ganti password setelah instalasi!):
--   superadmin@lisna.test  / Superadmin@2026  (Super Admin, semua instansi)
--   admin@lisna.test       / Admin@2026       (Admin Teluk Naga AMR)
--   staff@lisna.test       / Staff@2026       (Staff Teluk Naga AMR)
--   petugas@lisna.test     / Petugas@2026     (Petugas Teluk Naga AMR)
-- ============================================================================

SET NAMES utf8mb4;

-- Roles
INSERT INTO `roles` (`kode`, `nama`) VALUES
('superadmin', 'Super Admin'),
('admin', 'Admin Instansi'),
('staff', 'Staff'),
('petugas', 'Petugas Lapangan')
ON DUPLICATE KEY UPDATE `nama` = VALUES(`nama`);

-- Instansi / subsistem (sesuai 4 database lama)
INSERT INTO `instansi` (`kode`, `nama`, `jenis`, `prefix_tabel`, `direktori_upload`, `keterangan`, `aktif`, `urutan`, `created_at`, `updated_at`) VALUES
('teluknaga_amr',     'Teluk Naga AMR',     'AMR',        'lisnatel_laporan',              'data_kegiatans', 'Subsistem AMR Teluk Naga (lisnatel_laporan)', 1, 1, NOW(), NOW()),
('cikupa_amr',        'Cikupa AMR',         'AMR',        'lisnatel_laporan_cikupa',       'data_kegiatans', 'Subsistem AMR Cikupa (lisnatel_laporan_cikupa)', 1, 2, NOW(), NOW()),
('cikupa_assessment', 'Cikupa Assessment',  'ASSESSMENT', 'lisnatel_laporan_cikupaassesent', 'data_kegiatans', 'Subsistem Assessment Cikupa (lisnatel_laporan_cikupaassesent)', 1, 3, NOW(), NOW()),
('banter_amr',        'Banten Utara AMR',   'AMR',        'lisnatel_laporan_bantenutara',  'data_kegiatans', 'Subsistem AMR Banten Utara (lisnatel_laporan_bantenutara)', 1, 4, NOW(), NOW())
ON DUPLICATE KEY UPDATE `nama` = VALUES(`nama`), `jenis` = VALUES(`jenis`), `prefix_tabel` = VALUES(`prefix_tabel`), `aktif` = VALUES(`aktif`);

-- Jenis kegiatan (dari tabel kegiatans lama + data lapangan terbaru)
INSERT INTO `jenis_kegiatan` (`nama`, `aktif`, `urutan`, `created_at`, `updated_at`) VALUES
('Ganti Modem', 1, 1, NOW(), NOW()),
('Ganti kWh Meter', 1, 2, NOW(), NOW()),
('Ganti GSM', 1, 3, NOW(), NOW()),
('Ganti Kabel Data', 1, 4, NOW(), NOW()),
('Ganti Antena', 1, 5, NOW(), NOW()),
('Ganti Adaptor', 1, 6, NOW(), NOW()),
('Restart Modem', 1, 7, NOW(), NOW()),
('Pasang Modem', 1, 8, NOW(), NOW()),
('Pasang Adaptor Modem', 1, 9, NOW(), NOW()),
('Pemeriksaan', 1, 10, NOW(), NOW()),
('PERBAIKAN / PEMELIHARAAN KOMUNIKASI AMR', 1, 11, NOW(), NOW()),
('PASANG MODEM KE AMR', 1, 12, NOW(), NOW())
ON DUPLICATE KEY UPDATE `nama` = VALUES(`nama`);

-- Opsi dropdown form kegiatan
INSERT INTO `form_options` (`grup`, `nama`, `aktif`, `urutan`) VALUES
('kondisi_box', 'BOX Oke', 1, 1),
('kondisi_box', 'BOX Oka', 1, 2),
('kondisi_box', 'Box Pengukurang Langsung', 1, 3),
('kondisi_box', 'BOX Pengukuran Langsung', 1, 4),
('kondisi_box', 'BOX Combo Putih', 1, 5),
('kondisi_box', 'BOX Combo Abu-abu New', 1, 6),
('kondisi_box', 'BOX Combo Kuning', 1, 7),
('kondisi_box', 'BOX CT NH', 1, 8),
('kondisi_box', 'Karatan', 1, 9),
('kondisi_meter', 'Baik', 1, 1),
('kondisi_meter', 'Blank', 1, 2),
('kondisi_meter', 'Terbakar', 1, 3),
('kondisi_sr', 'Transparan', 1, 1),
('kondisi_sr', 'Dalam Bangunan', 1, 2),
('shuntrip', 'Tidak Terpasang', 1, 1),
('shuntrip', 'Terpasang', 1, 2),
('pembatas', 'MCB', 1, 1),
('pembatas', 'MCCB', 1, 2),
('pembatas', 'Relay', 1, 3),
('pembatas', 'NH Fuse', 1, 4),
('pemakaian', 'isi', 1, 1),
('pemakaian', 'kosong', 1, 2),
('provider', 'TELKOMSEL', 1, 1),
('provider', 'XL', 1, 2),
('provider', 'INDOSAT', 1, 3)
ON DUPLICATE KEY UPDATE `nama` = VALUES(`nama`);

-- User demo
-- password_hash: Superadmin@2026
INSERT INTO `users` (`role_id`, `name`, `email`, `password`, `aktif`, `created_at`, `updated_at`) VALUES
((SELECT id FROM roles WHERE kode = 'superadmin'), 'Super Admin', 'superadmin@lisna.test', '$2y$10$.H8Yy9IQcenuSD80ppl6a.RmPXr16ZJR8MdAAFdLsYrYzr5rIoVA.', 1, NOW(), NOW()),
((SELECT id FROM roles WHERE kode = 'admin'),      'Admin Teluk Naga', 'admin@lisna.test', '$2y$10$ezRhO/Z5PcTO8YA.SadV9OmN8f9J32.wA0ceENa2MIgJjfIQsKru6', 1, NOW(), NOW()),
((SELECT id FROM roles WHERE kode = 'staff'),      'Staff Teluk Naga', 'staff@lisna.test', '$2y$10$n4OELjMoBo5fV35UG1WrLOvRMJvjebvIyzJq8OGU/KZ9yKEZhO/Fe', 1, NOW(), NOW()),
((SELECT id FROM roles WHERE kode = 'petugas'),    'Petugas Teluk Naga', 'petugas@lisna.test', '$2y$10$98Tsq2zgYAQDMZK7h4l8ne51ByBJrhUBWtskDomGnJoDRkEW97G/C', 1, NOW(), NOW())
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

-- Hak akses instansi untuk user non-superadmin (Teluk Naga AMR)
INSERT IGNORE INTO `user_instansi` (`user_id`, `instansi_id`)
SELECT u.id, i.id FROM users u, instansi i
WHERE u.email IN ('admin@lisna.test', 'staff@lisna.test', 'petugas@lisna.test')
  AND i.kode = 'teluknaga_amr';
