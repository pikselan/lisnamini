<?php
/**
 * /api/v1/kegiatan.php
 *   GET    daftar kegiatan (q, jenis, dari, sampai, petugas, id_pelanggan, page, per_page)
 *   POST   buat kegiatan (JSON; bisa sekaligus multipart dengan foto field foto_*)
 *   PUT/PATCH  ubah kegiatan (id di body, update parsial; hapus_foto[])
 *   DELETE hapus (soft) kegiatan (id)
 */
require __DIR__ . '/_bootstrap.php';
(new ApiController())->kegiatan();
