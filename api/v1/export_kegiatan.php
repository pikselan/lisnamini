<?php
/** GET /api/v1/export_kegiatan.php?dari=&sampai=&jenis=&petugas=&q= — unduh CSV kegiatan 64 kolom. */
require __DIR__ . '/_bootstrap.php';
(new ApiController())->exportKegiatan();
