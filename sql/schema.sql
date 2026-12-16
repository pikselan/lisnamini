-- ============================================================================
-- AMR dan Assessment Lisna — Skema Database Tunggal (lisnatel_single)
-- ----------------------------------------------------------------------------
-- Menggabungkan 4 database lama:
--   lisnatel_laporan              (Teluk Naga AMR)         -> prefix lisnatel_laporan
--   lisnatel_laporan_cikupa       (Cikupa AMR)             -> prefix lisnatel_laporan_cikupa
--   lisnatel_laporan_cikupaassesent (Cikupa Assessment)    -> prefix lisnatel_laporan_cikupaassesent
--   lisnatel_laporan_bantenutara  (Banten Utara AMR)       -> prefix lisnatel_laporan_bantenutara
--
-- File ini membuat tabel master. Tabel per-instansi (prefix + _pelanggans,
-- prefix + _data_kegiatans) dibuat otomatis oleh tools/install.php melalui
-- class Instansi::createTables() dengan struktur yang sama persis seperti
-- dump database lama ditambah kolom instansi_id.
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- roles
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `roles` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `kode` varchar(30) NOT NULL,
  `nama` varchar(60) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_roles_kode` (`kode`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- instansi (master instansi / subsistem)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `instansi` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `kode` varchar(50) NOT NULL,
  `nama` varchar(120) NOT NULL,
  `jenis` enum('AMR','ASSESSMENT') NOT NULL DEFAULT 'AMR',
  `prefix_tabel` varchar(60) NOT NULL,
  `direktori_upload` varchar(120) NOT NULL DEFAULT 'data_kegiatans',
  `keterangan` varchar(255) DEFAULT NULL,
  `aktif` tinyint(1) NOT NULL DEFAULT 1,
  `urutan` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_instansi_kode` (`kode`),
  UNIQUE KEY `uq_instansi_prefix` (`prefix_tabel`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- users
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `role_id` int(10) unsigned NOT NULL,
  `name` varchar(120) NOT NULL,
  `email` varchar(190) NOT NULL,
  `password` varchar(255) NOT NULL,
  `avatar` varchar(255) DEFAULT NULL,
  `aktif` tinyint(1) NOT NULL DEFAULT 1,
  `last_login_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`),
  KEY `idx_users_role` (`role_id`),
  CONSTRAINT `fk_users_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- user_instansi (hak akses user ke instansi/subsistem; superadmin = semua)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `user_instansi` (
  `user_id` int(10) unsigned NOT NULL,
  `instansi_id` int(10) unsigned NOT NULL,
  PRIMARY KEY (`user_id`,`instansi_id`),
  KEY `idx_ui_instansi` (`instansi_id`),
  CONSTRAINT `fk_ui_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_ui_instansi` FOREIGN KEY (`instansi_id`) REFERENCES `instansi` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- jenis_kegiatan (master dropdown "Pilih Jenis Kegiatan")
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `jenis_kegiatan` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `nama` varchar(150) NOT NULL,
  `aktif` tinyint(1) NOT NULL DEFAULT 1,
  `urutan` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_jenis_kegiatan_nama` (`nama`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- form_options (opsi dropdown pada form kegiatan)
-- grup: kondisi_box, kondisi_meter, kondisi_sr, shuntrip, pembatas, pemakaian, provider
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `form_options` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `grup` varchar(40) NOT NULL,
  `nama` varchar(150) NOT NULL,
  `aktif` tinyint(1) NOT NULL DEFAULT 1,
  `urutan` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_form_options` (`grup`,`nama`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- api_tokens (token Bearer untuk aplikasi Android)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `api_tokens` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `instansi_id` int(10) unsigned DEFAULT NULL,
  `nama` varchar(120) NOT NULL DEFAULT 'Android',
  `token_hash` char(64) NOT NULL,
  `last_used_at` datetime DEFAULT NULL,
  `expires_at` datetime DEFAULT NULL,
  `revoked_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_api_tokens_hash` (`token_hash`),
  KEY `idx_api_tokens_user` (`user_id`),
  CONSTRAINT `fk_api_tokens_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- activity_logs (jejak audit)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `activity_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned DEFAULT NULL,
  `instansi_id` int(10) unsigned DEFAULT NULL,
  `aksi` varchar(60) NOT NULL,
  `tabel` varchar(80) DEFAULT NULL,
  `record_id` varchar(60) DEFAULT NULL,
  `detail` text DEFAULT NULL,
  `ip` varchar(45) DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_activity_user` (`user_id`),
  KEY `idx_activity_instansi` (`instansi_id`),
  KEY `idx_activity_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- import_logs (riwayat import pelanggan)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `import_logs` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned DEFAULT NULL,
  `instansi_id` int(10) unsigned DEFAULT NULL,
  `filename` varchar(255) DEFAULT NULL,
  `total` int(11) NOT NULL DEFAULT 0,
  `inserted` int(11) NOT NULL DEFAULT 0,
  `updated` int(11) NOT NULL DEFAULT 0,
  `skipped` int(11) NOT NULL DEFAULT 0,
  `created_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_import_instansi` (`instansi_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================================
-- TEMPLATE TABEL PER-INSTANSI
-- (dibuat otomatis oleh Instansi::createTables() — ditulis di sini sebagai
--  referensi struktur; {prefix} = kolom instansi.prefix_tabel)
-- ============================================================================
--
-- CREATE TABLE `{prefix}_pelanggans` (
--   `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
--   `instansi_id` int(10) unsigned NOT NULL,
--   `id_pelanggan` varchar(64) DEFAULT NULL,
--   `nama` varchar(255) DEFAULT NULL,
--   `alamat` text DEFAULT NULL,
--   `nomor_meter` varchar(255) DEFAULT NULL,
--   `merk_meter` varchar(255) DEFAULT NULL,
--   `type_meter` varchar(255) DEFAULT NULL,
--   `gsm` varchar(255) DEFAULT NULL,
--   `provider` varchar(255) DEFAULT NULL,
--   `nomor_modem` varchar(255) DEFAULT NULL,
--   `merk_modem` varchar(255) DEFAULT NULL,
--   `type_modem` varchar(255) DEFAULT NULL,
--   `bulk_stage` int(11) DEFAULT NULL,
--   `tarif_daya` varchar(255) DEFAULT NULL,
--   `berkas` varchar(255) DEFAULT NULL,
--   `nomor_box` varchar(255) DEFAULT NULL,
--   `nomor_urut` varchar(255) DEFAULT NULL,
--   `kode_box` varchar(255) DEFAULT NULL,
--   `nomor_map` varchar(255) DEFAULT NULL,
--   `created_at` datetime DEFAULT NULL,
--   `updated_at` datetime DEFAULT NULL,
--   `deleted_at` datetime DEFAULT NULL,
--   PRIMARY KEY (`id`),
--   KEY `idx_instansi_pelanggan` (`instansi_id`,`id_pelanggan`),
--   KEY `idx_nama` (`nama`)
-- ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
--
-- CREATE TABLE `{prefix}_data_kegiatans` (
--   `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
--   `instansi_id` int(10) unsigned NOT NULL,
--   `kegiatan_id` int(11) DEFAULT NULL,
--   `data_sesudah` varchar(255) DEFAULT NULL,
--   `no_ba` varchar(255) DEFAULT NULL,
--   `pelanggan_id` int(11) DEFAULT NULL,
--   `koordinat` text DEFAULT NULL,
--   `kondisi_box` varchar(255) DEFAULT NULL,
--   `kondisi_meter` varchar(255) DEFAULT NULL,
--   `shuntrip` varchar(255) DEFAULT NULL,
--   `pembatas` varchar(255) DEFAULT NULL,
--   `merek_pembatas` varchar(255) DEFAULT NULL,
--   `arus_pembatas` float DEFAULT NULL,
--   `ratio_ct` varchar(255) DEFAULT NULL,
--   `cosphi` varchar(255) DEFAULT NULL,
--   `arus_r` float DEFAULT NULL,
--   `arus_s` float DEFAULT NULL,
--   `arus_t` float DEFAULT NULL,
--   `tegangan_r` float DEFAULT NULL,
--   `tegangan_s` float DEFAULT NULL,
--   `tegangan_t` float DEFAULT NULL,
--   `wbp` float DEFAULT NULL,
--   `lwbp1` float DEFAULT NULL,
--   `lwbp2` float DEFAULT NULL,
--   `total` float DEFAULT NULL,
--   `kvarh` float DEFAULT NULL,
--   `pintu_luar_atas` varchar(255) DEFAULT NULL,
--   `pintu_luar_bawah` varchar(255) DEFAULT NULL,
--   `terminal_kwh` varchar(255) DEFAULT NULL,
--   `modem` varchar(255) DEFAULT NULL,
--   `peruntukan` text DEFAULT NULL,
--   `kesimpulan` text DEFAULT NULL,
--   `foto_kwh` varchar(255) DEFAULT NULL,
--   `foto_mcb` varchar(255) DEFAULT NULL,
--   `foto_box_app` varchar(255) DEFAULT NULL,
--   `foto_modem` varchar(255) DEFAULT NULL,
--   `foto_ba` varchar(255) DEFAULT NULL,
--   `foto_bangunan` varchar(255) DEFAULT NULL,
--   `foto_1` varchar(255) DEFAULT NULL,
--   `foto_2` varchar(255) DEFAULT NULL,
--   `foto_3` varchar(255) DEFAULT NULL,
--   `foto_4` varchar(255) DEFAULT NULL,
--   `created_at` datetime DEFAULT NULL,
--   `updated_at` datetime DEFAULT NULL,
--   `deleted_at` datetime DEFAULT NULL,
--   `user_id` int(11) DEFAULT 1,
--   `nomor_modem_baru` varchar(255) DEFAULT NULL,
--   `merk_modem_baru` varchar(255) DEFAULT NULL,
--   `type_modem_baru` varchar(255) DEFAULT NULL,
--   `gsm_baru` varchar(255) DEFAULT NULL,
--   `provider_baru` varchar(255) DEFAULT NULL,
--   `telepon_pelanggan` varchar(255) DEFAULT NULL,
--   `id_pelanggan` varchar(255) DEFAULT NULL,
--   `nama` varchar(255) DEFAULT NULL,
--   `alamat` text DEFAULT NULL,
--   `nomor_meter` varchar(255) DEFAULT NULL,
--   `merk_meter` varchar(255) DEFAULT NULL,
--   `type_meter` varchar(255) DEFAULT NULL,
--   `gsm` varchar(255) DEFAULT NULL,
--   `provider` varchar(255) DEFAULT NULL,
--   `nomor_modem` varchar(255) DEFAULT NULL,
--   `merk_modem` varchar(255) DEFAULT NULL,
--   `type_modem` varchar(255) DEFAULT NULL,
--   `tarif_daya` varchar(255) DEFAULT NULL,
--   `data_box` varchar(255) DEFAULT NULL,
--   `nomor_box` varchar(255) DEFAULT NULL,
--   `nomor_urut` varchar(255) DEFAULT NULL,
--   `segel_lama` varchar(255) DEFAULT NULL,
--   `segel_baru` varchar(255) DEFAULT NULL,
--   `kondisi_sr` varchar(255) DEFAULT NULL,
--   `pemakaian` varchar(255) DEFAULT NULL,
--   `kode_box` varchar(255) DEFAULT NULL,
--   `nomor_map` varchar(255) DEFAULT NULL,
--   `input_tegangan` varchar(255) DEFAULT NULL,
--   `petugas` varchar(255) DEFAULT NULL,
--   `kegiatan_jenis` varchar(255) DEFAULT NULL,
--   `error_kwh` varchar(255) DEFAULT NULL,
--   `error_ct_r` varchar(255) DEFAULT NULL,
--   `error_ct_s` varchar(255) DEFAULT NULL,
--   `error_ct_t` varchar(255) DEFAULT NULL,
--   PRIMARY KEY (`id`),
--   KEY `idx_instansi_pelanggan` (`instansi_id`,`pelanggan_id`),
--   KEY `idx_instansi_created` (`instansi_id`,`created_at`),
--   KEY `idx_id_pelanggan` (`id_pelanggan`),
--   KEY `idx_kegiatan_id` (`kegiatan_id`)
-- ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
