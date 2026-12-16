<?php
/** GET /api/v1/export_pelanggan.php?q= — unduh CSV pelanggan 19 kolom (role bukan petugas). */
require __DIR__ . '/_bootstrap.php';
(new ApiController())->exportPelanggan();
