<?php
/** GET /api/v1/jenis_kegiatan.php — master jenis kegiatan aktif (dropdown "Pilih Jenis Kegiatan"). */
require __DIR__ . '/_bootstrap.php';
(new ApiController())->jenisKegiatan();
