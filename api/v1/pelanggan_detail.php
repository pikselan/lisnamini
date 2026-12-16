<?php
/** GET /api/v1/pelanggan_detail.php?id_pelanggan=... (atau id=...) — detail 1 pelanggan (tombol Cek). */
require __DIR__ . '/_bootstrap.php';
(new ApiController())->pelangganDetail();
