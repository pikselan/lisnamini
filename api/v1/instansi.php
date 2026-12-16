<?php
/** GET /api/v1/instansi.php — daftar subsistem/instansi aktif (publik, untuk dropdown login). */
require __DIR__ . '/_bootstrap.php';
(new ApiController())->instansi();
