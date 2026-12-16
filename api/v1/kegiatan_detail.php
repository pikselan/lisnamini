<?php
/** GET /api/v1/kegiatan_detail.php?id=... — detail kegiatan + snapshot pelanggan + peta foto. */
require __DIR__ . '/_bootstrap.php';
(new ApiController())->kegiatanDetail();
