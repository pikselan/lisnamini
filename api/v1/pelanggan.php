<?php
/**
 * /api/v1/pelanggan.php
 *   GET    daftar/cari pelanggan (q, page, per_page, since, include_deleted) — juga mode sinkronisasi
 *   POST   tambah pelanggan (JSON atau form)
 *   PUT/PATCH  ubah pelanggan (id di body, update parsial)
 *   DELETE hapus (soft) pelanggan (id di body atau query; bisa pakai X-HTTP-Method-Override)
 */
require __DIR__ . '/_bootstrap.php';
(new ApiController())->pelanggan();
